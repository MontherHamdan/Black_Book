<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class OrderAdditivesCalculationTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'additional_image_id')) {
                $table->json('additional_image_id')->nullable();
            }
            if (! Schema::hasColumn('orders', 'transparent_printing_id')) {
                $table->unsignedBigInteger('transparent_printing_id')->nullable();
            }
            if (! Schema::hasColumn('orders', 'front_image_id')) {
                $table->unsignedBigInteger('front_image_id')->nullable();
            }
        });
    }

    public function test_design_sponge_and_default_gift_do_not_count_as_additives(): void
    {
        $order = Order::create([
            'book_type_id' => 1,
            'book_design_id' => 1,
            'front_image_id' => 10,
            'back_image_ids' => [11, 12],
            'custom_design_image_id' => [13],
            'is_sponge' => true,
            'gift_type' => 'default',
            'pages_number' => 150,
            'username_ar' => 'أحمد',
            'username_en' => 'Ahmad',
            'user_phone_number' => '0790000000',
            'delivery_number_one' => '0790000000',
            'delivery_target' => 'university',
            'university_id' => 1,
            'university_major_id' => 1,
            'delivery_university_id' => 1,
        ]);

        $this->assertFalse($order->is_with_additives);
        $this->assertSame(0, (int) DB::table('orders')->where('id', $order->id)->value('is_with_additives'));
    }

    public function test_internal_images_decoration_custom_gift_and_transparent_printing_count_as_additives(): void
    {
        $withInternal = Order::create(['book_type_id' => 1, 'additional_image_id' => [5], 'gift_type' => 'none']);
        $this->assertTrue($withInternal->is_with_additives);
        $this->assertSame(1, (int) DB::table('orders')->where('id', $withInternal->id)->value('is_with_additives'));

        $withDecoration = Order::create(['book_type_id' => 1, 'book_decorations_id' => 1, 'gift_type' => 'default']);
        $this->assertTrue($withDecoration->is_with_additives);
        $this->assertSame(1, (int) DB::table('orders')->where('id', $withDecoration->id)->value('is_with_additives'));

        $withCustomGift = Order::create(['book_type_id' => 1, 'gift_type' => 'custom', 'gift_title' => 'إهداء خاص']);
        $this->assertTrue($withCustomGift->is_with_additives);
        $this->assertSame(1, (int) DB::table('orders')->where('id', $withCustomGift->id)->value('is_with_additives'));

        $withTransparent = Order::create(['book_type_id' => 1, 'transparent_printing_id' => 9, 'gift_type' => 'none']);
        $this->assertTrue($withTransparent->is_with_additives);
        $this->assertSame(1, (int) DB::table('orders')->where('id', $withTransparent->id)->value('is_with_additives'));
    }

    public function test_migration_resyncs_existing_orders_without_touching_updated_at(): void
    {
        $ts = '2026-11-01 10:00:00';

        // Old row falsely flagged as having additives due to back_image_ids + sponge + default gift
        $falsePositiveId = DB::table('orders')->insertGetId([
            'book_type_id' => 1,
            'back_image_ids' => json_encode([1, 2]),
            'is_sponge' => 1,
            'gift_type' => 'default',
            'is_with_additives' => 1,
            'created_at' => $ts,
            'updated_at' => $ts,
        ]);

        // Old row missing additives flag despite having decoration
        $falseNegativeId = DB::table('orders')->insertGetId([
            'book_type_id' => 1,
            'book_decorations_id' => 1,
            'gift_type' => 'none',
            'is_with_additives' => 0,
            'created_at' => $ts,
            'updated_at' => $ts,
        ]);

        (require database_path('migrations/2026_12_02_170000_recalculate_is_with_additives_on_orders_table.php'))->up();

        $row1 = DB::table('orders')->where('id', $falsePositiveId)->first();
        $row2 = DB::table('orders')->where('id', $falseNegativeId)->first();

        $this->assertSame(0, (int) $row1->is_with_additives);
        $this->assertSame($ts, $row1->updated_at);

        $this->assertSame(1, (int) $row2->is_with_additives);
        $this->assertSame($ts, $row2->updated_at);
    }
}
