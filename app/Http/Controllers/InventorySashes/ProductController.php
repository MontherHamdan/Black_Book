<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductCategory;
use App\Models\InventorySashes\ProductDetailedQuestion;
use App\Models\InventorySashes\ProductQuestion;
use App\Models\InventorySashes\ProductionStage;
use App\Models\InventorySashes\StockItem;
use App\Services\InventorySashes\ProductOptions;
use App\Services\InventorySashes\ProductRecipe;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::with('category')->inDisplayOrder()->get();
        $gallery = DB::table('product_media')->whereIn('product_id', $products->modelKeys())
            ->orderBy('id')->get(['product_id', 'id', 'mime_type'])->groupBy('product_id');

        return view('inventory_sashes.products.index', compact('products', 'gallery'));
    }

    public function create()
    {
        return $this->form(new Product());
    }

    public function edit(Product $product)
    {
        return $this->form($product);
    }

    private function form(Product $product)
    {
        return view('inventory_sashes.products.form', $this->pageData($product) + [
            'categories' => ProductCategory::orderBy('name')->get(),
            'lastPosition' => (int) Product::max('order_display') + ($product->exists ? 0 : 1),
        ]);
    }

    private function pageData(Product $product): array
    {
        $product->load(['colors.images', 'questions', 'detailedQuestions']);
        $recipe = ProductRecipe::read($product);
        $stages = ProductionStage::where('is_active', true)->orWhereIn('id', array_column($recipe, 'stage_id'))
            ->orderBy('name_ar')->get();
        $items = StockItem::orderBy('name')->get();
        $media = DB::table('product_media')->where('product_id', $product->id)->orderBy('id')->get();

        $reviews = DB::table('product_reviews')->join('customers', 'customers.id', '=', 'product_reviews.customer_id')
            ->where('product_id', $product->id)->latest('product_reviews.id')->get(['product_reviews.id', 'customers.name', 'rating', 'comment']);

        return compact('product', 'recipe', 'stages', 'items', 'media', 'reviews');
    }

    public function destroy(Product $product)
    {
        DB::transaction(function () use ($product) {
            $items = Product::lockDisplayOrder();
            $product = Product::lockForUpdate()->findOrFail($product->id);
            if (DB::table('sash_bundle_products')->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['product' => __('inventory_sashes.product_in_bundle')]);
            }
            $paths = DB::table('product_media')->where('product_id', $product->id)->pluck('path')->all();
            $product->load('colors.images');
            foreach ($product->colors as $color) {
                array_push($paths, ...$color->images->pluck('path')->all());
            }
            array_push($paths, ...$product->detailedQuestions()->whereNotNull('illustration_path')->pluck('illustration_path')->all());
            if ($product->main_image_path) {
                $paths[] = $product->main_image_path;
            }
            $product->delete();
            $items->forget($product->id);
            Product::closeDisplayGap($items);
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        });

        return redirect()->route('inventory-sashes.products.index')->with('success', __('inventory_sashes.product_deleted'));
    }

    private const MEDIA_RULE = 'required|file|mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm|max:51200';
    private const IMAGE_RULE = 'image|mimes:jpg,jpeg,png,webp|max:5120';

    private function save(Request $request, Product $product): Product
    {
        // Browsers omit the entire array when the last color row is removed.
        if ($request->boolean('colors_present') && $request->missing('colors')) {
            $request->merge(['colors' => []]);
        }
        if ($request->boolean('questions_present') && $request->missing('questions')) {
            $request->merge(['questions' => []]);
        }
        if ($request->boolean('detailed_questions_present') && $request->missing('detailed_questions')) {
            $request->merge(['detailed_questions' => []]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:10000',
            'main_image' => 'nullable|'.self::IMAGE_RULE,
            'colors' => 'sometimes|array',
            'colors.*' => 'array:id,name,hex,image,remove_image,images,remove_images,primary_image',
            'colors.*.id' => 'sometimes|integer|distinct',
            'colors.*.name' => 'required|string|max:80|distinct:ignore_case',
            'colors.*.hex' => ['required', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'colors.*.image' => 'nullable|'.self::IMAGE_RULE,
            'colors.*.remove_image' => 'sometimes|boolean',
            'colors.*.images' => 'sometimes|array',
            'colors.*.images.*' => 'required|'.self::IMAGE_RULE,
            'colors.*.remove_images' => 'sometimes|array',
            'colors.*.remove_images.*' => 'required|integer|min:1',
            'colors.*.primary_image' => ['nullable', 'string', 'regex:/^(?:[1-9][0-9]*|new:[0-9]+)$/D'],
            'questions' => 'sometimes|array',
            'questions.*' => 'array:id,prompt',
            'questions.*.id' => 'sometimes|integer|min:1|distinct',
            'questions.*.prompt' => 'required|string|max:'.ProductQuestion::MAX_LENGTH,
            'detailed_questions' => 'sometimes|array',
            'detailed_questions.*' => 'array:id,prompt,answer_type,is_required,illustration,remove_illustration',
            'detailed_questions.*.id' => 'sometimes|integer|min:1|distinct',
            'detailed_questions.*.prompt' => 'required|string|max:'.ProductQuestion::MAX_LENGTH,
            'detailed_questions.*.answer_type' => ['required', Rule::in(ProductDetailedQuestion::ANSWER_TYPES)],
            'detailed_questions.*.is_required' => 'required|boolean',
            'detailed_questions.*.illustration' => 'nullable|'.self::IMAGE_RULE,
            'detailed_questions.*.remove_illustration' => 'sometimes|boolean',
            'remove_main_image' => 'sometimes|boolean',
            'category_id' => 'sometimes|required|integer|exists:product_categories,id',
            'product_type' => [...($product->exists ? ['sometimes'] : []), 'required', 'string', Rule::in(Product::TYPES)],
            'price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'order_display' => 'nullable|integer|min:1|max:4294967295',
            'is_active' => 'sometimes|required|boolean',
            'recipe' => 'sometimes|required|string|json',
            'files' => 'sometimes|array|max:12',
            'files.*' => self::MEDIA_RULE,
            'remove_files' => 'sometimes|array',
            'remove_files.*' => ['integer', 'distinct', Rule::exists('product_media', 'id')->where('product_id', $product->id)],
        ], [
            'colors.*.name.distinct' => __('inventory_sashes.color_duplicate'),
        ], [
            'colors.*.name' => __('inventory_sashes.color_name'),
            'colors.*.hex' => __('inventory_sashes.color_swatch'),
            'colors.*.image' => __('inventory_sashes.color_image'),
            'colors.*.images.*' => __('inventory_sashes.color_image'),
            'colors.*.primary_image' => __('inventory_sashes.primary_color_image'),
            'questions' => __('inventory_sashes.customer_questions'),
            'questions.*.prompt' => __('inventory_sashes.question_text'),
            'detailed_questions.*.prompt' => __('inventory_sashes.question_text'),
            'detailed_questions.*.answer_type' => __('inventory_sashes.answer_type'),
            'detailed_questions.*.illustration' => __('inventory_sashes.question_illustration'),
            'product_type' => __('inventory_sashes.product_type'),
        ]);

        return $this->saveProductData($product, $data);
    }

    private function saveDetails(Product $product, array $data): Product
    {
        $items = null;
        if (!$product->exists || array_key_exists('order_display', $data)) {
            $items = Product::lockDisplayOrder();
            $last = (int) $items->max('order_display') + ($product->exists ? 0 : 1);
            $position = (int) ($data['order_display'] ?? $last);
            if ($position > $last) {
                throw ValidationException::withMessages([
                    'order_display' => __('inventory_sashes.invalid_position', ['max' => $last]),
                ]);
            }
        }
        if ($product->exists) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
        } else {
            $product->order_display = $last;
        }

        $product->fill(Arr::only($data, ['name', 'description', 'category_id', 'product_type', 'price', 'is_active']))->save();
        if ($items !== null && $position !== $product->order_display) {
            $product->moveToPosition($items, $position);
        }

        return $product;
    }

    private function saveProductData(Product $product, array $data): Product
    {
        $uploaded = [];
        $removed = [];
        try {
            $product = DB::transaction(function () use ($product, $data, &$uploaded, &$removed) {
                $product = $this->saveDetails($product, $data);
                if (isset($data['recipe'])) {
                    ProductRecipe::save($product, $data['recipe']);
                }
                if (!empty($data['remove_files'])) {
                    $obsolete = DB::table('product_media')->where('product_id', $product->id)->whereIn('id', $data['remove_files']);
                    $removed = $obsolete->pluck('path')->all();
                    $obsolete->delete();
                }
                if (isset($data['main_image']) || !empty($data['remove_main_image'])) {
                    if ($product->main_image_path) {
                        $removed[] = $product->main_image_path;
                    }
                    $product->main_image_path = null;
                    if (isset($data['main_image'])) {
                        $path = $data['main_image']->store('sash-products/'.$product->id.'/main', 'local');
                        if (!$path) {
                            throw new \RuntimeException(__('inventory_sashes.main_image_save_error'));
                        }
                        $uploaded[] = $path;
                        $product->main_image_path = $path;
                    }
                    $product->save();
                }
                if (isset($data['colors'])) {
                    ProductOptions::saveColors($product, $data['colors'], $uploaded, $removed);
                }
                if (isset($data['questions'])) {
                    $this->saveQuestions($product, $data['questions']);
                }
                if (isset($data['detailed_questions'])) {
                    ProductOptions::saveDetailedQuestions($product, $data['detailed_questions'], $uploaded, $removed);
                }
                $this->storeFiles($product, $data['files'] ?? [], $uploaded);

                return $product;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($uploaded);
            throw $error;
        }
        DB::afterCommit(fn () => Storage::disk('local')->delete($removed));

        return $product;
    }

    private function saveQuestions(Product $product, array $rows): void
    {
        $existing = $product->questions()->get()->keyBy('id');
        foreach (array_values($rows) as $index => $row) {
            $question = isset($row['id']) ? $existing->pull((int) $row['id']) : $product->questions()->make();
            if (!$question) {
                throw ValidationException::withMessages(['questions' => __('inventory_sashes.question_unavailable')]);
            }
            $question->prompt = $row['prompt'];
            $question->position = $index + 1;
            $question->save();
        }

        $product->questions()->whereKey($existing->keys()->all())->delete();
    }

    public function store(Request $request)
    {
        $product = $this->save($request, new Product());

        return redirect()->route('inventory-sashes.products.show', $product)->with('success', __('inventory_sashes.product_saved'));
    }

    public function update(Request $request, Product $product)
    {
        $this->save($request, $product);

        return redirect()->route('inventory-sashes.products.index')->with('success', __('inventory_sashes.product_saved'));
    }

    public function show(Product $product)
    {
        return view('inventory_sashes.products.show', $this->pageData($product) + [
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function updateStatus(Request $request, Product $product)
    {
        $data = $request->validate(['is_active' => 'required|boolean']);
        $product->update($data);

        return redirect()->to(route('inventory-sashes.products.show', $product).'#details')
            ->with('success', $product->is_active ? __('inventory_sashes.product_enabled') : __('inventory_sashes.product_disabled'));
    }

    public function updateStages(Request $request, Product $product)
    {
        $data = $request->validate(['recipe' => 'required|string|json']);
        DB::transaction(function () use ($product, $data) {
            ProductRecipe::save(Product::lockForUpdate()->findOrFail($product->id), $data['recipe']);
        });

        return redirect()->to(route('inventory-sashes.products.show', $product).'#stages')->with('success', __('inventory_sashes.recipe_saved'));
    }

    public function media(Request $request, Product $product)
    {
        $request->validate([
            'files' => 'required|array|min:1|max:12',
            'files.*' => self::MEDIA_RULE,
        ]);
        $uploaded = [];
        try {
            DB::transaction(function () use ($product, $request, &$uploaded) {
                $this->storeFiles(Product::lockForUpdate()->findOrFail($product->id), $request->file('files'), $uploaded);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($uploaded);
            throw $error;
        }

        return back()->with('success', __('inventory_sashes.gallery_updated'));
    }

    private function storeFiles(Product $product, array $files, array &$uploaded): void
    {
        foreach ($files as $file) {
            $path = $file->store('sash-products/'.$product->id, 'local');
            if (!$path) {
                throw new \RuntimeException(__('inventory_sashes.gallery_save_error'));
            }
            $uploaded[] = $path;
            DB::table('product_media')->insert(['product_id' => $product->id, 'path' => $path, 'mime_type' => $file->getMimeType()]);
        }
    }

    public function updateMainImage(Request $request, Product $product)
    {
        $data = $request->validate(['main_image' => 'required|'.self::IMAGE_RULE], [
            'main_image.required' => __('inventory_sashes.main_image_required'),
            'main_image.image' => __('inventory_sashes.image_type_error'),
            'main_image.mimes' => __('inventory_sashes.image_type_error'),
            'main_image.max' => __('inventory_sashes.image_size_error'),
        ]);
        $this->saveProductData($product, $data);

        return redirect()->to(route('inventory-sashes.products.show', $product).'#details')
            ->with('success', __('inventory_sashes.main_image_saved'));
    }

    public function colorImage(Product $product, int $color, ?int $image = null)
    {
        $color = $product->colors()->findOrFail($color);
        $path = $image === null ? $color->image_path : $color->images()->whereKey($image)->value('path');

        return $this->imageResponse($path);
    }

    public function questionIllustration(Product $product, int $question)
    {
        return $this->imageResponse($product->detailedQuestions()->whereKey($question)->value('illustration_path'));
    }

    private function imageResponse(?string $path)
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'private, no-cache']);
    }

    public function mainImage(Product $product)
    {
        return $this->imageResponse($product->main_image_path);
    }

    public function file(Product $product, int $media)
    {
        $file = DB::table('product_media')->where('product_id', $product->id)->where('id', $media)->first();
        abort_if(!$file || !Storage::disk('local')->exists($file->path), 404);

        return response()->file(Storage::disk('local')->path($file->path), ['Content-Type' => $file->mime_type]);
    }

    public function removeFile(Product $product, int $media)
    {
        DB::transaction(function () use ($product, $media) {
            $query = DB::table('product_media')->where('product_id', $product->id)->where('id', $media);
            $file = $query->lockForUpdate()->first();
            abort_unless($file, 404);
            $query->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($file->path));
        });

        return back()->with('success', __('inventory_sashes.gallery_file_deleted'));
    }

    public function updateReview(Request $request, Product $product, int $review)
    {
        $query = DB::table('product_reviews')->where('product_id', $product->id)->where('id', $review);
        abort_unless($query->exists(), 404);
        $values = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:5000']);
        $query->update($values + ['updated_at' => now()]);

        return redirect()->to(route('inventory-sashes.products.show', $product).'#reviews')->with('success', __('inventory_sashes.review_saved'));
    }

    public function removeReview(Product $product, int $review)
    {
        abort_unless(DB::table('product_reviews')->where('product_id', $product->id)->where('id', $review)->delete(), 404);

        return redirect()->to(route('inventory-sashes.products.show', $product).'#reviews')->with('success', __('inventory_sashes.review_deleted'));
    }

    public function review(Request $request, Product $product)
    {
        $data = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'rating' => 'required|integer|between:1,5',
            'comment' => 'nullable|string|max:5000',
        ]);
        DB::table('product_reviews')->insert($data + ['product_id' => $product->id, 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->to(route('inventory-sashes.products.show', $product).'#reviews')->with('success', __('inventory_sashes.review_added'));
    }

    public function stage(Request $request, Product $product)
    {
        $data = $request->validate([
            'stage_id' => ['required', 'integer', Rule::exists('production_stages', 'id')->where('is_active', true)],
            'position' => 'required|integer|between:1,10000',
        ]);
        DB::transaction(function () use ($product, $data) {
            Product::lockForUpdate()->findOrFail($product->id);
            $steps = DB::table('product_stages')->where('product_id', $product->id);
            if ($steps->where(function ($query) use ($data) {
                $query->where('stage_id', $data['stage_id'])->orWhere('position', $data['position']);
            })->exists()) {
                throw ValidationException::withMessages(['stage_id' => __('inventory_sashes.recipe_stage_duplicate')]);
            }
            DB::table('product_stages')->insert($data + ['product_id' => $product->id]);
        });

        return back()->with('success', __('inventory_sashes.recipe_stage_added'));
    }

    public function removeStage(Product $product, int $step)
    {
        DB::table('product_stages')->where('product_id', $product->id)->where('id', $step)->delete();

        return back()->with('success', __('inventory_sashes.recipe_stage_removed'));
    }

    public function material(Request $request, Product $product, int $step)
    {
        abort_unless(DB::table('product_stages')->where('product_id', $product->id)->where('id', $step)->exists(), 404);
        $request->validate(['stock_item_id' => 'required|integer|exists:stock_items,id']);
        $item = StockItem::findOrFail($request->input('stock_item_id'));
        $data = $request->validate(['quantity_per_piece' => ['required', 'numeric', 'gt:0', StockItem::quantityPattern($item->is_measured)]]);
        DB::table('product_stage_materials')->upsert([
            $data + ['product_stage_id' => $step, 'stock_item_id' => $item->id],
        ], ['product_stage_id', 'stock_item_id'], ['quantity_per_piece']);

        return back()->with('success', __('inventory_sashes.recipe_quantity_saved'));
    }

    public function removeMaterial(Product $product, int $step, int $item)
    {
        abort_unless(DB::table('product_stages')->where('product_id', $product->id)->where('id', $step)->exists(), 404);
        DB::table('product_stage_materials')->where('product_stage_id', $step)->where('stock_item_id', $item)->delete();

        return back()->with('success', __('inventory_sashes.recipe_stock_removed'));
    }
}
