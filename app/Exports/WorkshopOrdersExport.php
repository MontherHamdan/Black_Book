<?php

namespace App\Exports;

use App\Services\InventorySashes\WorkshopDelivery;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopOrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkshopOrdersExport extends DefaultValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles, WithTitle
{
    private Collection $products;

    public function __construct(private Builder $orders, private ?int $contactOwner) {}

    public function download(): BinaryFileResponse
    {
        // PhpSpreadsheet keeps its value binder globally, including for subsequent reads.
        $previous = Cell::getValueBinder();
        try {
            return Excel::download($this, 'workshop-orders-'.now()->format('Y-m-d_H-i-s').'.xlsx');
        } finally {
            Cell::setValueBinder($previous);
        }
    }

    public function query(): Builder
    {
        return $this->orders;
    }

    public function title(): string
    {
        return 'طلبات المشغل';
    }

    public function headings(): array
    {
        return [
            'رقم الطلب', 'تاريخ الإدخال', 'اسم العميل', 'رقم الهاتف', 'أدخل الطلب', 'المنتجات',
            'عدد القطع', 'مكتمل الإنتاج', 'تم جمعها', 'تقدّم التجهيز', 'كود الخصم أو المجموعة', 'رقم الدفعة',
            'السعر (د.أ)', 'الخصم (د.أ)', 'المطلوب (د.أ)', 'عنوان التوصيل', 'مكان التوصيل', 'حالة الطلب',
        ];
    }

    // Laravel Excel calls this once per query chunk.
    public function prepareRows(Collection $rows): Collection
    {
        $this->products = WorkshopOrders::productNames($rows);

        return $rows;
    }

    public function map($order): array
    {
        $canSeeContact = $this->contactOwner === null || $order->created_by === $this->contactOwner;
        $priced = $order->subtotal_cents !== null;

        return [
            (int) $order->id, Date::dateTimeToExcel(CarbonImmutable::parse($order->created_at)),
            $order->customer, $canSeeContact ? $order->phone : null, $order->creator ?? 'المتجر الإلكتروني',
            $this->products->get($order->id), (int) $order->quantity, (int) $order->ready, (int) $order->picked,
            __('workshop.progress.'.$order->progress), $order->coupon, $order->shipment_id,
            $priced ? $order->subtotal_cents / 100 : null,
            $priced ? $order->discount_cents / 100 : null,
            $priced ? \App\Services\InventorySashes\WorkshopPayment::due($order) / 100 : null,
            $canSeeContact ? $order->address : null,
            $canSeeContact ? WorkshopDelivery::placeLabel($order) : null,
            WorkshopOrderStatus::options()[$order->status]['label'],
        ];
    }

    // Keep leading zeroes and never interpret customer-provided text as a formula.
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $last = $sheet->getHighestRow();
        $sheet->setRightToLeft(true);
        $sheet->freezePane('B2');
        $sheet->setAutoFilter("A1:R{$last}");
        $sheet->getRowDimension(1)->setRowHeight(27);
        $sheet->getDefaultColumnDimension()->setWidth(18);
        foreach (['B' => 23, 'C' => 30, 'D' => 21, 'E' => 28, 'F' => 36, 'J' => 23, 'K' => 29, 'P' => 50, 'Q' => 25, 'R' => 23] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        if ($last > 1) {
            $sheet->getStyle("B2:B{$last}")->getNumberFormat()->setFormatCode('yyyy-mm-dd hh:mm');
            $sheet->getStyle("M2:O{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
            foreach (['C', 'F', 'P'] as $column) {
                $sheet->getStyle("{$column}2:{$column}{$last}")->getAlignment()->setWrapText(true);
            }
        }

        return [1 => [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => ['vertical' => 'center', 'horizontal' => 'center'],
        ]];
    }
}
