<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductColor;
use App\Models\InventorySashes\ProductDetailedQuestion;
use App\Models\InventorySashes\ProductQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SashAccessoriesController extends Controller
{
    public function index(): JsonResponse
    {
        $products = $this->accessories()->inDisplayOrder()->with([
            'category:id,name',
            'colors:id,product_id,name,hex,image_path',
            'colors.images:id,product_color_id,path',
            'questions:id,product_id,prompt',
            'detailedQuestions:id,product_id,prompt,answer_type,is_required,illustration_path',
        ])->get(['id', 'name', 'description', 'category_id', 'price', 'main_image_path', 'created_at']);
        $gallery = DB::table('product_media')->whereIn('product_id', $products->modelKeys())
            ->where('mime_type', 'like', 'image/%')->orderBy('id')->get(['id', 'product_id'])->groupBy('product_id');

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
                'gallery' => $gallery->get($product->id, collect())->map(fn ($image) => [
                    'id' => $image->id,
                    'url' => route('api.sashes.accessories.gallery-image', [$product, $image->id], absolute: false),
                ]),
                'colors' => $product->colors->map(fn (ProductColor $color) => $color->only('id', 'name', 'hex') + [
                    'images' => $color->images->sortByDesc(fn ($image) => $image->path === $color->image_path)
                        ->values()->map(fn ($image) => [
                            'id' => $image->id,
                            'url' => route('api.sashes.accessories.color-image', [$product, $color, $image], absolute: false),
                        ]),
                ]),
                'questions' => $product->questions->map(fn (ProductQuestion $question) => [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'type' => 'text',
                    'required' => true,
                ]),
                'detailed_questions' => $product->detailedQuestions->map(fn (ProductDetailedQuestion $question) => [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'type' => $question->answer_type,
                    'required' => $question->is_required,
                    'illustration_url' => $question->illustration_path
                        ? route('api.sashes.accessories.question-illustration', [$product, $question], absolute: false)
                        : null,
                ]),
            ]),
        ])->header('Cache-Control', 'no-cache');
    }

    public function image(int $product): BinaryFileResponse
    {
        return $this->imageResponse($this->accessories()->findOrFail($product, ['main_image_path'])->main_image_path);
    }

    public function colorImage(int $product, int $color, int $image): BinaryFileResponse
    {
        $accessory = $this->accessories()->findOrFail($product, ['id']);
        $path = $accessory->colors()->findOrFail($color, ['id'])->images()->whereKey($image)->value('path');

        return $this->imageResponse($path);
    }

    public function galleryImage(int $product, int $image): BinaryFileResponse
    {
        $accessory = $this->accessories()->findOrFail($product, ['id']);
        $path = DB::table('product_media')->where('product_id', $accessory->id)->where('id', $image)
            ->where('mime_type', 'like', 'image/%')->value('path');

        return $this->imageResponse($path);
    }

    public function questionIllustration(int $product, int $question): BinaryFileResponse
    {
        $accessory = $this->accessories()->findOrFail($product, ['id']);

        return $this->imageResponse($accessory->detailedQuestions()->whereKey($question)->value('illustration_path'));
    }

    private function imageResponse(?string $path): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'no-cache']);
    }

    private function accessories(): Builder
    {
        return Product::where('is_active', true)->where('product_type', 'accessory');
    }
}
