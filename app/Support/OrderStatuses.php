<?php

namespace App\Support;

use App\Models\Order;

final class OrderStatuses
{
    public const ALL = [
        Order::STATUS_NEW_ORDER => [
            'class' => 'status-new-order bg-primary text-white p-1 rounded',
            'label' => 'طلب جديد',
        ],
        Order::STATUS_POSTPONED => [
            'class' => 'status-postponed',
            'label' => 'مؤجل',
        ],
        Order::STATUS_NEEDS_MODIFICATION => [
            'class' => 'status-needs-modification bg-danger text-white p-1 rounded',
            'label' => 'يوجد تعديل',
        ],
        Order::STATUS_PENDING => [
            'class' => 'status-pending',
            'label' => 'تم التصميم',
        ],
        Order::STATUS_COMPLETED => [
            'class' => 'status-completed',
            'label' => 'تم الاعتماد',
        ],
        Order::STATUS_PREPARING => [
            'class' => 'status-preparing',
            'label' => 'قيد التجهيز',
        ],
        Order::STATUS_PRINTED => [
            'class' => 'status-printed bg-primary text-white p-1 rounded',
            'label' => 'تم الطباعة',
        ],
        Order::STATUS_RECEIVED => [
            'class' => 'status-received',
            'label' => 'تم التسليم',
        ],
        Order::STATUS_OUT_FOR_DELIVERY => [
            'class' => 'status-soft-warning',
            'label' => 'خرج مع التوصيل',
        ],
        Order::STATUS_RETURNED => [
            'class' => 'status-soft-orange',
            'label' => 'مرتجع',
        ],
        Order::STATUS_CANCELED => [
            'class' => 'status-canceled',
            'label' => 'رفض الإستلام',
        ],
        Order::STATUS_CANCELED_AFTER_DESIGN => [
            'class' => 'status-canceled-after-design',
            'label' => 'إلغاء بعد التصميم',
        ],
    ];

    /** Display order, icons and chart colors for the notebook dashboard. */
    public static function dashboardCards(): array
    {
        $cards = [
            Order::STATUS_NEW_ORDER => ['icon' => 'mdi-new-box', 'color' => '#0d6efd'],
            Order::STATUS_POSTPONED => ['icon' => 'mdi-calendar-clock', 'color' => '#64748b'],
            Order::STATUS_PENDING => ['icon' => 'mdi-clock-outline', 'color' => '#ffc107'],
            Order::STATUS_NEEDS_MODIFICATION => ['icon' => 'mdi-alert-decagram', 'color' => '#dc3545'],
            Order::STATUS_COMPLETED => ['icon' => 'mdi-check-circle-outline', 'color' => '#0dcaf0'],
            Order::STATUS_PRINTED => ['icon' => 'mdi-printer', 'color' => '#6c757d', 'label' => 'تمت الطباعة'],
            Order::STATUS_PREPARING => ['icon' => 'mdi-cog-outline', 'color' => '#6f42c1'],
            Order::STATUS_OUT_FOR_DELIVERY => ['icon' => 'mdi-truck-delivery-outline', 'color' => '#0f766e', 'label' => 'خرج للتوصيل'],
            Order::STATUS_RECEIVED => ['icon' => 'mdi-package-variant-closed', 'color' => '#198754'],
            Order::STATUS_RETURNED => ['icon' => 'mdi-keyboard-return', 'color' => '#fd7e14'],
            Order::STATUS_CANCELED => ['icon' => 'mdi-cancel', 'color' => '#800000', 'label' => 'رفض الاستلام'],
            Order::STATUS_CANCELED_AFTER_DESIGN => ['icon' => 'mdi-file-cancel-outline', 'color' => '#be185d'],
        ];
        foreach (array_keys($cards) as $status) {
            $cards[$status]['label'] ??= self::ALL[$status]['label'];
        }

        return $cards;
    }

    /** Notebook orders can only be marked out for delivery by the dispatch flow. */
    public static function manual(): array
    {
        return array_diff_key(self::ALL, [Order::STATUS_OUT_FOR_DELIVERY => true]);
    }
}
