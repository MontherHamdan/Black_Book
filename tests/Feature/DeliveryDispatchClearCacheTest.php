<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeliveryDispatchClearCacheTest extends TestCase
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
            $table->string('password');
            $table->boolean('is_admin')->default(false);
            $table->string('role')->default('designer');
            $table->timestamps();
        });
    }

    private function createUser(string $role, bool $isAdmin = false): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => "{$role}@example.com",
            'password' => Hash::make('password'),
            'role' => $role,
            'is_admin' => $isAdmin,
        ]);
    }

    public function test_authorized_roles_can_trigger_clear_cache(): void
    {
        foreach ([
            [User::ROLE_ADMIN, true],
            [User::ROLE_SUPERVISOR, false],
            [User::ROLE_PRINTER, false],
        ] as [$role, $isAdmin]) {
            $user = $this->createUser($role, $isAdmin);

            Artisan::shouldReceive('call')
                ->once()
                ->with('optimize:clear')
                ->andReturn(0);

            $this->actingAs($user)
                ->from(route('delivery-dispatch.index'))
                ->post(route('delivery-dispatch.clearCache'))
                ->assertRedirect(route('delivery-dispatch.index'))
                ->assertSessionHas('success');
        }
    }

    public function test_designer_and_guest_cannot_clear_cache(): void
    {
        $this->post(route('delivery-dispatch.clearCache'))
            ->assertRedirect(route('auth.login'));

        $designer = $this->createUser(User::ROLE_DESIGNER, false);

        $this->actingAs($designer)
            ->post(route('delivery-dispatch.clearCache'))
            ->assertForbidden();
    }
}
