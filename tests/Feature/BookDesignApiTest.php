<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookDesignApiTest extends TestCase
{
    public function test_design_lists_include_designs_without_a_category(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('book_design_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('arabic_name');
            $table->enum('type', ['multiple', 'single'])->default('single');
        });
        Schema::create('book_designs', function (Blueprint $table) {
            $table->id();
            $table->string('image');
            $table->foreignId('category_id')->nullable()->constrained('book_design_categories')->cascadeOnDelete();
            $table->unsignedBigInteger('sub_category_id')->nullable();
            $table->unsignedInteger('order_display')->default(0);
            $table->boolean('is_uploaded_by_user')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        $category = DB::table('book_design_categories')->insertGetId([
            'name' => 'Graduation', 'arabic_name' => 'التخرج', 'type' => 'multiple',
        ]);
        $timestamps = ['created_at' => now(), 'updated_at' => now()];
        $categorizedDesign = DB::table('book_designs')->insertGetId([
            'image' => 'with-category.webp', 'category_id' => $category, 'order_display' => 1,
        ] + $timestamps);
        $uncategorizedDesign = DB::table('book_designs')->insertGetId([
            'image' => 'without-category.webp',
        ] + $timestamps);

        $page = $this->getJson('/api/v1/book_design?per_page=100&page=1')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.per_page', 100)
            ->assertJsonPath('data.0.id', $uncategorizedDesign)
            ->assertJsonPath('data.0.category_en', 'N/A')
            ->assertJsonPath('data.0.category_ar', 'غير متوفر')
            ->assertJsonPath('data.0.categoryType', null)
            ->assertJsonPath('data.1.id', $categorizedDesign)
            ->assertJsonPath('data.1.categoryType', 'multiple');

        $this->getJson('/api/v1/book_design/all')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data', $page->json('data'));
    }
}
