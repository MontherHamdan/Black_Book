<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 20)->unique();
            $table->string('password');
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->uuid('submission_key')->nullable();
            $table->unique(['customer_id', 'submission_key']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'submission_key']);
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('submission_key');
        });
        Schema::dropIfExists('customers');
    }
};
