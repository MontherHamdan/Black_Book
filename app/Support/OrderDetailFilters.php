<?php

namespace App\Support;

use App\Models\BookDesign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class OrderDetailFilters
{
    public const FIELDS = [
        'design_source' => [
            'label' => 'التصميم المختار',
            'options' => ['catalog' => 'تصميم من عندنا', 'other' => 'تصميم آخر'],
        ],
        'decoration' => [
            'label' => 'الزخرفة',
            'options' => ['with' => 'مع زخرفة', 'without' => 'بدون زخرفة'],
        ],
        'internal_images' => [
            'label' => 'الصور الداخلية',
            'options' => ['with' => 'مع صور داخلية', 'without' => 'بدون صور داخلية'],
        ],
        'gift_type' => [
            'label' => 'الإهداء',
            'options' => ['custom' => 'إهداء مخصص', 'default' => 'إهداء موحّد', 'none' => 'بدون إهداء'],
        ],
    ];

    public static function rules(): array
    {
        $rules = [];
        foreach (self::FIELDS as $name => $field) {
            $rules[$name] = ['nullable', 'string', Rule::in(array_keys($field['options']))];
        }

        return $rules;
    }

    public static function apply(Builder $query, array $filters): void
    {
        $source = $filters['design_source'] ?? null;
        if ($source) {
            // A catalog selection can also have reference images. Older uploads have a design row.
            $designs = BookDesign::withTrashed()->select('id')->where('is_uploaded_by_user', $source === 'other');
            $query->where(function (Builder $orders) use ($designs, $source) {
                $orders->whereIn('book_design_id', $designs);
                if ($source === 'other') {
                    $orders->orWhere(function (Builder $custom) {
                        $custom->whereNull('book_design_id');
                        self::filterImageIds($custom, 'custom_design_image_id', true);
                    });
                }
            });
        }

        $decoration = $filters['decoration'] ?? null;
        if ($decoration === 'with') {
            $query->where(fn (Builder $orders) => $orders->whereNotNull('book_decorations_id')
                ->orWhereNotNull('custom_decoration_upload_id'));
        } elseif ($decoration === 'without') {
            $query->whereNull('book_decorations_id')->whereNull('custom_decoration_upload_id');
        }

        if (! empty($filters['internal_images'])) {
            self::filterImageIds($query, 'additional_image_id', $filters['internal_images'] === 'with');
        }

        $gift = $filters['gift_type'] ?? null;
        if ($gift === 'custom') {
            $query->where(fn (Builder $orders) => $orders->where('gift_type', 'custom')
                ->orWhereNotNull('custom_gift_upload_id'));
        } elseif ($gift === 'default') {
            $query->whereNull('custom_gift_upload_id')
                ->where(fn (Builder $orders) => $orders->where('gift_type', 'default')->orWhereNull('gift_type'));
        } elseif ($gift === 'none') {
            $query->whereNull('custom_gift_upload_id')->where('gift_type', 'none');
        }
    }

    private static function filterImageIds(Builder $query, string $column, bool $present): void
    {
        // IDs are positive integers. Legacy lists can be double-encoded or contain empty entries.
        $match = $query->getConnection()->getDriverName() === 'sqlite' ? "GLOB '*[1-9]*'" : "REGEXP '[1-9]'";
        $query->whereRaw("(COALESCE(orders.{$column}, '') {$match}) = ?", [(int) $present]);
    }
}
