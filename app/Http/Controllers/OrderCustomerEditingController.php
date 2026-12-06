<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\CustomerOrderEditing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderCustomerEditingController extends Controller
{
    public function update(Request $request, $id, CustomerOrderEditing $editing)
    {
        abort_unless($request->user()->canManageOrders(), 403);
        $data = $request->validate(['enabled' => 'required|boolean', 'version' => 'required|string|size:64']);
        DB::transaction(function () use ($id, $request, $data, $editing) {
            $candidate = Order::findOrFail($id);
            if ($candidate->discount_code_id) \App\Models\DiscountCode::whereKey($candidate->discount_code_id)->lockForUpdate()->first();
            $order = Order::lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals($editing->version($order), $data['version']), 409, 'تغيّر الطلب. حدّث الصفحة قبل تغيير صلاحية التعديل.');
            $enabled = (bool) $data['enabled'];
            if ($order->customer_edit_enabled === $enabled) return;
            $editing->saveWithPermission($order, $enabled, $request->user());
        }, 3);
        return redirect()->route('orders.show', $id)->with('success', 'تم تحديث صلاحية تعديل العميل للطلب.');
    }
}
