<?php

namespace Tests\Feature;

use App\Models\BookDecoration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookDecorationOrderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        (require database_path('migrations/2024_12_04_121819_create_book_decorations_table.php'))->up();
        (require database_path('migrations/2025_11_30_193742_add_name_to_book_decorations_table.php'))->up();
        foreach (['First decoration', 'Second decoration', 'Third decoration'] as $name) {
            BookDecoration::create(['name' => $name, 'image' => 'decoration.webp']);
        }
        (require database_path('migrations/2026_12_05_120000_add_display_order_to_book_decorations.php'))->up();
    }

    public function test_saved_order_is_used_by_the_admin_page_and_public_api(): void
    {
        $initial = $this->getJson('/api/v1/book_decorations')->assertOk()->json('data');
        $this->assertSame([1, 2, 3], array_column($initial, 'id'));

        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]))
            ->get(route('book-decorations.index', ['reorder' => 1]))
            ->assertOk()
            ->assertSee('حفظ الترتيب')
            ->assertSeeInOrder(['First decoration', 'Second decoration', 'Third decoration']);

        $this->put(route('book-decorations.update-order'), ['order' => ['3', '1', '2']])
            ->assertRedirect(route('book-decorations.index'))
            ->assertSessionHas('success');

        BookDecoration::create(['name' => 'New decoration', 'image' => 'new.webp']);
        $this->get(route('book-decorations.index'))
            ->assertOk()
            ->assertSeeInOrder(['Third decoration', 'First decoration', 'Second decoration', 'New decoration']);
        $updated = $this->getJson('/api/v1/book_decorations')->assertOk()->json('data');
        $this->assertSame([3, 1, 2, 4], array_column($updated, 'id'));
    }

    public function test_reordering_rejects_guests_and_lists_that_do_not_match_the_catalog(): void
    {
        $route = route('book-decorations.update-order');
        $this->putJson($route, ['order' => [3, 2, 1]])->assertUnauthorized();

        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $this->putJson($route, ['order' => [3, 2]])->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->putJson($route, ['order' => [3, 2, 999]])->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->putJson($route, ['order' => [3, 2, 2]])->assertUnprocessable()->assertJsonValidationErrors('order.2');
        $this->assertSame(0, BookDecoration::whereNotNull('order_display')->count());
    }

    public function test_editing_a_decoration_moves_it_to_the_requested_position(): void
    {
        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $edit = route('book-decorations.edit', 3);
        $update = route('book-decorations.update', 3);

        $this->get($edit)->assertOk()
            ->assertSee('name="display_position"', false)
            ->assertViewHas('displayPosition', 3)
            ->assertViewHas('decorationCount', 3);

        $this->put($update, ['display_position' => '1', 'name' => 'Updated decoration', 'image' => null])
            ->assertRedirect(route('book-decorations.index'));
        $first = $this->getJson('/api/v1/book_decorations')->assertOk()->json('data');
        $this->assertSame([3, 1, 2], array_column($first, 'id'));
        $this->assertSame('Updated decoration', $first[0]['name']);
        $this->assertSame('decoration.webp', $first[0]['image']);

        $this->put($update, ['display_position' => '3'])->assertRedirect(route('book-decorations.index'));
        $this->put($update, ['name' => 'Renamed decoration'])->assertRedirect(route('book-decorations.index'));
        BookDecoration::findOrFail(1)->delete();
        $this->get($edit)->assertOk()->assertViewHas('displayPosition', 2);
        $last = $this->getJson('/api/v1/book_decorations')->assertOk()->json('data');
        $this->assertSame([2, 3], array_column($last, 'id'));
        $this->assertSame('Renamed decoration', $last[1]['name']);
    }

    public function test_an_invalid_edit_position_keeps_the_current_decoration_and_image(): void
    {
        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        Storage::fake('public');

        $oldPath = 'book_decorations/old.png';
        Storage::disk('public')->put($oldPath, 'old image');
        $oldUrl = url('storage/' . $oldPath);
        $decoration = BookDecoration::findOrFail(3);
        $decoration->update(['image' => $oldUrl]);
        $image = UploadedFile::fake()->createWithContent('new.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/dOQAAAAASUVORK5CYII='
        ));
        $update = route('book-decorations.update', $decoration);

        $this->putJson($update, ['display_position' => 0])->assertUnprocessable()->assertJsonValidationErrors('display_position');
        $this->putJson($update, ['display_position' => 4, 'name' => 'Changed', 'image' => $image])
            ->assertUnprocessable()->assertJsonValidationErrors('display_position');
        $this->assertSame('Third decoration', $decoration->refresh()->name);
        $this->assertSame($oldUrl, $decoration->image);
        $this->assertSame([$oldPath], Storage::disk('public')->allFiles());

        $this->put($update, ['display_position' => 1, 'image' => $image])->assertRedirect(route('book-decorations.index'));
        $this->assertSame(1, $decoration->refresh()->order_display);
        $this->assertSame('new', $decoration->name);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists('book_decorations/' . basename($decoration->image));
    }
}
