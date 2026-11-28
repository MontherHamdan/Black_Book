<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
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
