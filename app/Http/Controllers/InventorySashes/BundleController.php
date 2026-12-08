<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Bundle;
use App\Models\InventorySashes\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BundleController extends Controller
{
    public function index()
    {
        return view('inventory_sashes.bundles.index', [
            'bundles' => Bundle::withCount('products')->latest('id')->get(),
        ]);
    }

    public function create()
    {
        return $this->form(new Bundle());
    }

    public function edit(Bundle $bundle)
    {
        return $this->form($bundle);
    }

    private function form(Bundle $bundle)
    {
        return view('inventory_sashes.bundles.form', [
            'bundle' => $bundle,
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'selected' => $bundle->exists ? $bundle->products()->pluck('products.id')->all() : [],
        ]);
    }

    public function show(Bundle $bundle)
    {
        return view('inventory_sashes.bundles.show', [
            'bundle' => $bundle->load(['products' => fn ($query) => $query->orderBy('name')]),
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Bundle());
    }

    public function update(Request $request, Bundle $bundle)
    {
        return $this->save($request, $bundle);
    }

    private function save(Request $request, Bundle $bundle)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'required|string|max:10000',
            'price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
            'image' => [$bundle->exists ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'products' => 'required|array|min:2',
            'products.*' => 'required|integer|distinct',
        ], [
            'products.required' => 'اختر منتجين مختلفين على الأقل.',
            'products.min' => 'اختر منتجين مختلفين على الأقل.',
            'products.*.distinct' => 'يمكن اختيار كل منتج مرة واحدة في البكج.',
            'image.required' => 'اختر صورة البكج.',
            'image.image' => 'اختر صورة بصيغة JPG أو PNG أو WebP.',
            'image.mimes' => 'اختر صورة بصيغة JPG أو PNG أو WebP.',
            'image.max' => 'الحد الأقصى لحجم الصورة 5 ميغابايت.',
        ]);

        $newPath = $request->file('image')?->store('sash-bundles', 'local');
        if ($newPath === false) {
            throw new \RuntimeException('تعذر حفظ صورة البكج');
        }
        try {
            [$bundle, $oldPath] = DB::transaction(function () use ($bundle, $data, $newPath) {
                if ($bundle->exists) {
                    $bundle = Bundle::lockForUpdate()->findOrFail($bundle->id);
                }
                $ids = Product::whereKey($data['products'])->orderBy('id')->sharedLock()->pluck('id');
                if ($ids->count() !== count($data['products'])) {
                    throw ValidationException::withMessages(['products' => 'أحد المنتجات المحددة غير موجود. حدّث اختيارك.']);
                }
                $oldPath = $bundle->image_path;
                if ($newPath !== null) {
                    $bundle->image_path = $newPath;
                }
                $bundle->fill(['name' => $data['name'], 'description' => $data['description'], 'price' => $data['price']])->save();
                $bundle->products()->sync($ids);
                return [$bundle, $oldPath];
            });
        } catch (\Throwable $error) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $error;
        }
        if ($oldPath && $newPath !== null) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($oldPath));
        }

        return redirect()->route('inventory-sashes.bundles.show', $bundle)->with('success', 'تم حفظ البكج');
    }

    public function image(Bundle $bundle)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($bundle->image_path), 404);

        return response()->file($disk->path($bundle->image_path), ['Cache-Control' => 'private, no-cache']);
    }

    public function destroy(Bundle $bundle)
    {
        DB::transaction(function () use ($bundle) {
            $bundle = Bundle::lockForUpdate()->findOrFail($bundle->id);
            $bundle->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($bundle->image_path));
        });

        return redirect()->route('inventory-sashes.bundles.index')->with('success', 'تم حذف البكج');
    }
}
