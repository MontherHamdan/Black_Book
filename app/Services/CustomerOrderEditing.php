<?php

namespace App\Services;

use App\Models\CustomDesignUpload;
use App\Models\Order;
use App\Models\OrderEditEvent;
use App\Models\User;
use App\Models\UserImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CustomerOrderEditing
{
    public const FIELDS = [
        'user_gender', 'book_type_id', 'book_color_id', 'book_design_id', 'custom_design_image_id',
        'front_image_id', 'back_image_ids', 'book_decorations_id', 'decoration_note',
        'custom_decoration_upload_id', 'custom_gift_upload_id', 'user_type', 'username_ar', 'username_en',
        'svg_id', 'svg_title', 'note', 'product_answer', 'product_question', 'user_phone_number',
        'is_sponge', 'pages_number', 'additional_image_id', 'additional_images_placement', 'transparent_printing_id',
        'delivery_number_one', 'delivery_number_two', 'delivery_target', 'governorate_id', 'city_id', 'area_id',
        'delivery_university_id', 'gift_type', 'gift_title', 'university_id', 'university_major_id', 'diploma_id', 'diploma_major_id',
    ];
    public const IMAGE_FIELDS = ['front_image_id', 'back_image_ids', 'custom_design_image_id', 'additional_image_id', 'transparent_printing_id'];

    public function version(Order $order): string
    {
        return hash('sha256', json_encode($order->getRawOriginal()));
    }

    public function saveWithPermission(Order $order, bool $enabled, User $actor): void
    {
        $changed = (bool) $order->customer_edit_enabled !== $enabled;
        if ($changed) {
            $order->customer_edit_enabled = $enabled;
            $order->customer_edit_version++;
        }

        $order->save();

        if ($changed) {
            OrderEditEvent::create([
                'order_id' => $order->id,
                'user_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => $enabled ? 'editing_opened' : 'editing_closed',
            ]);
        }
    }

    public function data(Order $order): array
    {
        $data = $order->only(self::FIELDS);
        foreach (['back_image_ids', 'custom_design_image_id', 'additional_image_id'] as $field) {
            $value = $data[$field] ?? [];
            for ($i = 0; $i < 2 && is_string($value); $i++) $value = json_decode($value, true);
            $data[$field] = is_array($value) ? array_values($value) : [];
        }
        $data['is_sponge'] = (bool) $order->is_sponge;
        return $data;
    }

    public function assertEditable(Order $order, Request $request): void
    {
        abort_if($order->group_pricing_batch_id !== null, 409, 'تم تثبيت سعر الطلب قبل الشحن. تواصل معنا عند الحاجة.');
        abort_unless($order->customer_edit_enabled, 409, 'تم إيقاف تعديل الطلب من الإدارة. تواصل معنا عند الحاجة.');
        $request->validate(['version' => 'required|string|size:64']);
        abort_unless(hash_equals($this->version($order), $request->input('version')), 409, 'تم تحديث الطلب. حدّث الصفحة وراجع البيانات قبل التعديل.');
    }

    public function prepare(Order $order, Request $request): array
    {
        $this->assertEditable($order, $request);
        $original = $this->data($order);
        $input = array_merge($original, $request->only(self::FIELDS));
        // Preserve the order's discount; the customer cannot inject a discount ID or prices.
        if ($order->discount_code_id) $input['discount_code_id'] = $order->discount_code_id;
        $input['design_upload_token'] = $request->input('design_upload_token');
        if ($input['user_type'] === 'university') unset($input['diploma_id'], $input['diploma_major_id']);
        else unset($input['university_id'], $input['university_major_id']);
        if ($input['gift_type'] !== 'custom') $input['custom_gift_upload_id'] = null;
        $deliveryLocked = $order->isGroupOrder();
        $data = app(OrderInput::class)->validate(new Request($input), validateDelivery: ! $deliveryLocked);

        if (! empty($data['book_design_id'])) {
            $design = \App\Models\BookDesign::find($data['book_design_id']);
            if (! $design || ($design->is_uploaded_by_user && $design->id !== (int) $order->book_design_id)) {
                throw ValidationException::withMessages(['book_design_id' => 'التصميم غير متاح. اختر تصميماً آخر.']);
            }
            if ($design->is_image_required && empty($data['front_image_id']) && empty($data['back_image_ids']) && empty($data['custom_design_image_id'])) {
                throw ValidationException::withMessages(['images' => 'هذا التصميم يحتاج إلى صورة. ارفع صورة قبل الحفظ.']);
            }
        }

        if ((int) $data['pages_number'] < 1 || ! DB::table('page_options')->where('pages', $data['pages_number'])->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['pages_number' => 'اختر عدد صفحات متاحاً.']);
        }
        foreach ([['city_id', 'cities', 'governorate_id'], ['area_id', 'areas', 'city_id'], ['book_color_id', 'book_type_colors', 'book_type_id']] as [$field, $table, $parent]) {
            if (! empty($data[$field]) && ! DB::table($table)->where('id', $data[$field])->where($parent, $data[$parent] ?? null)->exists()) {
                throw ValidationException::withMessages([$field => 'الخيار لا يتبع الاختيار السابق.']);
            }
        }
        $oldImages = collect(self::IMAGE_FIELDS)->flatMap(fn ($field) => (array) ($original[$field] ?? []))->filter()->all();
        $newImages = collect(self::IMAGE_FIELDS)->flatMap(fn ($field) => (array) ($data[$field] ?? []))->filter()->unique()->diff($oldImages);
        if ($newImages->isNotEmpty() && UserImage::whereIn('id', $newImages)->where('customer_id', $order->customer_id)->count() !== $newImages->count()) {
            throw ValidationException::withMessages(['images' => 'إحدى الصور لا تتبع حسابك. ارفع الصورة من هذه الصفحة.']);
        }
        // Validate private uploads before quoting; claim them only inside the save transaction.
        $this->uploads($order, $data);
        $prices = app(OrderPricingService::class)->calculateOrderPrices($data);
        $data['final_price'] = $prices['base_price'];
        $data['final_price_with_discount'] = $prices['price_with_discount'];
        // Clear selections that no longer apply after changing delivery or study type.
        foreach ($data['user_type'] === 'university' ? ['diploma_id', 'diploma_major_id'] : ['university_id', 'university_major_id'] as $field) $data[$field] = null;
        if (! $deliveryLocked) {
            foreach ($data['delivery_target'] === 'home' ? ['delivery_university_id'] : ['governorate_id', 'city_id', 'area_id'] as $field) {
                $data[$field] = null;
            }
        }
        return $data;
    }

    public function uploads(Order $order, array $data, bool $claim = false): void
    {
        foreach (['custom_decoration_upload_id' => 'decoration', 'custom_gift_upload_id' => 'gift'] as $field => $purpose) {
            if (empty($data[$field]) || $data[$field] === $order->$field) continue;
            $upload = CustomDesignUpload::whereKey($data[$field])->lockForUpdate()->first();
            if (! $upload || $upload->purpose !== $purpose || $upload->claimed_at !== null
                || ! hash_equals($upload->token_hash, hash('sha256', $data['design_upload_token'] ?? ''))
                || ! Storage::disk('local')->exists($upload->path)) {
                throw ValidationException::withMessages([$field => 'التصميم غير متاح. يرجى رفعه مجدداً.']);
            }
            if ($claim) $upload->update(['claimed_at' => now()]);
        }
    }
}
