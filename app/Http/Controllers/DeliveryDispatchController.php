<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class DeliveryDispatchController extends Controller
{
    public function index()
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        // 🛡️ فقط الأدمن والمشرف والطابع
        if (! $user->isAdmin() && ! $user->isSupervisor() && ! $user->isPrinter()) {
            abort(403);
        }

        $deliveryStatuses = ['out_for_delivery', 'Received', 'returned', 'Canceled', 'Printed'];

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

        $paginatedOrders = Order::with([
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
            ->whereIn('status', $deliveryStatuses)
            ->orderBy('updated_at', 'desc')
            ->paginate(50);

        // Keep canceled orders visible as history, outside active shipment groups.
        $deliveryGroups = $paginatedOrders->getCollection()->groupBy(function ($order) {
            return $order->isGroupOrder() && ! $order->isCanceled()
                ? 'group_'.$order->discount_code_id.'_'.($order->group_pricing_batch_id ?? 'pending')
                : 'individual_'.$order->id;
        });

        return view('admin.delivery_dispatch.index', compact('deliveryGroups', 'paginatedOrders', 'deliveryStats'));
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
