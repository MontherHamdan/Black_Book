<?php

namespace App\Services\InventorySashes;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DashboardSales
{
    private const EMPTY = ['orders' => 0, 'pieces' => 0, 'value' => 0, 'paid' => 0, 'balance' => 0, 'unpriced' => 0];

    public function __construct(private DashboardScope $scope) {}

    public function orders(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $this->scope->orders()->where('o.created_at', '>=', $start)->where('o.created_at', '<', $end)
            ->whereNotIn('o.status', [Order::STATUS_CANCELED, Order::STATUS_CANCELED_AFTER_DESIGN, Order::STATUS_RETURNED]);
    }

    public function summary(DashboardPeriod $period): array
    {
        $hourly = $period->days === 1;
        $current = $this->series($period->start, $period->end, $hourly);
        $before = $this->series($period->previous, $period->start, $hourly);
        $points = [];
        $length = $hourly ? 24 : $period->days;
        $stride = $length > 31 ? (int) ceil($length / 16) : 1;
        for ($i = 0; $i < $length; $i += $stride) {
            $last = min($length, $i + $stride) - 1;
            $label = fn ($date) => $hourly ? sprintf('%02d:00', $i) : $date->addDays($i)->format('d/m')
                .($i === $last ? '' : ' – '.$date->addDays($last)->format('d/m'));
            $points[] = [
                'date' => $label($period->start), 'prior' => $label($period->previous),
                'current' => $this->bucket($current['series'], $i, $last),
                'before' => $this->bucket($before['series'], $i, $last),
            ];
        }

        $totals = $current['totals'];
        $previous = $before['totals'];
        $peaks = $current['peaks'];

        return compact('totals', 'previous', 'points', 'peaks', 'hourly') + $this->popular($period);
    }

    private function bucket(array $series, int $first, int $last): array
    {
        $result = ['orders' => 0, 'pieces' => 0, 'value' => 0];
        for ($i = $first; $i <= $last; $i++) {
            foreach ($result as $key => $sum) {
                $result[$key] += $series[$i][$key] ?? 0;
            }
        }

        return $result;
    }

    private function series(CarbonImmutable $start, CarbonImmutable $end, bool $hourly): array
    {
        // One row per order before aggregating money, even for multi-product and group orders.
        $pieces = DB::table('workshop_lines')->groupBy('order_id')->selectRaw('order_id, SUM(quantity) AS qty');
        $time = $hourly ? (DB::getDriverName() === 'sqlite' ? "strftime('%H', o.created_at)" : 'HOUR(o.created_at)')
            : 'DATE(o.created_at)';
        // Same precedence as WorkshopPayment::total/due. Unknown prices stay null, not zero sales.
        $price = 'COALESCE(o.agreed_cents, o.subtotal_cents - o.discount_cents)';
        $paid = 'CASE WHEN o.deposit_paid = 1 THEN COALESCE(o.deposit_cents, 0) ELSE 0 END';
        $rows = $this->orders($start, $end)->leftJoinSub($pieces, 'items', 'items.order_id', 'o.id')
            ->selectRaw("$time AS slot, COUNT(*) AS orders, SUM(items.qty) AS pieces,
                SUM($price) AS value, SUM($paid) AS paid, SUM($price - ($paid)) AS balance,
                COUNT(*) - COUNT($price) AS unpriced")
            ->groupBy('slot')->orderBy('slot')->get();

        $totals = self::EMPTY;
        $series = [];
        $peaks = [];
        foreach ($rows as $row) {
            $slot = $hourly ? (int) $row->slot : $start->diffInDays(CarbonImmutable::parse($row->slot));
            foreach ($totals as $key => $sum) {
                $series[$slot][$key] = (int) $row->$key;
                $totals[$key] += (int) $row->$key;
            }
            foreach (['value', 'orders', 'pieces'] as $metric) {
                if ($row->$metric !== null && $row->$metric > ($peaks[$metric]['value'] ?? -1)) {
                    $peaks[$metric] = [
                        'label' => $hourly ? sprintf('%02d:00', $slot) : $start->addDays($slot)->format('d/m/Y'),
                        'value' => (int) $row->$metric,
                    ];
                }
            }
        }

        // Dispatch is an event in the period, even when the order was placed earlier.
        $totals['sent'] = $this->scope->orders()->where('o.dispatched_at', '>=', $start)
            ->where('o.dispatched_at', '<', $end)->count();

        return compact('series', 'totals', 'peaks');
    }

    private function popular(DashboardPeriod $period): array
    {
        $lines = $this->orders($period->start, $period->end)->join('workshop_lines as l', 'l.order_id', 'o.id');
        $products = (clone $lines)->join('products as p', 'p.id', 'l.product_id')
            ->groupBy('p.id', 'p.name')->selectRaw('p.id, p.name, SUM(l.quantity) AS qty')
            ->orderByDesc('qty')->orderBy('p.id')->limit(5)->get();

        // The same colour may have a different ID for every product.
        $colors = $lines->join('product_colors as c', 'c.id', 'l.options->color')
            ->whereColumn('c.product_id', 'l.product_id')->groupBy('c.name')
            ->selectRaw('c.name, MIN(c.hex) AS hex, SUM(l.quantity) AS qty')
            ->orderByDesc('qty')->orderBy('c.name')->limit(5)->get();

        return compact('products', 'colors');
    }
}
