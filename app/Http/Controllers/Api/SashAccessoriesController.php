<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductColor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SashAccessoriesController extends Controller
{
    public function index(): JsonResponse
    {
        $products = $this->accessories()->inDisplayOrder()->with([
            'category:id,name',
            'colors:id,product_id,name,hex',
        ])->get(['id', 'name', 'description', 'category_id', 'price', 'main_image_path', 'created_at']);

        return response()->json([
            'data' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'category' => $product->category->only('id', 'name'),
                'price' => $product->price,
                'created_at' => $product->created_at?->toISOString(),
                'image_url' => $product->main_image_path
                    ? route('api.sashes.accessories.image', $product, absolute: false)
                    : null,
                'colors' => $product->colors->map(fn (ProductColor $color) => $color->only('id', 'name', 'hex')),
            ]),
        ])->header('Cache-Control', 'no-cache');
    }

    public function image(int $product): BinaryFileResponse
    {
        $path = $this->accessories()->findOrFail($product, ['main_image_path'])->main_image_path;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'no-cache']);
    }

    private function accessories(): Builder
    {
        return Product::where('is_active', true)->where('product_type', 'accessory');
    }
}
