<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class NotebookBindingSearchTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
        Schema::table('orders', function (Blueprint $table) {
            $table->string('designer_design_file')->nullable();
            $table->string('delivery_number_two')->nullable();
        });
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));
    }

    public function test_search_matches_order_numbers_phone_numbers_and_customer_or_graduate_names(): void
    {
        $customer = Customer::create(['name' => 'سمر الخطيب', 'phone' => '0771234567', 'password' => 'unused']);
        $order = Order::create([
            'customer_id' => $customer->id,
            'username_ar' => 'ليان الحسن',
            'username_en' => 'Layan Alhasan',
            'user_phone_number' => '0791234567',
            'delivery_number_one' => '0781234567',
            'delivery_number_two' => '0798765432',
            'designer_design_file' => 'design.png',
            'status' => Order::STATUS_PREPARING,
        ]);
        Order::create(['status' => Order::STATUS_PRINTED, 'designer_design_file' => 'printed.png', 'customer_id' => $customer->id]);
        Order::create(['status' => Order::STATUS_PREPARING, 'customer_id' => $customer->id]);
        Order::create(['status' => Order::STATUS_PREPARING, 'designer_design_file' => 'another.png', 'username_ar' => 'خلود']);

        foreach ([(string) $order->id, '#١', '+٩٦٢ ٧٩ ١٢٣ ٤٥٦٧', '0781234567', '0798765432', '0771234567', 'سمر', 'الحسن', 'Layan'] as $search) {
            $this->get(route('notebook-binding.index', ['search' => $search]))->assertOk()
                ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$order->id]);
        }

        $this->get(route('notebook-binding.index', ['search' => '%']))->assertOk()
            ->assertSee('ما في طلبات مطابقة للبحث')
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
    }

    public function test_arabic_search_works_in_both_directions_without_changing_names(): void
    {
        $customer = Customer::create(['name' => 'إسْراء عبد الله', 'phone' => '0771234567', 'password' => 'unused']);
        $order = Order::create([
            'customer_id' => $customer->id,
            'username_ar' => 'فاطِمَـة رؤى',
            'designer_design_file' => 'book.png',
            'status' => Order::STATUS_PREPARING,
        ]);
        $plain = Order::create([
            'username_ar' => 'ايه عبدالله',
            'designer_design_file' => 'plain.png',
            'status' => Order::STATUS_PREPARING,
        ]);

        foreach (['فاطمه روي', 'فَاطِمَة  رُوَى', 'اسرا عبدالله', 'إسراءعبدالله'] as $search) {
            $this->get(route('notebook-binding.index', ['search' => $search]))->assertOk()
                ->assertViewHas('orders', fn ($orders) => $orders->modelKeys() === [$order->id]);
        }
        $this->get(route('notebook-binding.index', ['search' => 'آيَة عَبْد اللّٰه']))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->modelKeys() === [$plain->id]);
        foreach (['ّـَ', 'ء', 'فاطمة%', 'ايه_'] as $search) {
            $this->get(route('notebook-binding.index', ['search' => $search]))->assertOk()
                ->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
        }
        $this->assertSame('فاطِمَـة رؤى', $order->fresh()->username_ar);
        $this->assertSame('إسْراء عبد الله', $customer->fresh()->name);
    }

    public function test_additives_filter_only_shows_matching_orders_in_the_binding_queue(): void
    {
        $ready = ['status' => Order::STATUS_PREPARING, 'designer_design_file' => 'design.png'];
        $plain = Order::create($ready + ['is_sponge' => true, 'gift_type' => 'default']);
        $decorated = Order::create($ready + ['book_decorations_id' => 1]);
        $gift = Order::create($ready + ['gift_type' => 'custom']);
        Order::create(['status' => Order::STATUS_PRINTED, 'designer_design_file' => 'printed.png', 'gift_type' => 'custom']);
        Order::create(['status' => Order::STATUS_PREPARING]);

        $this->get(route('notebook-binding.index'))->assertOk()
            ->assertSee('name="additives"', false)->assertSee('كل الطلبات')
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 3);
        $with = $this->get(route('notebook-binding.index', ['additives' => 'with_additives']))->assertOk()
            ->assertSee('value="with_additives" selected', false);
        $this->assertEqualsCanonicalizing([$decorated->id, $gift->id], $with->viewData('orders')->modelKeys());
        $this->get(route('notebook-binding.index', ['additives' => 'with_out_additives']))->assertOk()
            ->assertSee('value="with_out_additives" selected', false)
            ->assertViewHas('orders', fn ($orders) => $orders->modelKeys() === [$plain->id]);

        $plain->update(['gift_type' => 'custom']);
        $this->get(route('notebook-binding.index', ['additives' => 'with_out_additives']))->assertOk()
            ->assertSee('ما في طلبات مطابقة للفلتر')->assertSee('عرض كل الطلبات');
    }

    public function test_search_applies_before_pagination_and_is_preserved_on_the_next_page(): void
    {
        $oldest = Order::create(['status' => Order::STATUS_PREPARING, 'designer_design_file' => 'old.png', 'username_ar' => 'دفعة ليان']);
        for ($i = 0; $i < 24; $i++) {
            Order::create([
                'status' => Order::STATUS_PREPARING,
                'designer_design_file' => 'design.png',
                'username_ar' => $i % 2 === 0 ? 'دفعة ليان' : 'دفعة سمر',
            ]);
        }

        $url = route('notebook-binding.index', ['search' => 'ليان']);
        $page = $this->get($url)->assertOk()->assertSee('نتائج البحث')->assertSee('مسح البحث');
        $orders = $page->viewData('orders');
        $this->assertSame(13, $orders->total());
        $this->assertSame(12, $orders->count());
        $this->assertStringContainsString('search=', $orders->nextPageUrl());
        $this->get($orders->nextPageUrl())->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$oldest->id]);

        Order::create([
            'status' => Order::STATUS_PREPARING, 'designer_design_file' => 'extra.png',
            'username_ar' => 'دفعة ليان', 'gift_type' => 'custom',
        ]);
        $params = ['search' => 'ليان', 'additives' => 'with_out_additives'];
        $filtered = $this->get(route('notebook-binding.index', $params))->assertOk()
            ->assertSee('href="'.route('notebook-binding.index', ['additives' => 'with_out_additives']).'">مسح البحث', false)
            ->viewData('orders');
        $this->assertSame(13, $filtered->total());
        $this->assertStringContainsString('additives=with_out_additives', $filtered->nextPageUrl());
        $this->get($filtered->nextPageUrl())->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->modelKeys() === [$oldest->id]);
    }
}
