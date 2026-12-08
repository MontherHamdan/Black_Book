<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->boolean('is_measured');
            $table->string('unit', 40);
            $table->decimal('quantity', 16, 4)->default(0);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('product_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('mime_type', 120);
        });
        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });
        Schema::create('product_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('production_stages')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->unique(['product_id', 'position']);
            $table->unique(['product_id', 'stage_id']);
        });
        Schema::create('product_stage_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity_per_piece', 16, 4);
            $table->unique(['product_stage_id', 'stock_item_id']);
        });
    }

    public function down(): void
    {
        foreach (['product_stage_materials', 'product_stages', 'product_reviews', 'product_media', 'products', 'stock_items'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
