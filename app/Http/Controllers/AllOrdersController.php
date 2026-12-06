<?php

namespace App\Http\Controllers;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Services\OrderDiscountDetails;
use Illuminate\Http\Request;

class AllOrdersController extends Controller
{
    public function __construct(private readonly OrderDiscountDetails $discountDetails) {}

    public function index(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();

        // 🛡️ فقط الأدمن والمشرف والطابع
        if (!$user->isAdmin() && !$user->isSupervisor() && !$user->isPrinter()) {
            abort(403);
        }

        $selectedDiscountCode = null;
        $query = Order::with(['bookType', 'designer', 'university', 'diploma', 'governorate', 'deliveryUniversity', 'discountCode.plan']);

        if ($request->filled('discount_code_id')) {
            $selectedDiscountCode = DiscountCode::find($request->integer('discount_code_id'));
            if ($selectedDiscountCode) {
                $query->where('discount_code_id', $selectedDiscountCode->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $orders = $query->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        $discountsByOrder = $this->discountDetails->forOrders($orders->getCollection());

        return view('admin.all_orders.index', compact('orders', 'selectedDiscountCode', 'discountsByOrder'));
    }
}
