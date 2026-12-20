<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\InventorySashes\Bundle;
use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductCategory;
use App\Models\InventorySashes\ProductionStage;
use App\Models\InventorySashes\StockItem;
use App\Models\User;
use App\Services\InventorySashes\ProductOptions;
use App\Services\InventorySashes\ProductRecipe;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class InventorySashesSeeder extends Seeder
{
    private const DEMO_SUFFIX = ' (تجريبي)';

    public function run(): void
    {
        $uploaded = [];
        try {
            DB::transaction(function () use (&$uploaded) {
                $position = (int) Product::lockDisplayOrder()->max('order_display');
                $stages = $this->seedStages();
                $stock = $this->seedStock();
                $categories = [];
                foreach (['sashes' => 'الأوشحة', 'clothes' => 'ملابس التخرج', 'extras' => 'مستلزمات التخرج'] as $key => $name) {
                    $categories[$key] = ProductCategory::firstOrCreate(['name' => $name.self::DEMO_SUFFIX]);
                }

                $products = [];
                $addedWear = false;
                foreach ($this->productExamples() as $key => $example) {
                    $wear = $example['type'] === 'graduation_wear';
                    $product = $wear
                        ? Product::firstWhere('demo_key', $key) ?? $this->originalDemo($key) ?? new Product()
                        : Product::firstOrNew(['name' => $example['name'].self::DEMO_SUFFIX]);
                    $products[$key] = $product;
                    if ($product->exists && (!$wear || $product->demo_key)) {
                        continue;
                    }
                    $new = !$product->exists;
                    if ($new) {
                        $product->order_display = ++$position;
                    }
                    if ($wear) {
                        $product->demo_key = $key;
                        $product->wear_kind = $key;
                        $product->extra_placement_price = $example['extra'] ?? null;
                        $addedWear = true;
                    }
                    $product->fill([
                        'name' => $example['name'].($wear ? '' : self::DEMO_SUFFIX),
                        'description' => $example['description'],
                        'product_type' => $example['type'],
                        'category_id' => $categories[$example['category']]->id,
                        'price' => $example['price'],
                        'is_active' => $example['active'] ?? true,
                    ])->save();
                    if ($new) {
                        ProductRecipe::save($product, $this->recipe($example['stages'], $stages, $stock));
                        if ($key === 'sash') {
                            $this->seedSashReviews($product);
                        }
                    }
                    if ($wear) {
                        $this->customize($product, $example, $uploaded);
                    }
                }
                if ($addedWear) {
                    $ids = collect($products)->where('product_type', 'graduation_wear')->pluck('id');
                    Product::reorderForDisplay($ids->merge(Product::inDisplayOrder()->whereNotIn('id', $ids)->pluck('id'))->all());
                }

                $bundle = Bundle::firstOrNew(['name' => 'بكج التخرج الكامل'.self::DEMO_SUFFIX]);
                if (!$bundle->exists) {
                    $path = Storage::disk('local')->putFile('sash-bundles', new File(public_path('assets/images/logo/logo.png')));
                    if ($path === false) {
                        throw new RuntimeException('Could not store the demo bundle cover.');
                    }
                    $uploaded[] = $path;
                    $bundle->image_path = $path;
                    $bundle->fill(['description' => 'وشاح وروب وقبعة مع شرشوبة بسعر واحد.', 'price' => '44.00'])->save();
                    $bundle->products()->attach(array_map(fn (Product $product) => $product->id, [
                        $products['sash'], $products['robe'], $products['cap'], $products['tassel'],
                    ]));
                }
                if (\Illuminate\Support\Facades\Schema::hasTable('workshop_locations')) {
                    $this->call(WorkshopSeeder::class);
                }
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($uploaded);
            throw $error;
        }
    }

    private function seedStages(): array
    {
        $stages = [];
        foreach ([
            'cut' => ['قص القماش', 'تجهيز القماش وقصّه حسب القياسات.', ['production']],
            'sew' => ['الخياطة', 'خياطة القطع وإنهاء الحواف.', ['production']],
            'embroidery' => ['التطريز', 'تنفيذ الاسم أو النص حسب الجهة المحددة.', ['production', 'finish']],
            'pack' => ['الفحص والتغليف', 'فحص القطع وتجهيزها للتسليم.', ['finish']],
        ] as $key => [$name, $description, $members]) {
            $stage = ProductionStage::firstOrCreate(['code' => 'DEMO-'.strtoupper($key)], [
                'name_ar' => $name.self::DEMO_SUFFIX,
                'description' => $description,
            ]);
            if ($stage->wasRecentlyCreated) {
                if (in_array($key, ['embroidery','pack']) && \Illuminate\Support\Facades\Schema::hasColumn('production_stages','per_order')) {
                    DB::table('production_stages')->where('id', $stage->id)->update(['per_order' => true]);
                }
                foreach ($members as $member) {
                    $user = User::firstOrCreate(['email' => "sash-demo-$member@example.invalid"], [
                        'name' => ($member === 'production' ? 'موظف الإنتاج' : 'موظف التشطيب').self::DEMO_SUFFIX,
                        'password' => Hash::make(Str::random(64)),
                        'role' => User::ROLE_PRINTER,
                    ]);
                    $stage->users()->attach($user);
                }
            }
            $stages[$key] = $stage;
        }

        return $stages;
    }

    private function seedStock(): array
    {
        $stock = [];
        foreach ([
            'satin' => ['قماش ساتان', 'متر', true, '80.0000'],
            'robe_fabric' => ['قماش روب أسود', 'متر', true, '120.0000'],
            'thread' => ['خيط تطريز', 'متر', true, '200.0000'],
            'card' => ['قاعدة قبعة', 'حبة', false, '40'],
            'tassel' => ['شرشوبة جاهزة', 'حبة', false, '60'],
            'pin' => ['دبوس معدني', 'حبة', false, '80'],
            'bag' => ['كيس تغليف', 'حبة', false, '100'],
        ] as $key => [$name, $unit, $measured, $quantity]) {
            $stock[$key] = StockItem::firstOrCreate(['name' => $name.self::DEMO_SUFFIX], [
                'unit' => $unit,
                'is_measured' => $measured,
                'quantity' => $quantity,
            ]);
        }

        return $stock;
    }

    private function productExamples(): array
    {
        $colors = ['أسود' => '#151517', 'عنابي' => '#6D0F1C', 'كحلي' => '#1B2C4A', 'أخضر' => '#1F4C2C'];
        $suggestions = "الحمد لله حتى يبلغ الحمد منتهاه\nوما توفيقي إلا بالله\nدفعة ".now()->year;
        $sashStages = ['cut' => ['satin' => '0.75'], 'sew' => ['thread' => '1.2'],
            'embroidery' => ['thread' => '2.5'], 'pack' => ['bag' => '1']];

        return [
            'sash' => [
                'name' => 'الوشاح', 'description' => 'مطرّز باسمك وتخصصك',
                'type' => 'graduation_wear', 'category' => 'sashes', 'price' => '7.00',
                'colors' => ['خمري' => '#6D0F1C', 'أحمر' => '#BB111F', 'أسود' => '#151517'],
                'groups' => [
                    ['name' => 'لون الأطراف والكتابة', 'display' => 'swatch', 'is_required' => true, 'values' => [
                        ['name' => 'أبيض', 'hex' => '#F8F7F3'], ['name' => 'بيج', 'hex' => '#DAC4A1'],
                        ['name' => 'فضي', 'hex' => '#B8BEC6'], ['name' => 'أحمر', 'hex' => '#CF001C'],
                        ['name' => 'ذهبي', 'hex' => '#D6A33E', 'is_default' => true],
                    ]],
                    ['name' => 'نوع الوشاح', 'display' => 'choice', 'is_required' => true, 'values' => [
                        ['name' => 'عادي', 'note' => 'ضمن السعر', 'is_default' => true],
                        ['name' => 'ملكي', 'price_delta' => 4],
                    ]],
                    ['name' => 'نوع القماش', 'display' => 'choice', 'is_required' => true, 'values' => [
                        ['name' => 'عادي', 'note' => 'ساتان لامع', 'is_default' => true],
                        ['name' => 'مخمل', 'note' => 'ملمس فاخر'],
                    ]],
                ],
                'questions' => [
                    ['prompt' => 'يمين بالطول', 'is_placement' => true, 'is_required' => true, 'suggestions' => "الخريج\nالخريجة"],
                    ['prompt' => 'يسار بالطول', 'is_placement' => true, 'suggestions' => "هندسة البرمجيات\nإدارة الأعمال\nالطب"],
                    ['prompt' => 'يمين بالعرض', 'is_placement' => true, 'suggestions' => $suggestions],
                    ['prompt' => 'يسار بالعرض', 'is_placement' => true, 'suggestions' => "SE\nCS\nIT"],
                    ['prompt' => 'من الخلف', 'is_placement' => true, 'show_when' => 'new-1-1', 'suggestions' => $suggestions],
                    ['prompt' => 'صورة أو شعار للوشاح', 'answer_type' => 'image'],
                ],
                'stages' => $sashStages,
            ],
            'robe' => [
                'name' => 'الروب', 'description' => 'روب جامعتك الرسمي',
                'type' => 'graduation_wear', 'category' => 'clothes', 'price' => '15.00',
                'colors' => ['كحلي' => $colors['كحلي'], 'أسود' => $colors['أسود'], 'أخضر' => $colors['أخضر'], 'عنابي' => $colors['عنابي']],
                'questions' => [
                    ['prompt' => 'الطول (سم)', 'answer_type' => 'number', 'is_required' => true],
                    ['prompt' => 'الوزن (كغ)', 'answer_type' => 'number', 'is_required' => true],
                ],
                'stages' => ['cut' => ['robe_fabric' => '2.25'], 'sew' => ['thread' => '5'], 'pack' => ['bag' => '1']],
            ],
            'cap' => [
                'name' => 'الطاقية', 'description' => 'مثلث أو مدور · مطرّزة أو سادة',
                'type' => 'graduation_wear', 'category' => 'clothes', 'price' => '6.00', 'extra' => '2.00',
                'groups' => [
                    ['name' => 'شكل الطاقية', 'display' => 'choice', 'is_required' => true, 'values' => [
                        ['name' => 'مثلث', 'note' => 'الأكثر طلبًا للمحجبات'],
                        ['name' => 'مدور', 'note' => 'للشباب وغير المحجبات'],
                    ]],
                    ['name' => 'التطريز', 'display' => 'choice', 'is_required' => true, 'values' => [
                        ['name' => 'سادة', 'note' => 'بدون تطريز'],
                        ['name' => 'مطرّز', 'note' => 'تطريز الاسم أو الشعار'],
                    ]],
                ],
                'questions' => [
                    ...array_map(fn ($prompt) => [
                        'prompt' => $prompt, 'is_placement' => true, 'show_when' => 'new-1-1', 'suggestions' => $suggestions,
                    ], ['على الجنب', 'من الأعلى', 'من الداخل']),
                    ['prompt' => 'صورة أو شعار للطاقية', 'answer_type' => 'image', 'show_when' => 'new-1-1'],
                ],
                'stages' => ['sew' => ['card' => '1', 'robe_fabric' => '0.25'], 'pack' => ['bag' => '1']],
            ],
            'american_sash' => [
                'name' => 'الوشاح الأمريكي', 'description' => 'قطعة مثلثة فوق الوشاح',
                'type' => 'graduation_wear', 'category' => 'sashes', 'price' => '10.00',
                'colors' => $colors, 'stages' => $sashStages,
            ],
            'tassel' => [
                'name' => 'شرشوبة قبعة تخرج',
                'description' => 'شرشوبة إضافية للقبعة.',
                'type' => 'accessory', 'category' => 'extras', 'price' => '2.00',
                'stages' => ['pack' => ['tassel' => '1', 'bag' => '1']],
            ],
            'pin' => [
                'name' => 'دبوس تثبيت الوشاح',
                'description' => 'دبوس لتثبيت الوشاح على الروب.',
                'type' => 'accessory', 'category' => 'extras', 'price' => '1.50', 'active' => false,
                'stages' => ['pack' => ['pin' => '1']],
            ],
        ];
    }

    private function recipe(array $steps, array $stages, array $stock): string
    {
        $recipe = [];
        foreach ($steps as $stage => $quantities) {
            $materials = [];
            foreach ($quantities as $item => $quantity) {
                $materials[] = ['stock_item_id' => $stock[$item]->id, 'quantity_per_piece' => $quantity];
            }
            $recipe[] = ['stage_id' => $stages[$stage]->id, 'materials' => $materials];
        }

        return json_encode($recipe, JSON_THROW_ON_ERROR);
    }

    // Upgrade only intact fixtures from the old demo. Never replace an edited product.
    private function originalDemo(string $key): ?Product
    {
        $original = [
            'sash' => ['وشاح تخرج مطرّز', '15.00', ['عنابي' => '#681B35', 'كحلي' => '#172648', 'أبيض' => '#F7F5EF']],
            'robe' => ['روب تخرج أسود', '24.00', ['أسود' => '#151515']],
            'cap' => ['قبعة تخرج', '7.50', []],
        ][$key] ?? null;
        if (!$original) {
            return null;
        }
        [$name, $price, $colors] = $original;
        $product = Product::where('name', $name.self::DEMO_SUFFIX)->where('price', $price)
            ->where('product_type', 'graduation_wear')->whereNull('main_image_path')->whereNull('demo_key')
            ->whereColumn('created_at', 'updated_at')->whereDoesntHave('optionGroups')
            ->whereDoesntHave('colors.images')->first();
        if (!$product || $product->colors->pluck('hex', 'name')->all() !== $colors ||
            $product->questions->pluck('prompt')->all() !== ($key === 'sash' ? ['ما اسم الجامعة؟'] : [])) {
            return null;
        }
        $expected = $key === 'sash' ? [
            ['ما النص الذي تريده على الجهة اليمين بالطول؟', 'text', true],
            ['ما النص الذي تريده على الجهة اليسار بالطول؟', 'text', false],
            ['ارفع الشعار الذي تريده على الجهة اليمين بالعرض.', 'image', false],
            ['أضف النص والشعار للجهة اليسار بالعرض.', 'both', false],
        ] : [];
        if ($product->detailedQuestions->contains('illustration_path', '!=', null) ||
            $product->detailedQuestions->map(fn ($q) => [$q->prompt, $q->answer_type, $q->is_required])->all() !== $expected) {
            return null;
        }
        $product->questions()->delete();
        $product->colors()->delete();

        return $product;
    }

    private function customize(Product $product, array $example, array &$uploaded): void
    {
        $image = function (string $kind, string $fabric = '#151517') use ($product, &$uploaded) {
            $path = "sash-products/$product->id/demo/".Str::uuid().'.svg';
            if (!Storage::disk('local')->put($path, view('inventory_sashes.products.demo-art', compact('kind', 'fabric'))->render())) {
                throw new RuntimeException('Could not store graduation preview.');
            }
            $uploaded[] = $path;

            return $path;
        };
        $product->main_image_path = $image($product->wear_kind);
        $product->save();
        foreach ($example['colors'] ?? [] as $name => $hex) {
            $color = $product->colors()->create(compact('name', 'hex'));
            $color->image_path = $image($product->wear_kind, $hex);
            $color->save();
            $color->images()->create(['path' => $color->image_path]);
        }

        $removed = [];
        $refs = ProductOptions::saveGroups($product, $example['groups'] ?? [], $uploaded, $removed);
        if ($product->wear_kind === 'cap') {
            $product->optionValues()->whereKey($refs['new-0-1'])->update(['image_path' => $image('round_cap')]);
        }
        $questions = array_map(fn ($row) => $row + ['answer_type' => 'text', 'is_required' => false], $example['questions'] ?? []);
        ProductOptions::saveDetailedQuestions($product, $questions, $uploaded, $removed, $refs);
    }

    private function seedSashReviews(Product $product): void
    {
        foreach ([
            ['SASH-DEMO-01', 'عميل الوشاح الأول', 5, 'التطريز واضح والألوان جميلة.'],
            ['SASH-DEMO-02', 'عميل الوشاح الثاني', 4, 'القماش مرتب والمقاس مناسب.'],
        ] as [$phone, $name, $rating, $comment]) {
            $customer = Customer::firstOrCreate(['phone' => $phone], [
                'name' => $name.self::DEMO_SUFFIX,
                'password' => Hash::make(Str::random(64)),
            ]);
            DB::table('product_reviews')->insert([
                'product_id' => $product->id, 'customer_id' => $customer->id,
                'rating' => $rating, 'comment' => $comment, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
