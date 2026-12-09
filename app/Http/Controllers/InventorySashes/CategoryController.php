<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        return view('inventory_sashes.categories.index', [
            'categories' => ProductCategory::withCount('products')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('inventory_sashes.categories.form', ['category' => new ProductCategory()]);
    }

    public function edit(ProductCategory $category)
    {
        return view('inventory_sashes.categories.form', compact('category'));
    }

    public function store(Request $request)
    {
        return $this->save($request, new ProductCategory());
    }

    public function update(Request $request, ProductCategory $category)
    {
        return $this->save($request, $category);
    }

    private function save(Request $request, ProductCategory $category)
    {
        $category->fill($request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('product_categories')->ignore($category)],
        ]))->save();

        return redirect()->route('inventory-sashes.categories.index')->with('success', 'تم حفظ التصنيف');
    }

    public function destroy(ProductCategory $category)
    {
        return DB::transaction(function () use ($category) {
            $category = ProductCategory::lockForUpdate()->findOrFail($category->id);
            if ($category->id === ProductCategory::DEFAULT_ID) {
                return back()->withErrors(['category' => 'هذا هو التصنيف الافتراضي للمنتجات.']);
            }
            if ($category->products()->exists()) {
                return back()->withErrors(['category' => 'انقل منتجات هذا التصنيف إلى تصنيف آخر قبل حذفه.']);
            }
            $category->delete();

            return redirect()->route('inventory-sashes.categories.index')->with('success', 'تم حذف التصنيف');
        });
    }
}
