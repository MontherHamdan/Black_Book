<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use App\Models\UserImage;

class Order extends Model
{
    use HasFactory, SoftDeletes, \App\Traits\GroupPricedOrder;

    protected $table = "orders";

    // Status constants
    public const STATUS_NEW_ORDER = 'new_order'; // طلب جديد
    public const STATUS_POSTPONED = 'postponed';
    public const STATUS_NEEDS_MODIFICATION = 'needs_modification'; // يوجد تعديل
    public const STATUS_PENDING = 'Pending';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_COMPLETED = 'Completed';
    public const STATUS_PRINTED = 'Printed';
    public const STATUS_SHIPPING = 'shipping'; // ضفتها لأنها بالكونترولر
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_RECEIVED = 'Received';
    public const STATUS_CANCELED = 'Canceled';
    public const STATUS_CANCELED_AFTER_DESIGN = 'canceled_after_design';

    public const CANCELED_STATUSES = [
        self::STATUS_CANCELED, 'canceled', 'Cancelled', 'cancelled', self::STATUS_CANCELED_AFTER_DESIGN,
    ];

    public const DISPATCHED_STATUSES = ['shipping', 'out_for_delivery', 'received', 'returned'];

    public const COMMISSION_EARNED_STATUSES = [
        'preparing',
        'Completed',
        'Printed',
        'Received',
        'out_for_delivery',
        'returned',
    ];

    protected $fillable = [
        'customer_id',
        'customer_edit_enabled',
        'submission_key',
        'user_gender',
        'discount_code_id',
        'book_type_id',
        'book_color_id',
        'book_design_id',
        'custom_design_image_id',
        'front_image_id',
        'back_image_ids',
        'user_type',
        'university_id',
        'university_major_id',
        'diploma_id',
        'diploma_major_id',
        'username_ar',
        'username_en',
        'svg_id',
        'svg_title',
        'note',
        'user_phone_number',
        'is_sponge',
        'pages_number',
        'additional_image_id',
        'additional_images_placement',
        'transparent_printing_id',
        'delivery_number_one',
        'delivery_number_two',

        'logestechs_order_id',
        'area_id',
        'city_id',
        'governorate_id',
        'delivery_target',
        'delivery_university_id',

        'delivery_followup_note',
        'design_followup_note',
        'binding_followup_note',
        'notebook_followup_note',

        'final_price',
        'final_price_with_discount',
        'status',
        'designer_done',
        'designer_done_at',
        'designer_commission',
        'paid_commission',
        'is_commission_paid',
        'commission_paid_at',
        'designer_id',
        'book_decorations_id',
        'decoration_note',
        'custom_decoration_upload_id',
        'custom_gift_upload_id',
        'gift_type',
        'gift_title',
        'product_question',
        'product_answer',
        'designer_read_notes',
        'is_with_additives',
        'deleted_at',

        'designer_design_file',
        'designer_decoration_file',
        'designer_internal_files',
        'designer_gift_file',
        'is_design_downloaded',
        'is_internal_downloaded',
        'is_decoration_downloaded',
        'is_gift_downloaded',
        'dispatched_at',
    ];

    protected $casts = [
        'customer_edit_enabled' => 'boolean',
        'customer_edited_at' => 'datetime',
        'back_image_ids' => 'array',
        'additional_image_id' => 'array',
        'transparent_printing_ids' => 'array',
        'designer_done' => 'boolean',
        'designer_done_at' => 'datetime',
        'is_with_additives' => 'boolean',
        'gift_type' => 'string',
        'custom_design_image_id' => 'array',
        'designer_commission' => 'decimal:2',
        'designer_read_notes' => 'boolean',
        'is_commission_paid' => 'boolean',
        'commission_paid_at' => 'datetime',
        'designer_internal_files' => 'array',
        'is_design_downloaded' => 'boolean',
        'is_internal_downloaded' => 'boolean',
        'is_decoration_downloaded' => 'boolean',
        'is_gift_downloaded' => 'boolean',
        'dispatched_at' => 'datetime',
        'group_pricing_batch_id' => 'integer',
    ];

