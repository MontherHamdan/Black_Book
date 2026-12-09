<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_decorations', function (Blueprint $table) {
            $table->unsignedInteger('order_display')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('book_decorations', function (Blueprint $table) {
            $table->dropColumn('order_display');
        });
    }
};
