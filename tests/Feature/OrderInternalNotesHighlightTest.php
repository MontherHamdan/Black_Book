<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role');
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

    public function test_supervisor_can_write_and_read_an_internal_order_note_from_the_list(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $note = 'تم التأكيد مع العميل';

        $this->view('admin.order.partials.actions', ['order' => $order])->assertSee('btn-add-note');
        $this->postJson(route('orders.addNote'), ['order_id' => $order->id, 'note' => $note])
            ->assertOk()
            ->assertJsonPath('note.user_name', 'Supervisor');
        $this->getJson(route('orders.getNotes', $order))->assertOk()->assertJsonPath('notes.0.content', $note);

        $this->assertDatabaseHas('notes', ['order_id' => $order->id, 'user_id' => 1, 'content' => $note]);
        $this->assertTrue($order->hasInternalNotes());
    }

    public function test_supervisor_can_edit_details_and_save_followups_on_another_designers_order(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();

        $followups = [
            'orders.updateNotebookFollowup' => 'notebook_followup_note',
            'orders.updateBinding' => 'binding_followup_note',
            'orders.updateDesignFollowup' => 'design_followup_note',
            'orders.updateDeliveryFollowup' => 'delivery_followup_note',
        ];
        $page = $this->get(route('orders.show', $order))->assertOk();
        foreach (['editOrderDetailsModal', 'editGraduateInfoModal', 'editInternalBookModal', 'editBindingModal', 'editDeliveryModal'] as $modal) {
            $page->assertSee('id="'.$modal.'"', false);
        }
        $page->assertSee("document.getElementById('direct_upload_design_file').click();", false);

        $note = 'ملاحظة متابعة من المشرف';
        foreach ($followups as $route => $field) {
            $page->assertSee('name="'.$field.'"', false);
            $this->putJson(route($route, $order), [$field => $note])->assertOk()->assertJsonPath('success', true);
            $this->assertStringContainsString($note, $order->fresh()->{$field});
        }

        $this->put(route('orders.updateCoreData', $order), ['final_price' => 20])->assertRedirect();
        $this->assertEquals(20, $order->fresh()->final_price);

        Storage::fake('public');
        $this->put(route('orders.updateBindingTab', $order), [
            'designer_design_file' => [UploadedFile::fake()->create('design.pdf', 20, 'application/pdf')],
        ])->assertRedirect();
        $path = $order->fresh()->designer_design_file;
        $this->assertNotEmpty($path);
        Storage::disk('public')->assertExists($path);

        $this->deleteJson(route('orders.deleteImage', $order), ['field_name' => 'designer_design_file'])
            ->assertOk()
            ->assertJsonPath('success', true);
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($order->fresh()->designer_design_file);
        $this->assertSame(2, $order->fresh()->designer_id);
    }

    private function signInSupervisorWithOrderAssignedToAnotherDesigner(): Order
    {
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Supervisor', 'role' => User::ROLE_SUPERVISOR],
            ['id' => 2, 'name' => 'Designer', 'role' => User::ROLE_DESIGNER],
        ]);
        $this->actingAs(User::findOrFail(1));

        return Order::create(['book_type_id' => 1, 'designer_id' => 2, 'status' => 'new_order']);
    }

    private function createOrderDetailsCatalog(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('designer_read_notes')->default(true);
            $table->string('designer_design_file')->nullable();
            $table->decimal('designer_commission', 10, 2)->nullable();
        });
        Schema::table('book_decorations', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->string('image')->nullable();
        });
        Schema::table('universities', fn (Blueprint $table) => $table->string('name')->nullable());
        Schema::create('diplomas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('governorates', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->boolean('is_active');
        });
        Schema::create('book_type_colors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_type_id');
            $table->integer('order_display');
        });
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('discount_code');
            $table->string('code_name')->nullable();
        });
    }
}
