<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class OrderInternalNotesHighlightTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();

        Schema::table('orders', function (Blueprint $table) {
            foreach ([
                'note',
                'design_followup_note',
                'notebook_followup_note',
                'binding_followup_note',
                'delivery_followup_note',
                'address',
                'delivery_number_two',
            ] as $col) {
                if (! Schema::hasColumn('orders', $col)) {
                    $table->text($col)->nullable();
                }
            }
            foreach ([
                'discount_code_id',
                'front_image_id',
                'transparent_printing_id',
                'diploma_id',
                'governorate_id',
                'city_id',
            ] as $col) {
                if (! Schema::hasColumn('orders', $col)) {
                    $table->unsignedBigInteger($col)->nullable();
                }
            }
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('content');
            $table->timestamps();
        });
    }

    public function test_customer_notes_do_not_trigger_internal_notes_highlight(): void
    {
        $order = Order::create([
            'book_type_id' => 1,
            'username_ar' => 'سارة',
            'user_phone_number' => '0791111111',
            'note' => 'ملاحظة من الطالب على الغلاف',
            'decoration_note' => 'ملاحظة من الطالب على الزخرفة',
        ]);

        $loaded = Order::withExists('notes')->findOrFail($order->id);
        $this->assertFalse($loaded->hasInternalNotes());
    }

    public function test_admin_table_note_and_all_followup_notes_trigger_internal_notes_highlight(): void
    {
        $adminCommentOrder = Order::create([
            'book_type_id' => 1,
            'username_ar' => 'عمر',
            'user_phone_number' => '0792222222',
        ]);
        Note::create([
            'order_id' => $adminCommentOrder->id,
            'user_id' => 1,
            'content' => 'تأكيد مع العميل هاتفياً',
        ]);
        $this->assertTrue(Order::withExists('notes')->findOrFail($adminCommentOrder->id)->hasInternalNotes());

        foreach ([
            'design_followup_note',
            'notebook_followup_note',
            'binding_followup_note',
            'delivery_followup_note',
        ] as $idx => $field) {
            $order = Order::create([
                'book_type_id' => 1,
                'username_ar' => 'طلب ' . $idx,
                'user_phone_number' => '079333333' . $idx,
                $field => 'ملاحظة داخلية من الفريق',
            ]);

            $loaded = Order::withExists('notes')->findOrFail($order->id);
            $this->assertTrue($loaded->hasInternalNotes(), "Expected {$field} to count as internal note");
        }
    }

    public function test_fetch_orders_returns_has_internal_notes_flag_accurately(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('discount_code');
            $table->string('code_name')->nullable();
            $table->boolean('is_group')->default(false);
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->timestamps();
        });
        Schema::create('user_images', function (Blueprint $table) {
            $table->id();
            $table->string('image_path')->nullable();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role')->default('admin');
        });
        Schema::create('diplomas', fn (Blueprint $table) => $table->id());
        Schema::create('governorates', fn (Blueprint $table) => $table->id());
        Schema::create('cities', fn (Blueprint $table) => $table->id());

        $customerNoteOnly = Order::create([
            'book_type_id' => 1,
            'username_ar' => 'خالد',
            'user_phone_number' => '0794444444',
            'note' => 'ملاحظة عميل فقط',
            'status' => 'new_order',
        ]);

        $withFollowup = Order::create([
            'book_type_id' => 1,
            'username_ar' => 'ليان',
            'user_phone_number' => '0795555555',
            'design_followup_note' => 'تم التواصل مع الخريجة',
            'status' => 'new_order',
        ]);

        $admin = (new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'is_admin' => true]);
        $response = $this->actingAs($admin)->getJson(route('orders.fetch'))->assertOk();

        $rows = collect($response->json('data'))->keyBy('id');
        $this->assertFalse($rows[$customerNoteOnly->id]['has_internal_notes']);
        $this->assertTrue($rows[$withFollowup->id]['has_internal_notes']);
    }
}
