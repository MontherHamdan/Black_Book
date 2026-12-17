<?php

namespace App\Services\InventorySashes;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkshopPay
{
    public const TYPES = ['salary' => 'راتب ثابت', 'commission' => 'عمولة فقط', 'both' => 'راتب وعمولة'];

    public const ROLES = [
        'supervise' => 'إشراف الإنتاج والتوزيع', 'sales' => 'إدخال الطلبات', 'follow' => 'متابعة الطلبات والمساعدة',
        'collect' => 'التجميع', 'dispatch' => 'التوصيل',
    ];

    public static function fils($value): int
    {
        return BigDecimal::of($value ?: 0)->multipliedBy(1000)->toInt();
    }

    public static function money(int $fils): string
    {
        return (string) BigDecimal::ofUnscaledValue($fils, 3);
    }

    public static function employee(int $id): object
    {
        $staff = DB::table('workshop_staff')->where('user_id', $id)->where('active', true)->lockForUpdate()->first();
        if (! $staff) {
            throw ValidationException::withMessages(['worker' => 'فعّل حساب الموظف وحدد نظام أجره أولاً.']);
        }

        return $staff;
    }

    public static function rate(int $worker, object $batch, int $stage): int
    {
        if (self::employee($worker)->pay_type === 'salary') {
            return 0;
        }
        $options = json_decode($batch->options, true, flags: JSON_THROW_ON_ERROR);
        unset($options['color']);
        $rates = DB::table('workshop_rates')->where('user_id', $worker)
            ->where('product_id', $batch->product_id)->where('stage_id', $stage)
            ->whereIn('option_id', [0, ...array_values($options)])->lockForUpdate()->pluck('rate_fils', 'option_id');
        $specific = $rates->except(0);
        if ($specific->count() > 1 || $rates->isEmpty()) {
            throw ValidationException::withMessages(['rate' => 'حدّد عمولة الموظف لهذا المنتج والمرحلة ومواصفة واحدة مطابقة، أو سعرًا عامًا للمنتج.']);
        }

        return (int) ($specific->first() ?? $rates->get(0));
    }

    public static function statement(int $userId, string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $end = $start->addMonth();
        $salary = DB::table('workshop_salaries')->where('user_id', $userId)
            ->where('effective_month', '<=', $start->toDateString())->orderByDesc('effective_month')->value('salary_fils') ?? 0;
        $sales = DB::table('workshop_orders')->where('created_by', $userId)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->latest()->get(['id', 'created_at', 'commission_fils']);
        $work = DB::table('workshop_reports as r')->join('workshop_batches as b', 'r.batch_id', 'b.id')
            ->join('production_stages as s', 'r.stage_id', 's.id')
            ->where('r.worker_id', $userId)->where('r.status', 'approved')
            ->where('r.reviewed_at', '>=', $start)->where('r.reviewed_at', '<', $end)
            ->orderByDesc('r.id')->get(['r.*', 'b.label', 's.name_ar']);
        $total = $salary + $sales->sum('commission_fils') + $work->sum('commission_fils');

        return compact('salary', 'sales', 'work', 'total', 'month');
    }
}
