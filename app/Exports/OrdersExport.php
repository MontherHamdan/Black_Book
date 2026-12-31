<?php

namespace App\Exports;

use App\Models\Order;
use App\Models\User;
use App\Support\OrderSearch;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\Exportable;

class OrdersExport implements FromQuery, WithHeadings, WithMapping, WithCustomCsvSettings
{
    use Exportable;

    public function __construct(private readonly array $filters = [], private readonly ?User $user = null) {}

    public function query()
    {
        $q = Order::query()
            ->with(['bookType', 'governorate', 'city', 'area', 'university', 'diploma', 'deliveryUniversity']);

        OrderSearch::applyTableFilters($q, $this->filters, $this->user);

        return $q->orderBy('id', 'desc');
    }

    public function headings(): array
    {
        return [
            'رقم الطلب',
            'التاريخ',
            'اسم المستخدم',
            'نوع الطلب',
            'المحافظة',
            'العنوان',
            'الجامعة',
            'رقم الهاتف',
            'رقم الهاتف 2',
            'الحالة',
            'السعر',
        ];
    }

    public function map($order): array
    {
        $createdAt = Carbon::parse($order->created_at)
            ->timezone('Asia/Amman')
            ->format('d-m-Y, h:i A');

        return [
            $order->id,
            $createdAt,
            $order->username_ar . ' / ' . $order->username_en,
            optional($order->bookType)->name_ar,
            $order->governorate?->name_ar ?? $order->governorate?->name_en,
            implode(' - ', array_filter([
                $order->city?->name_ar ?? $order->city?->name_en,
                $order->area?->name_ar ?? $order->area?->name_en,
            ])),
            $order->diploma?->name ?? $order->university?->name ?? $order->deliveryUniversity?->name,
            $order->user_phone_number,
            $order->delivery_number_two,
            $order->status,
            $order->final_price_with_discount,
        ];
    }

    public function getCsvSettings(): array
    {
        return [
            // خليك على الكوما لو حاب
            'delimiter'        => ',',
            // أهم شيء: BOM + UTF-8 عشان Excel
            'use_bom'          => true,
            'output_encoding'  => 'UTF-8',
        ];
    }
}
