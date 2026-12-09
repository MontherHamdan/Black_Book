<?php

namespace Tests\Feature;

use App\Models\Svg;
use App\Models\SvgCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SvgDisplayOrderTest extends TestCase
{
    private const SVG_CODE = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"></svg>';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        (require database_path('migrations/2024_11_20_201015_create_svgs_table.php'))->up();
        (require database_path('migrations/2026_03_02_235507_create_svg_categories_table.php'))->up();
        (require database_path('migrations/2026_03_02_235508_add_category_id_to_svgs_table.php'))->up();

        $category = SvgCategory::create(['name' => 'Graduation quotes']);
        foreach (['First quote', 'Second quote', 'Third quote'] as $title) {
            Svg::create(['title' => $title, 'svg_code' => self::SVG_CODE, 'category_id' => $category->id]);
        }
        Svg::create(['title' => 'Uncategorized quote', 'svg_code' => self::SVG_CODE]);
        (require database_path('migrations/2026_12_05_130000_add_display_order_to_svgs.php'))->up();
    }

    public function test_bulk_order_is_saved_for_the_dashboard_paginated_catalog_and_categories(): void
    {
        $initial = $this->getJson('/api/v1/svgs?per_page=2')->assertOk()->json('data');
        $this->assertSame([1, 2], array_column($initial, 'id'));
        $this->getJson('/api/v1/svg-categories')->assertOk()->assertJsonPath('data.0.svgs.0.id', 1);

        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]))
            ->get(route('svgs.index', ['reorder' => 1]))
            ->assertOk()
            ->assertSee('حفظ الترتيب')
            ->assertSee('new Sortable', false)
            ->assertDontSee('copy-svg-button')
            ->assertSeeInOrder(['First quote', 'Second quote', 'Third quote', 'Uncategorized quote']);

        $this->put(route('svgs.update-order'), ['order' => '["3","1","4","2"]'])
            ->assertRedirect(route('svgs.index'));
        $this->get(route('svgs.index'))->assertOk()
            ->assertSeeInOrder(['Third quote', 'First quote', 'Uncategorized quote', 'Second quote'])
            ->assertSee('copy-svg-button')
            ->assertSee('id="deleteModal3"', false);

        $this->post(route('svgs.store'), [
            'title' => 'New quote', 'svg_code' => self::SVG_CODE, 'category_id' => 1,
        ])->assertRedirect(route('svgs.index'));
        foreach ([[1, [3, 1]], [2, [4, 2]], [3, [5]]] as [$page, $ids]) {
            $quotes = $this->getJson('/api/v1/svgs?per_page=2&page=' . $page)->assertOk()->json('data');
            $this->assertSame($ids, array_column($quotes, 'id'));
        }
        $categoryQuotes = $this->getJson('/api/v1/svg-categories')->assertOk()->json('data.0.svgs');
        $this->assertSame([3, 1, 2, 5], array_column($categoryQuotes, 'id'));
    }

    public function test_an_individual_quote_can_move_without_changing_its_category(): void
    {
        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $this->get(route('svgs.edit', 4))->assertOk()
            ->assertSee('name="display_position"', false)
            ->assertViewHas('displayPosition', 4);
        $update = route('svgs.update', 4);
        $payload = ['title' => 'Updated quote', 'svg_code' => self::SVG_CODE, 'category_id' => null];

        $this->putJson($update, $payload + ['display_position' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors('display_position');
        $this->assertSame('Uncategorized quote', Svg::findOrFail(4)->title);

        $this->put($update, $payload + ['display_position' => '1'])->assertRedirect(route('svgs.index'));
        $first = $this->getJson('/api/v1/svgs')->assertOk()->json('data');
        $this->assertSame([4, 1, 2, 3], array_column($first, 'id'));
        $this->assertNull($first[0]['category_id']);
        $this->assertSame('Updated quote', $first[0]['title']);

        $this->put($update, $payload + ['display_position' => 3])->assertRedirect(route('svgs.index'));
        $moved = $this->getJson('/api/v1/svgs')->assertOk()->json('data');
        $this->assertSame([1, 2, 4, 3], array_column($moved, 'id'));
    }

    public function test_guests_and_incomplete_orders_cannot_reorder_quotes(): void
    {
        $route = route('svgs.update-order');
        $this->putJson($route, ['order' => [3, 2, 1, 4]])->assertUnauthorized();

        $this->actingAs(new User(['name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $this->putJson($route, ['order' => [3, 2, 1]])
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertSame(0, Svg::whereNotNull('order_display')->count());
    }
}
