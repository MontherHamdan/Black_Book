<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\GroupDispatch;
use App\Support\OrderSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class DeliveryDispatchController extends Controller
{
    public function index(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        // 🛡️ فقط الأدمن والمشرف والطابع
        if (! $user->isAdmin() && ! $user->isSupervisor() && ! $user->isPrinter()) {
            abort(403);
        }

        $deliveryStatuses = [
            Order::STATUS_OUT_FOR_DELIVERY, Order::STATUS_RECEIVED, Order::STATUS_RETURNED,
            Order::STATUS_CANCELED, Order::STATUS_PRINTED, Order::STATUS_POSTPONED,
        ];

        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';
        $baseQuery = Order::whereIn('status', $deliveryStatuses);
        $totalOrdersCount = (clone $baseQuery)->count();

        $groupOrdersQuery = (clone $baseQuery)
            ->notCanceled()
            ->whereHas('discountCode', fn ($q) => $q->where('is_group', true));

        $groupOrdersCount = (clone $groupOrdersQuery)->count();
        $groupParcelsCount = DB::query()->fromSub(
            (clone $groupOrdersQuery)->select('discount_code_id', 'group_pricing_batch_id')->distinct(), 'group_parcels'
        )->count();
        $individualParcelsCount = $totalOrdersCount - $groupOrdersCount;
        $totalParcelsCount = $groupParcelsCount + $individualParcelsCount;

        $deliveryStats = [
            'total_orders' => $totalOrdersCount,
            'total_parcels' => $totalParcelsCount,
            'group_parcels' => $groupParcelsCount,
            'group_orders' => $groupOrdersCount,
            'individual_parcels' => $individualParcelsCount,
        ];

        $activeGroup = "discount_codes.is_group = 1 AND LOWER(orders.status) NOT IN ('canceled', 'cancelled')";
        $parcelQuery = (clone $baseQuery)
            ->leftJoin('discount_codes', 'discount_codes.id', '=', 'orders.discount_code_id')
            ->selectRaw("
                CASE WHEN {$activeGroup} THEN orders.discount_code_id END AS parcel_code_id,
                CASE WHEN {$activeGroup} THEN orders.group_pricing_batch_id END AS parcel_batch_id,
                CASE WHEN {$activeGroup} THEN NULL ELSE orders.id END AS parcel_order_id,
                MAX(orders.updated_at) AS last_activity,
                MAX(orders.id) AS last_order_id
            ")->groupBy('parcel_code_id', 'parcel_batch_id', 'parcel_order_id');

        if ($search !== '') {
            $matchingOrders = (clone $baseQuery)->select('orders.id');
            OrderSearch::apply($matchingOrders, $search, includeDiscountCode: true);
            // Match at the parcel level so the group still includes all its members.
            $parcelQuery->leftJoinSub($matchingOrders, 'matching_orders', 'matching_orders.id', '=', 'orders.id')
                ->havingRaw('COUNT(matching_orders.id) > 0');
        }

        $paginatedShipments = DB::query()->fromSub($parcelQuery->toBase(), 'shipments')
            ->orderByDesc('last_activity')->orderByDesc('last_order_id')->paginate(50)
            ->appends(['search' => $search === '' ? null : $search]);

        $shipments = $paginatedShipments->getCollection();
        $orders = (clone $baseQuery)->with([
            'bookType',
            'university',
            'diploma',
            'universityMajor',
            'diplomaMajor',
            'discountCode',
            'deliveryUniversity',
            'governorate',
            'city',
            'area',
        ])
            ->where(function (Builder $query) use ($shipments) {
                $query->whereKey($shipments->pluck('parcel_order_id')->filter());
                foreach ($shipments->whereNotNull('parcel_code_id') as $shipment) {
                    $query->orWhere(fn (Builder $batch) => $batch->notCanceled()
                        ->where('discount_code_id', $shipment->parcel_code_id)
                        ->where('group_pricing_batch_id', $shipment->parcel_batch_id));
                }
            })
            ->orderByDesc('updated_at')->orderByDesc('id')->get();

        // Keep canceled orders visible as history, outside active shipment groups.
        $deliveryGroups = $orders->groupBy(function ($order) {
            return $order->isGroupOrder() && ! $order->isCanceled()
                ? 'group_'.$order->discount_code_id.'_'.($order->group_pricing_batch_id ?? 'pending')
                : 'individual_'.$order->id;
        });

        return view('admin.delivery_dispatch.index', compact('deliveryGroups', 'paginatedShipments', 'deliveryStats', 'search'));
    }

    public function previewShipment(Order $order, GroupDispatch $dispatch): JsonResponse
    {
        $user = auth()->user();
        abort_unless($user->canManageOrders() || $user->isPrinter(), 403);

        return response()->json($dispatch->preview($order))->header('Cache-Control', 'no-store');
    }

    /**
     * Clear all Laravel application caches (cache, config, route, view, compiled).
     */
    public function clearCache(): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        if (! $user->isAdmin() && ! $user->isSupervisor() && ! $user->isPrinter()) {
            abort(403);
        }

        try {
            Artisan::call('optimize:clear');

            return back()->with('success', 'تم تنظيف الكاش بنجاح (optimize:clear).');
        } catch (\Throwable $e) {
            $safeMessage = str_replace(["\r", "\n", '"'], ' ', $e->getMessage());

            return back()->with('error', 'تعذّر تنظيف الكاش: '.$safeMessage);
        }
    }
}
