<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderDeletionPermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('status');
            $table->unsignedBigInteger('designer_id')->nullable();
            $table->boolean('is_with_additives')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role');
        });
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('discount_code');
            $table->string('code_name')->nullable();
        });
        Schema::create('book_types', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar')->nullable();
            $table->string('name_en')->nullable();
            $table->softDeletes();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->string('value');
        });
    }

    public static function authorizedRoles(): array
    {
        return [
            'admin role' => [User::ROLE_ADMIN, false],
            'legacy admin flag' => [User::ROLE_DESIGNER, true],
            'supervisor without admin flag' => [User::ROLE_SUPERVISOR, false],
        ];
    }

    public static function unauthorizedRoles(): array
    {
        return [
            'designer' => [User::ROLE_DESIGNER],
            'printer' => [User::ROLE_PRINTER],
        ];
    }

    private function signIn(string $role, bool $isAdmin = false): void
    {
        $this->actingAs((new User)->forceFill([
            'id' => 1,
            'name' => 'Order Manager',
            'role' => $role,
            'is_admin' => $isAdmin,
        ]));
    }

    private function createOrder(string $status = 'new_order'): Order
    {
        return Order::create(['status' => $status, 'designer_id' => 2]);
    }

    #[DataProvider('authorizedRoles')]
    public function test_authorized_roles_can_soft_delete_orders_in_any_status(string $role, bool $isAdmin): void
    {
        $this->signIn($role, $isAdmin);

        foreach (['new_order', 'needs_modification', 'Pending', 'Completed', 'preparing', 'Printed', 'Received', 'out_for_delivery', 'returned', 'Canceled'] as $status) {
            $order = $this->createOrder($status);

            $this->deleteJson(route('orders.destroy', $order->id))
                ->assertOk()
                ->assertJsonPath('success', true);

            $this->assertSoftDeleted('orders', ['id' => $order->id]);
            $this->assertNull(Order::find($order->id));
            $this->assertSame($status, Order::withTrashed()->findOrFail($order->id)->status);
        }
    }

    #[DataProvider('authorizedRoles')]
    public function test_authorized_roles_can_bulk_delete_only_selected_orders(string $role, bool $isAdmin): void
    {
        $this->signIn($role, $isAdmin);
        $first = $this->createOrder();
        $second = $this->createOrder('Printed');
        $untouched = $this->createOrder();

        $this->postJson(route('orders.bulkDelete'), ['order_ids' => [$first->id, $second->id]])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted_count', 2);

        $this->assertSoftDeleted('orders', ['id' => $first->id]);
        $this->assertSoftDeleted('orders', ['id' => $second->id]);
        $this->assertNotSoftDeleted('orders', ['id' => $untouched->id]);
        $this->assertSame(3, Order::withTrashed()->count());
    }

    #[DataProvider('authorizedRoles')]
    public function test_authorized_roles_have_working_delete_controls(string $role, bool $isAdmin): void
    {
        $this->signIn($role, $isAdmin);

        $this->get(route('orders.index'))
            ->assertOk()
            ->assertSee('id="bulkDeleteBtn"', false)
            ->assertSee('id="selectAllOrders"', false)
            ->assertSee('class="order-checkbox"', false)
            ->assertSee("$(document).on('click', '.delete-order'", false);

        $this->view('admin.order.partials.actions', ['order' => $this->createOrder()])
            ->assertSee('delete-order', false);
    }

    #[DataProvider('unauthorizedRoles')]
    public function test_other_roles_cannot_delete_orders_or_see_delete_controls(string $role): void
    {
        $this->signIn($role);
        $order = $this->createOrder();

        $this->deleteJson(route('orders.destroy', $order->id))->assertForbidden();
        $this->postJson(route('orders.bulkDelete'), ['order_ids' => [$order->id]])->assertForbidden();
        $this->assertNotSoftDeleted('orders', ['id' => $order->id]);

        $this->get(route('orders.index'))
            ->assertOk()
            ->assertDontSee('id="bulkDeleteBtn"', false)
            ->assertDontSee('id="selectAllOrders"', false)
            ->assertDontSee('class="order-checkbox"', false)
            ->assertDontSee("$(document).on('click', '.delete-order'", false);

        $this->view('admin.order.partials.actions', ['order' => $order])
            ->assertDontSee('delete-order', false)
            ->assertSee('btn-add-note', false);
    }

    public function test_supervisor_cannot_open_trash_permanently_delete_or_restore_orders(): void
    {
        $this->signIn(User::ROLE_SUPERVISOR);
        $order = $this->createOrder();
        $order->delete();

        $this->get(route('orders.index'))->assertOk()->assertDontSee(route('orders.trashed'), false);
        $this->get(route('orders.trashed'))->assertForbidden();
        $this->getJson(route('orders.trashed.fetch'))->assertForbidden();
        $this->deleteJson(route('orders.forceDestroy', $order->id))->assertForbidden();
        $this->postJson(route('orders.bulkForceDelete'), ['order_ids' => [$order->id]])->assertForbidden();
        $this->postJson(route('orders.restore', $order->id))->assertForbidden();
        $this->postJson(route('orders.bulkRestore'), ['order_ids' => [$order->id]])->assertForbidden();

        $this->assertSoftDeleted('orders', ['id' => $order->id]);
    }

    public function test_admin_can_open_trash_and_restore_an_order(): void
    {
        $this->signIn(User::ROLE_ADMIN);
        $order = $this->createOrder();
        $order->delete();

        $this->get(route('orders.trashed'))->assertOk();
        $this->getJson(route('orders.trashed.fetch'))->assertOk()->assertJsonPath('data.0.id', $order->id);
        $this->postJson(route('orders.restore', $order->id))->assertOk();

        $this->assertNotSoftDeleted('orders', ['id' => $order->id]);
    }

    public function test_guests_cannot_delete_orders(): void
    {
        $order = $this->createOrder();

        $this->deleteJson(route('orders.destroy', $order->id))->assertUnauthorized();
        $this->postJson(route('orders.bulkDelete'), ['order_ids' => [$order->id]])->assertUnauthorized();

        $this->assertNotSoftDeleted('orders', ['id' => $order->id]);
    }
}
