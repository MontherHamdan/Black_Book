<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->timestamps();
        });
        DB::table('product_categories')->insert([
            'id' => 1, 'name' => 'غير مصنّف', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->default(1)->constrained('product_categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
        Schema::dropIfExists('product_categories');
    }
};