    /*
     |--------------------------------------------------------------------------
     | Relations
     |--------------------------------------------------------------------------
     */
    protected static function booted()
    {
        static::saving(function (Order $order) {
            $order->recalculateAdditivesFlag();
        });
        static::forceDeleted(function (Order $order) {
            CustomDesignUpload::whereIn('id', array_filter([
                $order->custom_decoration_upload_id, $order->custom_gift_upload_id,
            ]))->get()->each->delete();
        });
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function editEvents()
    {
        return $this->hasMany(OrderEditEvent::class)->latest('id');
    }

    public function discountCode()
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function isGroupOrder(): bool
    {
        return (bool) $this->discountCode?->is_group;
    }

    public function isCanceled(): bool
    {
        return self::isCanceledStatus($this->status);
    }

    public static function isCanceledStatus(?string $status): bool
    {
        return in_array(strtolower((string) $status), self::CANCELED_STATUSES, true);
    }

    public function scopeNotCanceled(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->whereNull('status')
                ->orWhereNotIn('status', self::CANCELED_STATUSES);
        });
    }

    public function scopeVisibleOnDashboard(Builder $query, User $user): Builder
    {
        if ($user->isDesigner() && ! $user->isAdmin()) {
            $query->where(function (Builder $orders) use ($user) {
                $orders->where('designer_id', $user->id)
                    ->orWhere(fn (Builder $unassigned) => $unassigned
                        ->where('status', self::STATUS_NEW_ORDER)
                        ->whereNull('designer_id'));
            });
        }

        return $query;
    }

    public function scopeVisibleInOrderList(Builder $query, User $user, bool $fromDashboard = false): Builder
    {
        if (! $user->isDesigner() || $user->canManageOrders()) {
            return $query;
        }

        if ($fromDashboard) {
            $query->visibleOnDashboard($user);
        } else {
            $query->whereNotIn('status', [self::STATUS_PREPARING, self::STATUS_OUT_FOR_DELIVERY]);
        }

        if ($user->isPenalized()) {
            $query->where(fn (Builder $orders) => $orders->whereNotNull('designer_id')
                ->orWhere('status', '!=', self::STATUS_NEW_ORDER));
        }

        return $query;
    }

    public function scopeNotDispatched(Builder $query): Builder
    {
        return $query->whereNull('logestechs_order_id')->whereNull('dispatched_at')
            ->where(fn (Builder $status) => $status->whereNull('status')
                ->orWhereNotIn(DB::raw('LOWER(status)'), self::DISPATCHED_STATUSES));
    }

    public function hasEnteredShipping(): bool
    {
        return $this->logestechs_order_id !== null || $this->dispatched_at !== null
            || in_array(strtolower((string) $this->status), self::DISPATCHED_STATUSES, true);
    }

    public function shipmentGroup(): Builder
    {
        return self::where('discount_code_id', $this->discount_code_id)
            ->where('group_pricing_batch_id', $this->group_pricing_batch_id)->notCanceled();
    }

    public function groupPricingSummary(): ?array
    {
        if (! $this->discount_code_id || ! $this->discountCode?->is_group) return null;
        $code = $this->discountCode;
        $batchId = $this->group_pricing_batch_id;
        if ($batchId === null && ! app(\App\Services\GroupPricing::class)->managed($code)) return null;
        $count = $batchId === null ? $code->activeOrderCount()
            : DB::table('group_pricing_events')->where('id', $batchId)->value('order_count');
        $prices = $this->pricingSummary();
        return ['code_name' => $code->code_name ?: $code->discount_code,
            'plan_title' => $code->plan?->title,
            'locked' => $batchId !== null,
            'order_count' => (int) $count,
            'discount' => $prices['discount_amount'],
            'original_price' => $prices['original_price'],
            'payable_total' => $prices['applied_price'],
            'plan_total' => $code->plan
                ? round(max(0, $prices['original_price'] - max(0, (float) $code->plan->discount_price)), 2) : null,
            'tiers' => $batchId === null ? Plan::ladderTiers() : null];
    }

    public function pricingSummary(): array
    {
        $original = (float) ($this->final_price ?? 0);
        $applied = (float) ($this->final_price_with_discount ?? $original);
        $discount = round(max(0, $original - $applied), 2);

        return [
            'original_price' => $original,
            'applied_price' => $applied,
            'discount_amount' => $discount,
            'discount_display' => number_format($discount, 2).' دينار',
        ];
    }

    public function bookType()
    {
        return $this->belongsTo(BookType::class)->withTrashed();
    }

    public function bookColor()
    {
        return $this->belongsTo(BookTypeColor::class, 'book_color_id');
    }

    public function bookDesign()
    {
        return $this->belongsTo(BookDesign::class);
    }

    public function bookDecoration()
    {
        return $this->belongsTo(BookDecoration::class, 'book_decorations_id');
    }

    public function customDecorationUpload()
    {
        return $this->belongsTo(CustomDesignUpload::class, 'custom_decoration_upload_id');
    }

    public function customGiftUpload()
    {
        return $this->belongsTo(CustomDesignUpload::class, 'custom_gift_upload_id');
    }

    public function hasDecoration(): bool
    {
        return ! empty($this->book_decorations_id) || ! empty($this->custom_decoration_upload_id);
    }

    public function designerDecorationSvgUrl(): ?string
    {
        return strtolower(pathinfo((string) $this->designer_decoration_file, PATHINFO_EXTENSION)) === 'svg'
            ? route('orders.decorationSvg', $this)
            : null;
    }

    public function frontImage()
    {
        return $this->belongsTo(UserImage::class, 'front_image_id');
    }

    // public function additionalImage()
    // {
    //     return $this->belongsTo(UserImage::class, 'additional_image_id');
    // }

    public function transparentPrinting()
    {
        return $this->belongsTo(UserImage::class, 'transparent_printing_id');
    }

    public function svg()
    {
        return $this->belongsTo(Svg::class, 'svg_id');
    }


    public function getBackImagesAttribute()
    {
        $backImageIds = $this->back_image_ids;

        // لو كانت مخزنة كنص JSON
        if (is_string($backImageIds)) {
            $backImageIds = json_decode($backImageIds, true);
        }

        if (!is_array($backImageIds) || empty($backImageIds)) {
            return collect();
        }

        return UserImage::whereIn('id', $backImageIds)->get();
    }


    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function hasInternalNotes(?bool $notesRelationExists = null): bool
    {
        $hasNotesTableEntry = $notesRelationExists
            ?? (array_key_exists('notes_exists', $this->attributes)
                ? (bool) $this->attributes['notes_exists']
                : $this->notes()->where('content', '<>', '')->exists());

        if ($hasNotesTableEntry) {
            return true;
        }

        foreach ([
            $this->design_followup_note,
            $this->notebook_followup_note,
            $this->binding_followup_note,
            $this->delivery_followup_note,
        ] as $followupNote) {
            if (is_string($followupNote) && trim($followupNote) !== '') {
                return true;
            }
        }

        return false;
    }


    public function designer()
    {
        return $this->belongsTo(User::class, 'designer_id');
    }


    // public function customDesignImage()
    // {
    //     return $this->belongsTo(UserImage::class, 'custom_design_image_id');
    // }


    public function additionalImagesFromIds()
    {
        $ids = $this->additional_image_id;

        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $ids = $decoded;
            }
        }

        if (!is_array($ids) || empty($ids)) {
            return collect();
        }

        return UserImage::whereIn('id', $ids)->get();
    }


    public function getTransparentPrintingIdsAttribute($value)
    {
        if (!$value && !is_null($this->transparent_printing_id)) {
            return [$this->transparent_printing_id];
        }

        return json_decode($value, true) ?? [];
    }



    public function hasCustomGift(): bool
    {
        return $this->gift_type === 'custom' || ! empty($this->custom_gift_upload_id);
    }

    public function calculateCommissionAmount(?User $assignee = null): float
    {
        $assignee = $assignee ?? $this->designer;
        if (! $assignee) {
            return 0.0;
        }

        $commission = (float) ($assignee->base_order_price ?? 0);

        if ($this->hasDecoration()) {
            $commission += (float) ($assignee->decoration_price ?? 0);
        }

        if ($this->hasCustomGift()) {
            $commission += (float) ($assignee->custom_gift_price ?? 0);
        }

        $additionalIds = $this->additional_image_id;
        if (is_string($additionalIds)) {
            $additionalIds = json_decode($additionalIds, true);
        }
        if (is_array($additionalIds) && count(array_filter($additionalIds, fn ($v) => $v !== null && $v !== '')) > 0) {
            $commission += (float) ($assignee->internal_image_price ?? 0);
        }

        return round($commission, 2);
    }

    public function ensureDesignerCommission(?User $assignee = null): float
    {
        if ($this->designer_commission !== null && (float) $this->designer_commission > 0) {
            return (float) $this->designer_commission;
        }

        $commission = $this->calculateCommissionAmount($assignee);
        if ($commission > 0 && $this->exists) {
            $this->designer_commission = $commission;
            $this->saveQuietly();
        }

        return $commission;
    }

    public function calculateIsWithAdditives(): bool
    {
        $additional = $this->additional_image_id;
        if (is_string($additional)) {
            $decoded = json_decode($additional, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $additional = $decoded;
            }
        }
        $hasAdditionalImages = is_array($additional)
            && count(array_filter($additional, fn ($v) => $v !== null && $v !== '')) > 0;

        $hasDecoration = $this->hasDecoration();
        $hasCustomGift = $this->hasCustomGift();
        $hasTransparent = ! empty($this->transparent_printing_id);

        return $hasAdditionalImages || $hasDecoration || $hasCustomGift || $hasTransparent;
    }


    public function recalculateAdditivesFlag(): void
    {
        $this->is_with_additives = $this->calculateIsWithAdditives();
    }

    public function getIsWithAdditivesAttribute($value): bool
    {
        return $this->calculateIsWithAdditives();
    }
    public function university()
    {
        return $this->belongsTo(University::class, 'university_id');
    }

    public function universityMajor()
    {
        return $this->belongsTo(Major::class, 'university_major_id');
    }

    public function diploma()
    {
        return $this->belongsTo(Diploma::class, 'diploma_id');
    }

    public function diplomaMajor()
    {
        return $this->belongsTo(DiplomaMajor::class, 'diploma_major_id');
    }

    /*
     |--------------------------------------------------------------------------
     | Accessors للعرض في الـ Blade: school_name / major_name
     |--------------------------------------------------------------------------
     */

    public function getSchoolNameAttribute()
    {
        if ($this->user_type === 'university') {
            return $this->university->name ?? null;
        }

        if ($this->user_type === 'diploma') {
            return $this->diploma->name ?? null;
        }

        return null;
    }

    public function getMajorNameAttribute()
    {
        if ($this->user_type === 'university') {
            return $this->universityMajor->name ?? null;
        }

        if ($this->user_type === 'diploma') {
            return $this->diplomaMajor->name ?? null;
        }

        return null;
    }

    public function customDesignImagesFromIds()
    {
        $ids = $this->custom_design_image_id;

        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $ids = $decoded;
            }
        }

        if (!is_array($ids) || empty($ids)) {
            return collect();
        }

        return UserImage::whereIn('id', $ids)->get();
    }

    public function governorate()
    {
        return $this->belongsTo(Governorate::class);
    }
    public function city()
    {
        return $this->belongsTo(City::class);
    }
    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * جامعة التوصيل (تختلف عن university_id الخاص بمعلومات الخريج)
     */
    public function deliveryUniversity()
    {
        return $this->belongsTo(University::class, 'delivery_university_id');
    }
}
