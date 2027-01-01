<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\CustomerAccountService;
use App\Services\InventorySashes\WorkshopDelivery;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopPricing;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkshopCheckoutController extends Controller
{
    public function discount(Request $request, WorkshopPricing $pricing): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:255']);
        $code = $pricing->code($data['code']);
        if ($code->is_group) {
            WorkshopDelivery::destination([], $code);
        }

        return response()->json([
            'success' => true, 'id' => $code->id, 'discount_code' => $code->discount_code,
            'code_name' => $code->code_name, 'tiers' => $code->is_group ? Plan::ladderTiers() : [],
            ...$pricing->previewDiscount($code),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, ValidateGraduationCheckoutController $checkout, WorkshopOrders $orders, CustomerAccountService $accounts): JsonResponse
    {
        // An expired session must never silently turn an account checkout into a guest order.
        $customer = $accounts->current();
        abort_if($request->hasHeader('Authorization') && ! $customer, 401, 'انتهت الجلسة. سجّل الدخول مجددًا.');

        $rules = $checkout->rules($request);
        $rules['delivery_target'] = 'required|in:home,university,group';
        $rules['payment_method'] = 'required|in:cod';
        $data = $request->validate($rules + [
            'submission' => 'required|uuid', 'expected_cents' => 'required|integer|min:0',
            'code' => 'nullable|required_if:delivery_target,group|string|max:255',
            'student' => 'nullable|string|max:255', 'address' => 'nullable|string|max:250',
            'gifts' => 'sometimes|array|max:4', 'gifts.*' => 'integer|min:1|distinct',
            'lines' => 'required|array|min:1|max:30',
            'lines.*' => 'array:product_id,quantity,color,options,basic,answers,images,plain,details',
            'lines.*.plain' => 'sometimes|boolean',
            'lines.*.details' => 'nullable|string|max:4000',
            'lines.*.product_id' => 'required|integer|min:1', 'lines.*.quantity' => 'required|integer|between:1,100',
            'lines.*.color' => 'nullable|integer|min:1',
            'lines.*.options' => 'sometimes|array|max:50', 'lines.*.options.*' => 'integer|min:1',
            'lines.*.basic' => 'sometimes|array|max:50', 'lines.*.basic.*' => 'nullable|string|max:500',
            'lines.*.answers' => 'sometimes|array|max:50', 'lines.*.answers.*' => 'nullable|string|max:500',
            'lines.*.images' => 'sometimes|array|max:10', 'lines.*.images.*' => 'image|mimes:png,jpeg,jpg,webp|max:10240',
        ], $checkout->messages() + ['payment_method.*' => 'الدفع المتاح حاليًا عند الاستلام.']);
        WorkshopStock::check(array_sum(array_column($data['lines'], 'quantity')) <= 100, 'الحد الأقصى 100 قطعة.');
        $id = $orders->create($data + ['customer' => $data['full_name'], 'customer_id' => $customer?->id], null);
        $order = DB::table('workshop_orders')->find($id);

        return response()->json(['order_id' => $id, 'account_ref' => $customer ? 'wear-'.$id : null,
            'total_cents' => $order->subtotal_cents - $order->discount_cents,
            'is_group' => (bool) $order->is_group, 'pending_pricing' => $order->is_group && ! $order->shipment_id], 201);
    }
}
