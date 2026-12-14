<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sash_bundles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->text('description');
            $table->decimal('price', 10, 2);
            $table->string('image_path');
            $table->timestamps();
        });
        Schema::create('sash_bundle_products', function (Blueprint $table) {
            $table->foreignId('bundle_id')->constrained('sash_bundles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->primary(['bundle_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sash_bundle_products');
        Schema::dropIfExists('sash_bundles');
    }
};
