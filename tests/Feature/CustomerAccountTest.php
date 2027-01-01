<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\CustomerPhone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
        Schema::create('workshop_orders', function ($table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at');
            $table->string('status')->default('collect');
            $table->boolean('is_group')->default(false);
            $table->unsignedInteger('subtotal_cents')->default(1100);
            $table->unsignedInteger('discount_cents')->default(100);
        });
        (require database_path('migrations/2027_01_01_180000_link_workshop_orders_to_customers.php'))->up();
        foreach (['book_designs', 'book_decorations', 'universities', 'majors'] as $table) {
            Schema::table($table, fn ($blueprint) => $blueprint->softDeletes());
        }
    }

    public function test_books_and_wear_share_one_paginated_timeline_even_with_identical_ids(): void
    {
        $created = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $this->token($created->json('customer_token'));
        $book = Order::firstOrFail();
        Schema::create('products', function ($table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('workshop_lines', function ($table) {
            $table->unsignedBigInteger('id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_cents');
        });
        DB::table('products')->insert(['id' => 1, 'name' => 'وشاح']);
        for ($i = 0; $i < 12; $i++) {
            $id = $book->id + $i;
            DB::table('workshop_orders')->insert(['id' => $id, 'customer_id' => $book->customer_id,
                'created_at' => $book->created_at->addMinutes($i + 1)]);
            DB::table('workshop_lines')->insert(['id' => $id, 'order_id' => $id, 'product_id' => 1, 'quantity' => 1, 'unit_cents' => 1100]);
        }
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonCount(12, 'data')
            ->assertJsonPath('total', 13)->assertJsonPath('data.0.id', $book->id + 11)
            ->assertJsonPath('data.11.ref', 'wear-'.$book->id)->assertJsonPath('data.11.total', 10);
        $this->getJson('/api/v1/customer/orders?page=2')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $book->id)->assertJsonMissingPath('data.0.ref');
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'book_type_id' => 1, 'book_design_id' => 1, 'user_gender' => 'female',
            'user_type' => 'university', 'username_ar' => 'ليان', 'username_en' => 'Layan',
            'user_phone_number' => '0791234567', 'is_sponge' => false, 'pages_number' => 100,
            'gift_type' => 'none', 'delivery_target' => 'university', 'delivery_university_id' => 1,
            'delivery_number_one' => '0791234567', 'university_id' => 1, 'university_major_id' => 1,
            'submission_key' => '3354a401-85ed-4568-b5e7-5e151b88d046',
        ], $extra);
    }

    private function token(?string $token): void
    {
        Auth::forgetGuards();
        $this->withHeader('Authorization', $token ? 'Bearer '.$token : '');
    }

    public function test_order_images_use_the_api_host_instead_of_the_storefront_asset_host(): void
    {
        config(['app.asset_url' => 'https://blackbook-forgraduation.com']);
        (new \ReflectionProperty(app('url'), 'assetRoot'))->setValue(app('url'), 'https://blackbook-forgraduation.com');
        $created = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $paths = ['one.png', 'user_images/two.png', '/storage/user_images/three.png',
            'https://blackbook-forgraduation.com/storage/user_images/four.png',
            'https://admin.blackbook-forgraduation.com/storage/user_images/five.png'];
        $imageIds = array_map(fn ($path) => \App\Models\UserImage::create(['image_path' => $path])->id, $paths);
        $order = Order::findOrFail($created->json('order.id'));
        $order->update(['back_image_ids' => $imageIds]);
        $this->token($created->json('customer_token'));
        $result = $this->getJson('https://admin.blackbook-forgraduation.com/api/v1/customer/orders/'.$order->id)
            ->assertOk()->assertJsonCount(5, 'order.images');
        foreach (['one', 'two', 'three', 'four', 'five'] as $index => $name) {
            $result->assertJsonPath('order.images.'.$index.'.url', 'https://admin.blackbook-forgraduation.com/storage/user_images/'.$name.'.png');
        }
    }

    public function test_first_checkout_creates_customer_and_logs_in_without_duplicate_orders(): void
    {
        $response = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $customer = Customer::firstOrFail();
        $this->assertTrue(Hash::check('0791234567', $customer->password));
        $this->assertNotSame('0791234567', $customer->password);
        $response->assertJsonMissingPath('customer.password');
        $this->assertEquals($customer->id, Order::firstOrFail()->customer_id);
        $this->token($response->json('customer_token'));
        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonPath('customer.phone', '0791234567');
        $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $this->assertSame(1, Order::count());
        $this->assertSame(1, Customer::count());
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/customer/orders/'.Order::first()->id)->assertOk()->assertJsonMissingPath('order.designer_commission');
    }

    public function test_international_checkout_phone_can_be_used_to_access_the_same_customer_account(): void
    {
        $created = $this->postJson('/api/v1/orders', $this->payload([
            'customer_name' => 'ليان',
            'customer_phone' => '+966 ٥٠ ١٢٣ ٤٥٦٧',
        ]))->assertCreated()->assertJsonPath('customer.phone', '+966501234567');

        $login = $this->postJson('/api/v1/customer/login', [
            'phone' => '00966 501234567',
            'password' => '+966501234567',
        ])->assertOk()->assertJsonPath('customer.phone', '+966501234567');

        $this->token($login->json('customer_token'));
        $this->getJson('/api/v1/customer/orders')->assertOk()
            ->assertJsonPath('data.0.id', $created->json('order.id'));
        $this->assertSame(1, Customer::count());
    }

    public function test_checkout_name_and_phone_can_be_used_to_access_the_customer_account(): void
    {
        $created = $this->postJson('/api/v1/orders', $this->payload([
            'customer_name' => 'أمل  محمد',
            'customer_phone' => '0781234567',
        ]))->assertCreated();

        $this->postJson('/api/v1/customer/login', ['name' => 'ليان', 'phone' => '0781234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/customer/login', ['phone' => '0781234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $login = $this->postJson('/api/v1/customer/login', ['name' => 'أمل محمد', 'phone' => '+٩٦٢ ٧٨ ١٢٣ ٤٥٦٧'])
            ->assertOk()->assertJsonPath('customer.id', $created->json('customer.id'));

        $this->token($login->json('customer_token'));
        $this->getJson('/api/v1/customer/orders')->assertOk()
            ->assertJsonPath('data.0.id', $created->json('order.id'));
    }

    public function test_changed_password_cannot_be_bypassed_via_login_or_checkout(): void
    {
        $created = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $oldToken = $created->json('customer_token');
        $login = $this->postJson('/api/v1/customer/login', ['phone' => '+962791234567', 'password' => '0791234567'])->assertOk();
        $this->token($login->json('customer_token'));
        $this->putJson('/api/v1/customer/password', ['current_password' => 'wrong', 'password' => 'new-secret', 'password_confirmation' => 'new-secret'])->assertUnprocessable();
        $this->putJson('/api/v1/customer/password', ['current_password' => '0791234567', 'password' => 'new-secret', 'password_confirmation' => 'new-secret'])->assertOk();
        $this->token($oldToken);
        $this->getJson('/api/v1/customer/profile')->assertUnauthorized();
        $this->token(null);
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/customer/login', ['name' => 'ليان', 'phone' => '0791234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/customer/login', ['phone' => '0791234567', 'password' => '0791234567'])->assertUnprocessable();
        $this->postJson('/api/v1/customer/login', ['phone' => '0791234567', 'password' => 'new-secret'])->assertOk();
        $this->postJson('/api/v1/orders', $this->payload(['submission_key' => null]))->assertUnprocessable()->assertJsonValidationErrors('customer_password');
        $this->assertSame(1, Order::count());
        $next = $this->postJson('/api/v1/orders', $this->payload(['submission_key' => null, 'customer_password' => 'new-secret']))->assertCreated();
        $this->assertSame(1, Customer::count());
        $this->assertSame(2, Order::count());
        $this->token($next->json('customer_token'));
        $this->putJson('/api/v1/customer/profile', ['name' => 'اسم جديد', 'phone' => '0780000000', 'password' => 'injected'])->assertOk();
        $this->assertSame('0791234567', Customer::first()->phone);
        $this->assertTrue(Hash::check('new-secret', Customer::first()->password));
        $this->postJson('/api/v1/customer/logout')->assertNoContent();
        $this->token($next->json('customer_token'));
        $this->getJson('/api/v1/customer/profile')->assertUnauthorized();
    }

    public function test_checkout_links_the_customer_separately_from_graduate_and_delivery_details(): void
    {
        $payload = $this->payload([
            'customer_name' => 'أمل',
            'customer_phone' => '+٩٦٢ ٧٨ ١٢٣ ٤٥٦٧',
            'delivery_number_one' => '0771234567',
        ]);
        $created = $this->postJson('/api/v1/orders', $payload)->assertCreated()
            ->assertJsonPath('customer.name', 'أمل')
            ->assertJsonPath('customer.phone', '0781234567')
            ->assertJsonPath('order.username_ar', 'ليان')
            ->assertJsonPath('order.user_phone_number', '0791234567')
            ->assertJsonPath('order.delivery_number_one', '0771234567');
        $orderId = $created->json('order.id');
        $this->assertEquals($created->json('customer.id'), Order::findOrFail($orderId)->customer_id);
        $this->token($created->json('customer_token'));
        $this->getJson('/api/v1/customer/orders/'.$orderId)->assertOk();
        $this->postJson('/api/v1/orders', $payload)->assertCreated()
            ->assertJsonPath('order.id', $orderId);
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, Order::count());
    }

    public function test_an_explicit_checkout_phone_requires_its_own_account_credentials(): void
    {
        $first = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $this->token($first->json('customer_token'));
        $other = Customer::create([
            'name' => 'صاحب الحساب',
            'phone' => '0781234567',
            'password' => Hash::make('other-secret'),
            'password_changed_at' => now(),
        ]);
        $payload = $this->payload(['customer_name' => 'العميل', 'customer_phone' => $other->phone]);

        $this->postJson('/api/v1/orders', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('customer_password');
        $this->assertSame(1, Order::count());

        $second = $this->postJson('/api/v1/orders', $payload + ['customer_password' => 'other-secret'])
            ->assertCreated()->assertJsonPath('customer.id', $other->id);
        $this->assertEquals($other->id, Order::findOrFail($second->json('order.id'))->customer_id);
        $this->assertSame(2, Customer::count());
        $this->token($second->json('customer_token'));
        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonPath('customer.id', $other->id);
    }

    public function test_incomplete_or_invalid_explicit_identity_does_not_create_an_order(): void
    {
        $this->postJson('/api/v1/orders', $this->payload(['customer_name' => 'أمل']))
            ->assertUnprocessable()->assertJsonValidationErrors('customer_phone');
        $this->postJson('/api/v1/orders', $this->payload(['customer_phone' => '0781234567']))
            ->assertUnprocessable()->assertJsonValidationErrors('customer_name');
        $this->postJson('/api/v1/orders', $this->payload(['customer_name' => 'أمل', 'customer_phone' => 'bad']))
            ->assertUnprocessable()->assertJsonValidationErrors('customer_phone');
        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Order::count());
    }

    public function test_customers_only_see_their_own_orders_and_invoice_links_expire(): void
    {
        $first = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $id = $first->json('order.id');
        $second = $this->postJson('/api/v1/orders', $this->payload(['user_phone_number' => '0781234567']))->assertCreated();
        $this->token($second->json('customer_token'));
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/customer/orders/'.$id)->assertNotFound();
        $this->getJson('/api/v1/customer/orders/'.$id.'/invoice')->assertNotFound();
        $this->get('/api/v1/orders/'.$id.'/pdf')->assertNotFound();
        $this->token($first->json('customer_token'));
        $links = $this->getJson('/api/v1/customer/orders/'.$id.'/invoice')->assertOk();
        $this->token(null);
        $this->get('/api/v1/orders/'.$id.'/image')->assertNotFound();
        $this->get($links->json('pdf'))->assertOk()->assertSee('invoice-download.js');
        $this->get($links->json('image'))->assertOk();
        $this->travel(11)->minutes();
        $this->get($links->json('pdf'))->assertNotFound();
    }

    public function test_an_authenticated_customer_can_order_for_another_person_without_changing_account(): void
    {
        $first = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $this->token($first->json('customer_token'));
        $this->postJson('/api/v1/orders', $this->payload(['submission_key' => null, 'username_ar' => 'أحمد', 'user_phone_number' => '0781234567']))->assertCreated();
        $this->assertSame(1, Customer::count());
        $this->assertSame('ليان', Customer::first()->name);
        $this->assertSame(2, Customer::first()->orders()->count());
    }

    public function test_historical_linking_is_previewed_and_preserves_changed_passwords(): void
    {
        $customer = Customer::create(['name' => 'Existing', 'phone' => '0791234567', 'password' => Hash::make('existing-secret'), 'password_changed_at' => now()]);
        $valid = Order::create(['user_phone_number' => '+962791234567', 'username_ar' => 'طلب قديم']);
        $invalid = Order::create(['user_phone_number' => 'invalid']);
        $this->artisan('customers:link-orders')->assertSuccessful();
        $this->assertNull($valid->fresh()->customer_id);
        $this->artisan('customers:link-orders', ['--apply' => true])->assertSuccessful();
        $this->assertEquals($customer->id, $valid->fresh()->customer_id);
        $this->assertNull($invalid->fresh()->customer_id);
        $this->assertTrue(Hash::check('existing-secret', $customer->fresh()->password));
        $this->artisan('customers:link-orders', ['--apply' => true])->assertSuccessful();
        $this->assertSame(1, Customer::count());
    }

    public function test_embedded_invoice_is_signed_for_the_parent_origin_and_has_no_auto_download(): void
    {
        $created = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $id = $created->json('order.id');
        $this->token($created->json('customer_token'));
        $endpoint = '/api/v1/customer/orders/'.$id.'/invoice';
        $links = $this->getJson($endpoint.'?parent_origin='.urlencode('https://shop.example'))->assertOk();
        $this->getJson($endpoint.'?parent_origin='.urlencode('javascript:alert(1)'))->assertUnprocessable();
        $this->token(null);
        $url = $links->json('embed');
        $this->get($url)->assertOk()->assertSee('invoice-embed.js')
            ->assertSee('data-parent-origin="https://shop.example"', false)
            ->assertDontSee("showDownloadNotice('جاري تجهيز ملف PDF...')", false);
        $this->get(str_replace('shop.example', 'other.example', $url))->assertNotFound();
    }

    public function test_retrying_a_deleted_submission_does_not_recreate_it(): void
    {
        $first = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        Order::firstOrFail()->delete();
        $this->token($first->json('customer_token'));
        $this->postJson('/api/v1/orders', $this->payload())->assertStatus(409);
        $this->assertSame(0, Order::count());
        $this->assertSame(1, Order::withTrashed()->count());
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_phone_normalization_and_failed_checkout_do_not_leave_accounts(): void
    {
        $this->assertSame('0791234567', CustomerPhone::normalize('٠٧٩١٢٣٤٥٦٧'));
        $this->assertSame('0791234567', CustomerPhone::normalize('00962 79 123 4567'));
        $this->postJson('/api/v1/orders', $this->payload(['book_type_id' => 999]))->assertUnprocessable();
        $this->assertSame(0, Customer::count());
        $this->getJson('/api/v1/customer/profile')->assertUnauthorized();
        $this->actingAs((new User)->forceFill(['id' => 1, 'role' => 'admin', 'is_admin' => true]));
        $this->getJson('/api/v1/customer/profile')->assertUnauthorized();
    }
}
