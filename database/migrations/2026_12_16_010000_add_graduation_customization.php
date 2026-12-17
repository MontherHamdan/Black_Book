<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('wear_kind', 30)->nullable();
            $table->string('demo_key', 40)->nullable()->unique();
            $table->decimal('extra_placement_price', 10, 2)->nullable();
        });

        Schema::create('product_option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('display', 12);
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('position');
        });

        Schema::create('product_option_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('note')->nullable();
            $table->char('hex', 7)->nullable();
            $table->string('image_path')->nullable();
            $table->decimal('price_delta', 10, 2)->default(0);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('position');
        });

        Schema::table('product_detailed_questions', function (Blueprint $table) {
            $table->foreignId('show_when_value_id')->nullable()->constrained('product_option_values')->nullOnDelete();
            $table->boolean('is_placement')->default(false);
            $table->text('suggestions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_detailed_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('show_when_value_id');
            $table->dropColumn(['is_placement', 'suggestions']);
        });
        Schema::dropIfExists('product_option_values');
        Schema::dropIfExists('product_option_groups');
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['demo_key']);
            $table->dropColumn(['wear_kind', 'extra_placement_price', 'demo_key']);
        });
    }
};
