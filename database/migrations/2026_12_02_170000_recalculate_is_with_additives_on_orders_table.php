<?php

use App\Models\Order;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Recalculate stored is_with_additives flag on existing orders
     * (excluding cover design, unified dedication, and sponge;
     * including internal images, decoration, custom gift, and transparent printing).
     */
    public function up(): void
    {
        Order::withTrashed()
            ->select([
                'id',
                'is_with_additives',
                'additional_image_id',
                'book_decorations_id',
                'custom_decoration_upload_id',
                'gift_type',
                'custom_gift_upload_id',
                'transparent_printing_id',
            ])
            ->chunkById(200, function ($orders) {
                foreach ($orders as $order) {
                    $computed = $order->calculateIsWithAdditives();
                    if ((bool) $order->getRawOriginal('is_with_additives') !== $computed) {
                        DB::table('orders')
                            ->where('id', $order->id)
                            ->update(['is_with_additives' => $computed]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive data sync; no schema changes to roll back.
    }
};
