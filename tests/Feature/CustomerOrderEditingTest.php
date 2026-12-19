<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderEditEvent;
use App\Models\User;
use App\Services\CustomerOrderEditing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class CustomerOrderEditingTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
        Schema::create('discount_codes', function ($table) {
            $table->id();
            $table->boolean('is_group')->default(false);
            $table->string('discount_type')->nullable();
            $table->decimal('discount_value', 10, 2)->nullable();
            $table->string('user_phone_number')->nullable();
            $table->string('delivery_number_two')->nullable();
            $table->unsignedBigInteger('university_id')->nullable();
        });
        Schema::create('plans', function ($table) {
            $table->id();
            $table->string('title');
            $table->unsignedInteger('min_orders');
            $table->decimal('discount_price', 10, 2);
        });
        (require database_path('migrations/2026_12_05_120000_add_display_order_to_book_decorations.php'))->up();
        Schema::table('book_designs', function ($table) {
            $table->softDeletes();
            $table->boolean('is_uploaded_by_user')->default(false);
            $table->string('image')->nullable();
        });
        foreach (CustomerOrderEditing::FIELDS as $field) {
            if (! Schema::hasColumn('orders', $field)) Schema::table('orders', fn ($table) => $table->text($field)->nullable());
        }
        Schema::table('orders', function ($table) {
            $table->unsignedBigInteger('discount_code_id')->nullable();
            $table->boolean('designer_done')->default(false);
            $table->timestamp('designer_done_at')->nullable();
            $table->decimal('designer_commission', 10, 2)->nullable();
        });
        foreach (['book_type_colors', 'diplomas', 'diploma_majors', 'governorates', 'cities', 'areas'] as $name) {
            Schema::create($name, function ($table) {
                $table->id(); $table->string('name')->nullable();
                foreach (['book_type_id', 'diploma_id', 'governorate_id', 'city_id'] as $field) $table->unsignedBigInteger($field)->nullable();
            });
        }
        DB::table('page_options')->insert([['pages' => 100, 'extra_price' => 0], ['pages' => 200, 'extra_price' => 2]]);
        Schema::create('svgs', function ($table) { $table->id(); $table->string('title'); });
        (require database_path('migrations/2026_12_05_130000_add_display_order_to_svgs.php'))->up();
        Storage::fake('public'); Storage::fake('local');
    }

    private ?string $customerToken = null;

    private function checkoutData(array $extra = []): array
    {
        return $extra + [
            'book_type_id' => 1, 'book_design_id' => 1, 'user_gender' => 'female', 'user_type' => 'university',
            'username_ar' => 'ليان', 'username_en' => 'Layan', 'user_phone_number' => '0791234567',
            'is_sponge' => false, 'pages_number' => 100, 'gift_type' => 'none', 'delivery_target' => 'university',
            'delivery_university_id' => 1, 'delivery_number_one' => '0791234567', 'university_id' => 1, 'university_major_id' => 1,
        ];
    }

    private function checkout(array $extra = []): Order
    {
        $response = $this->postJson('/api/v1/orders', $this->checkoutData($extra))->assertCreated();
        Auth::forgetGuards();
        $this->customerToken = $response->json('customer_token') ?: $this->customerToken;
        $this->withHeader('Authorization', 'Bearer '.$this->customerToken);
        return Order::findOrFail($response->json('order.id'));
    }

    private function payload(Order $order, array $extra = []): array
    {
        return array_merge(['version' => app(CustomerOrderEditing::class)->version($order->fresh()),
            'expected_total' => 13, 'expected_base_price' => 13], $extra);
    }

    public function test_the_book_quote_length_limit_is_explained_in_arabic_at_checkout_and_during_editing(): void
    {
        $quote = str_repeat('ع', 254).'🎓';
        $overlengthQuote = $quote.'ب';
        $message = 'عبارة الدفتر لازم تكون 255 حرف أو أقل.';

        $this->postJson('/api/v1/orders', $this->checkoutData(['svg_title' => $overlengthQuote]))
            ->assertUnprocessable()->assertJsonPath('errors.svg_title.0', $message);
        $this->assertDatabaseCount('orders', 0);

        $order = $this->checkout(['svg_title' => $quote]);
        $this->assertSame($quote, $order->svg_title);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order, ['svg_title' => $overlengthQuote]))
            ->assertUnprocessable()->assertJsonPath('errors.svg_title.0', $message);
    }

    public function test_customer_can_quote_and_save_changes_to_a_long_decoration_note(): void
    {
        $order = $this->checkout();
        $endpoint = '/api/v1/customer/orders/'.$order->id;
        $note = str_repeat("الزخرفة على طرف الصفحة\n", 30).'النهاية';
        $payload = $this->payload($order, ['decoration_note' => $note]);

        $this->postJson($endpoint.'/quote', $payload)->assertOk();
        $this->patchJson($endpoint, $payload)->assertOk();
        $this->assertSame($note, $order->fresh()->decoration_note);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('order.edit_data.decoration_note', $note);
    }

    public function test_migration_locks_existing_orders_and_new_checkout_opens_editing(): void
    {
        $migration = require database_path('migrations/2026_12_04_060000_add_customer_order_editing.php');
        $migration->down();
        $old = Order::create(['status' => 'preparing']);
        $migration->up();
        $this->assertFalse($old->fresh()->customer_edit_enabled);
        $new = $this->checkout();
        $this->assertTrue($new->customer_edit_enabled);
        $this->getJson('/api/v1/customer/orders/'.$new->id)->assertOk()->assertJsonPath('order.customer_edit_enabled', true);
    }

    public function test_customer_can_quote_edit_and_update_invoice_without_changing_order_identity_or_status(): void
    {
        $order = $this->checkout();
        $this->getJson('/api/v1/customer/orders/'.$order->id.'?checkout=1')->assertOk()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.edit_checkout.customer.name', 'ليان')
            ->assertJsonPath('order.edit_checkout.product.id', 1)
            ->assertJsonPath('order.edit_checkout.design.id', 1)
            ->assertJsonPath('order.edit_data.pages_number', 100);
        $payload = $this->payload($order, ['pages_number' => 200, 'username_ar' => 'ليان المعدّل',
            'status' => 'Received', 'customer_id' => 999, 'customer_edit_enabled' => false, 'final_price' => 0]);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $payload)->assertOk()->assertJsonPath('total', 15);
        $this->patchJson('/api/v1/customer/orders/'.$order->id, array_merge($payload, ['expected_total' => 15, 'expected_base_price' => 15]))->assertOk();
        $saved = $order->fresh();
        $this->assertSame(1, Order::count());
        $this->assertSame($order->customer_id, $saved->customer_id);
        $this->assertSame('new_order', $saved->status);
        $this->assertSame('ليان المعدّل', $saved->username_ar);
        $this->assertEquals(15, $saved->final_price_with_discount);
        $this->assertTrue($saved->customer_edit_enabled);
        $event = OrderEditEvent::firstOrFail();
        $this->assertEquals(['before' => 100, 'after' => 200], $event->changes['pages_number']);
        $this->assertNotNull($saved->customer_edited_at);
        $links = $this->getJson('/api/v1/customer/orders/'.$order->id.'/invoice')->assertOk();
        $this->get($links->json('preview'))->assertOk()->assertSee('ليان المعدّل')->assertSee('15.00');
        // Reusing the old editor cannot overwrite the just-saved order.
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $payload)->assertConflict();
    }

    public function test_group_order_keeps_its_delivery_details_when_the_customer_edits_other_fields(): void
    {
        DB::table('plans')->insert(['title' => 'Group', 'min_orders' => 1, 'discount_price' => 2]);
        $codeId = DB::table('discount_codes')->insertGetId([
            'is_group' => true, 'university_id' => 1,
            'user_phone_number' => '0791234567', 'delivery_number_two' => '0781234567',
        ]);
        $order = $this->checkout(['discount_code_id' => $codeId, 'delivery_number_two' => '0781234567']);

        $deliveryChanges = [
            'delivery_target' => 'home',
            'delivery_university_id' => null,
            'governorate_id' => 999,
            'city_id' => 999,
            'area_id' => 999,
            'delivery_number_one' => '0771234567',
            'delivery_number_two' => null,
        ];
        $deliveryFields = array_keys($deliveryChanges);
        $originalDelivery = $order->only($deliveryFields);
        $payload = $this->payload($order, $deliveryChanges + [
            'pages_number' => 200, 'expected_base_price' => 15, 'expected_total' => 13,
        ]);
        $endpoint = '/api/v1/customer/orders/'.$order->id;

        $this->postJson($endpoint.'/quote', $payload)->assertOk()->assertJsonPath('total', 13);
        $this->patchJson($endpoint, $payload)->assertOk();

        $order->refresh();
        $this->assertSame($originalDelivery, $order->only($deliveryFields));
        $this->assertEquals(200, $order->pages_number);
        $this->assertEquals(13, $order->final_price_with_discount);
        $this->assertSame([], array_intersect($deliveryFields, array_keys(OrderEditEvent::firstOrFail()->changes)));
    }

    public function test_individual_discount_order_allows_the_customer_to_edit_delivery_phones(): void
    {
        $codeId = DB::table('discount_codes')->insertGetId(['discount_type' => 'byJd', 'discount_value' => 1]);
        $order = $this->checkout(['discount_code_id' => $codeId]);
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, [
            'delivery_number_one' => '0771234567',
            'delivery_number_two' => '0781234567',
            'expected_total' => 12,
        ]))->assertOk();

        $order->refresh();
        $this->assertSame('0771234567', $order->delivery_number_one);
        $this->assertSame('0781234567', $order->delivery_number_two);
    }

    public function test_admin_can_close_and_reopen_editing_and_stale_customer_cannot_save(): void
    {
        $order = $this->checkout();
        $stale = $this->payload($order, ['username_ar' => 'تعديل قديم']);
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $this->patch(route('orders.customerEditing', $order->id), ['enabled' => false, 'version' => $stale['version']])->assertRedirect();
        Auth::forgetGuards();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $stale)->assertConflict();
        $this->assertSame('ليان', $order->fresh()->username_ar);
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $this->patch(route('orders.customerEditing', $order->id), ['enabled' => true, 'version' => app(CustomerOrderEditing::class)->version($order->fresh())])->assertRedirect();
        Auth::forgetGuards();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $stale)->assertConflict();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, ['username_ar' => 'تعديل جديد']))->assertOk();
        $this->assertSame(['editing_closed', 'editing_opened', 'customer_updated'], OrderEditEvent::orderBy('id')->pluck('action')->all());
    }

    public function test_staff_changes_invalidate_an_open_editor_and_stale_admin_toggle(): void
    {
        $order = $this->checkout();
        $stale = $this->payload($order);
        $order->update(['status' => 'preparing']);
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $stale)->assertConflict();
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Supervisor', 'role' => User::ROLE_SUPERVISOR]));
        $this->patchJson(route('orders.customerEditing', $order->id), ['enabled' => false, 'version' => $stale['version']])->assertConflict();
        $this->patch(route('orders.customerEditing', $order->id), ['enabled' => false, 'version' => app(CustomerOrderEditing::class)->version($order->fresh())])->assertRedirect();
    }

    public function test_approving_an_order_closes_customer_editing_and_invalidates_open_forms(): void
    {
        $order = $this->checkout();
        $stale = $this->payload($order);
        $staff = (new User)->forceFill(['id' => 7, 'name' => 'Supervisor', 'role' => User::ROLE_SUPERVISOR]);
        $this->actingAs($staff)->postJson(route('orders.updateStatus'), [
            'id' => $order->id, 'status' => Order::STATUS_COMPLETED,
        ])->assertOk()->assertJsonPath('status', Order::STATUS_COMPLETED);

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertFalse($order->customer_edit_enabled);
        $this->assertSame(1, (int) $order->customer_edit_version);
        $this->assertTrue($order->designer_done);
        $this->assertNotNull($order->designer_done_at);
        $this->assertDatabaseHas('order_edit_events', [
            'order_id' => $order->id, 'user_id' => 7, 'action' => 'editing_closed',
        ]);

        Auth::forgetGuards();
        $endpoint = '/api/v1/customer/orders/'.$order->id;
        $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('order.customer_edit_enabled', false)
            ->assertJsonPath('order.edit_data', null);
        $this->postJson($endpoint.'/quote', $stale)->assertConflict();
        $this->patchJson($endpoint, $this->payload($order, ['note' => 'New note']))->assertConflict();
        $this->getJson($endpoint.'/edit-options')->assertConflict();
        $this->postJson($endpoint.'/images', [])->assertConflict();
    }

    public function test_bulk_approval_closes_editing_only_for_selected_open_orders(): void
    {
        $first = $this->checkout();
        $second = $this->checkout();
        $locked = Order::create(['status' => Order::STATUS_NEW_ORDER, 'customer_edit_enabled' => false]);
        $untouched = Order::create(['status' => Order::STATUS_NEW_ORDER, 'customer_edit_enabled' => true]);
        $staff = (new User)->forceFill(['id' => 8, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]);

        $this->actingAs($staff)->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => [$untouched->id], 'status' => Order::STATUS_NEEDS_MODIFICATION,
        ])->assertOk();
        $approval = ['order_ids' => [$first->id, $second->id, $locked->id], 'status' => Order::STATUS_COMPLETED];
        $this->postJson(route('orders.bulkUpdateStatus'), $approval)->assertOk();
        $this->postJson(route('orders.bulkUpdateStatus'), $approval)->assertOk();

        foreach ([$first, $second, $locked] as $order) {
            $order->refresh();
            $this->assertSame(Order::STATUS_COMPLETED, $order->status);
            $this->assertFalse($order->customer_edit_enabled);
        }
        $this->assertTrue($untouched->refresh()->customer_edit_enabled);
        $this->assertSame(0, (int) $locked->customer_edit_version);
        $this->assertSame(1, (int) $first->customer_edit_version);
        $this->assertSame(1, (int) $second->customer_edit_version);
        $this->assertSame(2, OrderEditEvent::where('action', 'editing_closed')->count());
    }

    public function test_other_customers_and_unprivileged_staff_cannot_modify_an_order(): void
    {
        $order = $this->checkout();
        $payload = $this->payload($order);
        $other = Customer::create(['name' => 'Other', 'phone' => '0781234567', 'password' => 'password']);
        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$other->createToken('customer', ['customer'])->plainTextToken);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $payload)->assertNotFound();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $payload)->assertNotFound();
        $this->getJson('/api/v1/customer/orders/'.$order->id.'/edit-options')->assertNotFound();
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/images', [])->assertNotFound();
        $this->actingAs((new User)->forceFill(['id' => 2, 'name' => 'Designer', 'role' => User::ROLE_DESIGNER]));
        $this->patchJson(route('orders.customerEditing', $order->id), ['enabled' => false, 'version' => $payload['version']])->assertForbidden();
        $this->assertTrue($order->fresh()->customer_edit_enabled);
    }

    public function test_changed_price_requires_review_and_invalid_relationships_are_rejected(): void
    {
        $order = $this->checkout();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, ['pages_number' => 200]))->assertUnprocessable()->assertJsonValidationErrors('expected_total');
        $this->assertEquals(100, $order->fresh()->pages_number);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order, ['pages_number' => -10]))->assertUnprocessable();
        DB::table('book_type_colors')->insert(['id' => 1, 'book_type_id' => 99]);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order, ['book_color_id' => 1]))->assertUnprocessable();
        $this->assertSame(0, OrderEditEvent::count());
    }

    public function test_a_design_requiring_images_cannot_be_saved_without_images(): void
    {
        $order = $this->checkout();
        Schema::table('book_designs', fn ($table) => $table->boolean('is_image_required')->default(false));
        DB::table('book_designs')->where('id', 1)->update(['is_image_required' => true]);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order))->assertUnprocessable()->assertJsonValidationErrors('images');
    }

    public function test_edit_options_show_catalog_previews_and_current_quote_without_exposing_other_private_designs(): void
    {
        $order = $this->checkout();
        DB::table('book_types')->where('id', 1)->update(['image' => 'https://blackbook-forgraduation.com/storage/book_types/book.png']);
        DB::table('book_designs')->where('id', 1)->update(['image' => 'storage/book_designs/design.png']);
        DB::table('book_designs')->insert(['id' => 2, 'is_uploaded_by_user' => true, 'image' => 'storage/book_designs/private.png']);
        DB::table('book_decorations')->insert(['id' => 2, 'order_display' => 1]);
        DB::table('svgs')->insert(['id' => 1, 'title' => 'الحمد لله']);
        DB::table('svgs')->insert(['id' => 2, 'title' => 'عبارة أولى', 'order_display' => 1]);
        $this->getJson('https://admin.blackbook-forgraduation.com/api/v1/customer/orders/'.$order->id.'/edit-options')
            ->assertOk()->assertJsonPath('products.0.image_url', 'https://admin.blackbook-forgraduation.com/storage/book_types/book.png')
            ->assertJsonPath('designs.0.image_url', 'https://admin.blackbook-forgraduation.com/storage/book_designs/design.png')
            ->assertJsonCount(1, 'designs')
            ->assertJsonPath('quotes.0.label', 'عبارة أولى')->assertJsonPath('quotes.1.label', 'الحمد لله')
            ->assertJsonPath('decorations.0.id', 2)->assertJsonPath('decorations.1.id', 1);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order, ['book_design_id' => 2]))
            ->assertUnprocessable()->assertJsonValidationErrors('book_design_id');
    }

    public function test_locked_and_deleted_orders_reject_quotes_uploads_and_updates(): void
    {
        $order = $this->checkout();
        $order->update(['customer_edit_enabled' => false]);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order))->assertConflict();
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/images', [])->assertConflict();
        $this->getJson('/api/v1/customer/orders/'.$order->id)->assertOk()->assertJsonPath('order.edit_data', null);
        $order->delete();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order))->assertNotFound();
    }

    public function test_admin_history_renders_escaped_customer_changes_and_toggle(): void
    {
        $order = $this->checkout();
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, ['note' => '<script>alert(1)</script>']))->assertOk();
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $html = view('admin.order.customer-editing', ['order' => $order->fresh()])->render();
        $this->assertStringContainsString('إيقاف تعديل العميل', $html);
        $this->assertStringContainsString('عدّل العميل هذا الطلب', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_image_replacements_require_ownership_and_preserve_original_bytes(): void
    {
        $order = $this->checkout();
        $foreign = \App\Models\UserImage::create(['image_path' => 'foreign.png']);
        $this->postJson('/api/v1/customer/orders/'.$order->id.'/quote', $this->payload($order, ['front_image_id' => $foreign->id]))->assertUnprocessable();
        $file = UploadedFile::fake()->image('photo.png', 1200, 800);
        $bytes = file_get_contents($file->getPathname());
        $upload = $this->postJson('/api/v1/customer/orders/'.$order->id.'/images', ['image' => $file])->assertCreated();
        $image = \App\Models\UserImage::findOrFail($upload->json('id'));
        $this->assertEquals($order->customer_id, $image->customer_id);
        $this->assertSame($bytes, Storage::disk('public')->get('user_images/'.$image->image_path));
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, ['front_image_id' => $image->id]))->assertOk();
        $this->assertEquals($image->id, $order->fresh()->front_image_id);
        $this->getJson('/api/v1/customer/orders/'.$order->id.'?checkout=1')->assertOk()
            ->assertJsonPath('order.edit_data.front_image_id', fn ($id) => (int) $id === $image->id)
            ->assertJsonPath('order.images.0.url', $upload->json('url'));
        $this->getJson('/api/v1/customer/orders/'.$order->id.'/edit-options')->assertOk()->assertJsonCount(1, 'products');
    }

    public function test_private_uploads_can_be_replaced_and_retained_but_not_reused_from_another_order(): void
    {
        $order = $this->checkout();
        $uploadToken = 'b6303882-5526-45c3-b1b4-b51147989554';
        $upload = $this->postJson('/api/v1/custom-designs', ['purpose' => 'gift', 'upload_token' => $uploadToken,
            'file' => UploadedFile::fake()->image('gift.png')])->assertCreated();
        $patch = ['gift_type' => 'custom', 'custom_gift_upload_id' => $upload->json('data.id'),
            'design_upload_token' => $uploadToken, 'expected_total' => 16, 'expected_base_price' => 16];
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, $patch))->assertOk();
        $this->assertNotNull(\App\Models\CustomDesignUpload::find($upload->json('data.id'))->claimed_at);
        $this->patchJson('/api/v1/customer/orders/'.$order->id, $this->payload($order, ['username_ar' => 'اسم جديد', 'expected_total' => 16, 'expected_base_price' => 16]))->assertOk();
        $otherOrder = $this->checkout();
        $this->patchJson('/api/v1/customer/orders/'.$otherOrder->id, $this->payload($otherOrder, $patch))->assertUnprocessable();
        $this->assertNull($otherOrder->fresh()->custom_gift_upload_id);
    }
}
