<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\StockItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StockController extends Controller
{
    public function index()
    {
        return view('inventory_sashes.stock.index', ['items' => StockItem::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('inventory_sashes.stock.form', ['item' => new StockItem()]);
    }

    public function edit(StockItem $item)
    {
        return view('inventory_sashes.stock.form', compact('item'));
    }

    public function store(Request $request)
    {
        StockItem::create($this->details($request, new StockItem()));

        return redirect()->route('inventory-sashes.stock.index')->with('success', 'تمت إضافة المادة');
    }

    public function update(Request $request, StockItem $item)
    {
        return DB::transaction(function () use ($request, $item) {
            $item = StockItem::lockForUpdate()->findOrFail($item->id);
            $item->fill($this->details($request, $item));
            if ($item->isDirty(['unit', 'is_measured']) && $this->inUse($item)) {
                return back()->withInput()->withErrors(['unit' => 'أزل ارتباط المادة بمراحل المنتجات قبل تغيير وحدتها أو طريقة حسابها.']);
            }
            $item->save();

            return redirect()->route('inventory-sashes.stock.index')->with('success', 'تم تحديث المادة');
        });
    }

    private function details(Request $request, StockItem $item): array
    {
        $required = $item->exists ? 'sometimes|required' : 'required';
        $measured = $request->has('is_measured') ? $request->boolean('is_measured') : (bool) $item->is_measured;

        return $request->validate([
            'name' => [...explode('|', $required), 'string', 'max:150', Rule::unique('stock_items')->ignore($item)],
            'unit' => $required.'|string|max:40',
            'is_measured' => $required.'|boolean',
            'quantity' => ['required', StockItem::quantityPattern($measured)],
        ]);
    }

    private function inUse(StockItem $item): bool
    {
        return DB::table('product_stage_materials')->where('stock_item_id', $item->id)->exists();
    }

    public function destroy(StockItem $item)
    {
        return DB::transaction(function () use ($item) {
            $item = StockItem::lockForUpdate()->findOrFail($item->id);
            if ($this->inUse($item)) {
                return back()->withErrors(['material' => 'أزل المادة من مراحل المنتجات المرتبطة بها قبل حذفها.']);
            }
            $item->delete();

            return redirect()->route('inventory-sashes.stock.index')->with('success', 'تم حذف المادة');
        });
    }
}
