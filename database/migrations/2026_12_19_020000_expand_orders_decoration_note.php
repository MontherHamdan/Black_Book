<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->longText('decoration_note')->nullable()->change();
        });
    }

    public function down(): void
    {
        $length = DB::getDriverName() === 'sqlite' ? 'length' : 'char_length';
        if (DB::table('orders')->whereRaw("$length(decoration_note) > 255")->exists()) {
            throw new RuntimeException('Cannot shorten decoration_note while orders contain notes longer than 255 characters.');
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->string('decoration_note', 255)->nullable()->change();
        });
    }
};
