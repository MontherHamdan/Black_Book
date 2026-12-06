<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderEditEvent;
use App\Services\CustomerAccountService;
use App\Services\CustomerOrderEditing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerOrderEditController extends Controller
{
    public function upload(Request $request, $id)
    {
        $customer = app(CustomerAccountService::class)->current();
        $order = $customer->orders()->findOrFail($id);
        abort_unless($order->customer_edit_enabled, 409, 'تعديل الطلب مقفل.');
        $request->validate(['image' => 'required|image|mimes:jpg,png,jpeg,gif,webp|max:20480']);
        $path = $request->file('image')->store('user_images', 'public');
        abort_unless($path, 500, 'تعذّر حفظ الصورة.');
        try {
            $image = new \App\Models\UserImage(['image_path' => basename($path)]);
            $image->customer_id = $customer->id;
            $image->save();
        } catch (\Throwable $error) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            throw $error;
        }
        return response()->json(['id' => $image->id, 'url' => $request->getSchemeAndHttpHost().'/storage/'.$path, 'name' => 'صورة الطلب'], 201);
    }

    public function quote(Request $request, $id, CustomerOrderEditing $editing)
    {
        $order = app(CustomerAccountService::class)->current()->orders()->findOrFail($id);
        $data = $editing->prepare($order, $request);
        return response()->json(['base_price' => $data['final_price'], 'total' => $data['final_price_with_discount']]);
    }

    public function update(Request $request, $id, CustomerOrderEditing $editing)
    {
        $customer = app(CustomerAccountService::class)->current();
        $request->validate(['expected_total' => 'required|numeric|min:0', 'expected_base_price' => 'required|numeric|min:0']);
        DB::transaction(function () use ($request, $id, $editing, $customer) {
            $candidate = $customer->orders()->findOrFail($id);
            if ($candidate->discount_code_id) \App\Models\DiscountCode::whereKey($candidate->discount_code_id)->lockForUpdate()->first();
            $order = $customer->orders()->lockForUpdate()->findOrFail($id);
            $data = $editing->prepare($order, $request);
            if (abs($data['final_price_with_discount'] - $request->input('expected_total')) > 0.001
                || abs($data['final_price'] - $request->input('expected_base_price')) > 0.001) {
                throw \Illuminate\Validation\ValidationException::withMessages(['expected_total' => 'تغيّر السعر. اضغط مراجعة السعر مجدداً قبل تأكيد الحفظ.']);
            }
            $editing->uploads($order, $data, true);
            unset($data['design_upload_token'], $data['discount_code_id']);
            $before = array_merge($editing->data($order), $order->only(['final_price', 'final_price_with_discount']));
            $order->fill($data);
            $changes = [];
            foreach ($data as $field => $value) {
                if (($before[$field] ?? null) != $value) $changes[$field] = ['before' => $before[$field] ?? null, 'after' => $value];
            }
            if ($changes === []) return;
            $order->customer_edited_at = now();
            $order->customer_edit_version++;
            $order->save();
            OrderEditEvent::create(['order_id' => $order->id, 'customer_id' => $customer->id,
                'actor_name' => $customer->name, 'action' => 'customer_updated', 'changes' => $changes]);
        }, 3);
        return response()->json(['message' => 'تم حفظ تعديلات الطلب وتحديث الفاتورة بنجاح.']);
    }

    public function options(Request $request, $id)
    {
        $order = app(CustomerAccountService::class)->current()->orders()->findOrFail($id);
        abort_unless($order->customer_edit_enabled, 409, 'تعديل الطلب مقفل.');
        $options = [];
        foreach (['products' => \App\Models\BookType::class, 'colors' => \App\Models\BookTypeColor::class,
            'designs' => \App\Models\BookDesign::class, 'decorations' => \App\Models\BookDecoration::class,
            'universities' => \App\Models\University::class, 'majors' => \App\Models\Major::class,
            'diplomas' => \App\Models\Diploma::class, 'diplomaMajors' => \App\Models\DiplomaMajor::class,
            'governorates' => \App\Models\Governorate::class, 'cities' => \App\Models\City::class,
            'areas' => \App\Models\Area::class, 'pages' => \App\Models\PageOption::class,
            'quotes' => \App\Models\Svg::class] as $key => $model) {
            $query = $model::query();
            if ($key === 'designs') {
                $query->where(fn ($query) => $query->where('is_uploaded_by_user', false)->orWhere('id', $order->book_design_id));
            }
            if (in_array($key, ['decorations', 'quotes'], true)) {
                $query->inDisplayOrder();
            }
            $options[$key] = $query->get()->map(fn ($item) => array_merge($item->only([
                'id', 'book_type_id', 'university_id', 'diploma_id', 'governorate_id', 'city_id', 'pages',
                'question_enabled', 'question_text', 'question_required', 'is_image_required', 'color_code',
            ]), [
                'label' => $item->name_ar ?? $item->name ?? $item->design_name ?? $item->title ?? $item->label ?? ($item->pages ? $item->pages.' صفحة' : 'خيار #'.$item->id),
                'image_url' => $this->catalogImageUrl($item->image, $request),
            ]))->values();
        }
        return response()->json($options);
    }

    private function catalogImageUrl(?string $path, Request $request): ?string
    {
        if (! $path || $path === 'N/A') return null;
        if (preg_match('#^https?://#i', $path)) {
            $localPath = parse_url($path, PHP_URL_PATH);
            if (! str_starts_with($localPath ?? '', '/storage/')) return $path;
            $path = $localPath;
        }
        $path = ltrim($path, '/');
        if (! str_starts_with($path, 'storage/')) $path = 'storage/'.$path;
        return $request->getSchemeAndHttpHost().'/'.$path;
    }
}
