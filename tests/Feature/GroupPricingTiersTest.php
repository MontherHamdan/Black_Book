<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\GroupPricing;
use App\Services\PlanTiers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class GroupPricingTiersTest extends TestCase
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
            $table->boolean('is_group')->default(true);
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->decimal('discount_value', 10, 2)->nullable();
            $table->string('discount_type')->nullable();
            $table->string('code_name')->nullable();
            foreach (['university_id', 'governorate_id', 'city_id', 'area_id'] as $field) $table->unsignedBigInteger($field)->nullable();
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('discount_code_id')->nullable();
            $table->string('logestechs_order_id')->nullable();
        });
        (require database_path('migrations/2026_12_04_180000_add_group_pricing_tiers.php'))->up();
    }

    private function tiers(): array
    {
        return [['min_orders' => 5, 'max_orders' => 10, 'discount' => 2],
            ['min_orders' => 11, 'max_orders' => null, 'discount' => 3]];
    }

    private function code(string $name = 'GROUP', ?Plan $plan = null): DiscountCode
    {
        $plan ??= Plan::create(['title' => 'Graduates', 'discount_price' => 3, 'book_price' => 20, 'tiers' => $this->tiers()]);
        return DiscountCode::create(['discount_code' => $name, 'is_group' => true, 'plan_id' => $plan->id]);
    }

    private function order(DiscountCode $code, array $data = []): Order
    {
        return Order::create(array_merge(['discount_code_id' => $code->id, 'status' => 'new_order',
            'final_price' => 20, 'final_price_with_discount' => 20, 'customer_edit_enabled' => true], $data));
    }

    public function test_crossing_ten_reprices_every_member_and_each_code_has_its_own_count(): void
    {
        $a = $this->code();
        $b = $this->code('OTHER', $a->plan);
        $other = $this->order($b);
        for ($i = 0; $i < 10; $i++) $this->order($a);
        $this->assertEquals([18], $a->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $last = $this->order($a);
        $this->assertEquals([17], $a->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $this->assertEquals(20, $other->fresh()->final_price_with_discount);
        $last->update(['status' => 'Canceled']);
        $this->assertEquals([18], $a->orders()->notCanceled()->pluck('final_price_with_discount')->unique()->values()->all());
        $last->update(['status' => 'new_order']);
        $this->assertEquals([17], $a->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $last->delete();
        $this->assertEquals([18], $a->orders()->notCanceled()->pluck('final_price_with_discount')->unique()->values()->all());
        $last->restore();
        $this->assertEquals([17], $a->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $this->assertGreaterThan(0, DB::table('group_pricing_events')->where('discount_code_id', $a->id)->count());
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

    public function test_close_freezes_prices_disables_editing_and_rejects_late_joiners(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) $this->order($code);
        $pricing = app(GroupPricing::class);
        $pricing->close($code, $pricing->revision($code));
        $this->assertNotNull($code->fresh()->group_locked_at);
        $this->assertFalse($code->orders()->first()->customer_edit_enabled);
        $code->orders()->first()->update(['status' => 'Canceled']);
        $this->assertEquals([18], $code->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $code->plan->update(['tiers' => [['min_orders' => 1, 'max_orders' => null, 'discount' => 10]]]);
        $pricing->reprice($code->fresh());
        $this->assertEquals(2, $code->fresh()->effectiveDiscount()['value']);
        $this->assertEquals([18], $code->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $this->expectException(ValidationException::class);
        $this->order($code);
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
        $this->assertNull($code->fresh()->group_locked_at);
    }

    public function test_locked_price_and_customer_edit_cannot_be_changed(): void
    {
        $code = $this->code(); $order = $this->order($code);
        app(GroupPricing::class)->close($code);
        foreach ([['final_price_with_discount' => 1], ['customer_edit_enabled' => true]] as $change) {
            try { $order->fresh()->update($change); $this->fail('Expected locked price rejection'); }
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
        app(GroupPricing::class)->assertDispatchable($order);
        $order->refresh()->update(['status' => 'out_for_delivery']);
        $this->assertSame('out_for_delivery', $order->fresh()->status);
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
        $this->getJson('/api/v1/discount_codes/check?code=GROUP')->assertUnprocessable();
    }

    public function test_tiers_reject_overlaps_gaps_descending_discounts_and_finite_last_range(): void
    {
        $this->assertEquals($this->tiers(), PlanTiers::validate($this->tiers()));
        foreach ([
            [['min_orders' => 5, 'max_orders' => 10, 'discount' => 2], ['min_orders' => 10, 'max_orders' => null, 'discount' => 3]],
            [['min_orders' => 5, 'max_orders' => 10, 'discount' => 2], ['min_orders' => 12, 'max_orders' => null, 'discount' => 3]],
            [['min_orders' => 5, 'max_orders' => 10, 'discount' => 3], ['min_orders' => 11, 'max_orders' => null, 'discount' => 2]],
            [['min_orders' => 5, 'max_orders' => 10, 'discount' => 2]],
        ] as $tiers) {
            try { PlanTiers::validate($tiers); $this->fail('Expected invalid tiers'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('tiers', $e->errors()); }
        }
    }

    public function test_admin_plan_changes_reprice_only_open_codes_and_designer_cannot_close(): void
    {
        $a = $this->code(); $b = $this->code('LOCKED', $a->plan);
        $open = $this->order($a); $frozen = $this->order($b);
        app(GroupPricing::class)->close($b);
        $admin = (new User)->forceFill(['id' => 1, 'role' => 'admin', 'is_admin' => true]);
        $this->actingAs($admin)->put(route('plans.update', $a->plan), ['title' => 'Updated', 'book_price' => 20,
            'tiers' => [['min_orders' => 1, 'max_orders' => null, 'discount' => 4]]])->assertRedirect();
        $this->assertEquals(16, $open->fresh()->final_price_with_discount);
        $this->assertEquals(20, $frozen->fresh()->final_price_with_discount);
        $designer = (new User)->forceFill(['id' => 2, 'role' => 'designer', 'is_admin' => false]);
        $this->actingAs($designer)->post(route('discount-codes.close-group', $a), ['revision' => app(GroupPricing::class)->revision($a->fresh())])->assertForbidden();
    }

    public function test_checkout_at_boundary_uses_projected_price_and_retries_do_not_add_members(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 10; $i++) $this->order($code);
        DB::table('book_types')->where('id', 1)->update(['price' => 20]);
        DB::table('page_options')->insert(['pages' => 150, 'extra_price' => 0]);
        $payload = ['user_gender' => 'female', 'book_type_id' => 1, 'book_design_id' => 1,
            'user_type' => 'university', 'username_ar' => 'ليان', 'username_en' => 'Layan',
            'user_phone_number' => '0790000000', 'is_sponge' => false, 'pages_number' => 150,
            'delivery_number_one' => '0790000000', 'delivery_target' => 'university', 'delivery_university_id' => 1,
            'university_id' => 1, 'university_major_id' => 1, 'gift_type' => 'none',
            'discount_code_id' => $code->id, 'final_price' => 20, 'final_price_with_discount' => 18,
            'submission_key' => 'b087e278-d070-435e-a810-74a354c37f94'];
        $this->postJson('/api/v1/orders', $payload)->assertUnprocessable()->assertJsonValidationErrors('final_price');
        $this->assertSame(10, $code->orders()->count());
        $payload['final_price_with_discount'] = 17;
        $created = $this->postJson('/api/v1/orders', $payload)->assertCreated()
            ->assertJsonPath('pricing.final_price_with_discount', 17)
            ->assertJsonPath('group_pricing.locked', false)->assertJsonPath('group_pricing.order_count', 11);
        $this->assertEquals([17], $code->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        app(GroupPricing::class)->close($code);
        $this->postJson('/api/v1/orders', $payload)->assertCreated()->assertJsonPath('order.id', $created->json('order.id'));
        $this->assertSame(11, $code->orders()->count());
    }

    public function test_migration_preserves_old_prices_and_locks_existing_groups(): void
    {
        $migration = require database_path('migrations/2026_12_04_180000_add_group_pricing_tiers.php');
        $migration->down();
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

    public function test_admin_review_renders_and_freezes_group_using_its_review_revision(): void
    {
        $code = $this->code(); $this->order($code);
        $this->actingAs((new User)->forceFill(['id' => 1, 'role' => 'admin', 'is_admin' => true]));
        $this->get(route('discount-codes.group', $code))->assertOk()->assertSee('اعتماد المجموعة وتثبيت الأسعار');
        $this->get(route('plans.edit', $code->plan))->assertOk()->assertSee('tiers[0][min_orders]', false);
        $this->post(route('discount-codes.close-group', $code), ['revision' => app(GroupPricing::class)->revision($code)])->assertRedirect();
        $this->assertNotNull($code->fresh()->group_locked_at);
    }

    public function test_bulk_cancel_and_restore_recalculate_open_groups_and_reject_locked_restore(): void
    {
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) $last = $this->order($code);
        $this->actingAs((new User)->forceFill(['id' => 1, 'role' => 'admin', 'is_admin' => true]));
        $this->postJson(route('orders.bulkUpdateStatus'), ['order_ids' => [$last->id], 'status' => 'Canceled'])->assertOk();
        $this->assertEquals([20], $code->orders()->notCanceled()->pluck('final_price_with_discount')->unique()->values()->all());
        $last->refresh()->update(['status' => 'new_order']);
        $last->delete();
        $this->postJson(route('orders.bulkRestore'), ['order_ids' => [$last->id]])->assertOk();
        $this->assertEquals([18], $code->orders()->pluck('final_price_with_discount')->unique()->values()->all());
        $last->refresh()->delete();
        app(GroupPricing::class)->close($code);
        $this->postJson(route('orders.bulkRestore'), ['order_ids' => [$last->id]])->assertUnprocessable();
        $this->assertTrue(Order::withTrashed()->find($last->id)->trashed());
    }
}
