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
    ];

    /** Notebook orders can only be marked out for delivery by the dispatch flow. */
    public static function manual(): array
    {
        return array_diff_key(self::ALL, [Order::STATUS_OUT_FOR_DELIVERY => true]);
    }
}
