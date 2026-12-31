<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\GroupPricing;
use App\Services\PlanRanges;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class GroupPricingTiersTest extends TestCase
{
    use CustomDesignTestSchema;

    private Plan $small;
    private Plan $large;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
        Http::preventStrayRequests();
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->text('content');
        });
        (require database_path('migrations/2026_02_19_205151_create_plans_table.php'))->up();
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('discount_code');
            $table->boolean('is_group')->default(true);
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->decimal('discount_value', 10, 2)->nullable();
            $table->string('discount_type')->nullable();
            $table->string('code_name')->nullable();
            $table->string('user_phone_number')->nullable();
            $table->string('delivery_number_two')->nullable();
            foreach (['university_id', 'governorate_id', 'city_id', 'area_id'] as $field) $table->unsignedBigInteger($field)->nullable();
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('discount_code_id')->nullable();
            foreach (['governorate_id', 'city_id', 'area_id'] as $field) $table->unsignedBigInteger($field)->nullable();
            $table->string('delivery_number_two')->nullable();
            $table->string('logestechs_order_id')->nullable();
            $table->timestamp('dispatched_at')->nullable();
        });
        (require database_path('migrations/2026_12_04_180000_add_group_pricing_tiers.php'))->up();
        (require database_path('migrations/2026_12_05_090000_give_each_group_plan_its_own_range.php'))->up();
        (require database_path('migrations/2026_12_05_100000_allow_reusing_group_discount_codes.php'))->up();
        (require database_path('migrations/2026_12_05_110000_add_availability_to_discount_codes.php'))->up();
        (require database_path('migrations/2026_12_12_000000_add_expected_order_count_to_discount_codes.php'))->up();
        // The ladder: each range is its own plan. Fewer than 5 orders = no discount.
        $this->small = Plan::create(['title' => 'Five to ten', 'discount_price' => 2, 'book_price' => 20, 'min_orders' => 5, 'max_orders' => 10]);
        $this->large = Plan::create(['title' => 'Eleven plus', 'discount_price' => 3, 'book_price' => 20, 'min_orders' => 11]);
    }

    private function code(string $name = 'GROUP', ?Plan $plan = null): DiscountCode
    {
        return DiscountCode::create(['discount_code' => $name, 'is_group' => true, 'plan_id' => ($plan ?? $this->small)->id]);
    }

    private function order(DiscountCode $code, array $data = []): Order
    {
        return Order::create(array_merge(['discount_code_id' => $code->id, 'status' => 'new_order',
            'final_price' => 20, 'final_price_with_discount' => 20, 'customer_edit_enabled' => true], $data));
    }

    private function prices(DiscountCode $code): array
    {
        return $code->orders()->notCanceled()->pluck('final_price_with_discount')->map(fn ($p) => (float) $p)->unique()->values()->all();
    }

    private function actAsAdmin(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'role' => 'admin', 'is_admin' => true]));
    }

    private function discountOnOrdersPage(Order $order): array
    {
        $rows = $this->getJson(route('orders.fetch', ['code_name' => $order->discountCode->discount_code]))
            ->assertOk()->json('data');

        return collect($rows)->firstWhere('id', $order->id)['discount_info'];
    }

    public function test_order_lists_show_the_applied_code_and_share_discount_details(): void
    {
        $this->actAsAdmin();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role');
        });
        $groupCode = $this->code('GROUP-15');
        $groupCode->update(['code_name' => 'دفعة الجامعة']);
        $groupOrder = $this->order($groupCode);
        $individualCode = DiscountCode::create([
            'discount_code' => 'SAVE-15',
            'code_name' => 'خصم التخرج',
            'is_group' => false,
        ]);
        $individualOrder = $this->order($individualCode, ['final_price_with_discount' => 17]);
        $noDiscountOrder = Order::create(['status' => 'new_order', 'final_price' => 20]);

        $this->get(route('orders.index', ['group_completion' => 'incomplete']))->assertOk()
            ->assertViewHas('initialGroupCompletion', 'incomplete')
            ->assertSee('name="group_completion"', false)
            ->assertSee('مجموعات مكتملة')->assertSee('مجموعات غير مكتملة')
            ->assertSeeInOrder(['اسم المستخدم', 'اكتمال المجموعة', 'نوع الطلب'])
            ->assertSeeInOrder(["name: 'username'", "name: 'group_completion'", "name: 'order'"], false)
            ->assertSee('كود الخصم المستخدم')
            ->assertSee('id="orderDiscountModal"', false);

        $allOrders = $this->get(route('all-orders.index'))->assertOk()
            ->assertSee('حالة الخصم')
            ->assertSee('كود الخصم المستخدم')
            ->assertSee('id="orderDiscountModal"', false)
            ->assertSee('دفعة الجامعة')
            ->assertSee('SAVE-15');

        $discounts = $allOrders->viewData('discountsByOrder');
        $this->assertArrayNotHasKey($noDiscountOrder->id, $discounts);
        $this->assertSame('GROUP-15', $discounts[$groupOrder->id]['code']);
        $this->assertSame('SAVE-15', $discounts[$individualOrder->id]['code']);
        $this->assertSame(3.0, $discounts[$individualOrder->id]['discount_amount']);
        $this->assertEquals($this->discountOnOrdersPage($groupOrder), $discounts[$groupOrder->id]);
        $this->assertEquals($this->discountOnOrdersPage($individualOrder), $discounts[$individualOrder->id]);
    }

    public function test_notebook_discount_pages_keep_their_own_links_and_counts(): void
    {
        $this->actAsAdmin();
        $code = $this->code();
        $this->order($code);
        $this->get(route('discount-codes.index'))->assertOk()
            ->assertSee('1 طلب فعّال للدفاتر')
            ->assertSee(route('discount-codes.group', $code))->assertSee(route('discount-codes.edit', $code))
            ->assertDontSee(route('workshop.discount-codes.edit', $code))->assertDontSee('workshop-discounts.js');
        $this->get(route('plans.index'))->assertOk()->assertSee(route('plans.create'))
            ->assertSee(route('plans.edit', $this->small))->assertDontSee(route('workshop.plans.edit', $this->small));
    }

    public function test_expected_order_count_tracks_active_orders_without_changing_group_prices(): void
    {
        $this->actAsAdmin();
        foreach (['governorates', 'cities', 'areas'] as $table) {
            Schema::create($table, fn (Blueprint $table) => $table->id());
        }
        $form = [
            'discount_code' => 'GROUP-TARGET', 'is_group' => '1', 'plan_id' => $this->small->id,
            'user_phone_number' => '0790000000', 'delivery_target' => 'university', 'university_id' => 1,
        ];
        $this->get(route('discount-codes.create'))->assertOk()->assertSee('name="expected_order_count"', false);
        $this->postJson(route('discount-codes.store'), $form + ['expected_order_count' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_order_count');
        $this->post(route('discount-codes.store'), $form + ['expected_order_count' => 15])
            ->assertRedirect(route('discount-codes.index'));
        $code = DiscountCode::where('discount_code', 'GROUP-TARGET')->firstOrFail();
        $this->assertSame(15, $code->expected_order_count);
        $this->get(route('discount-codes.edit', $code))->assertOk()
            ->assertSee('name="expected_order_count"', false)->assertSee('value="15"', false);

        $order = $this->order($code);
        for ($i = 1; $i < 10; $i++) {
            $this->order($code);
        }
        $this->order($code, ['status' => Order::STATUS_CANCELED]);
        $this->order($code)->delete();

        $info = $this->discountOnOrdersPage($order);
        $this->assertSame(10, $info['group_count']);
        $this->assertSame(['count' => 15, 'remaining' => 5], $info['group_target']);
        $this->assertSame(1, $info['group_plans']['next']['remaining']);
        $this->assertEquals(18, $info['applied_price']);
        $eventCount = DB::table('group_pricing_events')->count();

        $update = route('discount-codes.update', $code);
        $this->put($update, $form + ['expected_order_count' => 9])->assertRedirect(route('discount-codes.index'));
        $info = $this->discountOnOrdersPage($order);
        $this->assertSame(['count' => 9, 'remaining' => 0], $info['group_target']);
        $this->assertSame(1, $info['group_plans']['next']['remaining']);
        $this->assertEquals(18, $info['applied_price']);
        $this->assertSame($eventCount, DB::table('group_pricing_events')->count());

        $this->put($update, $form + ['expected_order_count' => ''])->assertRedirect(route('discount-codes.index'));
        $this->assertNull($code->refresh()->expected_order_count);
        $this->assertNull($this->discountOnOrdersPage($order)['group_target']);
        $this->post(route('discount-codes.store'), [
            'discount_code' => 'INDIVIDUAL-TARGET', 'is_group' => '0',
            'discount_value' => 1, 'discount_type' => 'byJd', 'expected_order_count' => 15,
        ])->assertRedirect(route('discount-codes.index'));
        $this->assertNull(DiscountCode::where('discount_code', 'INDIVIDUAL-TARGET')->firstOrFail()->expected_order_count);
    }

    public function test_group_completion_uses_the_linked_plan_and_only_active_orders_on_that_code(): void
    {
        $this->actAsAdmin();
        $code = $this->code('ELEVEN', $this->large);
        $code->update(['expected_order_count' => 7]);
        $first = $this->order($code);
        for ($i = 1; $i < 10; $i++) {
            $this->order($code);
        }
        $this->order($this->code('OTHER', $this->large));
        $this->order($code, ['status' => Order::STATUS_CANCELED]);
        $this->order($code)->delete();

        $info = $this->discountOnOrdersPage($first);
        $this->assertSame(10, $info['group_count']);
        $this->assertSame(0, $info['group_target']['remaining']);
        $this->assertSame(5, $info['required_count']);
        $this->assertSame(11, $info['group_plans']['linked']['required_count']);
        $this->assertFalse($info['group_plans']['linked']['complete']);

        $eleventh = $this->order($code);
        $code->update(['expected_order_count' => 20]);
        $this->assertTrue($this->discountOnOrdersPage($first)['group_plans']['linked']['complete']);
        $eleventh->update(['status' => Order::STATUS_CANCELED]);
        $this->assertFalse($this->discountOnOrdersPage($first)['group_plans']['linked']['complete']);
    }

    public function test_group_completion_filter_uses_all_active_members_before_search_and_pagination(): void
    {
        $this->actAsAdmin();
        $complete = $this->code('FIVE');
        $complete->update(['expected_order_count' => 30]);
        $incomplete = $this->code('ELEVEN', $this->large);
        $incomplete->update(['expected_order_count' => 3]);
        $first = $this->order($complete, ['username_ar' => 'أحمد']);
        $second = $this->order($incomplete, ['username_ar' => 'عمر']);
        for ($i = 1; $i < 5; $i++) {
            $this->order($complete, ['status' => Order::STATUS_PRINTED]);
        }
        for ($i = 1; $i < 10; $i++) {
            $this->order($incomplete, ['status' => Order::STATUS_PRINTED]);
        }
        $this->order($incomplete, ['status' => Order::STATUS_CANCELED]);
        $this->order($incomplete)->delete();
        $this->order(DiscountCode::create(['discount_code' => 'INDIVIDUAL', 'is_group' => false]));
        $this->order(DiscountCode::create(['discount_code' => 'NO-PLAN', 'is_group' => true]));
        Order::create(['status' => Order::STATUS_NEW_ORDER]);

        foreach (['complete' => $first, 'incomplete' => $second] as $completion => $order) {
            $filters = ['group_completion' => $completion, 'status' => Order::STATUS_NEW_ORDER];
            $this->getJson(route('orders.fetch', $filters))->assertOk()
                ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.id', $order->id)
                ->assertJsonPath('data.0.discount_info.group_plans.linked.complete', $completion === 'complete');
            $this->getJson(route('orders.fetch', $filters + ['search' => ['value' => '#'.$order->id]]))
                ->assertOk()->assertJsonPath('recordsFiltered', 1);
            $csv = $this->get(route('orders.exportExcel', $filters))->assertOk();
            ob_start();
            $csv->baseResponse->sendContent();
            $contents = ob_get_clean();
            $this->assertStringContainsString($order->username_ar, $contents);
            $this->assertStringNotContainsString($completion === 'complete' ? 'عمر' : 'أحمد', $contents);
        }

        $this->getJson(route('orders.fetch', ['group_completion' => 'complete', 'length' => 1, 'start' => 4]))
            ->assertOk()->assertJsonPath('recordsFiltered', 5)->assertJsonPath('data.0.id', $first->id);
        $this->getJson(route('orders.fetch', ['group_completion' => 'incomplete', 'code_name' => 'FIVE']))
            ->assertOk()->assertJsonPath('recordsFiltered', 0);
        $this->order($incomplete);
        $this->getJson(route('orders.fetch', ['group_completion' => 'complete', 'code_name' => 'ELEVEN']))
            ->assertOk()->assertJsonPath('data.0.discount_info.group_count', 11);
    }

    public function test_group_completion_filter_supports_legacy_plans_and_rejects_unknown_filters(): void
    {
        $this->actAsAdmin();
        Plan::query()->update(['min_orders' => null, 'max_orders' => null, 'person_number' => '2']);
        $code = $this->code();
        $this->order($code);
        $this->getJson(route('orders.fetch', ['group_completion' => 'incomplete']))->assertOk()
            ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.discount_info.group_plans.linked.complete', false);
        $this->order($code);
        $this->getJson(route('orders.fetch', ['group_completion' => 'complete']))->assertOk()
            ->assertJsonPath('recordsFiltered', 2)->assertJsonPath('data.0.discount_info.group_plans.linked.complete', true);
        foreach (['orders.fetch', 'orders.exportExcel'] as $route) {
            $this->getJson(route($route, ['group_completion' => 'other']))
                ->assertUnprocessable()->assertJsonValidationErrors('group_completion');
        }
    }

    public function test_orders_page_tracks_next_and_linked_plans_separately_from_a_locked_order_price(): void
    {
        $this->actAsAdmin();
        $this->large->update(['max_orders' => 15]);
        $linked = Plan::create([
            'title' => 'Sixteen plus', 'discount_price' => 4, 'book_price' => 20, 'min_orders' => 16,
        ]);
        $code = $this->code('LINKED', $linked);
        $order = $this->order($code);
        for ($i = 0; $i < 5; $i++) {
            $this->order($code);
        }
        $this->order($code, ['status' => 'Canceled']);
        $this->order($code)->delete();
        $this->order($this->code('OTHER'));

        $info = $this->discountOnOrdersPage($order);
        $this->assertSame(6, $info['group_count']);
        $this->assertSame('Five to ten', $info['group_plans']['current']['title']);
        $this->assertSame('Eleven plus', $info['group_plans']['next']['title']);
        $this->assertSame(5, $info['group_plans']['next']['remaining']);
        $this->assertSame('Sixteen plus', $info['group_plans']['linked']['title']);
        $this->assertSame(10, $info['group_plans']['linked']['remaining']);

        app(GroupPricing::class)->close($code);
        for ($i = 0; $i < 5; $i++) {
            $this->order($code);
        }

        $info = $this->discountOnOrdersPage($order);
        $this->assertTrue($info['locked']);
        $this->assertEquals(2, $info['discount_amount']);
        $this->assertSame(11, $info['group_count']);
        $this->assertSame('Eleven plus', $info['group_plans']['current']['title']);
        $this->assertSame(5, $info['group_plans']['next']['remaining']);
    }

    public function test_orders_page_reports_gaps_and_a_linked_plan_whose_range_has_passed(): void
    {
        $this->actAsAdmin();
        $this->small->update(['max_orders' => 5]);
        $code = $this->code();
        $order = $this->order($code);
        $info = $this->discountOnOrdersPage($order);
        $this->assertNull($info['group_plans']['current']);
        $this->assertSame(4, $info['group_plans']['next']['remaining']);
        $this->assertSame('pending', $info['group_plans']['linked']['status']);

        for ($i = 0; $i < 4; $i++) {
            $this->order($code);
        }
        $this->assertSame('applied', $this->discountOnOrdersPage($order)['group_plans']['linked']['status']);

        $this->order($code);
        $info = $this->discountOnOrdersPage($order);
        $this->assertNull($info['group_plans']['current']);
        $this->assertSame(5, $info['group_plans']['next']['remaining']);
        $this->assertSame('passed', $info['group_plans']['linked']['status']);
        $this->assertTrue($info['group_plans']['linked']['complete']);

        for ($i = 0; $i < 5; $i++) {
            $this->order($code);
        }
        $this->assertNull($this->discountOnOrdersPage($order)['group_plans']['next']);
    }

    public function test_crossing_ten_reprices_every_member_and_each_code_has_its_own_count(): void
    {
        $a = $this->code();
        $b = $this->code('OTHER');
        $other = $this->order($b);
        for ($i = 0; $i < 10; $i++) $this->order($a);
        $this->assertEquals([18], $this->prices($a));
        $last = $this->order($a);
        $this->assertEquals([17], $this->prices($a));
        $this->assertEquals(20, $other->fresh()->final_price_with_discount);
        $last->update(['status' => 'Canceled']);
        $this->assertEquals([18], $this->prices($a));
        $last->update(['status' => 'new_order']);
        $this->assertEquals([17], $this->prices($a));
        $last->delete();
        $this->assertEquals([18], $this->prices($a));
        $last->restore();
        $this->assertEquals([17], $this->prices($a));
        $this->assertGreaterThan(0, DB::table('group_pricing_events')->where('discount_code_id', $a->id)->count());
    }

    public function test_the_plan_picked_on_a_code_is_display_only_and_does_not_change_prices(): void
    {
        foreach (['governorates', 'cities', 'areas'] as $table) Schema::create($table, fn (Blueprint $t) => $t->id());
        $shownSmall = $this->code('SMALL', $this->small);
        $shownLarge = $this->code('LARGE', $this->large);
        foreach ([$shownSmall, $shownLarge] as $code) for ($i = 0; $i < 5; $i++) $this->order($code);
        $this->assertEquals([18], $this->prices($shownSmall));
        $this->assertEquals([18], $this->prices($shownLarge));
        $this->getJson('/api/v1/discount_codes/check?code=LARGE')->assertOk()
            ->assertJsonPath('plan.title', 'Eleven plus')->assertJsonPath('discount_value', 2)
            ->assertJsonPath('tiers.0.min_orders', 5)->assertJsonPath('tiers.1.max_orders', null);
    }

    public function test_customer_invoice_shows_the_original_price_and_plan_total_when_the_actual_discount_is_lower(): void
    {
        $code = $this->code('LARGE', $this->large);
        $order = $this->order($code, ['final_price' => 23]);
        $embed = URL::temporarySignedRoute('api.orders.invoice.pdf', now()->addMinutes(10), [
            'id' => $order->id, 'preview' => 1, 'embed' => 1, 'parent_origin' => 'https://shop.example',
        ]);
        $pdf = URL::temporarySignedRoute('api.orders.invoice.pdf', now()->addMinutes(10), ['id' => $order->id]);
        $image = URL::temporarySignedRoute('api.orders.invoice.image', now()->addMinutes(10), ['id' => $order->id]);

        foreach ([$embed, $pdf, $image] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeInOrder(['السعر الأصلي', '23.00 د.أ', 'السعر بعد الخصم', '20.00 د.أ'])
                ->assertDontSee('زاد خصم طلبك');
        }
        $this->assertEquals(23, $order->fresh()->final_price_with_discount);

        app(GroupPricing::class)->close($code);
        $this->get($embed)->assertOk()
            ->assertSeeInOrder(['السعر الأصلي', '23.00 د.أ', 'السعر بعد الخصم', '20.00 د.أ'])
            ->assertDontSee('زاد خصم طلبك');
        $this->assertEquals(23, $order->fresh()->final_price_with_discount);

        $this->actAsAdmin();
        $this->get(route('orders.invoice', $order->id))->assertOk()
            ->assertSeeInOrder(['المجموع الصافي', '23.00 د.أ'])
            ->assertDontSee('السعر بعد الخصم');
    }

    public function test_customer_invoice_shows_the_higher_applied_discount_after_the_group_reaches_the_next_plan(): void
    {
        $code = $this->code();
        $order = $this->order($code);
        $pdf = URL::temporarySignedRoute('api.orders.invoice.pdf', now()->addMinutes(10), ['id' => $order->id]);
        for ($i = 0; $i < 10; $i++) {
            $this->order($code);
        }

        $this->get($pdf)->assertOk()->assertSeeInOrder([
            'السعر الأصلي', '20.00 د.أ', 'السعر بعد الخصم', '17.00 د.أ',
            'زاد خصم طلبك من 2.00 إلى 3.00 د.أ لأن عدد طلبات المجموعة وصل إلى 11.',
        ]);
        $this->assertEquals(17, $order->fresh()->final_price_with_discount);
    }

    public function test_disabling_a_group_code_keeps_saved_prices_and_rejects_new_orders(): void
    {
        $code = $this->code('GROUP', $this->large);
        $order = $this->order($code);
        DB::table('orders')->where('id', $order->id)->update(['final_price_with_discount' => 17]);
        $order->refresh();
        $events = DB::table('group_pricing_events')->count();

        $this->actAsAdmin();
        $this->put(route('discount-codes.update', $code), [
            'discount_code' => 'GROUP', 'is_group' => '1', 'is_active' => '0', 'plan_id' => $this->large->id,
            'user_phone_number' => '0790000000', 'delivery_target' => 'university', 'university_id' => 1,
        ])->assertRedirect(route('discount-codes.index'));

        $this->assertFalse($code->fresh()->is_active);
        $this->assertSame($order->getAttributes(), $order->fresh()->getAttributes());
        $this->assertSame($events, DB::table('group_pricing_events')->count());
        $this->getJson('/api/v1/discount_codes/check?code=GROUP')
            ->assertUnprocessable()->assertJsonPath('message', 'كود الخصم غير فعّال.');

        try {
            $this->order($code);
            $this->fail('A new order should not be added to a disabled code.');
        } catch (ValidationException $exception) {
            $this->assertSame(['كود الخصم غير فعّال.'], $exception->errors()['discount_code_id']);
        }
        $this->assertSame(1, $code->orders()->count());
    }

    public function test_admin_can_change_the_display_plan_of_a_group_code_with_orders_without_repricing(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) $this->order($code);
        $this->actAsAdmin();
        $form = ['code_name' => 'Group', 'discount_code' => 'GROUP', 'is_group' => '1', 'plan_id' => $this->large->id,
            'user_phone_number' => '0790000000', 'delivery_target' => 'university', 'university_id' => 1];
        $this->put(route('discount-codes.update', $code), $form)->assertRedirect(route('discount-codes.index'));
        $this->assertSame($this->large->id, (int) $code->fresh()->plan_id);
        $this->assertEquals([18], $this->prices($code));
        $this->put(route('discount-codes.update', $code), ['is_group' => '0', 'discount_value' => 5, 'discount_type' => 'byJd'] + $form)
            ->assertStatus(422);
        $this->assertTrue((bool) $code->fresh()->is_group);
    }

    public function test_discounts_use_saved_bases_include_edits_and_never_make_prices_negative(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 4; $i++) $this->order($code);
        $cheap = $this->order($code, ['final_price' => 1]);
        $this->assertEquals(0, $cheap->final_price_with_discount);
        DB::table('book_types')->where('id', 1)->update(['price' => 999]);
        $changed = $code->orders()->first();
        $changed->update(['final_price' => 30]);
        $this->assertEquals(28, $changed->fresh()->final_price_with_discount);
        $this->assertEquals(18, $code->orders()->where('id', '!=', $changed->id)->where('id', '!=', $cheap->id)->first()->final_price_with_discount);
    }

    public function test_approval_freezes_orders_and_keeps_the_same_code_available(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) $this->order($code);
        $pricing = app(GroupPricing::class);
        $pricing->close($code, $pricing->revision($code));
        $approved = $code->orders()->first();
        $this->assertNotNull($approved->group_pricing_batch_id);
        $this->assertFalse($approved->customer_edit_enabled);
        $code->orders()->first()->update(['status' => 'Canceled']);
        $this->assertEquals([18], $this->prices($code));
        $this->small->update(['discount_price' => 10]);
        $pricing->reprice($code->fresh());
        $this->assertEquals(0, $code->fresh()->effectiveDiscount()['value']);
        $this->assertEquals([18], $this->prices($code));
        $new = $this->order($code);
        $this->assertNull($new->group_pricing_batch_id);
        $this->assertEquals(10, $new->final_price_with_discount);
        $pricing->close($code);
        $this->assertNotSame($approved->group_pricing_batch_id, $new->fresh()->group_pricing_batch_id);
        $this->assertEquals([$new->id], $new->fresh()->shipmentGroup()->pluck('id')->all());
    }

    public function test_stale_close_review_is_rejected_without_locking(): void
    {
        $code = $this->code();
        $this->order($code);
        $pricing = app(GroupPricing::class);
        $revision = $pricing->revision($code);
        $this->order($code);
        try { $pricing->close($code, $revision); $this->fail('Expected stale review rejection'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('revision', $e->errors()); }
        $this->assertFalse($code->orders()->whereNotNull('group_pricing_batch_id')->exists());
    }

    public function test_locked_price_and_customer_edit_cannot_be_changed(): void
    {
        $code = $this->code(); $order = $this->order($code);
        app(GroupPricing::class)->close($code);
        foreach ([['final_price_with_discount' => 1], ['customer_edit_enabled' => true]] as $change) {
            try { $order->update($change); $this->fail('Expected locked price rejection'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('group', $e->errors()); }
        }
    }

    public function test_shipping_is_blocked_until_the_group_is_closed(): void
    {
        $code = $this->code(); $order = $this->order($code);
        try { app(GroupPricing::class)->assertDispatchable($order); $this->fail('Expected shipping rejection'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('status', $e->errors()); }
        Http::assertNothingSent();
        app(GroupPricing::class)->close($code);
        app(GroupPricing::class)->assertDispatchable($order->refresh());
        $order->refresh()->update(['status' => 'out_for_delivery']);
        $this->assertSame('out_for_delivery', $order->fresh()->status);
    }

    public static function discountChanges(): array
    {
        return [
            'add individual' => [null, 'percent', 30, 27, false, false],
            'add group' => [null, 'groupB', 30, 27, false, true],
            'individual to group' => ['percent', 'groupB', 27, 27, false, true],
            'remove individual' => ['percent', null, 27, 30, false, false],
            'replace individual' => ['percent', 'fixed', 27, 25, false, false],
            'group to individual' => ['groupA', 'percent', 28, 27, true, false],
            'remove group' => ['groupA', null, 28, 30, true, false],
            'move between groups' => ['groupA', 'groupB', 28, 27, true, true],
        ];
    }

    #[DataProvider('discountChanges')]
    public function test_admin_can_change_a_discount_with_automatic_pricing_and_group_confirmation(
        ?string $source, ?string $target, int $before, int $after, bool $leavesGroup, bool $joinsGroup,
    ): void {
        $this->actAsAdmin();
        $codes = [
            'percent' => DiscountCode::create(['discount_code' => 'PERCENT', 'is_group' => false, 'discount_type' => 'percentage', 'discount_value' => 10]),
            'fixed' => DiscountCode::create(['discount_code' => 'FIXED', 'is_group' => false, 'discount_type' => 'byJd', 'discount_value' => 5]),
            'groupA' => $this->code('GROUP-A'),
            'groupB' => $this->code('GROUP-B'),
        ];
        for ($i = 0; $i < ($leavesGroup ? 4 : 5); $i++) {
            $this->order($codes['groupA'], ['final_price' => 30]);
        }
        for ($i = 0; $i < 10; $i++) {
            $this->order($codes['groupB'], ['final_price' => 30]);
        }
        $sourceId = $source === null ? null : $codes[$source]->id;
        $targetId = $target === null ? null : $codes[$target]->id;
        $order = Order::create([
            'status' => Order::STATUS_NEW_ORDER,
            'discount_code_id' => $sourceId,
            'final_price' => 30,
            'final_price_with_discount' => $before,
            'delivery_target' => 'home',
            'delivery_number_one' => '0791234567',
        ]);
        $version = $order->customer_edit_version;
        $payload = ['original_discount_code_id' => $sourceId, 'discount_code_id' => $targetId];
        $preview = $this->postJson(route('orders.previewDiscountChange', $order), $payload)->assertOk()
            ->assertJsonPath('price_before', $before)->assertJsonPath('price_after', $after)
            ->assertJsonCount((int) $leavesGroup + (int) $joinsGroup, 'groups');
        $confirmation = $preview->json('confirmation');
        $this->assertSame($sourceId, $order->fresh()->discount_code_id);
        $this->assertEquals([28], $this->prices($codes['groupA']));
        $this->assertEquals([28], $this->prices($codes['groupB']));

        if ($leavesGroup || $joinsGroup) {
            $this->putJson(route('orders.updateCoreData', $order), $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('discount_confirmation');
            $preview->assertJsonPath('order_delivery', '0791234567');
            $this->assertNotNull($confirmation);
        } else {
            $this->assertNull($confirmation);
        }
        if ($leavesGroup) {
            $preview->assertJsonPath('groups.0.count_before', 5)
                ->assertJsonPath('groups.0.count_after', 4)
                ->assertJsonPath('groups.0.other_prices_changed', 4);
        }
        if ($joinsGroup) {
            $index = $leavesGroup ? 1 : 0;
            $preview->assertJsonPath("groups.{$index}.count_before", 10)
                ->assertJsonPath("groups.{$index}.count_after", 11)
                ->assertJsonPath("groups.{$index}.other_prices_changed", 10);
        }

        $this->putJson(route('orders.updateCoreData', $order), $payload + [
            'discount_confirmation' => $confirmation, 'final_price' => 1, 'final_price_with_discount' => 1,
        ])->assertOk();
        $order->refresh();
        $this->assertSame($targetId, $order->discount_code_id);
        $this->assertEquals(30, $order->final_price);
        $this->assertEquals($after, $order->final_price_with_discount);
        $this->assertGreaterThan((int) $version, $order->customer_edit_version);
        $this->assertSame('0791234567', $order->delivery_number_one);
        $this->assertSame($leavesGroup ? 4 : 5, $codes['groupA']->activeOrderCount());
        $this->assertEquals($leavesGroup ? [30] : [28], $this->prices($codes['groupA']));
        $this->assertSame($joinsGroup ? 11 : 10, $codes['groupB']->activeOrderCount());
        $this->assertEquals($joinsGroup ? [27] : [28], $this->prices($codes['groupB']));
    }

    public function test_a_group_discount_change_requires_a_fresh_preview_and_preserves_approved_prices(): void
    {
        $this->actAsAdmin();
        $code = $this->code();
        $approved = $this->order($code);
        app(GroupPricing::class)->close($code);
        $order = Order::create(['status' => Order::STATUS_NEW_ORDER, 'final_price' => 20, 'final_price_with_discount' => 20]);
        for ($i = 0; $i < 2; $i++) {
            $this->order($code);
        }
        $payload = ['discount_code_id' => $code->id];
        $previewRoute = route('orders.previewDiscountChange', $order);
        $saveRoute = route('orders.updateCoreData', $order);
        $confirmation = $this->postJson($previewRoute, $payload)->assertOk()->assertJsonPath('price_after', 20)->json('confirmation');
        $this->order($code);

        $this->putJson($saveRoute, $payload + ['discount_confirmation' => $confirmation])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_confirmation');
        $this->assertNull($order->fresh()->discount_code_id);
        $this->assertEquals([20], $this->prices($code));
        $confirmation = $this->postJson($previewRoute, $payload)->assertOk()
            ->assertJsonPath('price_after', 18)->assertJsonPath('groups.0.other_prices_changed', 3)->json('confirmation');
        $this->putJson($saveRoute, $payload + ['discount_confirmation' => $confirmation])->assertOk();
        $this->assertEquals(18, $order->fresh()->final_price_with_discount);
        $this->assertEquals(20, $approved->fresh()->final_price_with_discount);
        $this->putJson(route('orders.updateCoreData', $approved), ['discount_code_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');
    }

    public function test_discount_changes_reject_unavailable_codes_and_shipped_orders(): void
    {
        $this->actAsAdmin();
        $code = $this->code();
        $code->update(['is_active' => false]);
        $order = Order::create(['status' => Order::STATUS_NEW_ORDER, 'final_price' => 20]);
        $this->postJson(route('orders.previewDiscountChange', $order), ['discount_code_id' => $code->id])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');

        $individual = DiscountCode::create(['discount_code' => 'FIXED', 'is_group' => false, 'discount_type' => 'byJd', 'discount_value' => 5]);
        $order->update(['logestechs_order_id' => '12345']);
        $this->putJson(route('orders.updateCoreData', $order), ['discount_code_id' => $individual->id])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');
        $this->assertNull($order->fresh()->discount_code_id);
    }

    public function test_a_flat_group_discount_is_used_when_no_plans_have_ranges(): void
    {
        $this->actAsAdmin();
        Plan::query()->update(['min_orders' => null, 'max_orders' => null]);
        $code = $this->code('FLAT', $this->large);
        $order = Order::create(['status' => Order::STATUS_NEW_ORDER, 'final_price' => 20, 'final_price_with_discount' => 20]);
        $payload = ['discount_code_id' => $code->id];
        $preview = $this->postJson(route('orders.previewDiscountChange', $order), $payload)->assertOk()
            ->assertJsonPath('price_after', 17)->assertJsonPath('groups.0.count_after', 1);
        $this->putJson(route('orders.updateCoreData', $order), $payload + ['discount_confirmation' => $preview->json('confirmation')])
            ->assertOk();
        $this->assertEquals(17, $order->fresh()->final_price_with_discount);
    }

    public function test_coupon_preview_includes_the_joining_order(): void
    {
        foreach (['governorates', 'cities', 'areas'] as $table) Schema::create($table, fn (Blueprint $t) => $t->id());
        $code = $this->code();
        for ($i = 0; $i < 10; $i++) $this->order($code);
        $this->getJson('/api/v1/discount_codes/check?code=GROUP')->assertOk()
            ->assertJsonPath('discount_value', 3)->assertJsonPath('group_order_count', 10)
            ->assertJsonPath('group_price_provisional', true);
        app(GroupPricing::class)->close($code);
        $this->getJson('/api/v1/discount_codes/check?code=GROUP')->assertOk()
            ->assertJsonPath('discount_value', 3)->assertJsonPath('group_order_count', 10);
    }

    public function test_plan_ranges_reject_overlaps_and_inverted_ranges_but_allow_gaps(): void
    {
        $this->assertEquals(['min_orders' => 1, 'max_orders' => 3, 'discount_price' => 0.5],
            PlanRanges::validate(['min_orders' => 1, 'max_orders' => 3, 'discount_price' => 0.5]));
        $this->assertSame(5, PlanRanges::validate(['min_orders' => 5, 'max_orders' => 10, 'discount_price' => 4], $this->small->id)['min_orders']);
        foreach ([
            ['min_orders' => 4, 'max_orders' => 5, 'discount_price' => 1],
            ['min_orders' => 12, 'max_orders' => null, 'discount_price' => 1],
            ['min_orders' => 1, 'max_orders' => null, 'discount_price' => 1],
            ['min_orders' => 3, 'max_orders' => 2, 'discount_price' => 1],
            ['min_orders' => null, 'max_orders' => 2, 'discount_price' => 1],
        ] as $range) {
            try { PlanRanges::validate($range); $this->fail('Expected invalid range '.json_encode($range)); }
            catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
    }

    public function test_admin_plan_changes_reprice_only_open_codes_and_designer_cannot_close(): void
    {
        $a = $this->code(); $b = $this->code('LOCKED');
        $open = $this->order($a); $frozen = $this->order($b);
        app(GroupPricing::class)->close($b);
        $this->actAsAdmin();
        $this->put(route('plans.update', $this->small), ['title' => 'Updated', 'book_price' => 20,
            'min_orders' => 1, 'max_orders' => 10, 'discount_price' => 4])->assertRedirect(route('plans.index'));
        $this->assertEquals(16, $open->fresh()->final_price_with_discount);
        $this->assertEquals(20, $frozen->fresh()->final_price_with_discount);
        $this->assertSame('1', $this->small->fresh()->person_number);
        $designer = (new User)->forceFill(['id' => 2, 'role' => 'designer', 'is_admin' => false]);
        $this->actingAs($designer)->post(route('discount-codes.close-group', $a), ['revision' => app(GroupPricing::class)->revision($a->fresh())])->assertForbidden();
    }

    public function test_creating_or_deleting_a_plan_reprices_open_groups_and_overlaps_are_refused(): void
    {
        $code = $this->code();
        $order = $this->order($code);
        $this->actAsAdmin();
        $this->post(route('plans.store'), ['title' => 'Pair', 'book_price' => 20, 'min_orders' => 1, 'max_orders' => 4, 'discount_price' => 1])
            ->assertRedirect(route('plans.index'));
        $this->assertEquals(19, $order->fresh()->final_price_with_discount);
        $this->post(route('plans.store'), ['title' => 'Clash', 'book_price' => 20, 'min_orders' => 4, 'discount_price' => 9])
            ->assertSessionHasErrors('min_orders');
        $this->assertSame(3, Plan::count());
        $this->delete(route('plans.destroy', Plan::where('title', 'Pair')->first()))->assertRedirect(route('plans.index'));
        $this->assertEquals(20, $order->fresh()->final_price_with_discount);
    }

    public function test_checkout_at_boundary_uses_projected_price_and_retries_do_not_add_members(): void
    {
        $this->small->update(['min_orders' => 2, 'max_orders' => 2, 'discount_price' => 1]);
        Plan::create(['title' => 'Three to ten', 'book_price' => 20, 'min_orders' => 3, 'max_orders' => 10, 'discount_price' => 3]);
        $this->large->update(['discount_price' => 5]);
        $code = $this->code('CHECKOUT', $this->large);
        $code->update(['university_id' => 1, 'user_phone_number' => '0790000000']);
        DB::table('book_types')->where('id', 1)->update(['price' => 20]);
        DB::table('page_options')->insert(['pages' => 150, 'extra_price' => 0]);
        $payload = ['user_gender' => 'female', 'book_type_id' => 1, 'book_design_id' => 1,
            'user_type' => 'university', 'username_ar' => 'ليان', 'username_en' => 'Layan',
            'user_phone_number' => '0790000000', 'is_sponge' => false, 'pages_number' => 150,
            'delivery_number_one' => '0790000000', 'delivery_target' => 'university', 'delivery_university_id' => 1,
            'university_id' => 1, 'university_major_id' => 1, 'gift_type' => 'none',
            'discount_code_id' => $code->id, 'final_price' => 20, 'final_price_with_discount' => 15,
            'submission_key' => 'b087e278-d070-435e-a810-74a354c37f94'];
        $this->postJson('/api/v1/orders', ['final_price' => 19] + $payload)->assertUnprocessable()->assertJsonValidationErrors('final_price');
        $this->assertSame(0, $code->orders()->count());
        foreach ([20, 19, 17] as $price) {
            $payload['submission_key'] = (string) \Illuminate\Support\Str::uuid();
            $this->postJson('/api/v1/orders', $payload)->assertCreated()
                ->assertJsonPath('pricing.final_price_with_discount', $price)
                ->assertJsonPath('group_pricing.plan_total', 15)
                ->assertJsonPath('group_pricing.payable_total', $price);
            $this->assertEquals([$price], $this->prices($code));
        }
        for ($i = 3; $i < 10; $i++) $this->order($code);
        $payload['submission_key'] = (string) \Illuminate\Support\Str::uuid();
        $created = $this->postJson('/api/v1/orders', $payload)->assertCreated()
            ->assertJsonPath('pricing.final_price_with_discount', 15)
            ->assertJsonPath('group_pricing.locked', false)->assertJsonPath('group_pricing.order_count', 11)
            ->assertJsonPath('group_pricing.plan_title', 'Eleven plus')->assertJsonPath('group_pricing.tiers.2.min_orders', 11);
        $this->assertEquals([15], $this->prices($code));
        app(GroupPricing::class)->close($code);
        $this->postJson('/api/v1/orders', $payload)->assertCreated()->assertJsonPath('order.id', $created->json('order.id'));
        $this->assertSame(11, $code->orders()->count());
        $payload['submission_key'] = 'cb9b813b-f244-4d47-96f4-857070143e17';
        $this->postJson('/api/v1/orders', $payload)->assertCreated()
            ->assertJsonPath('group_pricing.locked', false)->assertJsonPath('group_pricing.order_count', 12);
        $this->assertSame(12, $code->orders()->count());
    }

    public function test_previous_migration_preserves_old_prices_and_locks_existing_groups(): void
    {
        $migration = require database_path('migrations/2026_12_04_180000_add_group_pricing_tiers.php');
        $migration->down();
        Plan::query()->delete(); // Before ranges existed.
        $plan = Plan::create(['title' => 'Legacy', 'discount_price' => 7, 'book_price' => 20]);
        $code = DiscountCode::create(['discount_code' => 'OLD', 'is_group' => true, 'plan_id' => $plan->id]);
        $order = $this->order($code, ['final_price_with_discount' => 18]);
        $migration->up();
        $this->assertEquals(18, $order->fresh()->final_price_with_discount);
        $this->assertFalse($order->fresh()->customer_edit_enabled);
        $this->assertNotNull($code->fresh()->group_locked_at);
        $this->assertEquals(1, $code->fresh()->locked_order_count);
        $this->assertEquals([['min_orders' => 1, 'max_orders' => null, 'discount' => 7]], $plan->fresh()->tiers);
    }

    public function test_range_migration_freezes_closed_groups_at_their_current_discount_and_leaves_plans_unranged(): void
    {
        $migration = require database_path('migrations/2026_12_05_090000_give_each_group_plan_its_own_range.php');
        $migration->down();
        $flat = DB::table('plans')->insertGetId(['title' => 'Flat', 'discount_price' => 3, 'book_price' => 20]);
        $tiered = DB::table('plans')->insertGetId(['title' => 'Tiered', 'discount_price' => 5, 'book_price' => 20,
            'tiers' => json_encode([['min_orders' => 2, 'max_orders' => 3, 'discount' => 1], ['min_orders' => 4, 'max_orders' => null, 'discount' => 5]])]);
        $closed = fn (string $name, int $plan, int $count) => DB::table('discount_codes')->insertGetId(['discount_code' => $name, 'is_group' => true,
            'plan_id' => $plan, 'group_locked_at' => now(), 'locked_order_count' => $count]);
        $a = $closed('A', $flat, 7); $b = $closed('B', $tiered, 3); $c = $closed('C', $tiered, 1);
        $open = DB::table('discount_codes')->insertGetId(['discount_code' => 'OPEN', 'is_group' => true, 'plan_id' => $flat]);
        $migration->up();
        $this->assertEquals([3.0, 1.0, 0.0], DB::table('discount_codes')->whereIn('id', [$a, $b, $c])->orderBy('id')->pluck('locked_discount')->map(fn ($v) => (float) $v)->all());
        $this->assertNull(DB::table('discount_codes')->find($open)->locked_discount);
        $this->assertNull(Plan::find($flat)->min_orders);
        $this->assertEquals(3, DiscountCode::find($a)->effectiveDiscount()['value']);
    }

    public function test_admin_review_renders_and_freezes_group_using_its_review_revision(): void
    {
        $code = $this->code(); $this->order($code);
        $this->actAsAdmin();
        $this->get(route('discount-codes.group', $code))->assertOk()->assertSee('اعتماد الدفعة وتثبيت الأسعار');
        $this->get(route('plans.edit', $this->small))->assertOk()->assertSee('name="min_orders"', false)->assertSee('name="discount_price"', false);
        $this->post(route('discount-codes.close-group', $code), ['revision' => app(GroupPricing::class)->revision($code)])->assertRedirect();
        $this->assertNotNull($code->orders()->first()->group_pricing_batch_id);
    }

    public function test_bulk_cancel_and_restore_recalculate_open_groups_and_reject_locked_restore(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) $last = $this->order($code);
        $this->actAsAdmin();
        $this->postJson(route('orders.bulkUpdateStatus'), ['order_ids' => [$last->id], 'status' => 'Canceled'])->assertOk();
        $this->assertEquals([20], $this->prices($code));
        $last->refresh()->update(['status' => 'new_order']);
        $last->delete();
        $this->postJson(route('orders.bulkRestore'), ['order_ids' => [$last->id]])->assertOk();
        $this->assertEquals([18], $this->prices($code));
        app(GroupPricing::class)->close($code);
        $last->refresh()->delete();
        $this->postJson(route('orders.bulkRestore'), ['order_ids' => [$last->id]])->assertUnprocessable();
        $this->assertTrue(Order::withTrashed()->find($last->id)->trashed());
    }

    public function test_bulk_cancellation_after_design_excludes_the_order_from_group_pricing_and_dispatch(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) {
            $last = $this->order($code);
        }
        $this->assertEquals([18], $this->prices($code));
        $this->actAsAdmin();
        $this->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => [$last->id], 'status' => Order::STATUS_CANCELED_AFTER_DESIGN,
        ])->assertOk();
        $this->assertSame(4, $code->activeOrderCount());
        $this->assertEquals([20], $this->prices($code));
        $this->postJson(route('orders.updateStatus'), [
            'id' => $last->id, 'status' => Order::STATUS_OUT_FOR_DELIVERY,
        ])->assertUnprocessable();
        $this->assertSame(Order::STATUS_CANCELED_AFTER_DESIGN, $last->fresh()->status);
    }

    public function test_adoption_reprices_old_unshipped_orders_and_preserves_existing_shipments(): void
    {
        $code = $this->code('OLD');
        $code->forceFill(['group_locked_at' => now(), 'locked_order_count' => 5, 'locked_discount' => 6])->save();
        $oldOrder = ['discount_code_id' => $code->id, 'final_price' => 20, 'final_price_with_discount' => 14];
        $shipped = Order::findOrFail(DB::table('orders')->insertGetId($oldOrder + ['status' => 'Received', 'logestechs_order_id' => 'first-parcel']));
        $otherParcel = Order::findOrFail(DB::table('orders')->insertGetId($oldOrder + ['status' => 'out_for_delivery', 'logestechs_order_id' => 'second-parcel']));
        $pending = Order::findOrFail(DB::table('orders')->insertGetId($oldOrder + ['status' => 'new_order']));
        DB::table('orders')->insert([
            $oldOrder + ['status' => 'Printed'],
            $oldOrder + ['status' => 'preparing'],
            $oldOrder + ['status' => 'Canceled'],
        ]);

        $migration = require database_path('migrations/2026_12_05_100000_allow_reusing_group_discount_codes.php');
        $migration->up();
        $events = DB::table('group_pricing_events')->count();
        $migration->up();

        $this->assertEquals(18, $pending->fresh()->final_price_with_discount);
        $this->assertNull($pending->fresh()->group_pricing_batch_id);
        $this->assertEquals(14, $shipped->fresh()->final_price_with_discount);
        $this->assertEquals(14, $otherParcel->fresh()->final_price_with_discount);
        $this->assertEquals([$shipped->id], $shipped->fresh()->shipmentGroup()->pluck('id')->all());
        $this->assertNotSame($shipped->fresh()->group_pricing_batch_id, $otherParcel->fresh()->group_pricing_batch_id);
        $this->assertEquals($events, DB::table('group_pricing_events')->count());
        $this->assertEquals(5, $code->activeOrderCount());
        $this->assertEquals(18, $this->order($code)->final_price_with_discount);
    }
}
