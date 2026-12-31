<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesignerAccountingController;
use App\Models\BookType;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class SupervisorCommissionDashboardTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('title')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->string('role')->default('designer');
            $table->decimal('base_order_price', 10, 2)->default(0);
            $table->decimal('decoration_price', 10, 2)->default(0);
            $table->decimal('custom_gift_price', 10, 2)->default(0);
            $table->decimal('internal_image_price', 10, 2)->default(0);
            $table->timestamp('penalized_until')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::create('diplomas', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
        });

        Schema::table('universities', function (Blueprint $table) {
            if (! Schema::hasColumn('universities', 'name')) {
                $table->string('name')->nullable();
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'additional_image_id')) {
                $table->json('additional_image_id')->nullable();
            }
            if (! Schema::hasColumn('orders', 'transparent_printing_id')) {
                $table->unsignedBigInteger('transparent_printing_id')->nullable();
            }
            if (! Schema::hasColumn('orders', 'diploma_id')) {
                $table->unsignedBigInteger('diploma_id')->nullable();
            }
            $table->string('logestechs_order_id')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            foreach ([
                'design_followup_note',
                'binding_followup_note',
                'notebook_followup_note',
            ] as $col) {
                if (! Schema::hasColumn('orders', $col)) {
                    $table->text($col)->nullable();
                }
            }
            if (! Schema::hasColumn('orders', 'designer_read_notes')) {
                $table->boolean('designer_read_notes')->default(false);
            }
            if (! Schema::hasColumn('orders', 'designer_done')) {
                $table->boolean('designer_done')->default(false);
            }
            if (! Schema::hasColumn('orders', 'designer_done_at')) {
                $table->timestamp('designer_done_at')->nullable();
            }
            if (! Schema::hasColumn('orders', 'designer_commission')) {
                $table->decimal('designer_commission', 10, 2)->nullable();
            }
            if (! Schema::hasColumn('orders', 'paid_commission')) {
                $table->decimal('paid_commission', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('orders', 'is_commission_paid')) {
                $table->boolean('is_commission_paid')->default(false);
            }
            if (! Schema::hasColumn('orders', 'commission_paid_at')) {
                $table->timestamp('commission_paid_at')->nullable();
            }
        });
    }

    private function createSupervisor(array $rates = []): User
    {
        return User::create(array_merge([
            'name' => 'Supervisor One',
            'email' => 'supervisor@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_SUPERVISOR,
            'is_admin' => false,
            'base_order_price' => 1.50,
            'decoration_price' => 0.25,
            'custom_gift_price' => 0.25,
            'internal_image_price' => 0.50,
        ], $rates));
    }

    public function test_supervisor_dashboard_calculates_and_renders_wallet_and_history(): void
    {
        $supervisor = $this->createSupervisor();

        // Order 1: Completed with decoration + custom gift + internal images => 1.50 + 0.25 + 0.25 + 0.50 = 2.50
        $orderOne = Order::create([
            'book_type_id' => 1,
            'designer_id' => $supervisor->id,
            'status' => 'Completed',
            'book_decorations_id' => 1,
            'gift_type' => 'custom',
            'gift_title' => 'إهداء تخرج',
            'additional_image_id' => [10, 11],
            'username_ar' => 'تالا',
            'design_followup_note' => 'ملاحظة للمراجعة',
            'designer_read_notes' => false,
        ]);

        // Order 2: Printed (base only) => 1.50
        $orderTwo = Order::create([
            'book_type_id' => 1,
            'designer_id' => $supervisor->id,
            'status' => 'Printed',
            'gift_type' => 'default',
            'username_ar' => 'رامي',
        ]);

        $this->actingAs($supervisor);
        $view = app(DashboardController::class)->index();
        $data = $view->getData();

        // 2.50 + 1.50 = 4.00
        $this->assertSame(4.0, (float) $data['totalCommission']);
        $this->assertCount(2, $data['historyOrders']);
        $this->assertSame(2.5, (float) $orderOne->fresh()->designer_commission);
        $this->assertSame(1.5, (float) $orderTwo->fresh()->designer_commission);

        // Supervisor can render dashboard wallet card & commission history
        $html = $view->render();
        $this->assertStringContainsString('المستحقات المعلقة', $html);
        $this->assertStringContainsString('4.00', $html);
        $this->assertStringContainsString('سجل العمولات المنجزة', $html);

        // Supervisor can dismiss follow-up notes
        $this->putJson(route('dashboard.dismissNotes', $orderOne->id))
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertTrue((bool) $orderOne->fresh()->designer_read_notes);
    }

    public function test_dashboard_shows_the_out_for_delivery_count_in_cards_and_chart(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN, 'is_admin' => true]));
        Order::create(['status' => Order::STATUS_OUT_FOR_DELIVERY]);
        Order::create(['status' => Order::STATUS_OUT_FOR_DELIVERY]);
        Order::create(['status' => Order::STATUS_OUT_FOR_DELIVERY])->delete();
        Order::create(['status' => Order::STATUS_RECEIVED]);

        $dashboard = $this->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('outForDeliveryCount', 2)
            ->assertViewHas('orderStatuses', fn (array $counts) => $counts[Order::STATUS_OUT_FOR_DELIVERY] === 2)
            ->assertSeeInOrder(['قيد التجهيز', 'خرج للتوصيل', '<div class="card-count">2</div>', 'تم التسليم'], false);

        foreach (['new_order', 'Pending', 'needs_modification', 'Completed', 'Printed',
            'preparing', 'out_for_delivery', 'Received', 'returned', 'Canceled'] as $status) {
            $dashboard->assertSee(route('orders.index', ['status' => $status, 'from' => 'dashboard']));
        }
    }

    public function test_dashboard_counts_postponed_and_canceled_after_design_separately_for_each_role(): void
    {
        $admin = (new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN, 'is_admin' => true]);
        $designer = (new User)->forceFill(['id' => 2, 'name' => 'Designer', 'role' => User::ROLE_DESIGNER]);
        Order::create(['status' => Order::STATUS_POSTPONED, 'designer_id' => $designer->id]);
        Order::create(['status' => Order::STATUS_POSTPONED, 'designer_id' => 3]);
        Order::create(['status' => Order::STATUS_CANCELED_AFTER_DESIGN, 'designer_id' => 3]);
        Order::create(['status' => Order::STATUS_CANCELED_AFTER_DESIGN, 'designer_id' => $designer->id])->delete();
        Order::create(['status' => Order::STATUS_CANCELED]);

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('totalOrders', 4)
            ->assertViewHas('canceledCount', 1)
            ->assertSeeInOrder([
                e(route('orders.index', ['status' => 'postponed', 'from' => 'dashboard'])),
                'مؤجل', '<div class="card-count">2</div>',
                e(route('orders.index', ['status' => 'canceled_after_design', 'from' => 'dashboard'])),
                'إلغاء بعد التصميم', '<div class="card-count">1</div>',
            ], false);
        $counts = $dashboard->viewData('orderStatuses');
        $this->assertSame(array_keys($dashboard->viewData('statusCards')), array_keys($counts));
        $this->assertSame(2, $counts[Order::STATUS_POSTPONED]);
        $this->assertSame(1, $counts[Order::STATUS_CANCELED_AFTER_DESIGN]);

        $this->actingAs($designer)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('postponedCount', 1)
            ->assertViewHas('canceledAfterDesignCount', 0)
            ->assertSeeInOrder(['إلغاء بعد التصميم', '<div class="card-count">0</div>'], false);
    }

    public function test_top_products_link_to_their_order_filters_in_sales_order(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN, 'is_admin' => true]));
        $other = BookType::create(['name_ar' => 'دفتر عادي', 'price' => 10]);
        $top = BookType::create(['name_ar' => 'دفتر تخرج', 'price' => 12]);
        $archived = BookType::create(['name_ar' => 'دفتر قديم', 'price' => 12]);
        Order::create(['book_type_id' => $other->id, 'status' => Order::STATUS_PENDING]);
        Order::create(['book_type_id' => $top->id, 'status' => Order::STATUS_NEW_ORDER]);
        Order::create(['book_type_id' => $top->id, 'status' => Order::STATUS_RECEIVED]);
        Order::create(['book_type_id' => $top->id])->delete();
        Order::create(['book_type_id' => $archived->id]);
        $archived->delete();

        $link = fn (BookType $book) => route('orders.index', ['book_type_id' => $book->id, 'from' => 'dashboard']);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder([
                'id="topSellingChart"',
                e($link($top)), 'data-order-count="2"', 'دفتر تخرج',
                e($link($other)), 'data-order-count="1"', 'دفتر عادي',
            ], false)
            ->assertDontSee($link($archived));
    }

    public function test_dashboard_hides_followup_notes_after_an_order_goes_out_for_delivery(): void
    {
        $designer = User::create([
            'name' => 'Designer',
            'email' => 'designer@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_DESIGNER,
        ]);
        $order = Order::create([
            'designer_id' => $designer->id,
            'status' => Order::STATUS_PREPARING,
            'design_followup_note' => 'ملاحظة للمراجعة',
        ]);
        $admin = (new User)->forceFill(['name' => 'Admin', 'role' => User::ROLE_ADMIN]);
        $supervisor = $this->createSupervisor();
        $modalId = 'id="notesModal-'.$order->id.'"';

        $this->actingAs($designer)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('designerNotes', fn ($notes) => $notes->modelKeys() === [$order->id])
            ->assertSee($modalId, false);

        $order->update(['status' => Order::STATUS_OUT_FOR_DELIVERY]);

        foreach ([$designer, $admin, $supervisor] as $user) {
            $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()
                ->assertViewHas('designerNotes', fn ($notes) => $notes->isEmpty())
                ->assertDontSee($modalId, false);
        }

        $order->update(['status' => Order::STATUS_RECEIVED]);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('designerNotes', fn ($notes) => $notes->isEmpty());
        $this->assertSame('ملاحظة للمراجعة', $order->fresh()->design_followup_note);
    }

    public function test_assigning_supervisor_and_settling_commission_in_accounting_works_end_to_end(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
        ]);
        $supervisor = $this->createSupervisor(['base_order_price' => 2.00]);

        $order = Order::create([
            'book_type_id' => 1,
            'status' => 'preparing',
            'gift_type' => 'none',
            'username_ar' => 'يزن',
        ]);

        // Assign supervisor on an already-preparing order -> recalculates commission immediately
        $this->actingAs($admin)
            ->postJson(route('orders.updateDesigner'), [
                'order_id' => $order->id,
                'designer_id' => $supervisor->id,
            ])
            ->assertOk();

        $this->assertSame(2.0, (float) $order->fresh()->designer_commission);

        // Accounting index lists supervisor with 2.00 unpaid
        $accountingData = app(DesignerAccountingController::class)->index()->getData();
        $listedSupervisor = $accountingData['designers']->firstWhere('id', $supervisor->id);
        $this->assertNotNull($listedSupervisor);
        $this->assertSame(2.0, (float) $listedSupervisor->unpaid_commission);

        // Admin settles supervisor balance -> supervisor dashboard pending commission becomes 0
        $this->actingAs($admin)
            ->post(route('designer-accounting.settle', $supervisor->id))
            ->assertRedirect();

        $this->actingAs($supervisor);
        $afterSettleData = app(DashboardController::class)->index()->getData();
        $this->assertSame(0.0, (float) $afterSettleData['totalCommission']);
        $this->assertTrue((bool) $order->fresh()->is_commission_paid);
    }
}
