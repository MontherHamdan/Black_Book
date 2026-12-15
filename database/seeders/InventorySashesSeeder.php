<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\InventorySashes\Bundle;
use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductCategory;
use App\Models\InventorySashes\ProductionStage;
use App\Models\InventorySashes\StockItem;
use App\Models\User;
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
        $bundleImage = null;
        try {
            DB::transaction(function () use (&$bundleImage) {
                $position = (int) Product::lockDisplayOrder()->max('order_display');
                $stages = $this->seedStages();
                $stock = $this->seedStock();
                $categories = [];
                foreach (['sashes' => 'الأوشحة', 'clothes' => 'ملابس التخرج', 'extras' => 'مستلزمات التخرج'] as $key => $name) {
                    $categories[$key] = ProductCategory::firstOrCreate(['name' => $name.self::DEMO_SUFFIX]);
                }

                $products = [];
                foreach ($this->productExamples() as $key => $example) {
                    $product = Product::firstOrNew(['name' => $example['name'].self::DEMO_SUFFIX]);
                    $products[$key] = $product;
                    if ($product->exists) {
                        continue;
                    }

                    $product->fill([
                        'description' => $example['description'],
                        'product_type' => $example['type'],
                        'category_id' => $categories[$example['category']]->id,
                        'price' => $example['price'],
                        'is_active' => $example['active'] ?? true,
                    ]);
                    $product->order_display = ++$position;
                    $product->save();
                    ProductRecipe::save($product, $this->recipe($example['stages'], $stages, $stock));
                    foreach ($example['colors'] ?? [] as $name => $hex) {
                        $product->colors()->create(['name' => $name, 'hex' => $hex]);
                    }
                    if ($key === 'sash') {
                        $this->seedSashQuestionsAndReviews($product);
                    }
                }

                $bundle = Bundle::firstOrNew(['name' => 'بكج التخرج الكامل'.self::DEMO_SUFFIX]);
                if (!$bundle->exists) {
                    $path = Storage::disk('local')->putFile('sash-bundles', new File(public_path('assets/images/logo/logo.png')));
                    if ($path === false) {
                        throw new RuntimeException('Could not store the demo bundle cover.');
                    }
                    $bundleImage = $path;
                    $bundle->image_path = $path;
                    $bundle->fill(['description' => 'وشاح وروب وقبعة مع شرشوبة بسعر واحد.', 'price' => '44.00'])->save();
                    $bundle->products()->attach(array_map(fn (Product $product) => $product->id, [
                        $products['sash'], $products['robe'], $products['cap'], $products['tassel'],
                    ]));
                }
            });
        } catch (Throwable $error) {
            if ($bundleImage !== null) {
                Storage::disk('local')->delete($bundleImage);
            }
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
        return [
            'sash' => [
                'name' => 'وشاح تخرج مطرّز',
                'description' => 'وشاح ساتان قابل للتخصيص بالاسم والنص على الجهتين.',
                'type' => 'graduation_wear', 'category' => 'sashes', 'price' => '15.00',
                'colors' => ['عنابي' => '#681B35', 'كحلي' => '#172648', 'أبيض' => '#F7F5EF'],
                'stages' => ['cut' => ['satin' => '0.75'], 'sew' => ['thread' => '1.2'],
                    'embroidery' => ['thread' => '2.5'], 'pack' => ['bag' => '1']],
            ],
            'robe' => [
                'name' => 'روب تخرج أسود',
                'description' => 'روب تخرج كلاسيكي بأكمام واسعة.',
                'type' => 'graduation_wear', 'category' => 'clothes', 'price' => '24.00',
                'colors' => ['أسود' => '#151515'],
                'stages' => ['cut' => ['robe_fabric' => '2.25'], 'sew' => ['thread' => '5'], 'pack' => ['bag' => '1']],
            ],
            'cap' => [
                'name' => 'قبعة تخرج',
                'description' => 'قبعة تخرج مربعة بقاعدة ثابتة.',
                'type' => 'graduation_wear', 'category' => 'clothes', 'price' => '7.50',
                'stages' => ['sew' => ['card' => '1', 'robe_fabric' => '0.25'], 'pack' => ['bag' => '1']],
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

    private function seedSashQuestionsAndReviews(Product $product): void
    {
        $question = $product->questions()->make();
        $question->prompt = 'ما اسم الجامعة؟';
        $question->position = 1;
        $question->save();

        foreach ([
            ['ما النص الذي تريده على الجهة اليمين بالطول؟', 'text', true],
            ['ما النص الذي تريده على الجهة اليسار بالطول؟', 'text', false],
            ['ارفع الشعار الذي تريده على الجهة اليمين بالعرض.', 'image', false],
            ['أضف النص والشعار للجهة اليسار بالعرض.', 'both', false],
        ] as $index => [$prompt, $type, $required]) {
            $question = $product->detailedQuestions()->make();
            $question->prompt = $prompt;
            $question->answer_type = $type;
            $question->is_required = $required;
            $question->position = $index + 1;
            $question->save();
        }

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
