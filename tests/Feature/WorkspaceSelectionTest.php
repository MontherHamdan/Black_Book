<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceSelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        (require database_path('migrations/2026_03_14_223501_create_settings_table.php'))->up();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('title')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->string('role')->default('designer');
            $table->timestamp('penalized_until')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function createUser(string $role, bool $isAdmin = false, string $email = null): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $email ?? "{$role}@example.com",
            'password' => Hash::make('password'),
            'role' => $role,
            'is_admin' => $isAdmin,
        ]);
    }

    public function test_admin_is_redirected_to_workspace_selector_after_login(): void
    {
        $admin = $this->createUser('admin', true, 'admin@example.com');

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('workspace.select'));

        $this->post('/logout');

        $legacyAdmin = $this->createUser('designer', true, 'legacy-admin@example.com');

        $this->post('/login', [
            'email' => $legacyAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('workspace.select'));
    }

    public function test_admin_who_visits_root_as_guest_lands_on_workspace_selector_after_login(): void
    {
        $admin = $this->createUser('admin', true);

        $this->get('/')->assertRedirect(route('auth.login'));

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('workspace.select'));
    }

    public function test_non_admin_roles_redirect_directly_to_notebooks_dashboard_after_login(): void
    {
        foreach ([User::ROLE_DESIGNER, User::ROLE_SUPERVISOR, User::ROLE_PRINTER] as $role) {
            $user = $this->createUser($role, false);

            $this->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])->assertRedirect(route('admin.dashboard'));

            $this->post('/logout');
        }
    }

    public function test_admin_can_view_workspace_selector_and_inventory_sashes_dashboard(): void
    {
        $admin = $this->createUser('admin', true);

        $this->actingAs($admin)
            ->get(route('workspace.select'))
            ->assertOk()
            ->assertSee('لوحة التحكم الخاصة بالدفاتر')
            ->assertSee('المخزون والأوشحة')
            ->assertSee(route('admin.dashboard'))
            ->assertSee(route('inventory-sashes.dashboard'))
            ->assertDontSee('Notebook Binding');

        $this->actingAs($admin)
            ->get(route('inventory-sashes.dashboard'))
            ->assertOk()
            ->assertSee('لوحة تحكم المخزون والأوشحة')
            ->assertSee(route('workspace.select'))
            ->assertSee(route('admin.dashboard'))
            ->assertDontSee('Notebook Binding');
    }

    public function test_storefront_defaults_to_notebooks_and_only_admins_can_change_the_public_homepage(): void
    {
        $public = '/api/v1/sashes/storefront';
        $update = route('inventory-sashes.storefront.update');
        $dashboard = route('inventory-sashes.dashboard');
        $this->getJson($public)->assertOk()->assertExactJson(['visible' => false])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->put($update, ['visible' => '1'])->assertRedirect(route('auth.login'));
        $this->actingAs($this->createUser(User::ROLE_WORKSHOP))->put($update, ['visible' => '1'])->assertForbidden();
        $this->actingAs($this->createUser(User::ROLE_SUPERVISOR))->put($update, ['visible' => '1'])->assertForbidden();

        $this->actingAs($this->createUser('admin', true));
        $this->putJson($update, ['visible' => 'bad'])->assertJsonValidationErrors('visible');
        $this->get($dashboard)->assertOk()->assertSee('إظهار الأوشحة والمستلزمات')->assertSee($update);
        foreach (['1', '1', '0'] as $value) {
            $this->put($update, ['visible' => $value])->assertRedirect($dashboard)->assertSessionHasNoErrors();
            $this->getJson($public)->assertOk()->assertExactJson(['visible' => $value === '1']);
            $this->get($dashboard)->assertOk()
                ->assertSee($value === '1' ? 'إخفاء الأوشحة والمستلزمات' : 'إظهار الأوشحة والمستلزمات');
        }
        $this->assertDatabaseCount('settings', 1);
    }

    public function test_inventory_sashes_language_persists_and_localizes_stock_forms(): void
    {
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        $this->actingAs($this->createUser('admin', true));

        $dashboard = route('inventory-sashes.dashboard');
        $stock = route('inventory-sashes.stock.index');
        $create = route('inventory-sashes.stock.create');

        $this->get($dashboard)->assertOk()
            ->assertSee('lang="ar" dir="rtl"', false)->assertSee('لوحة تحكم المخزون والأوشحة');
        $this->get($dashboard.'?lang=en&view=summary')->assertRedirect($dashboard.'?view=summary');
        $this->get($dashboard.'?view=summary')->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)->assertSee('Inventory & Sashes Dashboard');
        $this->get($create)->assertOk()->assertSee('Add material')->assertSee('Search counting methods');
        $this->post(route('inventory-sashes.stock.store'), [
            'name' => 'قماش',
            'unit' => 'متر',
            'is_measured' => 1,
            'quantity' => 5,
        ])->assertRedirect($stock)->assertSessionHas('success', 'Material added.');
        $this->get($stock)->assertOk()->assertSee('Material added.')->assertSee('Stock materials')->assertSee('قماش');

        $this->get($create.'?lang=fr')->assertOk()->assertSee('lang="en" dir="ltr"', false);
        $this->get($create.'?lang=ar')->assertRedirect($create);
        $this->post(route('inventory-sashes.stock.store'), [])->assertSessionHasErrors(['name' => 'حقل الاسم مطلوب.']);
        $this->get($stock)->assertOk()->assertSee('lang="ar" dir="rtl"', false)->assertSee('مواد المخزون');
        $this->assertSame('en', app()->getLocale());
    }

    public function test_admin_manages_stages_and_memberships_in_sashes_workspace(): void
    {
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        $admin = $this->createUser('admin', true);
        $worker = $this->createUser('designer');
        $secondWorker = $this->createUser('printer');
        $form = ['code' => 'CUT', 'name_ar' => 'القص', 'is_active' => 1, 'users' => [$worker->id, $secondWorker->id]];

        $this->actingAs($worker)->post(route('inventory-sashes.stages.store'), $form)->assertForbidden();
        $this->actingAs($admin)->get(route('inventory-sashes.stages.create'))->assertOk();
        $this->post(route('inventory-sashes.stages.store'), $form)
            ->assertSessionHasNoErrors()->assertRedirect(route('inventory-sashes.stages.index'));
        $stageId = DB::table('production_stages')->where('code', 'CUT')->value('id');
        $this->assertDatabaseHas('stage_users', ['stage_id' => $stageId, 'user_id' => $worker->id]);
        $this->get(route('inventory-sashes.stages.index'))->assertOk()->assertSee('القص')->assertSee($worker->name);
        $this->get(route('inventory-sashes.stages.edit', $stageId))->assertOk()->assertSee('القص');
        $this->assertDatabaseHas('stage_users', ['stage_id' => $stageId, 'user_id' => $secondWorker->id]);
        $form['users'] = [$secondWorker->id];
        $this->put(route('inventory-sashes.stages.update', $stageId), $form)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('stage_users', ['stage_id' => $stageId, 'user_id' => $worker->id]);
        $this->assertDatabaseHas('stage_users', ['stage_id' => $stageId, 'user_id' => $secondWorker->id]);
        $this->post(route('inventory-sashes.stages.store'), $form)->assertSessionHasErrors('code');
        unset($form['users']);
        $form['is_active'] = 0;
        $this->put(route('inventory-sashes.stages.update', $stageId), $form)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('stage_users', ['stage_id' => $stageId, 'user_id' => $worker->id]);
        $this->assertDatabaseHas('production_stages', ['id' => $stageId, 'is_active' => 0]);
    }

    public function test_product_display_order_repairs_duplicates_appends_and_shifts_products(): void
    {
        Schema::create('customers', fn (Blueprint $table) => $table->id());
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_08_040000_create_sash_bundles.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();
        DB::table('products')->insert([
            ['name' => 'A', 'order_display' => 1],
            ['name' => 'B', 'order_display' => 1],
            ['name' => 'C', 'order_display' => null],
        ]);
        (require database_path('migrations/2026_12_14_020000_make_product_display_order_unique.php'))->up();
        $this->actingAs($this->createUser('admin', true));
        $url = '/inventory-sashes/products';
        $positions = fn () => DB::table('products')->orderBy('order_display')->pluck('order_display', 'name')->all();
        $this->assertSame(['A' => 1, 'B' => 2, 'C' => 3], $positions());
        $this->post($url, ['product_type' => 'graduation_wear', 'name' => 'D', 'order_display' => ''])->assertSessionHasNoErrors();
        $id = DB::table('products')->where('name', 'D')->value('id');
        $this->assertSame(['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4], $positions());
        $this->put("$url/$id", ['name' => 'D', 'order_display' => '2'])->assertSessionHasNoErrors();
        $this->assertSame(['A' => 1, 'D' => 2, 'B' => 3, 'C' => 4], $positions());
        $this->put("$url/$id", ['name' => 'D', 'order_display' => 4])->assertSessionHasNoErrors();
        $this->post($url, ['product_type' => 'graduation_wear', 'name' => 'E', 'order_display' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['A' => 1, 'E' => 2, 'B' => 3, 'C' => 4, 'D' => 5], $positions());
        $this->put("$url/$id", ['name' => 'D', 'order_display' => 6])->assertSessionHasErrors('order_display');
        $this->put("$url/$id", ['name' => 'D', 'order_display' => 1, 'colors' => [
            ['id' => 888, 'name' => 'أحمر', 'hex' => '#ff0000'],
        ]])->assertSessionHasErrors('colors');
        $this->assertSame(['A' => 1, 'E' => 2, 'B' => 3, 'C' => 4, 'D' => 5], $positions());
        $e = DB::table('products')->where('name', 'E')->value('id');
        $this->delete("$url/$e")->assertRedirect($url);
        $this->assertSame(['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4], $positions());
    }

    public function test_sash_product_materials_are_specific_to_the_step_and_leave_stock_intact(): void
    {
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();
        $this->actingAs($this->createUser('admin', true));
        $base = '/inventory-sashes';
        (require database_path('migrations/2026_12_08_030000_add_main_image_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_040000_create_sash_bundles.php'))->up();
        $this->post("$base/products", ['product_type' => 'graduation_wear', 'name' => 'وشاح'])->assertSessionHasNoErrors();
        $product = DB::table('products')->value('id');
        $url = "$base/products/$product";
        $this->assertDatabaseHas('products', ['id' => $product, 'order_display' => 1, 'is_active' => 1]);
        $this->post("$base/products", ['product_type' => 'graduation_wear', 'name' => 'روب', 'order_display' => 1, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->put($url, ['name' => 'وشاح', 'order_display' => 2, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->get("$base/products")->assertOk()->assertSeeInOrder(['>روب</a>', '>وشاح</a>'], false)->assertSee('غير فعّال');
        $this->put($url, ['name' => 'وشاح', 'order_display' => -1, 'is_active' => 2])->assertSessionHasErrors(['order_display', 'is_active']);
        $this->assertDatabaseHas('products', ['id' => $product, 'order_display' => 2, 'is_active' => 0]);
        $this->get($url)->assertOk()->assertSee('بيانات تجريبية')->assertSee("$url/status");
        $this->patch("$url/status", ['is_active' => 1])->assertRedirect($url.'#details');
        $this->assertDatabaseHas('products', ['id' => $product, 'order_display' => 2, 'is_active' => 1]);
        $this->patch("$url/status", ['is_active' => 0])->assertRedirect($url.'#details');
        $this->patch("$url/status", ['is_active' => 2])->assertSessionHasErrors('is_active');
        $this->assertDatabaseHas('products', ['id' => $product, 'is_active' => 0]);
        $this->post("$base/stages", ['code' => 'CUT', 'name_ar' => 'قص', 'is_active' => 1])->assertSessionHasNoErrors();
        $stage = DB::table('production_stages')->value('id');
        $this->post("$url/stages", ['stage_id' => $stage, 'position' => 1])->assertSessionHasNoErrors();
        $step = DB::table('product_stages')->value('id');
        $this->post("$base/stock", ['name' => 'قماش', 'unit' => 'متر', 'is_measured' => 1, 'quantity' => 10])->assertSessionHasNoErrors();
        $item = DB::table('stock_items')->value('id');
        $this->put("$url/stages/$step/materials", ['stock_item_id' => $item, 'quantity_per_piece' => '1.25'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_stage_materials', ['product_stage_id' => $step, 'stock_item_id' => $item, 'quantity_per_piece' => 1.25]);
        $this->assertDatabaseHas('stock_items', ['id' => $item, 'quantity' => 10]);
        $this->post("$base/stock", ['name' => 'زر', 'unit' => 'حبة', 'is_measured' => 0, 'quantity' => '0.5'])->assertSessionHasErrors('quantity');
        $customer = DB::table('customers')->insertGetId(['name' => 'أحمد']);
        $this->post("$url/reviews", ['customer_id' => $customer, 'rating' => 4, 'comment' => 'ممتاز'])->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Storage::fake('local');
        $file = \Illuminate\Http\UploadedFile::fake()->image('sash.jpg');
        $this->post("$url/media", ['files' => [$file]])->assertSessionHasNoErrors();
        $media = DB::table('product_media')->value('id');
        $this->get("$url/media/$media")->assertOk();
        $this->get($url)->assertOk()->assertSee('قماش')->assertSee('ممتاز')->assertSee("$url/media/$media");
        $this->get("$base/stock")->assertOk()->assertSee('قماش');
        $this->get("$base/products")->assertOk()->assertSee('معرض وشاح')->assertSee("$url/edit");
        $this->get("$base/products/create")->assertOk()->assertSee('إضافة منتج')->assertSee('مستلزمات إضافية')->assertSee('ملابس تخرج');
        $this->post("$base/products", ['name' => 'منتج'])->assertSessionHasErrors('product_type');
        $this->get("$url/edit")->assertOk()->assertSee('تعديل المنتج')->assertSee('value="graduation_wear" selected', false);
        $this->put($url, ['name' => 'وشاح', 'product_type' => 'invalid'])->assertSessionHasErrors('product_type');
        $this->put($url, ['name' => 'وشاح', 'product_type' => 'accessory'])->assertRedirect("$base/products");
        $this->get($url)->assertOk()->assertSee('مستلزمات إضافية');
        $this->get("$base/products")->assertOk()->assertSee('مستلزمات إضافية');
        $this->put($url, ['name' => 'وشاح ملكي'])->assertRedirect("$base/products");
        $this->assertDatabaseHas('products', ['id' => $product, 'product_type' => 'accessory']);
        $this->get("$base/stock/create")->assertOk();
        $this->get("$base/stock/$item/edit")->assertOk()->assertSee('قماش');
        $this->patch("$base/stock/$item", ['quantity' => 12])->assertRedirect("$base/stock");
        $this->patch("$base/stock/$item", ['quantity' => 12, 'unit' => 'كيلو'])->assertSessionHasErrors('unit');
        $this->delete("$base/stock/$item")->assertSessionHasErrors('material');
        $this->delete("$base/stages/$stage")->assertSessionHasErrors('stage');
        $review = DB::table('product_reviews')->value('id');
        $this->patch("$url/reviews/$review", ['rating' => 5, 'comment' => 'ممتاز جداً'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_reviews', ['id' => $review, 'rating' => 5]);
        $this->delete("$url/reviews/$review")->assertSessionHasNoErrors();
        $this->delete("$url/media/$media")->assertSessionHasNoErrors();
        $this->get("$url/media/$media")->assertNotFound();
        $this->actingAs($this->createUser('designer'))->get($url)->assertForbidden();
        $this->delete($url)->assertForbidden();
        $this->patch("$url/status", ['is_active' => 1])->assertForbidden();
        $this->actingAs(User::where('is_admin', true)->firstOrFail());
        $this->post("$url/media", ['files' => [\Illuminate\Http\UploadedFile::fake()->image('gallery.jpg')]])->assertSessionHasNoErrors();
        $path = DB::table('product_media')->value('path');
        $this->delete($url)->assertRedirect("$base/products");
        $this->assertDatabaseMissing('product_stages', ['id' => $step]);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($path);
        $this->delete("$base/stock/$item")->assertRedirect("$base/stock");
        $this->delete("$base/stages/$stage")->assertRedirect("$base/stages");
    }

    public function test_product_form_saves_gallery_and_ordered_materials_together(): void
    {
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();
        $this->actingAs($this->createUser('admin', true));
        \Illuminate\Support\Facades\Storage::fake('local');
        $url = '/inventory-sashes/products';
        $cut = DB::table('production_stages')->insertGetId(['name_ar' => 'قص', 'code' => 'CUT']);
        $sew = DB::table('production_stages')->insertGetId(['name_ar' => 'خياطة', 'code' => 'SEW']);
        $fabric = DB::table('stock_items')->insertGetId(['name' => 'قماش', 'unit' => 'متر', 'is_measured' => true]);
        $tassels = DB::table('stock_items')->insertGetId(['name' => 'شراشيب', 'unit' => 'حبة', 'is_measured' => false]);
        $recipe = [
            ['stage_id' => $cut, 'materials' => [['stock_item_id' => $fabric, 'quantity_per_piece' => '1.25']]],
            ['stage_id' => $sew, 'materials' => [
                ['stock_item_id' => $fabric, 'quantity_per_piece' => '0.2'],
                ['stock_item_id' => $tassels, 'quantity_per_piece' => '2'],
            ]],
        ];
        $photo = \Illuminate\Http\UploadedFile::fake()->image('cover.jpg');
        $clip = \Illuminate\Http\UploadedFile::fake()->create('clip.mp4', 16, 'video/mp4');
        $this->post($url, ['product_type' => 'graduation_wear', 'name' => 'وشاح', 'price' => '12.50', 'recipe' => json_encode($recipe), 'files' => [$photo, $clip]])
            ->assertSessionHasNoErrors();
        $product = DB::table('products')->first();
        $editUrl = "$url/$product->id";
        $this->get($editUrl)->assertOk()->assertSee('12.50 د.أ');
        $this->get($url)->assertOk()->assertSee('12.50 د.أ');
        $this->get("$editUrl/edit")->assertOk()->assertSee('value="12.50"', false);
        foreach (['-1', '1.234'] as $invalidPrice) {
            $this->put($editUrl, ['name' => 'وشاح', 'price' => $invalidPrice])->assertSessionHasErrors('price');
        }
        $this->put($editUrl, ['name' => 'وشاح', 'price' => '0'])->assertSessionHasNoErrors();
        $cutId = DB::table('product_stages')->where('stage_id', $cut)->value('id');
        $sewId = DB::table('product_stages')->where('stage_id', $sew)->value('id');
        $this->assertDatabaseHas('product_stage_materials', ['product_stage_id' => $cutId, 'stock_item_id' => $fabric, 'quantity_per_piece' => 1.25]);
        $this->assertDatabaseHas('product_stage_materials', ['product_stage_id' => $sewId, 'stock_item_id' => $fabric, 'quantity_per_piece' => 0.2]);
        $this->assertDatabaseCount('product_media', 2);
        $media = DB::table('product_media')->orderBy('id')->get();
        $this->get("$editUrl/edit")->assertOk()->assertSee('قماش')->assertSee('multipart/form-data')->assertSee('1.25');
        $recipe = array_reverse($recipe);
        $recipe[0]['materials'] = [['stock_item_id' => $tassels, 'quantity_per_piece' => '0.5']];
        $this->put($editUrl, ['name' => 'خطأ', 'recipe' => json_encode($recipe), 'remove_files' => [$media[0]->id]])
            ->assertSessionHasErrors('quantity_per_piece');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'وشاح']);
        $this->assertDatabaseHas('product_stages', ['id' => $cutId, 'position' => 1]);
        $this->assertDatabaseCount('product_media', 2);
        $recipe[0]['materials'][0]['quantity_per_piece'] = '3';
        $this->put($editUrl, ['name' => 'وشاح ملكي', 'recipe' => json_encode($recipe), 'remove_files' => [$media[0]->id],
            'files' => [\Illuminate\Http\UploadedFile::fake()->image('new.jpg')]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_stages', ['id' => $sewId, 'position' => 1]);
        $this->assertDatabaseHas('product_stages', ['id' => $cutId, 'position' => 2]);
        $this->assertDatabaseMissing('product_stage_materials', ['product_stage_id' => $sewId, 'stock_item_id' => $fabric]);
        $this->assertDatabaseHas('product_stage_materials', ['product_stage_id' => $sewId, 'stock_item_id' => $tassels, 'quantity_per_piece' => 3]);
        $this->assertDatabaseCount('product_media', 2);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($media[0]->path);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($media[1]->path);
        $this->get($editUrl)->assertOk()->assertSeeInOrder(['تفاصيل المنتج', 'الصور والفيديوهات', 'آراء العملاء', 'المراحل']);
        $this->put("$editUrl/stages", ['recipe' => json_encode(array_reverse($recipe))])->assertRedirect($editUrl.'#stages');
        $this->assertDatabaseHas('product_stages', ['id' => $cutId, 'position' => 1]);
        $this->assertDatabaseHas('product_stage_materials', ['product_stage_id' => $sewId, 'stock_item_id' => $tassels, 'quantity_per_piece' => 3]);
        $this->get($editUrl)->assertOk()->assertSee('0.00 د.أ');
        $this->put($editUrl, ['name' => 'وشاح', 'recipe' => '[]'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('product_stages', 0);
        $this->assertDatabaseCount('product_stage_materials', 0);
        $this->assertDatabaseCount('product_media', 2);
    }

    public function test_main_product_image_is_managed_independently_of_the_gallery(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_030000_add_main_image_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_040000_create_sash_bundles.php'))->up();

        $this->actingAs($this->createUser('admin', true));
        $disk = Storage::fake('local');
        $base = '/inventory-sashes/products';
        $this->get("$base/create")->assertOk()->assertSee('name="main_image"', false);
        $this->post($base, [
            'product_type' => 'graduation_wear',
            'name' => 'وشاح تخرج',
            'main_image' => UploadedFile::fake()->image('main.jpg'),
            'files' => [UploadedFile::fake()->image('gallery.png')],
        ])->assertSessionHasNoErrors();
        $product = DB::table('products')->first();
        $gallery = DB::table('product_media')->sole();
        $url = "$base/$product->id";
        $this->get($base)->assertOk()->assertSee("$url/main-image");
        $this->get($url)->assertOk()->assertSee("$url/main-image");
        $this->get("$url/edit")->assertOk()->assertSee("$url/main-image");
        $this->get("$url/main-image")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->put($url, ['name' => 'وشاح'])->assertSessionHasNoErrors();
        $this->put($url, ['name' => 'وشاح', 'main_image' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')])
            ->assertSessionHasErrors('main_image');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'main_image_path' => $product->main_image_path]);
        $this->put($url, ['name' => 'وشاح', 'main_image' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors();
        $newPath = DB::table('products')->value('main_image_path');
        $disk->assertMissing($product->main_image_path);
        $disk->assertExists($newPath);
        $this->put($url, ['name' => 'وشاح', 'remove_main_image' => 1])->assertSessionHasNoErrors();
        $disk->assertMissing($newPath);
        $this->get("$url/main-image")->assertNotFound();
        $this->get("$url/media/$gallery->id")->assertOk();
        $this->assertDatabaseCount('product_media', 1);
        $this->get($url)->assertOk()->assertSee('إضافة الصورة الرئيسية')->assertSee('for="heading-main-image"', false);
        $this->post("$url/main-image", ['_method' => 'PUT', 'main_image' => UploadedFile::fake()->image('header.jpg')])
            ->assertSessionHasNoErrors()->assertRedirect($url.'#details');
        $headerPath = DB::table('products')->value('main_image_path');
        $this->get($url)->assertOk()->assertSee('تغيير الصورة');
        $this->put("$url/main-image", ['main_image' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')])
            ->assertSessionHasErrors('main_image');
        $disk->assertExists($headerPath);
        $this->put("$url/main-image", ['name' => 'اسم آخر', 'remove_files' => [$gallery->id], 'main_image' => UploadedFile::fake()->image('last.jpg')])
            ->assertSessionHasNoErrors()->assertRedirect($url.'#details');
        $disk->assertMissing($headerPath);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'وشاح']);
        $this->get("$url/media/$gallery->id")->assertOk();
        $lastPath = DB::table('products')->value('main_image_path');
        $this->delete($url)->assertRedirect($base);
        $disk->assertMissing([$lastPath, $gallery->path]);
    }

    public function test_product_colors_can_have_independent_optional_images(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_08_030000_add_main_image_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_040000_create_sash_bundles.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();
        $this->actingAs($this->createUser('admin', true));
        $disk = Storage::fake('local');
        $base = '/inventory-sashes/products';
        $this->get("$base/create")->assertOk()->assertSee('إضافة لون')->assertSee('colors_present')->assertDontSee('colors[0][name]');
        $this->post($base, ['product_type' => 'accessory', 'name' => 'شرشوبة', 'colors_present' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty('product_colors');
        $this->assertDatabaseHas('products', ['name' => 'شرشوبة']);
        $red = ['name' => 'أحمر', 'hex' => '#ff0000'];
        $this->post($base, ['product_type' => 'graduation_wear', 'name' => 'وشاح', 'colors' => [
            $red + ['image' => UploadedFile::fake()->image('red.jpg')], ['name' => 'أسود', 'hex' => '#000000'],
        ]])->assertSessionHasNoErrors();
        [$first, $second] = DB::table('product_colors')->orderBy('id')->get()->all();
        $url = "$base/$first->product_id";
        $image = "$url/colors/$first->id/image";
        $this->get($url)->assertOk()->assertSee($image)->assertSee('أسود');
        $galleryImage = DB::table('product_color_images')->where('product_color_id', $first->id)->value('id');
        $this->get("$url/edit")->assertOk()->assertSee("$url/colors/$first->id/images/$galleryImage")->assertSee('#ff0000');
        $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("$url/colors/$second->id/image")->assertNotFound();
        $other = DB::table('products')->insertGetId(['name' => 'روب']);
        $this->get("$base/$other/colors/$first->id/image")->assertNotFound();
        $red['id'] = $first->id;
        $this->put("$base/$other", ['name' => 'روب', 'colors' => [$red]])->assertSessionHasErrors('colors');
        $this->put($url, ['name' => 'وشاح', 'colors' => [$red + ['image' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')]]])
            ->assertSessionHasErrors('colors.0.image');
        $this->put($url, ['name' => 'وشاح', 'colors' => [$red, ['name' => 'أبيض', 'hex' => '#ffffff', 'id' => $second->id]]])
            ->assertSessionHasNoErrors();
        $disk->assertExists($first->image_path);
        $this->assertDatabaseHas('product_colors', ['id' => $second->id, 'name' => 'أبيض']);
        $this->put($url, ['name' => 'وشاح', 'colors' => [$red + ['image' => UploadedFile::fake()->image('red.png')]]])
            ->assertSessionHasNoErrors();
        $disk->assertMissing($first->image_path);
        $path = DB::table('product_colors')->sole()->image_path;
        $disk->assertExists($path);
        $this->put($url, ['name' => 'وشاح', 'colors' => [$red + ['remove_image' => 1]]])->assertSessionHasNoErrors();
        $disk->assertMissing($path);
        $this->get($image)->assertNotFound();
        $this->assertDatabaseHas('product_colors', ['id' => $first->id, 'image_path' => null]);
        $this->put($url, ['name' => 'وشاح', 'colors' => [$red + ['image' => UploadedFile::fake()->image('last.jpg')]]])
            ->assertSessionHasNoErrors();
        $lastPath = DB::table('product_colors')->sole()->image_path;
        $this->put($url, ['name' => 'وشاح جديد'])->assertSessionHasNoErrors();
        $disk->assertExists($lastPath);
        $this->put($url, ['name' => 'وشاح جديد', 'colors_present' => 1])->assertSessionHasNoErrors();
        $disk->assertMissing($lastPath);
        $this->assertDatabaseEmpty('product_colors');
        $this->get("$url/edit")->assertOk()->assertDontSee('colors[0][name]');
        $this->put($url, ['name' => 'وشاح', 'colors' => [
            ['name' => 'أزرق', 'hex' => '#0000ff', 'primary_image' => 'new:1', 'images' => [
                UploadedFile::fake()->image('blue-front.jpg'),
                UploadedFile::fake()->image('blue-back.png'),
            ]],
        ]])->assertSessionHasNoErrors();
        $blue = DB::table('product_colors')->sole();
        [$front, $back] = DB::table('product_color_images')->orderBy('id')->get()->all();
        $blueUrl = "$url/colors/$blue->id";
        $this->assertSame($back->path, $blue->image_path);
        $this->get("$blueUrl/image")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("$blueUrl/images/$front->id")->assertOk();
        $this->get("$base/$other/colors/$blue->id/images/$front->id")->assertNotFound();
        $this->get($url)->assertOk()->assertSeeInOrder(["$blueUrl/image", "$blueUrl/images/$front->id"]);
        $blueData = ['id' => $blue->id, 'name' => 'أزرق', 'hex' => '#0000ff'];
        $this->put($url, ['name' => 'وشاح', 'colors' => [$blueData + ['primary_image' => (string) $front->id]]])
            ->assertSessionHasNoErrors();
        $disk->assertExists([$front->path, $back->path]);
        $this->get("$blueUrl/image")->assertHeader('Content-Type', 'image/jpeg');
        $this->put($url, ['name' => 'وشاح', 'colors' => [$blueData + ['remove_images' => [$front->id]]]])
            ->assertSessionHasNoErrors();
        $disk->assertMissing($front->path);
        $this->get("$blueUrl/image")->assertHeader('Content-Type', 'image/png');
        $this->delete($url)->assertRedirect($base);
        $disk->assertMissing($back->path);
        $this->assertDatabaseEmpty('product_color_images');
        $this->assertDatabaseEmpty('product_colors');
    }

    public function test_product_questions_are_optional_for_products_and_required_for_customers(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();

        $admin = $this->createUser('admin', true);
        $this->actingAs($admin);
        $disk = Storage::fake('local');
        $url = '/inventory-sashes/products';
        $this->get("$url/create")->assertOk()->assertSee('إضافة سؤال')->assertDontSee('questions[0][prompt]');
        $this->post($url, ['product_type' => 'accessory', 'name' => 'شرشوبة', 'questions_present' => '1'])->assertSessionHasNoErrors();
        $plain = DB::table('products')->where('name', 'شرشوبة')->value('id');
        $this->get("$url/$plain")->assertOk()->assertDontSee('معاينة أسئلة العميل');
        $this->post($url, ['product_type' => 'graduation_wear', 'name' => 'وشاح', 'questions' => [['prompt' => ' ']]])->assertSessionHasErrors('questions.0.prompt');
        $this->post($url, [
            'product_type' => 'graduation_wear',
            'name' => 'وشاح',
            'questions' => [
                ['prompt' => 'شو الاسم المطلوب؟'],
                ['prompt' => 'شو سنة التخرج؟'],
            ],
            'detailed_questions' => [
                ['prompt' => 'شو بدك على الجهة اليمين؟', 'answer_type' => 'both', 'is_required' => '1',
                    'illustration' => UploadedFile::fake()->image('right-side.jpg')],
                ['prompt' => 'صورة شعار الجامعة', 'answer_type' => 'image', 'is_required' => '0'],
            ],
        ])->assertSessionHasNoErrors();
        $sash = DB::table('products')->where('name', 'وشاح')->value('id');
        $first = DB::table('product_questions')->where('product_id', $sash)->where('position', 1)->value('id');
        [$right, $logo] = DB::table('product_detailed_questions')->orderBy('position')->get()->all();
        $this->assertSame('both', $right->answer_type);
        $this->assertSame(1, $right->is_required);
        $this->assertSame(0, $logo->is_required);
        $this->assertNull($logo->illustration_path);
        $illustration = "detailed-questions/$right->id/illustration";
        $this->get("$url/$sash/$illustration")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("$url/$plain/$illustration")->assertNotFound();
        $this->get("$url/$sash")->assertOk()->assertSee('الأسئلة التوضيحية التفصيلية')->assertSee($right->prompt);
        $this->put("$url/$sash", ['name' => 'وشاح', 'detailed_questions' => [
            ['id' => $right->id, 'prompt' => $right->prompt, 'answer_type' => 'video', 'is_required' => '1'],
        ]])->assertSessionHasErrors('detailed_questions.0.answer_type');
        $this->get("$url/$sash")->assertOk()->assertSee('معاينة أسئلة العميل')->assertSeeInOrder(['شو الاسم المطلوب؟', 'شو سنة التخرج؟']);
        $this->get("$url/$sash/edit")->assertOk()->assertSee('questions[1][prompt]');
        $this->put("$url/$plain", ['name' => 'شرشوبة', 'questions' => [
            ['id' => $first, 'prompt' => 'اسم الخريج؟'],
        ]])->assertSessionHasErrors('questions');
        $this->put("$url/$sash", ['name' => 'وشاح', 'questions' => [
            ['id' => $first, 'prompt' => 'اسم الخريج؟'],
        ]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('product_questions', 1);
        $this->assertDatabaseCount('product_detailed_questions', 2);
        $this->actingAs($admin)->put("$url/$sash", ['name' => 'وشاح', 'detailed_questions' => [
            ['id' => $right->id, 'prompt' => $right->prompt, 'answer_type' => 'text', 'is_required' => '0', 'remove_illustration' => '1'],
        ]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_detailed_questions', ['id' => $right->id, 'answer_type' => 'text', 'is_required' => 0, 'illustration_path' => null]);
        $disk->assertMissing($right->illustration_path);

        auth()->forgetGuards();
        $api = '/api/v1/sashes/products';
        $this->getJson("$api/$plain/questions")->assertExactJson(['data' => []]);
        $this->getJson("$api/$sash/questions")->assertExactJson(['data' => [
            ['id' => $first, 'prompt' => 'اسم الخريج؟', 'type' => 'text', 'required' => true],
        ]]);
        DB::table('products')->where('id', $sash)->update(['is_active' => false]);
        $this->getJson("$api/$sash/questions")->assertNotFound();

        $this->actingAs($admin)->put("$url/$sash", ['name' => 'وشاح', 'questions_present' => '1', 'detailed_questions_present' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty('product_questions');
        $this->assertDatabaseEmpty('product_detailed_questions');
    }

    public function test_public_accessories_catalog_lists_only_active_accessories_in_display_order(): void
    {
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_08_030000_add_main_image_to_products.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();

        Storage::fake('local');
        $path = UploadedFile::fake()->image('accessory.png')->store('test', 'local');
        $first = DB::table('products')->insertGetId(['name' => 'شرشوبة', 'product_type' => 'accessory', 'price' => 2, 'order_display' => 4]);
        $second = DB::table('products')->insertGetId(['name' => 'دبوس', 'product_type' => 'accessory', 'order_display' => 1, 'main_image_path' => $path]);
        $clothes = DB::table('products')->insertGetId(['name' => 'روب', 'product_type' => 'graduation_wear', 'main_image_path' => $path]);
        $inactive = DB::table('products')->insertGetId(['name' => 'غطاء', 'product_type' => 'accessory', 'is_active' => false, 'main_image_path' => $path]);
        $alternatePath = UploadedFile::fake()->image('alternate.jpg')->store('test', 'local');
        $color = DB::table('product_colors')->insertGetId([
            'product_id' => $second, 'name' => 'ذهبي', 'hex' => '#c0a449', 'image_path' => $path,
        ]);
        $withoutImages = DB::table('product_colors')->insertGetId(['product_id' => $second, 'name' => 'أزرق', 'hex' => '#0000ff']);
        $alternate = DB::table('product_color_images')->insertGetId(['product_color_id' => $color, 'path' => $alternatePath]);
        $primary = DB::table('product_color_images')->insertGetId(['product_color_id' => $color, 'path' => $path]);
        $gallery = DB::table('product_media')->insertGetId(['product_id' => $second, 'path' => $alternatePath, 'mime_type' => 'image/jpeg']);
        $video = DB::table('product_media')->insertGetId(['product_id' => $second, 'path' => 'test/video.mp4', 'mime_type' => 'video/mp4']);
        $general = DB::table('product_questions')->insertGetId([
            'product_id' => $second, 'prompt' => 'ما اسم الجامعة؟', 'position' => 1,
        ]);
        $optional = DB::table('product_detailed_questions')->insertGetId([
            'product_id' => $second, 'prompt' => 'أرفق الشعار', 'answer_type' => 'image',
            'is_required' => false, 'position' => 2,
        ]);
        $detailed = DB::table('product_detailed_questions')->insertGetId([
            'product_id' => $second, 'prompt' => 'أضف النص والشعار', 'answer_type' => 'both', 'is_required' => true,
            'position' => 1, 'illustration_path' => $path,
        ]);

        $url = '/api/v1/sashes/accessories';
        $illustration = "$url/$second/detailed-questions/$detailed/illustration";
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('data.0.image_url', "$url/$second/image")
            ->assertJsonPath('data.0.colors.0.name', 'ذهبي')
            ->assertJsonPath('data.0.colors.0.images.0.id', $primary)
            ->assertJsonPath('data.0.colors.0.images.0.url', "$url/$second/colors/$color/images/$primary")
            ->assertJsonPath('data.0.colors.0.images.1.id', $alternate)
            ->assertJsonPath('data.0.colors.1.images', [])
            ->assertJsonCount(1, 'data.0.gallery')
            ->assertJsonPath('data.0.gallery.0.url', "$url/$second/gallery/$gallery")
            ->assertJsonPath('data.0.questions.0.id', $general)
            ->assertJsonPath('data.0.questions.0.type', 'text')
            ->assertJsonPath('data.0.questions.0.required', true)
            ->assertJsonPath('data.0.detailed_questions.0.id', $detailed)
            ->assertJsonPath('data.0.detailed_questions.0.type', 'both')
            ->assertJsonPath('data.0.detailed_questions.0.required', true)
            ->assertJsonPath('data.0.detailed_questions.0.illustration_url', $illustration)
            ->assertJsonPath('data.0.detailed_questions.1.id', $optional)
            ->assertJsonPath('data.0.detailed_questions.1.type', 'image')
            ->assertJsonPath('data.0.detailed_questions.1.required', false)
            ->assertJsonPath('data.0.detailed_questions.1.illustration_url', null)
            ->assertJsonPath('data.1.questions', [])
            ->assertJsonPath('data.1.detailed_questions', [])
            ->assertJsonPath('data.0.price', null)
            ->assertJsonPath('data.1.id', $first)
            ->assertJsonPath('data.1.price', '2.00')
            ->assertJsonPath('data.1.image_url', null)
            ->assertJsonMissingPath('data.0.main_image_path')
            ->assertJsonMissingPath('data.0.colors.0.image_path')
            ->assertJsonMissingPath('data.0.colors.0.images.0.path')
            ->assertJsonMissingPath('data.0.detailed_questions.0.illustration_path');
        $this->get("$url/$second/image")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("$url/$clothes/image")->assertNotFound();
        $this->get("$url/$inactive/image")->assertNotFound();
        $this->get("$url/$second/colors/$color/images/$primary")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("$url/$second/colors/$withoutImages/images/$primary")->assertNotFound();
        $this->get("$url/$first/colors/$color/images/$primary")->assertNotFound();
        $this->get("$url/$second/gallery/$gallery")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("$url/$first/gallery/$gallery")->assertNotFound();
        $this->get("$url/$second/gallery/$video")->assertNotFound();
        $this->get($illustration)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("$url/$first/detailed-questions/$detailed/illustration")->assertNotFound();
        DB::table('products')->where('id', $second)->update(['is_active' => false]);
        $this->get("$url/$second/colors/$color/images/$primary")->assertNotFound();
        $this->get($illustration)->assertNotFound();
    }

    private function setupGraduationCatalog(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone');
            $table->string('password');
            $table->timestamps();
        });
        foreach (['2026_12_07_*', '2026_12_08_*', '2026_12_14_*', '2026_12_16_010000_add_graduation_customization.php'] as $pattern) {
            foreach (glob(database_path("migrations/$pattern")) as $file) {
                (require $file)->up();
            }
        }
        Storage::fake('local');
    }

    public function test_graduation_seed_and_product_configuration_are_stable_and_scoped(): void
    {
        $this->setupGraduationCatalog();
        $id = DB::table('products')->insertGetId(['name' => 'Custom', 'price' => 50, 'product_type' => 'graduation_wear', 'order_display' => 1]);
        $this->seed(\Database\Seeders\InventorySashesSeeder::class);
        $url = '/api/v1/sashes/graduation-wear';
        $response = $this->getJson($url.'?customization=1')->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.name', 'الوشاح')->assertJsonPath('data.0.price', '7.00')
            ->assertJsonPath('data.0.option_groups.1.values.1.price_delta', '4.00')
            ->assertJsonPath('data.1.detailed_questions.0.answer_type', 'number')
            ->assertJsonPath('data.2.extra_placement_price', '2.00')
            ->assertJsonPath('data.3.price', '10.00')
            ->assertJsonPath('data.4.id', $id)->assertJsonPath('data.4.price', '50.00');
        [$sash, $robe, $cap] = $response->json('data');
        $this->assertSame([true, true, true, false], array_column($cap['detailed_questions'], 'is_placement'));
        $this->assertSame([$cap['option_groups'][1]['values'][1]['id']], array_unique(array_column($cap['detailed_questions'], 'show_when_value_id')));
        $this->get($sash['image_url'])->assertOk();
        DB::table('product_colors')->where('id', $sash['colors'][1]['id'])->update(['hex' => '#1098ab']);
        $this->get($sash['colors'][1]['image_url'])->assertOk()->assertSee('#1098ab');
        $this->get($sash['colors'][1]['image_url'].'?trim=abcdef')->assertOk()->assertSee('#abcdef');
        $this->get("$url/{$robe['id']}/colors/{$sash['colors'][0]['id']}/image")->assertNotFound();
        $this->get($cap['option_groups'][0]['values'][1]['image_url'])->assertOk();
        DB::table('products')->where('id', $cap['id'])->update(['price' => 8, 'is_active' => false]);
        $this->get($cap['option_groups'][0]['values'][1]['image_url'])->assertNotFound();
        $this->seed(\Database\Seeders\InventorySashesSeeder::class);
        $this->assertDatabaseHas('products', ['id' => $cap['id'], 'price' => 8, 'is_active' => false]);
        $this->assertDatabaseCount('product_option_groups', 5);
        $this->assertDatabaseCount('products', 7);
    }

    public function test_admin_edits_option_prices_images_and_conditional_prompts_in_one_form(): void
    {
        $this->setupGraduationCatalog();
        $this->actingAs($this->createUser('admin', true));
        $url = '/inventory-sashes/products';
        $group = ['name' => 'التطريز', 'display' => 'choice', 'is_required' => 1, 'values' => [
            ['name' => 'سادة', 'is_default' => 1],
            ['name' => 'مطرز', 'price_delta' => 4, 'image' => UploadedFile::fake()->image('option.png')],
        ]];
        $question = ['prompt' => 'الجنب', 'answer_type' => 'text', 'show_when' => 'new-0-1', 'is_placement' => 1, 'is_required' => 0];
        $data = ['name' => 'طاقية', 'product_type' => 'graduation_wear', 'wear_kind' => 'cap', 'extra_placement_price' => 2];
        $invalid = $group;
        $invalid['values'][1]['is_default'] = 1;
        $this->post($url, $data + ['option_groups' => [$invalid]])->assertSessionHasErrors('option_groups.0.values.1');
        $this->assertDatabaseEmpty('products');
        $this->post($url, $data + ['option_groups' => [$group], 'detailed_questions' => [$question]])->assertSessionHasNoErrors();
        $cap = \App\Models\InventorySashes\Product::firstOrFail();
        $value = $cap->optionGroups->first()->values->last();
        $this->assertSame($value->id, $cap->detailedQuestions->first()->show_when_value_id);
        $this->get("$url/$cap->id/edit")->assertOk()->assertSee('option_groups[0][values][1][price_delta]');
        $this->get("$url/$cap->id")->assertOk()->assertSee('مطرز');
        $this->get("$url/$cap->id/options/$value->id/image")->assertOk();
        $this->post($url, $data + ['detailed_questions' => [['show_when' => "id-$value->id"] + $question]])->assertSessionHasErrors('detailed_questions.0.show_when');
        $group['id'] = $cap->optionGroups->first()->id;
        $group['values'][1] = ['id' => $value->id, 'name' => 'مطرز', 'price_delta' => '3.50'];
        $this->post($url, $data + ['option_groups' => [$group]])->assertSessionHasErrors('option_groups');
        $this->put("$url/$cap->id", $data + ['option_groups' => [$group]])->assertSessionHasNoErrors();
        $this->assertSame('3.50', $value->refresh()->price_delta);
        $this->put("$url/$cap->id", $data + ['option_groups_present' => 1, 'detailed_questions_present' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($value->image_path);
        $this->assertDatabaseEmpty('product_option_values');
    }

    public function test_public_graduation_wear_uses_the_product_main_image_and_display_order(): void
    {
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_030000_add_main_image_to_products.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();

        Storage::fake('local');
        $mainImage = UploadedFile::fake()->image('main.png')->store('test', 'local');
        $colorImage = UploadedFile::fake()->image('color.jpg')->store('test', 'local');
        $sash = DB::table('products')->insertGetId([
            'name' => 'وشاح', 'description' => 'وشاح مطرز', 'price' => 9.75, 'order_display' => 3,
            'product_type' => 'graduation_wear', 'main_image_path' => $mainImage,
        ]);
        $cap = DB::table('products')->insertGetId(['name' => 'قبعة', 'order_display' => 1, 'product_type' => 'graduation_wear']);
        DB::table('product_colors')->insert(['product_id' => $cap, 'name' => 'أحمر', 'hex' => '#ff0000', 'image_path' => $colorImage]);
        DB::table('product_colors')->insert(['product_id' => $sash, 'name' => 'أحمر', 'hex' => '#ff0000', 'image_path' => $colorImage]);
        $accessory = DB::table('products')->insertGetId(['name' => 'دبوس', 'product_type' => 'accessory', 'main_image_path' => $mainImage]);
        $inactive = DB::table('products')->insertGetId([
            'name' => 'روب', 'product_type' => 'graduation_wear', 'is_active' => false, 'main_image_path' => $mainImage,
        ]);

        $url = '/api/v1/sashes/graduation-wear';
        $this->getJson($url)->assertOk()->assertExactJson(['data' => [
            ['id' => $cap, 'name' => 'قبعة', 'description' => null, 'price' => null, 'image_url' => null],
            ['id' => $sash, 'name' => 'وشاح', 'description' => 'وشاح مطرز', 'price' => '9.75', 'image_url' => "$url/$sash/image"],
        ]]);
        $this->get("$url/$sash/image")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("$url/$cap/image")->assertNotFound();
        $this->get("$url/$accessory/image")->assertNotFound();
        $this->get("$url/$inactive/image")->assertNotFound();
    }

    public function test_admin_manages_multi_product_bundles_with_their_own_price_and_image(): void
    {
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_08_040000_create_sash_bundles.php'))->up();
        $disk = Storage::fake('local');
        $url = '/inventory-sashes/bundles';
        $this->actingAs($this->createUser('designer'))->get($url)->assertForbidden();
        $this->actingAs($this->createUser('admin', true));
        $sash = DB::table('products')->insertGetId(['name' => 'وشاح', 'price' => 20]);
        $cap = DB::table('products')->insertGetId(['name' => 'قبعة', 'price' => 5]);
        $gown = DB::table('products')->insertGetId(['name' => 'روب', 'price' => 40]);
        $data = ['name' => 'بكج التخرج', 'description' => 'وشاح وقبعة', 'price' => '18.75', 'products' => [$sash, $cap]];
        $this->get("$url/create")->assertOk()->assertSee('ابحث عن منتج');
        $this->post($url, $data)->assertSessionHasErrors('image');
        $this->post($url, $data + ['image' => UploadedFile::fake()->image('bundle.jpg')])->assertSessionHasNoErrors();
        $bundle = DB::table('sash_bundles')->sole();
        $show = "$url/$bundle->id";
        $this->get($url)->assertOk()->assertSee($data['name']);
        $this->get($show)->assertOk()->assertSee('18.75 د.أ')->assertSee('وشاح')->assertSee('قبعة');
        $this->get("$show/image")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("$show/edit")->assertOk()->assertSee('value="'.$cap.'" selected', false);
        $this->delete("/inventory-sashes/products/$sash")->assertSessionHasErrors('product');
        foreach ([[$cap], [$cap, $cap], [$cap, 999]] as $invalid) {
            $this->put($show, array_replace($data, ['products' => $invalid]))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('sash_bundle_products', 2);
        $data = array_replace($data, ['price' => '35.00', 'products' => [$cap, $gown], 'description' => 'قبعة وروب']);
        $this->put($show, $data)->assertRedirect($show);
        $disk->assertExists($bundle->image_path);
        $this->assertDatabaseMissing('sash_bundle_products', ['bundle_id' => $bundle->id, 'product_id' => $sash]);
        $this->get($show)->assertOk()->assertSee('35.00 د.أ')->assertSee('روب');
        $this->put($show, $data + ['image' => UploadedFile::fake()->image('bundle.png')])->assertRedirect($show);
        $newPath = DB::table('sash_bundles')->value('image_path');
        $disk->assertExists($newPath);
        $disk->assertMissing($bundle->image_path);
        $this->delete($show)->assertRedirect($url);
        $this->assertDatabaseEmpty('sash_bundles');
        $this->assertDatabaseEmpty('sash_bundle_products');
        $this->assertDatabaseCount('products', 3);
        $disk->assertMissing($newPath);
    }

    public function test_sash_categories_cover_existing_products_and_can_be_managed_from_the_workspace(): void
    {
        (require database_path('migrations/2026_12_07_010000_create_production_stages.php'))->up();
        (require database_path('migrations/2026_12_07_020000_create_sash_catalog.php'))->up();
        (require database_path('migrations/2026_12_07_030000_add_price_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_010000_add_display_settings_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_030000_add_main_image_to_products.php'))->up();
        (require database_path('migrations/2026_12_08_040000_create_sash_bundles.php'))->up();
        $legacy = DB::table('products')->insertGetId(['name' => 'قديم']);
        (require database_path('migrations/2026_12_08_020000_create_product_categories.php'))->up();
        (require database_path('migrations/2026_12_14_010000_create_product_colors.php'))->up();
        (require database_path('migrations/2026_12_14_030000_create_product_questions.php'))->up();
        (require database_path('migrations/2026_12_14_040000_add_detailed_questions_and_color_galleries.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_graduation_customization.php'))->up();
        (require database_path('migrations/2026_12_14_050000_add_type_to_products.php'))->up();
        $this->assertDatabaseHas('products', ['id' => $legacy, 'category_id' => 1]);
        $this->assertDatabaseHas('products', ['id' => $legacy, 'product_type' => null]);

        $categories = '/inventory-sashes/categories';
        $products = '/inventory-sashes/products';
        $this->actingAs($this->createUser('admin', true));
        $this->get("$categories/create")->assertOk();
        $this->post($categories, ['name' => 'تطريز'])->assertRedirect($categories);
        $id = DB::table('product_categories')->where('name', 'تطريز')->value('id');
        $this->get("$categories/$id/edit")->assertOk()->assertSee('تطريز');
        $this->put("$categories/$id", ['name' => 'تصاميم مطرزة'])->assertRedirect($categories);
        $this->post($products, ['product_type' => 'graduation_wear', 'name' => 'وشاح', 'category_id' => $id])->assertSessionHasNoErrors();
        $this->get($products)->assertOk()->assertSee('تصاميم مطرزة');
        $this->get($categories)->assertOk()->assertSee('تصاميم مطرزة');
        $this->delete("$categories/$id")->assertSessionHasErrors('category');
        $item = DB::table('products')->where('name', 'وشاح')->value('id');
        $this->put("$products/$item", ['name' => 'وشاح', 'category_id' => 123456])->assertSessionHasErrors('category_id');
        $this->put("$products/$item", ['name' => 'وشاح', 'category_id' => 1])->assertSessionHasNoErrors();
        $this->delete("$categories/$id")->assertRedirect($categories);
        $this->assertDatabaseMissing('product_categories', ['id' => $id]);
        $this->actingAs($this->createUser('designer'))->post($categories, ['name' => 'اختبار'])->assertForbidden();
    }

    public function test_guests_and_non_admin_roles_cannot_access_workspace_selector_or_inventory_sashes(): void
    {
        $this->get(route('workspace.select'))->assertRedirect(route('auth.login'));
        $this->get(route('inventory-sashes.dashboard'))->assertRedirect(route('auth.login'));

        foreach ([User::ROLE_DESIGNER, User::ROLE_SUPERVISOR, User::ROLE_PRINTER] as $role) {
            $user = $this->createUser($role, false);

            $this->actingAs($user)
                ->get(route('workspace.select'))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('inventory-sashes.dashboard'))
                ->assertForbidden();
        }
    }
}
