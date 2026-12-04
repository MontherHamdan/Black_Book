<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Existing orders stay locked. Only a new checkout explicitly opens editing.
            $table->boolean('customer_edit_enabled')->default(false);
            $table->unsignedInteger('customer_edit_version')->default(0);
            $table->timestamp('customer_edited_at')->nullable();
        });
        Schema::table('user_images', fn (Blueprint $table) => $table->unsignedBigInteger('customer_id')->nullable()->index());
        Schema::create('order_edit_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name');
            $table->string('action');
            $table->json('changes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_edit_events');
        Schema::table('user_images', function (Blueprint $table) {
            $table->dropIndex(['customer_id']);
            $table->dropColumn('customer_id');
        });
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['customer_edit_enabled', 'customer_edit_version', 'customer_edited_at']));
    }
};
