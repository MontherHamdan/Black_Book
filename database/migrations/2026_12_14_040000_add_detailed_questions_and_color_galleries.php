<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_detailed_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('prompt', 500);
            $table->string('illustration_path')->nullable();
            $table->string('answer_type', 10);
            $table->boolean('is_required');
            $table->unsignedInteger('position');
            $table->index(['product_id', 'position']);
        });
        Schema::create('product_color_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_color_id')->constrained()->cascadeOnDelete();
            $table->string('path');
        });

        DB::table('product_color_images')->insertUsing(['product_color_id', 'path'], DB::table('product_colors')
            ->whereNotNull('image_path')->select('id', 'image_path'));
    }

    public function down(): void
    {
        Schema::dropIfExists('product_color_images');
        Schema::dropIfExists('product_detailed_questions');
    }
};
