<?php

namespace Tests\Feature;

use App\Http\Controllers\DeliveryDispatchController;
use App\Http\Controllers\DiscountCodeController;
use App\Models\Customer;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Traits\LogesTechsIntegration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class OrderDiscountPricingTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
        Http::preventStrayRequests();

        (require database_path('migrations/2026_02_19_205151_create_plans_table.php'))->up();
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('discount_code');
            $table->string('code_name')->nullable();
            $table->boolean('is_group')->default(false);
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->integer('discount_value')->nullable();
            $table->string('discount_type')->nullable();
            foreach (['university_id', 'governorate_id', 'city_id', 'area_id'] as $field) {
                $table->unsignedBigInteger($field)->nullable();
            }
            $table->string('user_phone_number')->nullable();
            $table->string('delivery_number_two')->nullable();
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            foreach (['discount_code_id', 'governorate_id', 'city_id', 'area_id', 'book_color_id'] as $field) {
                $table->unsignedBigInteger($field)->nullable();
            }
            $table->string('logestechs_order_id')->nullable();
            $table->string('delivery_number_two')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->string('designer_design_file')->nullable();
            $table->boolean('designer_done')->default(false);
            $table->timestamp('designer_done_at')->nullable();
            $table->decimal('designer_commission', 10, 2)->nullable();
        });
        // Real schema: group locking columns and per-plan ranges. No plan below has a range, so these
        // cases cover the transition rule: group codes keep their own plan's flat discount.
        (require database_path('migrations/2026_12_04_180000_add_group_pricing_tiers.php'))->up();
        (require database_path('migrations/2026_12_05_090000_give_each_group_plan_its_own_range.php'))->up();
        (require database_path('migrations/2026_12_05_100000_allow_reusing_group_discount_codes.php'))->up();
        (require database_path('migrations/2026_12_05_110000_add_availability_to_discount_codes.php'))->up();
        (require database_path('migrations/2026_12_12_000000_add_expected_order_count_to_discount_codes.php'))->up();
        foreach (['governorates', 'cities', 'areas'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('logestechs_id');
            });
            DB::table($name)->insert(['id' => 1, 'logestechs_id' => 11]);
        }
        DB::table('book_types')->where('id', 1)->update(['price' => 25]);
        DB::table('page_options')->insert(['pages' => 150, 'extra_price' => 5]);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'user_gender' => 'female', 'book_type_id' => 1, 'book_design_id' => 1,
            'user_type' => 'university', 'username_ar' => 'ليان', 'username_en' => 'Layan',
            'user_phone_number' => '0790000000', 'is_sponge' => false, 'pages_number' => 150,
            'delivery_number_one' => '0790000000', 'delivery_target' => 'home',
            'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1,
            'university_id' => 1, 'university_major_id' => 1, 'gift_type' => 'none',
        ], $extra);
    }

    private function groupCode(): DiscountCode
    {
        $plan = Plan::create([
            'title' => 'Three people', 'discount_price' => 5.25,
            'book_price' => 19.75, 'person_number' => '3',
        ]);

        return DiscountCode::create([
            'discount_code' => 'GROUP5', 'is_group' => true, 'plan_id' => $plan->id,
            'user_phone_number' => '0790000000', 'university_id' => 1,
        ]);
    }

    private function ordinaryCode(string $type = 'byJd', int $value = 5): DiscountCode
    {
        return DiscountCode::create([
            'discount_code' => 'SAVE', 'is_group' => false,
            'discount_type' => $type, 'discount_value' => $value,
        ]);
    }

    private function admin(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'is_admin' => true]));
    }

    private function shipmentOrder(DiscountCode $code, array $extra = []): Order
    {
        return Order::create(array_merge($this->payload(), [
            'discount_code_id' => $code->id, 'final_price' => 30,
            'final_price_with_discount' => 25, 'status' => 'Printed',
        ], $extra));
    }

    public function test_group_check_and_saved_orders_use_the_plan_discount_before_and_after_completion(): void
    {
        $code = $this->groupCode();
        $this->getJson('/api/v1/discount_codes/check?code=GROUP5')
            ->assertOk()->assertJsonPath('discount_value', 5.25)->assertJsonPath('discount_type', 'byJd');

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/orders', $this->payload([
                'discount_code_id' => $code->id,
                'final_price' => 30, 'final_price_with_discount' => 24.75,
            ]))->assertCreated();
        }

        foreach ($code->orders as $order) {
            $this->assertSame(30.0, (float) $order->final_price);
            $this->assertSame(24.75, (float) $order->final_price_with_discount);
            $this->assertSame(24.75, $order->pricingSummary()['applied_price']);
        }

        $code->plan->update(['discount_price' => 8]);
        $saved = $code->orders()->first();
        $this->assertSame(5.25, $saved->pricingSummary()['discount_amount']);
        $this->assertSame(24.75, $saved->pricingSummary()['applied_price']);
    }

    public function test_approving_a_group_order_closes_editing_for_that_order(): void
    {
        $this->admin();
        $code = $this->groupCode();
        $selected = $this->shipmentOrder($code, ['customer_edit_enabled' => true]);
        $other = $this->shipmentOrder($code, ['customer_edit_enabled' => true]);

        $this->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => [$selected->id], 'status' => Order::STATUS_COMPLETED,
        ])->assertOk();

        $this->assertFalse($selected->refresh()->customer_edit_enabled);
        $this->assertNull($selected->group_pricing_batch_id);
        $this->assertTrue($other->refresh()->customer_edit_enabled);
    }

    public static function individualDiscounts(): array
    {
        return [
            'percentage applies to whole order' => ['percentage', 10, 27.0],
            'full percentage discount covers whole order' => ['percentage', 100, 0.0],
            'oversized percentage is capped at whole order' => ['percentage', 150, 0.0],
            'fixed discount' => ['byJd', 5, 25.0],
            'fixed discount may include extras' => ['byJd', 28, 2.0],
            'fixed discount cannot go negative' => ['byJd', 40, 0.0],
        ];
    }

    public function test_admin_controls_code_availability_and_dates_block_new_checkout(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 5)->startOfDay());
        $this->admin();
        $form = [
            'discount_code' => 'DATED', 'is_group' => '0', 'discount_value' => 5, 'discount_type' => 'byJd',
            'is_active' => '1', 'starts_on' => '2026-12-06', 'ends_on' => '2026-12-07',
        ];
        $this->post(route('discount-codes.store'), $form)->assertRedirect(route('discount-codes.index'));
        $code = DiscountCode::where('discount_code', 'DATED')->firstOrFail();
        $this->get(route('discount-codes.edit', $code))->assertOk()
            ->assertSee('تاريخ البدء')->assertSee('2026-12-06')->assertSee('2026-12-07');
        $this->get(route('discount-codes.index'))->assertOk()->assertSee('لم يبدأ بعد');
        $this->putJson(route('discount-codes.update', $code), ['ends_on' => '2026-12-05'] + $form)
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $check = '/api/v1/discount_codes/check?code=DATED';
        $this->getJson($check)->assertUnprocessable()->assertJsonPath('message', 'كود الخصم لم يبدأ بعد.');
        $this->travelTo(now()->setDate(2026, 12, 6)->startOfDay());
        $this->getJson($check)->assertOk();
        $this->travelTo(now()->setDate(2026, 12, 7)->endOfDay());
        $this->getJson($check)->assertOk();
        $this->put(route('discount-codes.update', $code), ['is_active' => '0'] + $form)
            ->assertRedirect(route('discount-codes.index'));
        $this->getJson($check)->assertUnprocessable()->assertJsonPath('message', 'كود الخصم غير فعّال.');
        $checkout = $this->payload(['discount_code_id' => $code->id, 'final_price' => 30, 'final_price_with_discount' => 25]);
        $this->postJson('/api/v1/orders', $checkout)->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');
        $this->assertDatabaseCount('orders', 0);
        $this->put(route('discount-codes.update', $code), $form)->assertRedirect(route('discount-codes.index'));
        $this->postJson('/api/v1/orders', $checkout)->assertCreated();
        $this->travelTo(now()->setDate(2026, 12, 8)->startOfDay());
        $this->getJson($check)->assertUnprocessable()->assertJsonPath('message', 'انتهت صلاحية كود الخصم.');
        $this->postJson('/api/v1/orders', $checkout)->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_checkout_copies_group_delivery_from_the_code(): void
    {
        $code = $this->groupCode();
        DB::table('universities')->insert(['id' => 2]);
        $code->update(['university_id' => 2, 'user_phone_number' => '0781234567', 'delivery_number_two' => '0771234567']);
        $payload = $this->payload(['discount_code_id' => $code->id, 'delivery_number_two' => '0791234567']);

        $this->postJson('/api/v1/orders', $payload)->assertCreated()
            ->assertJsonPath('order.delivery_target', 'university')
            ->assertJsonPath('order.delivery_university_id', 2)
            ->assertJsonPath('order.university_id', 1)
            ->assertJsonPath('order.governorate_id', null)
            ->assertJsonPath('order.delivery_number_one', '0781234567')
            ->assertJsonPath('order.delivery_number_two', '0771234567')
            ->assertJsonPath('order.user_phone_number', '0790000000');

        $code->update(['university_id' => null, 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'delivery_number_two' => null]);
        $this->postJson('/api/v1/orders', array_replace($payload, [
            'delivery_target' => 'university', 'delivery_university_id' => 999,
            'governorate_id' => 999, 'city_id' => 999, 'area_id' => 999,
        ]))->assertCreated()
            ->assertJsonPath('order.delivery_target', 'home')
            ->assertJsonPath('order.delivery_university_id', null)
            ->assertJsonPath('order.governorate_id', 1)
            ->assertJsonPath('order.city_id', 1)
            ->assertJsonPath('order.area_id', 1)
            ->assertJsonPath('order.delivery_number_two', null);

        $code->update(['area_id' => null]);
        $this->postJson('/api/v1/orders', $payload)->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');
        $this->assertDatabaseCount('orders', 2);
    }

    #[DataProvider('individualDiscounts')]
    public function test_individual_discount_prices_are_validated_and_persisted(string $type, int $value, float $expected): void
    {
        $code = $this->ordinaryCode($type, $value);
        $response = $this->postJson('/api/v1/orders', $this->payload([
            'discount_code_id' => $code->id, 'final_price' => 30,
            'final_price_with_discount' => $expected,
        ]))->assertCreated();

        $this->assertSame($expected, (float) $response->json('pricing.final_price_with_discount'));
        $this->assertSame($expected, (float) Order::firstOrFail()->final_price_with_discount);
    }

    public function test_no_code_keeps_the_full_total_and_stale_frontend_prices_do_not_create_an_order(): void
    {
        $this->postJson('/api/v1/orders', $this->payload())->assertCreated();
        $this->assertSame(30.0, (float) Order::first()->final_price_with_discount);

        $code = $this->ordinaryCode('percentage', 10);
        $this->postJson('/api/v1/orders', $this->payload([
            'discount_code_id' => $code->id, 'final_price' => 30,
            'final_price_with_discount' => 27.5,
        ]))->assertUnprocessable();
        $this->assertSame(1, Order::count());
    }

    public function test_percentage_discount_applies_to_all_order_extras(): void
    {
        $code = $this->ordinaryCode('percentage', 20);

        // Book (25) + Pages (5) + Decoration (2.5) + Custom Gift (3) = 35.50
        // 20% off whole order = 35.50 - 7.10 = 28.40
        $response = $this->postJson('/api/v1/orders', $this->payload([
            'discount_code_id' => $code->id,
            'book_decorations_id' => 1,
            'gift_type' => 'custom',
            'gift_title' => 'إهداء تخرج',
        ]))->assertCreated();

        $this->assertSame(35.5, (float) $response->json('pricing.final_price'));
        $this->assertSame(28.4, (float) $response->json('pricing.final_price_with_discount'));

        $order = Order::firstOrFail();
        $this->assertSame(35.5, (float) $order->final_price);
        $this->assertSame(28.4, (float) $order->final_price_with_discount);
    }

    public function test_group_counts_exclude_canceled_and_deleted_orders(): void
    {
        $code = $this->groupCode();
        $this->shipmentOrder($code);
        $this->shipmentOrder($code, ['status' => null]);
        $this->shipmentOrder($code, ['status' => 'Canceled']);
        $this->shipmentOrder($code, ['status' => 'canceled']);
        $this->shipmentOrder($code)->delete();

        $this->assertSame(2, $code->orders()->notCanceled()->count());
        $view = app(DiscountCodeController::class)->index();
        $firstCode = $view->getData()['discountCodes']->first();
        $this->assertSame(2, $firstCode->orders_count);
        $this->assertSame(2, $firstCode->canceled_orders_count);
    }

    public function test_all_orders_filters_by_discount_code_id(): void
    {
        $this->admin();
        $targetCode = $this->ordinaryCode('percentage', 15);
        $otherCode = DiscountCode::create([
            'discount_code' => 'OTHER',
            'is_group' => false,
            'discount_type' => 'byJd',
            'discount_value' => 3,
            'user_phone_number' => '',
        ]);

        $matchedOne = $this->shipmentOrder($targetCode);
        $matchedTwo = $this->shipmentOrder($targetCode, ['status' => 'Canceled']);
        $this->shipmentOrder($otherCode);

        $request = \Illuminate\Http\Request::create('/all-orders', 'GET', [
            'discount_code_id' => $targetCode->id,
        ]);
        $data = app(\App\Http\Controllers\AllOrdersController::class)->index($request)->getData();

        $this->assertSame($targetCode->id, $data['selectedDiscountCode']->id);
        $this->assertEqualsCanonicalizing(
            [$matchedOne->id, $matchedTwo->id],
            $data['orders']->getCollection()->pluck('id')->all()
        );
    }

    public static function dispatchRoutes(): array
    {
        return [['orders.updateStatus'], ['orders.bulkUpdateStatus']];
    }

    private function dispatch(string $route, array $ids)
    {
        $this->admin();
        Http::fake(['apisv2.logestechs.com/*' => Http::response(['id' => 1234], 200)]);

        return $this->sendShipment($route, $ids);
    }

    private function sendShipment(string $route, array $ids)
    {
        $selected = Order::findOrFail($ids[0]);
        $confirmation = $selected->isGroupOrder()
            ? $this->getJson(route('delivery-dispatch.previewShipment', $selected))->assertOk()->json('confirmation')
            : null;

        return $this->postJson(route($route), [
            'id' => $selected->id, 'order_ids' => $ids, 'status' => Order::STATUS_OUT_FOR_DELIVERY,
            'shipment_confirmation' => $confirmation,
        ]);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_group_dispatch_excludes_canceled_orders_from_quantity_cod_and_updates(string $route): void
    {
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code);
        $second = $this->shipmentOrder($code, ['final_price_with_discount' => 20]);
        $canceled = $this->shipmentOrder($code, ['status' => 'Canceled', 'logestechs_order_id' => '999', 'final_price_with_discount' => 99]);
        $lowercase = $this->shipmentOrder($code, ['status' => 'canceled']);
        $deleted = $this->shipmentOrder($code);
        $deleted->delete();

        $this->dispatch($route, [$first->id, $second->id, $canceled->id, $lowercase->id])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['pkg']['quantity'] === 2 && (float) $request['pkg']['cod'] === 45.0);
        $this->assertSame('out_for_delivery', $second->fresh()->status);
        $this->assertSame('1234', $second->fresh()->logestechs_order_id);
        $this->assertSame('Canceled', $canceled->fresh()->status);
        $this->assertSame('999', $canceled->fresh()->logestechs_order_id);
        $this->assertSame('canceled', $lowercase->fresh()->status);
        $this->assertNull($lowercase->fresh()->logestechs_order_id);
        $this->assertNull($deleted->fresh()->logestechs_order_id);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_reusing_a_group_code_creates_a_separate_shipment(string $route): void
    {
        $this->admin();
        Http::fakeSequence('apisv2.logestechs.com/*')->push(['id' => 1234])->push(['id' => 2345]);
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code, ['final_price_with_discount' => 25]);
        $send = fn (Order $order) => $this->sendShipment($route, [$order->id]);
        $send($first)->assertOk();

        $new = $this->shipmentOrder($code, ['final_price_with_discount' => 20]);
        $send($new)->assertOk();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['pkg']['invoiceNumber'] === 'ORD-'.$new->id
            && $request['pkg']['quantity'] === 1 && (float) $request['pkg']['cod'] === 20.0);
        $this->assertSame('1234', $first->fresh()->logestechs_order_id);
        $this->assertEquals(25, $first->fresh()->final_price_with_discount);
        $this->assertSame('2345', $new->fresh()->logestechs_order_id);
        $this->assertNotSame($first->fresh()->group_pricing_batch_id, $new->fresh()->group_pricing_batch_id);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_individual_coupon_does_not_combine_shipments_or_reuse_another_customers_shipment(string $route): void
    {
        $code = $this->ordinaryCode();
        $first = $this->shipmentOrder($code);
        $other = $this->shipmentOrder($code, ['logestechs_order_id' => '999', 'final_price_with_discount' => 20]);

        $this->dispatch($route, [$first->id])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['pkg']['quantity'] === 1 && (float) $request['pkg']['cod'] === 25.0);
        $this->assertSame('1234', $first->fresh()->logestechs_order_id);
        $this->assertSame('999', $other->fresh()->logestechs_order_id);
        $this->assertSame('Printed', $other->fresh()->status);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_dispatch_collects_the_recalculated_price_after_a_coupon_change(string $route): void
    {
        $this->admin();
        $order = $this->shipmentOrder($this->ordinaryCode());
        $percent = DiscountCode::create(['discount_code' => 'PERCENT', 'is_group' => false, 'discount_type' => 'percentage', 'discount_value' => 10]);
        $this->putJson(route('orders.updateCoreData', $order), ['discount_code_id' => $percent->id])->assertOk();
        $this->assertEquals(27, $order->fresh()->final_price_with_discount);

        $this->dispatch($route, [$order->id])->assertOk();
        Http::assertSent(fn ($request) => (float) $request['pkg']['cod'] === 27.0);
        $this->assertSame('1234', $order->fresh()->logestechs_order_id);
        $this->putJson(route('orders.updateCoreData', $order), ['discount_code_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_code_id');
    }

    #[DataProvider('dispatchRoutes')]
    public function test_shipment_sends_blackbook_empty_notes_and_the_product_name(string $route): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->text('note')->nullable());
        DB::table('book_types')->where('id', 1)->update(['name_ar' => 'دفتر تخرج مع ستاند عادي']);
        $order = $this->shipmentOrder($this->ordinaryCode(), ['note' => 'ملاحظات خاصة بالتصميم']);

        $this->dispatch($route, [$order->id])->assertOk();

        Http::assertSent(fn ($request) => $request['pkg']['notes'] === ''
            && $request['pkg']['senderName'] === 'BlackBook'
            && $request['pkg']['businessSenderName'] === 'BlackBook'
            && $request['pkg']['description'] === 'دفتر تخرج مع ستاند عادي'
            && $request['pkg']['quantity'] === 1);
        $this->assertSame('ملاحظات خاصة بالتصميم', $order->fresh()->note);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_group_shipment_description_contains_only_the_selected_orders_product_name(string $route): void
    {
        DB::table('book_types')->where('id', 1)->update(['name_ar' => 'دفتر مع ستاند']);
        DB::table('book_types')->insert([
            ['id' => 2, 'price' => 30, 'name_ar' => 'دفتر بدون ستاند'],
            ['id' => 3, 'price' => 40, 'name_ar' => 'منتج ملغى'],
        ]);
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code);
        $this->shipmentOrder($code);
        $selected = $this->shipmentOrder($code, ['book_type_id' => 2]);
        $this->shipmentOrder($code, ['book_type_id' => 3, 'status' => 'Canceled']);
        $this->shipmentOrder($code, ['book_type_id' => 3])->delete();

        $this->dispatch($route, [$selected->id])->assertOk();

        Http::assertSent(fn ($request) => $request['pkg']['description'] === 'دفتر بدون ستاند'
            && $request['pkg']['notes'] === ''
            && $request['pkg']['senderName'] === 'BlackBook'
            && $request['pkg']['businessSenderName'] === 'BlackBook'
            && $request['pkg']['quantity'] === 3
            && (float) $request['pkg']['cod'] === 75.0);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_explicitly_selected_canceled_order_cannot_be_dispatched(string $route): void
    {
        $order = $this->shipmentOrder($this->groupCode(), ['status' => 'Canceled']);
        $this->dispatch($route, [$order->id])->assertUnprocessable();
        Http::assertNothingSent();
        $this->assertSame('Canceled', $order->fresh()->status);
    }

    public function test_delivery_groups_keep_individual_coupons_and_canceled_orders_separate(): void
    {
        $this->admin();
        $groupCode = $this->groupCode();
        $first = $this->shipmentOrder($groupCode);
        $second = $this->shipmentOrder($groupCode);
        $canceled = $this->shipmentOrder($groupCode, ['status' => 'Canceled']);
        $individualCode = $this->ordinaryCode();
        $individual = $this->shipmentOrder($individualCode);
        $other = $this->shipmentOrder($individualCode);

        $viewData = app(DeliveryDispatchController::class)->index(request())->getData();
        $groups = $viewData['deliveryGroups'];
        $stats = $viewData['deliveryStats'];

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $groups['group_'.$groupCode->id.'_pending']->pluck('id')->all());
        foreach ([$canceled, $individual, $other] as $solo) {
            $this->assertSame([$solo->id], $groups['individual_'.$solo->id]->pluck('id')->all());
        }

        $this->assertSame([
            'total_orders' => 5,
            'total_parcels' => 4,
            'group_parcels' => 1,
            'group_orders' => 2,
            'individual_parcels' => 3,
        ], $stats);
    }

    public function test_delivery_stats_count_across_all_pages_beyond_50_orders(): void
    {
        $this->admin();
        $groupCode = $this->groupCode();
        for ($i = 0; $i < 4; $i++) {
            $this->shipmentOrder($groupCode);
        }
        $individualCode = $this->ordinaryCode();
        for ($i = 0; $i < 51; $i++) {
            $this->shipmentOrder($individualCode);
        }

        $stats = app(DeliveryDispatchController::class)->index(request())->getData()['deliveryStats'];
        $this->assertSame([
            'total_orders' => 55,
            'total_parcels' => 52,
            'group_parcels' => 1,
            'group_orders' => 4,
            'individual_parcels' => 51,
        ], $stats);
    }

    #[DataProvider('dispatchRoutes')]
    public function test_group_dispatch_requires_confirmation_and_every_batch_order_to_be_printed(string $route): void
    {
        $this->admin();
        Http::fake(['apisv2.logestechs.com/*' => Http::response(['id' => 1234])]);
        $code = $this->groupCode();
        $selected = $this->shipmentOrder($code);
        $waiting = $this->shipmentOrder($code, ['status' => Order::STATUS_PREPARING]);
        app(\App\Services\GroupPricing::class)->close($code);
        $payload = ['id' => $selected->id, 'order_ids' => [$selected->id], 'status' => Order::STATUS_OUT_FOR_DELIVERY];

        $this->getJson(route('delivery-dispatch.previewShipment', $selected))->assertOk()
            ->assertJsonPath('orders.0.id', $selected->id)->assertJsonPath('orders.0.ready', true)
            ->assertJsonPath('orders.1.id', $waiting->id)->assertJsonPath('orders.1.ready', false)
            ->assertJsonPath('confirmation', null);
        $this->postJson(route($route), $payload)->assertConflict();
        $this->postJson(route($route), $payload + ['shipment_confirmation' => str_repeat('0', 64)])
            ->assertUnprocessable();
        if ($route === 'orders.bulkUpdateStatus') {
            $this->postJson(route($route), $payload + ['skip_logestechs' => true])->assertUnprocessable();
        }
        Http::assertNothingSent();
        $this->assertSame(Order::STATUS_PRINTED, $selected->fresh()->status);

        $waiting->update(['status' => Order::STATUS_PRINTED]);
        $this->sendShipment($route, [$selected->id])->assertOk()
            ->assertJsonPath('order_ids', [$selected->id, $waiting->id]);
        Http::assertSentCount(1);
        foreach ([$selected, $waiting] as $order) {
            $this->assertSame('1234', $order->refresh()->logestechs_order_id);
            $this->assertSame(Order::STATUS_OUT_FOR_DELIVERY, $order->status);
        }
    }

    public function test_a_changed_pending_batch_must_be_confirmed_again(): void
    {
        $this->admin();
        Http::fake();
        $code = $this->groupCode();
        $selected = $this->shipmentOrder($code);
        $oldConfirmation = $this->getJson(route('delivery-dispatch.previewShipment', $selected))->assertOk()->json('confirmation');
        $this->shipmentOrder($code);

        $this->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => [$selected->id],
            'status' => Order::STATUS_OUT_FOR_DELIVERY,
            'shipment_confirmation' => $oldConfirmation,
        ])->assertConflict();
        Http::assertNothingSent();
    }

    public function test_group_keeps_printed_status_without_a_waybill_and_retries_with_the_same_reference(): void
    {
        $this->admin();
        Http::fakeSequence('apisv2.logestechs.com/*')->push([])->push(['id' => 1234]);
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code);
        $second = $this->shipmentOrder($code);

        $this->sendShipment('orders.bulkUpdateStatus', [$second->id])->assertUnprocessable();
        $this->assertSame(Order::STATUS_PRINTED, $first->refresh()->status);
        $this->assertSame(Order::STATUS_PRINTED, $second->refresh()->status);
        $this->assertNull($first->logestechs_order_id);
        $this->assertNull($second->logestechs_order_id);
        $batchId = $first->group_pricing_batch_id;
        $this->assertNotNull($batchId);

        $this->sendShipment('orders.bulkUpdateStatus', [$first->id])->assertOk();
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('ORD-'.$first->id, $request['pkg']['invoiceNumber']);
            $this->assertSame(2, $request['pkg']['quantity']);
        }
        $this->assertSame($batchId, $second->refresh()->group_pricing_batch_id);
        $this->assertSame('1234', $second->logestechs_order_id);
    }

    public function test_delivery_search_keeps_the_full_matching_parcel_and_supports_coupon_lookup(): void
    {
        $this->admin();
        $code = $this->groupCode();
        $code->update(['code_name' => 'دفعة الجامعة']);
        $customer = Customer::create(['name' => 'سمر الخطيب', 'phone' => '0771234567', 'password' => 'unused']);
        $first = $this->shipmentOrder($code, [
            'customer_id' => $customer->id, 'username_ar' => 'ليان الحسن', 'delivery_number_two' => '0781234567',
        ]);
        $second = $this->shipmentOrder($code, ['username_ar' => 'مريم']);
        app(\App\Services\GroupPricing::class)->close($code);
        $batchKey = 'group_'.$code->id.'_'.$first->fresh()->group_pricing_batch_id;
        $later = $this->shipmentOrder($code, ['username_ar' => 'رانيا']);
        $individual = $this->shipmentOrder($this->ordinaryCode());
        $outside = $this->shipmentOrder($code, ['status' => Order::STATUS_PREPARING]);

        foreach (['#'.$first->id, 'ليان الحسن', 'سمر الخطيب', '0771234567', '+٩٦٢ ٧٨ ١٢٣ ٤٥٦٧'] as $search) {
            $page = $this->get(route('delivery-dispatch.index', ['search' => $search]))->assertOk();
            $this->assertSame(1, $page->viewData('paginatedShipments')->total());
            $this->assertEqualsCanonicalizing([$first->id, $second->id], $page->viewData('deliveryGroups')[$batchKey]->modelKeys());
        }

        foreach (['group5', 'دفعة الجامعة'] as $search) {
            $page = $this->get(route('delivery-dispatch.index', ['search' => $search]))->assertOk()->assertSee('مسح البحث');
            $this->assertSame(2, $page->viewData('paginatedShipments')->total());
            $this->assertEqualsCanonicalizing([$first->id, $second->id, $later->id], $page->viewData('deliveryGroups')->collapse()->pluck('id')->all());
        }

        $page = $this->get(route('delivery-dispatch.index', ['search' => 'save']))->assertOk();
        $this->assertSame([$individual->id], $page->viewData('deliveryGroups')->collapse()->pluck('id')->all());
        $this->get(route('delivery-dispatch.index', ['search' => '#'.$outside->id]))->assertOk()
            ->assertSee('ما في شحنات مطابقة للبحث');
    }

    public function test_arabic_delivery_search_matches_group_names_codes_and_members_without_showing_received_orders(): void
    {
        $this->admin();
        $code = $this->groupCode();
        $code->update(['code_name' => 'دُفْعَة الآداب', 'discount_code' => 'خَرّيجو مؤتة-25']);
        $first = $this->shipmentOrder($code, ['username_ar' => 'وَائِل أحمد']);
        $second = $this->shipmentOrder($code, ['username_ar' => 'مريم']);
        $this->shipmentOrder($code, ['username_ar' => 'هَناء', 'status' => Order::STATUS_RECEIVED]);
        $this->shipmentOrder($this->ordinaryCode());

        foreach (['دفعه الاداب', 'خريجو موته-25', 'وايل احمد', 'مَرْيَم'] as $search) {
            $page = $this->get(route('delivery-dispatch.index', ['search' => $search]))->assertOk();
            $this->assertSame(1, $page->viewData('paginatedShipments')->total());
            $this->assertEqualsCanonicalizing([$first->id, $second->id], $page->viewData('deliveryGroups')->collapse()->pluck('id')->all());
        }
        $this->get(route('delivery-dispatch.index', ['search' => 'هنا']))->assertOk()
            ->assertViewHas('deliveryGroups', fn ($groups) => $groups->isEmpty());
        $this->assertSame('خَرّيجو مؤتة-25', $code->fresh()->discount_code);
        $this->assertSame('دُفْعَة الآداب', $code->fresh()->code_name);
    }

    public function test_delivery_dispatch_hides_received_orders_from_the_list_search_and_counters(): void
    {
        $this->admin();
        $code = $this->groupCode();
        $pending = $this->shipmentOrder($code, ['status' => Order::STATUS_POSTPONED]);
        $receivedMember = $this->shipmentOrder($code, ['status' => Order::STATUS_RECEIVED]);
        $individual = $this->shipmentOrder($this->ordinaryCode());

        $this->get(route('delivery-dispatch.index'))->assertOk()->assertSee('value="Received"', false);
        $this->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => [$individual->id],
            'status' => Order::STATUS_RECEIVED,
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(Order::STATUS_RECEIVED, $individual->fresh()->status);

        $page = $this->get(route('delivery-dispatch.index'))->assertOk();
        $this->assertSame([$pending->id], $page->viewData('deliveryGroups')->collapse()->pluck('id')->all());
        $this->assertSame(1, $page->viewData('paginatedShipments')->total());
        $page->assertViewHas('deliveryStats', [
            'total_orders' => 1, 'total_parcels' => 1, 'group_parcels' => 1,
            'group_orders' => 1, 'individual_parcels' => 0,
        ]);

        $page = $this->get(route('delivery-dispatch.index', ['search' => 'group5']))->assertOk();
        $this->assertSame([$pending->id], $page->viewData('deliveryGroups')->collapse()->pluck('id')->all());
        foreach ([$individual, $receivedMember] as $order) {
            $this->get(route('delivery-dispatch.index', ['search' => '#'.$order->id]))->assertOk()
                ->assertSee('ما في شحنات مطابقة للبحث');
        }
    }

    public function test_delivery_search_filters_before_paginating_and_keeps_the_search_in_links(): void
    {
        $this->admin();
        $target = $this->ordinaryCode();
        $oldest = $this->shipmentOrder($target);
        for ($i = 0; $i < 50; $i++) {
            $this->shipmentOrder($target);
        }
        $this->shipmentOrder($this->groupCode());

        $page = $this->get(route('delivery-dispatch.index', ['search' => 'save']))->assertOk();
        $paginator = $page->viewData('paginatedShipments');
        $this->assertSame(51, $paginator->total());
        $this->assertStringContainsString('search=save', $paginator->nextPageUrl());
        $this->get($paginator->nextPageUrl())->assertOk()->assertViewHas('deliveryGroups',
            fn ($groups) => $groups->collapse()->pluck('id')->all() === [$oldest->id]);
    }

    public function test_delivery_dispatch_shows_all_members_of_a_batch_on_one_page(): void
    {
        $this->admin();
        $code = $this->groupCode();
        for ($i = 0; $i < 53; $i++) {
            $this->shipmentOrder($code);
        }
        app(\App\Services\GroupPricing::class)->close($code);
        $first = $code->orders()->oldest('id')->firstOrFail();

        $response = $this->get(route('delivery-dispatch.index'))->assertOk()
            ->assertSee(route('delivery-dispatch.previewShipment', $first), false)
            ->assertSee('js-group-shipment');
        $batchKey = 'group_'.$code->id.'_'.$first->group_pricing_batch_id;
        $this->assertCount(53, $response->viewData('deliveryGroups')[$batchKey]);
        $this->assertSame(1, $response->viewData('paginatedShipments')->total());
    }

    public function test_delivery_dispatch_can_return_individual_and_group_orders_to_preparing(): void
    {
        $this->admin();
        Http::fake();
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code, ['designer_design_file' => 'one.png']);
        $second = $this->shipmentOrder($code, ['designer_design_file' => 'two.png', 'status' => Order::STATUS_POSTPONED]);
        $withoutDesign = $this->shipmentOrder($code);
        $individual = $this->shipmentOrder($this->ordinaryCode(), [
            'status' => Order::STATUS_OUT_FOR_DELIVERY, 'logestechs_order_id' => '1234',
            'designer_design_file' => 'individual.png',
        ]);
        $received = $this->shipmentOrder($code, ['status' => Order::STATUS_RECEIVED]);

        $page = $this->get(route('delivery-dispatch.index'))->assertOk()
            ->assertSee('data-has-shipment="1"', false)
            ->assertSee('data-missing-design-count="1"', false);
        $this->assertSame(2, preg_match_all('/<option value="preparing"\s*>\s*قيد التجهيز\s*<\/option>/', $page->getContent()));
        foreach ([[$first->id, $second->id, $withoutDesign->id], [$individual->id]] as $orderIds) {
            $this->postJson(route('orders.bulkUpdateStatus'), [
                'order_ids' => $orderIds, 'status' => Order::STATUS_PREPARING,
            ])->assertOk()->assertJsonPath('success', true);
        }

        $this->get(route('delivery-dispatch.index'))->assertOk()
            ->assertViewHas('deliveryGroups', fn ($groups) => $groups->isEmpty());
        $binding = $this->get(route('notebook-binding.index'))->assertOk();
        $this->assertEqualsCanonicalizing([$first->id, $second->id, $individual->id], $binding->viewData('orders')->modelKeys());
        $this->assertSame(Order::STATUS_PREPARING, $withoutDesign->fresh()->status);
        $this->assertSame(Order::STATUS_RECEIVED, $received->fresh()->status);
        $this->assertSame('1234', $individual->fresh()->logestechs_order_id);
        Http::assertNothingSent();
    }

    public function test_delivery_dispatch_can_return_only_one_order_from_a_group_to_preparing(): void
    {
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code, ['designer_design_file' => 'one.png']);
        $selected = $this->shipmentOrder($code, ['designer_design_file' => 'two.png']);
        $third = $this->shipmentOrder($code);
        $this->dispatch('orders.bulkUpdateStatus', [$first->id])->assertOk();
        $batch = $selected->refresh()->group_pricing_batch_id;

        $page = $this->get(route('delivery-dispatch.index'))->assertOk();
        foreach ([$first, $selected, $third] as $order) {
            $page->assertSee('onclick="updateGroupStatus(this, ['.$order->id.'])"', false);
        }

        $this->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => [$selected->id], 'status' => Order::STATUS_PREPARING,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(Order::STATUS_PREPARING, $selected->refresh()->status);
        $this->assertSame($batch, $selected->group_pricing_batch_id);
        $this->assertSame('1234', $selected->logestechs_order_id);
        foreach ([$first, $third] as $other) {
            $this->assertSame(Order::STATUS_OUT_FOR_DELIVERY, $other->refresh()->status);
            $this->assertSame('1234', $other->logestechs_order_id);
        }
        $remaining = $this->get(route('delivery-dispatch.index'))->assertOk()
            ->viewData('deliveryGroups')['group_'.$code->id.'_'.$batch];
        $this->assertEqualsCanonicalizing([$first->id, $third->id], $remaining->pluck('id')->all());
        $this->get(route('notebook-binding.index'))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->modelKeys() === [$selected->id]);
        Http::assertSentCount(1);
    }

    public function test_delivery_dispatch_can_postpone_shipments_and_return_unshipped_orders_to_printed(): void
    {
        $this->admin();
        Http::fake();
        $code = $this->groupCode();
        $first = $this->shipmentOrder($code);
        $second = $this->shipmentOrder($code);
        $individual = Order::create($this->payload(['status' => Order::STATUS_PRINTED]));
        $groupIds = [$first->id, $second->id];

        $this->get(route('delivery-dispatch.index'))->assertOk()->assertSee('value="postponed"', false);
        foreach ([$groupIds, [$individual->id]] as $orderIds) {
            $this->postJson(route('orders.bulkUpdateStatus'), [
                'order_ids' => $orderIds,
                'status' => Order::STATUS_POSTPONED,
            ])->assertOk()->assertJsonPath('success', true);
        }

        $response = $this->get(route('delivery-dispatch.index'))->assertOk();
        $this->assertSame(2, $response->viewData('paginatedShipments')->total());
        $this->assertCount(2, $response->viewData('deliveryGroups')['group_'.$code->id.'_pending']);
        $this->assertSame(2, preg_match_all('/<option value="postponed"\s+selected>\s*مؤجل\s*<\/option>/', $response->getContent()));
        $response->assertSee('value="Printed"', false);
        foreach ([$first, $second, $individual] as $order) {
            $this->assertSame(Order::STATUS_POSTPONED, $order->fresh()->status);
        }

        $this->getJson(route('delivery-dispatch.previewShipment', $first))->assertOk()
            ->assertJsonPath('orders.0.ready', false)->assertJsonPath('confirmation', null);
        $this->postJson(route('orders.bulkUpdateStatus'), [
            'order_ids' => $groupIds,
            'status' => Order::STATUS_PRINTED,
        ])->assertOk()->assertJsonPath('success', true);
        $this->getJson(route('delivery-dispatch.previewShipment', $first))->assertOk()
            ->assertJsonPath('orders.0.ready', true)->assertJsonPath('orders.1.ready', true);
        Http::assertNothingSent();
    }

    public function test_direct_shipping_integration_rejects_a_canceled_order(): void
    {
        $shipping = new class { use LogesTechsIntegration; };
        $order = $this->shipmentOrder($this->groupCode(), ['status' => 'canceled']);
        $this->assertFalse($shipping->dispatchOrderToLogesTechs($order)['success']);
        Http::assertNothingSent();
    }

    public function test_individual_discount_code_can_be_created_and_updated_without_null_phone_error(): void
    {
        $this->admin();

        // Reproduce the pre-migration production schema where user_phone_number was NOT NULL
        Schema::table('discount_codes', function (Blueprint $table) {
            $table->string('user_phone_number')->default('')->nullable(false)->change();
        });

        $this->post(route('discount-codes.store'), [
            'code_name' => 'طلبات الاوشحة',
            'discount_code' => 'SASH10',
            'is_group' => '0',
            'discount_value' => 10,
            'discount_type' => 'percentage',
        ])->assertRedirect(route('discount-codes.index'));

        $code = DiscountCode::where('discount_code', 'SASH10')->firstOrFail();

        $this->put(route('discount-codes.update', $code->id), [
            'code_name' => 'طلبات الاوشحة',
            'discount_code' => 'وشاحي من بلاك بوك',
            'is_group' => '0',
            'discount_value' => 15,
            'discount_type' => 'percentage',
        ])->assertRedirect(route('discount-codes.index'));

        $code->refresh();
        $this->assertSame('وشاحي من بلاك بوك', $code->discount_code);
        $this->assertSame(15, $code->discount_value);
        $this->assertSame('', $code->user_phone_number);

        // Verify the new migration makes user_phone_number nullable as well
        (require database_path('migrations/2026_12_01_032500_make_user_phone_number_nullable_on_discount_codes_table.php'))->up();

        $nullableCode = DiscountCode::create([
            'discount_code' => 'NULLPHONE',
            'is_group' => false,
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'user_phone_number' => null,
        ]);
        $this->assertNull($nullableCode->fresh()->user_phone_number);
    }
}
