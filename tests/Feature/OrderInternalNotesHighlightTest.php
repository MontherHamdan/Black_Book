<?php

namespace Tests\Feature;

use App\Exports\OrdersExport;
use App\Models\BookType;
use App\Models\Note;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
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

    private function createOrdersListCatalog(): void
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
    }

    public function test_fetch_orders_returns_has_internal_notes_flag_accurately(): void
    {
        $this->createOrdersListCatalog();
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

    public function test_duplicate_primary_phone_is_highlighted_across_pages_and_filters(): void
    {
        $this->createOrdersListCatalog();
        $first = Order::create([
            'username_ar' => 'خالد',
            'user_phone_number' => '0794444444',
            'status' => Order::STATUS_NEW_ORDER,
        ]);
        $second = Order::create([
            'username_ar' => 'ليان',
            'user_phone_number' => '0794444444',
            'status' => Order::STATUS_RECEIVED,
        ]);
        $admin = (new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        $this->getJson(route('orders.fetch', ['length' => 1, 'start' => 0]))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.0.is_duplicate', true);
        $this->getJson(route('orders.fetch', ['length' => 1, 'start' => 1]))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.is_duplicate', true);
        $this->getJson(route('orders.fetch', ['status' => Order::STATUS_NEW_ORDER]))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.is_duplicate', true);
    }

    public function test_duplicate_names_secondary_phones_and_empty_primary_phones_are_not_highlighted(): void
    {
        $this->createOrdersListCatalog();
        foreach (['0794444444', '0795555555', '', '', null, null] as $primaryPhone) {
            Order::create([
                'username_ar' => 'خالد',
                'user_phone_number' => $primaryPhone,
                'delivery_number_two' => '0789999999',
            ]);
        }
        $admin = (new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]);
        $rows = $this->actingAs($admin)->getJson(route('orders.fetch'))->assertOk()
            ->assertJsonCount(6, 'data')->json('data');

        $this->assertSame([false, false, false, false, false, false], array_column($rows, 'is_duplicate'));
    }

    public function test_table_and_csv_share_arabic_search_and_keep_the_original_spelling(): void
    {
        $this->createOrdersListCatalog();
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('area_id')->nullable());
        Schema::create('areas', fn (Blueprint $table) => $table->id());
        foreach (['governorates' => 'إربِد', 'cities' => 'الرمثا', 'areas' => 'الحَيّ الشّرقي'] as $table => $name) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('name_ar');
                $table->string('name_en')->nullable();
            });
            DB::table($table)->insert(['id' => 1, 'name_ar' => $name]);
        }
        foreach (['universities', 'diplomas'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->string('name')->nullable());
        }
        DB::table('universities')->where('id', 1)->update(['name' => 'الجامعة الأُردنية']);
        $group = 'دُفْعة الصيادلة';
        $codeId = DB::table('discount_codes')->insertGetId(['code_name' => $group, 'discount_code' => 'تَخرُّج-25']);
        $order = Order::create([
            'username_ar' => 'أَحْمَد عبد الله', 'status' => Order::STATUS_NEW_ORDER, 'discount_code_id' => $codeId,
            'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'university_id' => 1,
            'user_phone_number' => '0794444444', 'final_price_with_discount' => 15.75,
        ]);
        Order::create(['username_ar' => 'مريم', 'status' => Order::STATUS_NEW_ORDER]);
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));

        foreach (['احمد عبدالله', 'اربد', 'الرَّمثا', 'الحي الشرقي', 'الجامعه الاردنيه', 'دفعه الصيادله', 'تخرج-25', '0794444', '15.75'] as $search) {
            $this->getJson(route('orders.fetch', ['search' => ['value' => $search]]))->assertOk()
                ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.id', $order->id)
                ->assertJsonPath('data.0.username', 'أَحْمَد عبد الله');
            $this->assertSame([$order->id], (new OrdersExport(['search' => $search]))->query()->pluck('id')->all());
        }

        Order::create(['username_ar' => 'احمد عبدالله آخر', 'status' => Order::STATUS_NEW_ORDER]);
        $filters = ['code_name' => $group, 'status' => Order::STATUS_NEW_ORDER];
        $this->getJson(route('orders.fetch', $filters + ['search' => ['value' => 'احمد']]))->assertOk()
            ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.id', $order->id);
        $csv = $this->get(route('orders.exportExcel', $filters + ['search' => 'احمد']))->assertOk();
        ob_start();
        $csv->baseResponse->sendContent();
        $contents = ob_get_clean();
        $this->assertStringContainsString('أَحْمَد عبد الله', $contents);
        $this->assertStringContainsString('الجامعة الأُردنية', $contents);
        $this->assertStringContainsString('إربِد', $contents);
        $this->assertStringNotContainsString('آخر', $contents);
        $this->assertSame('أَحْمَد عبد الله', $order->fresh()->username_ar);
    }

    public function test_product_filter_combines_with_status_for_the_order_table_and_csv(): void
    {
        $this->createOrdersListCatalog();
        $book = BookType::create(['name_ar' => 'دفتر تخرج', 'price' => 10]);
        $otherBook = BookType::create(['name_ar' => 'دفتر ذكريات', 'price' => 15]);
        $order = Order::create(['book_type_id' => $book->id, 'status' => Order::STATUS_NEW_ORDER]);
        Order::create(['book_type_id' => $book->id, 'status' => Order::STATUS_RECEIVED]);
        Order::create(['book_type_id' => $otherBook->id, 'status' => Order::STATUS_NEW_ORDER]);
        $otherBook->delete();

        $filters = ['book_type_id' => $book->id, 'status' => Order::STATUS_NEW_ORDER];
        $admin = (new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('orders.index', $filters))->assertOk()
            ->assertViewHas('initialBookType', $book->id)
            ->assertViewHas('bookTypes', fn ($bookTypes) => $bookTypes->contains('id', $book->id)
                && ! $bookTypes->contains('id', $otherBook->id))
            ->assertSee('تصفية حسب المنتج');

        $archivedFilter = ['book_type_id' => $otherBook->id];
        $this->get(route('orders.index', $archivedFilter))->assertOk()->assertViewHas('initialBookType', null);
        $this->getJson(route('orders.fetch', $archivedFilter))->assertUnprocessable()->assertJsonValidationErrors('book_type_id');
        $this->getJson(route('orders.exportExcel', $archivedFilter))->assertUnprocessable()->assertJsonValidationErrors('book_type_id');

        $this->getJson(route('orders.fetch', $filters))->assertOk()
            ->assertJsonPath('recordsTotal', 3)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.id', $order->id);
        $this->getJson(route('orders.fetch', ['status' => Order::STATUS_NEW_ORDER]))->assertOk()
            ->assertJsonPath('recordsFiltered', 2);

        Excel::fake();
        $this->freezeTime();
        $this->get(route('orders.exportExcel', $filters))->assertOk();
        Excel::assertDownloaded('orders-'.now()->format('Y-m-d_H-i-s').'.csv',
            fn (OrdersExport $export) => $export->query()->pluck('id')->all() === [$order->id]);
    }

    public function test_detail_filters_match_selected_design_and_customer_additions_in_the_table_and_csv(): void
    {
        $this->createOrdersListCatalog();
        Schema::table('book_designs', function (Blueprint $table) {
            $table->boolean('is_uploaded_by_user')->default(false);
            $table->softDeletes();
        });
        Schema::table('orders', fn (Blueprint $table) => $table->longText('additional_image_id')->nullable());
        DB::table('book_designs')->insert(['id' => 2, 'is_uploaded_by_user' => true]);
        foreach (['decoration', 'gift'] as $purpose) {
            DB::table('custom_design_uploads')->insert([
                'id' => $purpose, 'purpose' => $purpose, 'token_hash' => 'test', 'path' => 'test.png',
                'original_name' => 'test.png', 'mime_type' => 'image/png', 'size' => 1,
            ]);
        }
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $catalog = Order::create([
            'book_design_id' => 1, 'custom_design_image_id' => [14], 'book_decorations_id' => 1,
            'additional_image_id' => [], 'gift_type' => 'default',
        ]);
        $custom = Order::create([
            'custom_design_image_id' => [15], 'custom_decoration_upload_id' => 'decoration',
            'additional_image_id' => [21, 22], 'gift_type' => 'custom', 'gift_title' => 'إهداء خاص',
            'status' => Order::STATUS_PENDING, 'designer_id' => 2,
        ]);
        $legacy = Order::create([
            'book_design_id' => 2, 'additional_image_id' => '[33]', 'custom_gift_upload_id' => 'gift',
        ]);
        $plain = Order::create(['book_design_id' => 1, 'gift_type' => 'none', 'additional_image_id' => [null, '']]);
        $empty = Order::create(['custom_design_image_id' => [], 'additional_image_id' => null]);

        foreach ([
            ['design_source', 'catalog', [$catalog, $plain]],
            ['design_source', 'other', [$custom, $legacy]],
            ['decoration', 'with', [$catalog, $custom]],
            ['decoration', 'without', [$legacy, $plain, $empty]],
            ['internal_images', 'with', [$custom, $legacy]],
            ['internal_images', 'without', [$catalog, $plain, $empty]],
            ['gift_type', 'custom', [$custom, $legacy]],
            ['gift_type', 'default', [$catalog, $empty]],
            ['gift_type', 'none', [$plain]],
        ] as [$name, $value, $matches]) {
            $filter = [$name => $value];
            $expected = array_column($matches, 'id');
            $rows = $this->getJson(route('orders.fetch', $filter))->assertOk()->json('data');
            $this->assertEqualsCanonicalizing($expected, array_column($rows, 'id'), "$name=$value");
            $this->assertEqualsCanonicalizing($expected, (new OrdersExport($filter))->query()->pluck('id')->all());
        }

        $filters = [
            'design_source' => 'other', 'decoration' => 'with', 'internal_images' => 'with', 'gift_type' => 'custom',
            'status' => Order::STATUS_PENDING, 'designer_id' => 2, 'additives' => 'with_additives',
        ];
        $this->get(route('orders.index', $filters))->assertOk()
            ->assertSee('التصميم المختار')->assertSee('مع زخرفة')->assertSee('بدون صور داخلية')->assertSee('إهداء موحّد')
            ->assertSee('value="other" selected', false)->assertSee('value="custom" selected', false);
        $this->getJson(route('orders.fetch', $filters))->assertOk()
            ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.id', $custom->id);
        $this->getJson(route('orders.fetch', ['gift_type' => 'none'] + $filters))->assertOk()
            ->assertJsonPath('recordsFiltered', 0);
        Excel::fake();
        $this->freezeTime();
        $this->get(route('orders.exportExcel', $filters))->assertOk();
        Excel::assertDownloaded('orders-'.now()->format('Y-m-d_H-i-s').'.csv',
            fn (OrdersExport $export) => $export->query()->pluck('id')->all() === [$custom->id]);
    }

    public function test_detail_filters_reject_unknown_choices_in_the_table_and_export(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]));
        $invalid = ['design_source' => ['other'], 'decoration' => 'x', 'internal_images' => 'x', 'gift_type' => 'x'];
        foreach (['orders.fetch', 'orders.exportExcel'] as $route) {
            $this->getJson(route($route, $invalid))->assertUnprocessable()->assertJsonValidationErrors(array_keys($invalid));
        }
    }

    private function createDashboardOrdersCatalog(): void
    {
        $this->createOrdersListCatalog();
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key');
            $table->string('value')->nullable();
        });
    }

    public function test_dashboard_product_link_selects_one_product_across_all_visible_statuses(): void
    {
        $this->createDashboardOrdersCatalog();
        $other = BookType::create(['name_ar' => 'دفتر عادي', 'price' => 10]);
        $book = BookType::create(['name_ar' => 'دفتر تخرج', 'price' => 12]);
        $own = Order::create(['book_type_id' => $book->id, 'designer_id' => 1, 'status' => Order::STATUS_PREPARING]);
        $another = Order::create(['book_type_id' => $book->id, 'designer_id' => 2, 'status' => Order::STATUS_RECEIVED]);
        Order::create(['book_type_id' => $other->id, 'status' => Order::STATUS_NEW_ORDER]);

        $filter = ['book_type_id' => $book->id, 'from' => 'dashboard'];
        $admin = (new User)->forceFill(['id' => 3, 'name' => 'Admin', 'role' => User::ROLE_ADMIN, 'is_admin' => true]);
        $this->actingAs($admin)->get(route('orders.index', $filter))->assertOk()
            ->assertViewHas('initialBookType', $book->id)
            ->assertViewHas('initialStatus', '')
            ->assertViewHas('fromDashboard', true);
        $rows = $this->getJson(route('orders.fetch', $filter))->assertOk()->assertJsonPath('recordsFiltered', 2)->json('data');
        $this->assertEqualsCanonicalizing([$own->id, $another->id], array_column($rows, 'id'));

        $designer = (new User)->forceFill(['id' => 1, 'name' => 'Designer', 'role' => User::ROLE_DESIGNER]);
        $this->actingAs($designer)->getJson(route('orders.fetch', $filter))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    }

    public function test_dashboard_status_link_selects_the_filter_and_lists_matching_orders(): void
    {
        $this->createDashboardOrdersCatalog();
        $assigned = Order::create(['designer_id' => 1, 'status' => Order::STATUS_OUT_FOR_DELIVERY]);
        $other = Order::create(['designer_id' => 2, 'status' => Order::STATUS_OUT_FOR_DELIVERY]);
        Order::create(['designer_id' => 1, 'status' => Order::STATUS_RECEIVED]);

        $filters = ['status' => Order::STATUS_OUT_FOR_DELIVERY, 'from' => 'dashboard'];
        $admin = (new User)->forceFill(['id' => 3, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('orders.index', $filters))->assertOk()
            ->assertViewHas('initialStatus', Order::STATUS_OUT_FOR_DELIVERY)
            ->assertViewHas('fromDashboard', true)
            ->assertSee('value="out_for_delivery"', false);
        $rows = $this->getJson(route('orders.fetch', $filters))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$assigned->id, $other->id], array_column($rows, 'id'));

        $designer = (new User)->forceFill(['id' => 1, 'name' => 'Designer', 'role' => User::ROLE_DESIGNER]);
        $this->actingAs($designer)->getJson(route('orders.fetch', $filters))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assigned->id);
        $this->getJson(route('orders.fetch', ['status' => Order::STATUS_OUT_FOR_DELIVERY]))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_supervisor_and_admin_can_open_the_same_status_options_and_edit_an_order(): void
    {
        $this->createOrdersListCatalog();
        $order = Order::create(['designer_id' => 2, 'status' => Order::STATUS_NEW_ORDER]);
        $statusOptions = [];

        foreach ([User::ROLE_ADMIN => Order::STATUS_NEEDS_MODIFICATION, User::ROLE_SUPERVISOR => Order::STATUS_PENDING] as $role => $status) {
            $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Staff', 'role' => $role]));
            $page = $this->get(route('orders.index'))->assertOk()
                ->assertSee('id="orderStatusModal"', false)
                ->assertSee('data-new-status="Completed"', false);
            $statusOptions[] = $page->viewData('allowedStatuses');

            $row = $this->getJson(route('orders.fetch'))->assertOk()->json('data.0');
            $this->assertStringContainsString('aria-label="تعديل الطلب '.$order->id.'"', $row['actions']);
            $this->postJson(route('orders.updateStatus'), ['id' => $order->id, 'status' => $status])
                ->assertOk()->assertJsonPath('status', $status);
        }

        $this->assertSame($statusOptions[0], $statusOptions[1]);
        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
    }

    public function test_supervisor_can_postpone_an_order_and_filter_by_its_saved_status(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        Order::create(['status' => Order::STATUS_NEW_ORDER]);

        $this->get(route('orders.index'))->assertOk()
            ->assertSeeInOrder([
                'data-new-status="new_order"',
                'data-new-status="postponed"',
                'data-new-status="needs_modification"',
            ], false)
            ->assertSeeInOrder([
                '<option value="new_order">طلب جديد</option>',
                '<option value="postponed">مؤجل</option>',
                '<option value="needs_modification">يوجد تعديل</option>',
            ], false);

        $this->postJson(route('orders.updateStatus'), ['id' => $order->id, 'status' => Order::STATUS_POSTPONED])
            ->assertOk()
            ->assertJsonPath('status', Order::STATUS_POSTPONED)
            ->assertJsonPath('label', 'مؤجل')
            ->assertJsonPath('class', 'status-postponed');
        $this->assertSame(Order::STATUS_POSTPONED, $order->fresh()->status);

        $details = $this->get(route('orders.show', $order))->assertOk()
            ->assertSeeInOrder([
                'class="order-status-select js-order-status-select"',
                '<option value="new_order"',
                '<option value="postponed"',
                '<option value="needs_modification"',
            ], false)
            ->assertSee('<span class="badge-status-text">مؤجل</span>', false);
        $this->assertMatchesRegularExpression('/<option value="postponed"\s+selected>/', $details->getContent());

        $filter = ['status' => Order::STATUS_POSTPONED];
        $this->get(route('orders.index', $filter))->assertOk()->assertViewHas('initialStatus', Order::STATUS_POSTPONED);
        $this->getJson(route('orders.fetch', $filter))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', Order::STATUS_POSTPONED);

        $this->postJson(route('orders.updateStatus'), ['id' => $order->id, 'status' => Order::STATUS_NEW_ORDER])->assertOk();
        $this->assertSame(Order::STATUS_NEW_ORDER, $order->fresh()->status);
    }

    public function test_supervisor_can_cancel_after_design_and_filter_it_from_the_dashboard(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $order->update(['status' => Order::STATUS_PENDING]);
        Order::create(['status' => Order::STATUS_CANCELED]);
        $filter = ['status' => Order::STATUS_CANCELED_AFTER_DESIGN, 'from' => 'dashboard'];

        $this->get(route('orders.index', $filter))->assertOk()
            ->assertViewHas('initialStatus', Order::STATUS_CANCELED_AFTER_DESIGN)
            ->assertViewHas('fromDashboard', true)
            ->assertSee('data-new-status="canceled_after_design"', false)
            ->assertSee('<option value="canceled_after_design">إلغاء بعد التصميم</option>', false);
        $this->postJson(route('orders.updateStatus'), ['id' => $order->id, 'status' => Order::STATUS_CANCELED_AFTER_DESIGN])
            ->assertOk()
            ->assertJsonPath('status', Order::STATUS_CANCELED_AFTER_DESIGN)
            ->assertJsonPath('label', 'إلغاء بعد التصميم')
            ->assertJsonPath('class', 'status-canceled-after-design');
        $this->assertTrue($order->fresh()->isCanceled());
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('<span class="badge-status-text">إلغاء بعد التصميم</span>', false);
        $this->getJson(route('orders.fetch', $filter))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', Order::STATUS_CANCELED_AFTER_DESIGN);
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

    public function test_decoration_copy_uses_the_vertical_order_template_before_any_designer_upload(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        Schema::table('orders', fn (Blueprint $table) => $table->json('additional_image_id')->nullable());
        $photo = DB::table('user_images')->insertGetId(['image_path' => 'inside.jpg']);
        $order->update([
            'username_ar' => 'جمان', 'gift_type' => 'default', 'pages_number' => 150,
            'additional_image_id' => [$photo], 'book_decorations_id' => 1,
        ]);

        $page = $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('js-copy-decoration-svg-btn')->assertSee('js/order-internal-images-svg.js')
            ->assertDontSee(route('orders.decorationSvg', $order));
        $ar = new \ArPHP\I18N\Arabic;
        $expected = strtr(file_get_contents(public_path('svg-templates/book-final-design-temp2.svg')), [
            '>الاسم<' => '>'.$ar->utf8Glyphs('جمان', 500, false).'<',
            '>اهداء مخصص<' => '>'.$ar->utf8Glyphs('موحد', 500, false).'<',
            '>عدد الورق<' => '>١٥٠<',
            '>عدد الصور<' => '>'.$ar->utf8Glyphs('مع صور (١)', 500, false).'<',
            '>مع زخرفة<' => '>'.$ar->utf8Glyphs('مزخرف', 500, false).'<',
        ]);
        $this->assertSame($expected, $page->viewData('decorationDesignSvg'));
        $page->assertSee('decorationDesignSvg: '.json_encode($expected, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), false);
    }

    public function test_decoration_copy_keeps_order_labels_and_download_only_contains_artwork(): void
    {
        Storage::fake('public');
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $path = 'designer_uploads/art.SVG';
        $art = '<svg xmlns="http://www.w3.org/2000/svg" width="210mm" height="297mm" viewBox="0 0 595.276 841.89">'
            .'<defs><linearGradient id="shade"/></defs><g id="Frame-02"><path fill="url(#shade)" d="M0 0L1 1"/></g>'
            .'<g id="Name"><path d="M1 1L2 2"/></g><text transform="rotate(-90)">اسم</text>';
        $source = $art.'<g id="Site-SVG-1009"><path id="site-1009-0" d="M0 1L2 1"/></g>'
            .'<path id="site-1009-4" d="M0 2L2 2"/></svg>';
        Storage::disk('public')->put($path, $source);
        $order->update([
            'designer_decoration_file' => $path, 'book_decorations_id' => 1,
            'designer_design_file' => 'designer_uploads/cover.png', 'status' => Order::STATUS_PREPARING,
        ]);
        $url = route('orders.decorationSvg', $order);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('js-copy-decoration-svg-btn')->assertSee('js/order-internal-images-svg.js')
            ->assertViewHas('decorationDesignSvg', fn ($svg) => str_contains($svg, 'vertical-text') && !str_contains($svg, 'Frame-02'))
            ->assertSee('href="'.$url.'" download', false)->assertDontSee($path);
        $this->get(route('notebook-binding.index'))->assertOk()
            ->assertSee('href="'.$url.'" download', false)->assertDontSee($path);
        $this->get($url)->assertOk()->assertDownload('Decoration_Order_'.$order->id.'.svg')
            ->assertHeader('Content-Type', 'image/svg+xml; charset=utf-8')
            ->assertContent($art.'</svg>');
        $this->get($url.'?preview=1')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="Decoration_Order_'.$order->id.'.svg"')
            ->assertContent($art.'</svg>');
        $this->assertSame($source, Storage::disk('public')->get($path));

        $this->actingAs((new User)->forceFill(['id' => 3, 'role' => User::ROLE_WORKSHOP]));
        $this->get($url)->assertForbidden();
    }

    public function test_decoration_export_never_substitutes_order_labels_for_a_missing_or_invalid_drawing(): void
    {
        Storage::fake('public');
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $order->update(['book_decorations_id' => 1, 'designer_decoration_file' => 'designer_uploads/art.pdf']);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('storage/designer_uploads/art.pdf')->assertSee('js-copy-decoration-svg-btn');
        $url = route('orders.decorationSvg', $order);
        $this->get($url)->assertNotFound();
        $order->update(['designer_decoration_file' => 'designer_uploads/art.svg']);
        $this->get($url)->assertNotFound();
        $template = file_get_contents(public_path('svg-templates/book-final-design-temp2.svg'));
        foreach (['<html/>', '<svg>', $template] as $invalid) {
            Storage::disk('public')->put($order->designer_decoration_file, $invalid);
            $this->get($url)->assertStatus(422);
        }
        $drawing = str_replace('</svg>', '<path id="art" d="M1 1L2 2"/></svg>', $template);
        Storage::disk('public')->put($order->designer_decoration_file, $drawing);
        $this->get($url)->assertOk()->assertSee('id="art"', false)->assertDontSee('<text', false);

        $original = '<!DOCTYPE svg [<!ENTITY label "Logo">]><svg><text class="vertical-text" transform="rotate(-90)">&label;</text></svg>';
        Storage::disk('public')->put($order->designer_decoration_file, $original);
        $this->get($url)->assertOk()->assertSee('<!ENTITY label "Logo">', false)->assertSee('&label;', false);
    }

    public function test_internal_images_svg_adds_placement_to_the_complete_decoration_strip_and_keeps_photos_for_download(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        Schema::table('orders', fn (Blueprint $table) => $table->json('additional_image_id')->nullable());
        $button = 'aria-label="نسخ SVG للصور الداخلية"';
        $this->get(route('orders.show', $order))->assertOk()
            ->assertViewHas('internalImagesLabelSvg', '')
            ->assertDontSee($button, false)->assertSee('js-copy-decoration-svg-btn');

        $ids = [];
        foreach (['inside.jpg', 'user_images/second.png'] as $path) {
            $ids[] = DB::table('user_images')->insertGetId(['image_path' => $path]);
        }
        $expectedUrls = [asset('storage/user_images/inside.jpg'), asset('storage/user_images/second.png')];
        $ar = new \ArPHP\I18N\Arabic;
        foreach ([
            ['beginning', 'في البداية', 'في بداية الدفتر'],
            ['distributed', 'موزعة', 'موزعة'],
            [null, null, 'غير محدد'],
        ] as [$placement, $pill, $label]) {
            $order->update([
                'username_ar' => 'جمان', 'gift_type' => 'default', 'pages_number' => 150,
                'additional_image_id' => $ids,
                'additional_images_placement' => $placement,
                'book_decorations_id' => $placement === 'distributed' ? 1 : null,
                'designer_internal_files' => ['designer_uploads/final.pdf'],
            ]);

            $page = $this->get(route('orders.show', $order))->assertOk()
                ->assertSee('aria-label="تنزيل SVG للصور الداخلية"', false)
                ->assertSee('internalImageUrls: '.json_encode($expectedUrls), false)
                ->assertSee('js/order-internal-images-svg.js')
                ->assertSeeInOrder(array_filter([
                    'aria-controls="bindingFaqInternalImages"', $pill, '</button>', $button,
                    'id="bindingFaqInternalImages"', 'ملفات التجليد النهائية', 'internal-icon', $button,
                    'js-download-internal-images-svg-btn',
                ]), false);
            $svg = $page->viewData('internalImagesLabelSvg');
            $page->assertSee('internalImagesLabelSvg: '.json_encode($svg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), false);
            $photos = new \DOMDocument;
            $decoration = new \DOMDocument;
            $this->assertTrue($photos->loadXML($svg, LIBXML_NOBLANKS));
            $this->assertTrue($decoration->loadXML($page->viewData('decorationDesignSvg'), LIBXML_NOBLANKS));
            $labels = $photos->getElementsByTagName('text');
            $this->assertCount(6, $labels);
            $this->assertSame($ar->utf8Glyphs('مع صور (٢)', 500, false), $labels->item(3)->textContent);
            $this->assertSame($ar->utf8Glyphs($order->hasDecoration() ? 'مزخرف' : 'ـــــــ', 500, false), $labels->item(4)->textContent);
            $position = $labels->item(5);
            $this->assertSame($ar->utf8Glyphs($label, 500, false), $position->textContent);
            $this->assertSame('vertical-text', $position->getAttribute('class'));
            $this->assertSame('translate(50, 850) rotate(-90)', $position->getAttribute('transform'));
            $position->parentNode->removeChild($position);
            $this->assertSame($decoration->C14N(), $photos->C14N());
        }
    }

    public function test_designer_can_append_multiple_internal_files_and_see_the_updated_count(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $this->actingAs(User::findOrFail(2));
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key');
            $table->string('value')->nullable();
        });
        Schema::table('orders', fn (Blueprint $table) => $table->json('additional_image_id')->nullable());
        $disk = Storage::fake('public');
        $previous = ['designer_uploads/old.jpg', 'designer_uploads/old.pdf'];
        foreach ($previous as $path) {
            $disk->put($path, 'original');
        }
        $ids = [];
        foreach (range(1, 10) as $number) {
            $ids[] = DB::table('user_images')->insertGetId(['image_path' => "customer/$number.jpg"]);
        }
        $order->update(['designer_internal_files' => $previous, 'additional_image_id' => $ids, 'is_sponge' => true]);
        $page = $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('رفع ملفات متعددة')->assertSee('رفع مجلد')->assertSee('متبقي 8');
        $this->assertMatchesRegularExpression('/id="direct_upload_internal_file"[^>]*\bmultiple\b/', $page->getContent());

        $files = [];
        foreach (range(1, 7) as $number) {
            $files[] = UploadedFile::fake()->image('photo.jpg', 10 + $number, 10);
        }
        $files[] = UploadedFile::fake()->createWithContent('inside.pdf', '%PDF-1.4 test');
        $this->post(route('orders.updateBindingTab', $order), [
            '_method' => 'PUT', 'designer_internal_files' => $files, 'internal_file_count' => 8,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('uploaded', 8);

        $paths = $order->refresh()->designer_internal_files;
        $this->assertSame($previous, array_slice($paths, 0, 2));
        $this->assertCount(10, array_unique($paths));
        $this->assertTrue((bool) $order->is_sponge);
        $disk->assertExists($paths);
        foreach ($files as $index => $file) {
            $this->assertSame($file->getContent(), $disk->get($paths[$index + 2]));
        }
        $this->get(route('orders.show', $order))->assertOk()->assertSee('10 / 10 (مكتمل)');
        $this->deleteJson(route('orders.deleteImage', $order), [
            'field_name' => 'designer_internal_files', 'file_path' => $paths[4],
        ])->assertOk();
        $this->assertCount(9, $order->fresh()->designer_internal_files);
        $disk->assertMissing($paths[4]);
        $disk->assertExists($previous);
    }

    public function test_incomplete_internal_upload_preserves_the_previous_files(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $this->actingAs(User::findOrFail(2));
        $disk = Storage::fake('public');
        $disk->put('designer_uploads/old.jpg', 'original');
        $order->update(['designer_internal_files' => ['designer_uploads/old.jpg']]);
        $this->post(route('orders.updateBindingTab', $order), [
            '_method' => 'PUT', 'internal_file_count' => 2,
            'designer_internal_files' => [UploadedFile::fake()->image('first.png')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('designer_internal_files');
        $this->assertSame(['designer_uploads/old.jpg'], $order->fresh()->designer_internal_files);
        $this->assertSame(['designer_uploads/old.jpg'], $disk->allFiles());
    }

    public function test_admin_and_supervisor_can_edit_or_clear_only_the_decoration_note(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $order->update(['decoration_note' => 'ملاحظة الزخرفة الأصلية', 'notebook_followup_note' => 'متابعة الدفتر']);
        $route = route('orders.updateDecorationNote', $order);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('data-order-note-editor', false)
            ->assertSee('name="decoration_note"', false)
            ->assertSee('ملاحظة الزخرفة الأصلية')
            ->assertSee($route);
        $initialVersion = hash('sha256', $order->decoration_note);
        $payload = ['decoration_note' => str_repeat('ملاحظة الزخرفة الأصلية مع إضافة ', 20).'النهاية', 'version' => $initialVersion];

        $this->actingAs(User::findOrFail(2))->patchJson($route, $payload)->assertForbidden();
        $this->actingAs(User::findOrFail(1))->patchJson($route, $payload)->assertOk()
            ->assertJsonPath('decoration_note', $payload['decoration_note']);
        $this->assertSame($payload['decoration_note'], $order->fresh()->decoration_note);

        $admin = (new User)->forceFill(['id' => 3, 'name' => 'Admin', 'role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->patchJson($route, ['decoration_note' => null, 'version' => $initialVersion])
            ->assertConflict();
        $this->patchJson($route, ['decoration_note' => '', 'version' => hash('sha256', $payload['decoration_note'])])
            ->assertOk()->assertJsonPath('decoration_note', null);
        $this->assertNull($order->fresh()->decoration_note);
        $this->assertSame('متابعة الدفتر', $order->fresh()->notebook_followup_note);
    }

    public function test_managers_can_save_each_saved_note_in_its_existing_section(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        $fields = ['note', 'design_followup_note', 'notebook_followup_note', 'binding_followup_note', 'delivery_followup_note'];
        $order->update(array_fill_keys($fields, 'الملاحظة الأصلية'));
        $this->get(route('orders.show', $order))->assertOk()->assertSee('order-note-editor.js');
        $initialVersion = hash('sha256', 'الملاحظة الأصلية');

        foreach ($fields as $field) {
            $route = route('orders.updateOrderNote', [$order, $field]);
            $payload = [$field => 'الملاحظة المعدلة', 'version' => $initialVersion];
            $this->actingAs(User::findOrFail(2))->patchJson($route, $payload)->assertForbidden();
            $this->actingAs(User::findOrFail(1))->patchJson($route, $payload)->assertOk()
                ->assertJsonPath($field, $payload[$field]);
            $this->assertSame($payload[$field], $order->fresh()->{$field});
        }

        $route = route('orders.updateOrderNote', [$order, 'notebook_followup_note']);
        $this->actingAs(User::findOrFail(2))->putJson(route('orders.updateNotebookFollowup', $order), [
            'notebook_followup_note' => 'ملاحظة جديدة من المصمم',
        ])->assertOk();
        $newNote = $order->fresh()->notebook_followup_note;
        $this->assertStringStartsWith('الملاحظة المعدلة', $newNote);
        $this->assertStringEndsWith('ملاحظة جديدة من المصمم', $newNote);
        $this->actingAs(User::findOrFail(1))->patchJson($route, [
            'notebook_followup_note' => null, 'version' => hash('sha256', 'الملاحظة المعدلة'),
        ])->assertConflict();
        $this->patchJson($route, ['notebook_followup_note' => '', 'version' => hash('sha256', $newNote)])
            ->assertOk()->assertJsonPath('notebook_followup_note', null);
        $this->assertNull($order->fresh()->notebook_followup_note);
        $this->assertSame('الملاحظة المعدلة', $order->fresh()->binding_followup_note);
    }

    public function test_internal_comment_inline_editor_is_scoped_and_can_clear_the_text(): void
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrdersListCatalog();
        $comment = $order->notes()->create(['user_id' => 2, 'content' => 'تعليق داخلي']);
        $route = route('orders.updateOrderComment', [$order, $comment]);
        $payload = ['content' => 'تعليق داخلي معدل', 'version' => hash('sha256', $comment->content)];

        $this->get(route('orders.index'))->assertOk()->assertSee('id="orderCommentEditor"', false);
        $this->getJson(route('orders.getNotes', $order))->assertOk()->assertJsonPath('notes.0.edit_url', $route);
        $this->actingAs(User::findOrFail(2))->patchJson($route, $payload)->assertForbidden();
        $this->actingAs(User::findOrFail(1))->patchJson($route, $payload)->assertOk();
        $other = Order::create(['status' => Order::STATUS_NEW_ORDER]);
        $clear = ['content' => '', 'version' => hash('sha256', $payload['content'])];
        $this->patchJson(route('orders.updateOrderComment', [$other, $comment]), $clear)->assertNotFound();
        $this->patchJson($route, $clear)->assertOk()->assertJsonPath('content', '');
        $this->assertSame(2, $comment->fresh()->user_id);
        $this->assertFalse($order->fresh()->hasInternalNotes());
        $row = collect($this->getJson(route('orders.fetch'))->assertOk()->json('data'))->firstWhere('id', $order->id);
        $this->assertFalse($row['has_internal_notes']);
    }

    public function test_order_header_links_to_active_orders_on_the_same_group_code_across_batches(): void
    {
        $first = $this->createOrderWithGroup();
        $middle = Order::create(['discount_code_id' => 1, 'username_ar' => 'ليان', 'status' => Order::STATUS_NEW_ORDER]);
        $last = Order::create(['discount_code_id' => 1, 'username_en' => 'Omar', 'status' => Order::STATUS_OUT_FOR_DELIVERY]);
        $last->forceFill(['group_pricing_batch_id' => 9])->save();
        Order::create(['discount_code_id' => 1, 'username_ar' => 'ملغي', 'status' => Order::STATUS_CANCELED]);
        Order::create(['discount_code_id' => 1, 'username_ar' => 'محذوف', 'status' => Order::STATUS_NEW_ORDER])->delete();
        Order::create(['discount_code_id' => 2, 'username_ar' => 'مجموعة ثانية', 'status' => Order::STATUS_NEW_ORDER]);

        $this->get(route('orders.show', $middle))->assertOk()
            ->assertViewHas('groupOrders', fn ($orders) => $orders->modelKeys() === [$first->id, $middle->id, $last->id])
            ->assertSee('data-bs-target="#groupOrdersModal"', false)
            ->assertSee('data-bs-target="#groupWarningModal"', false)
            ->assertSee('طلبات المجموعة (3)')
            ->assertSeeInOrder(['id="groupOrdersModal"', 'href="'.route('orders.show', $first).'"',
                'aria-current="page"', 'الطلب الحالي', 'href="'.route('orders.show', $last).'"', 'Omar', 'خرج مع التوصيل'], false)
            ->assertSee('rel="prev"', false)->assertSee('rel="next"', false);

        $this->get(route('orders.show', $last))->assertOk()->assertSee('href="'.route('orders.show', $middle).'"', false)
            ->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
        $this->get(route('orders.show', $first))->assertOk()->assertDontSee('rel="prev"', false)
            ->assertSee('rel="next"', false);
    }

    public function test_group_navigation_respects_designer_visibility_and_excludes_individual_codes(): void
    {
        $current = $this->createOrderWithGroup();
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key');
            $table->string('value')->nullable();
        });
        $designer = User::findOrFail(2);
        $this->actingAs($designer);
        foreach ([Order::STATUS_PREPARING, Order::STATUS_OUT_FOR_DELIVERY] as $status) {
            Order::create(['discount_code_id' => 1, 'status' => $status]);
        }
        $unassigned = Order::create(['discount_code_id' => 1, 'status' => Order::STATUS_NEW_ORDER]);
        $this->get(route('orders.show', $current))->assertOk()
            ->assertViewHas('groupOrders', fn ($orders) => $orders->modelKeys() === [$current->id, $unassigned->id]);

        $designer->penalized_until = now()->addHour();
        $this->get(route('orders.show', $current))->assertOk()->assertSee('طلبات المجموعة (1)')
            ->assertDontSee('rel="next"', false)->assertDontSee('rel="prev"', false);

        DB::table('discount_codes')->where('id', 1)->update(['is_group' => false]);
        $this->get(route('orders.show', $current))->assertOk()->assertDontSee('id="groupOrdersModal"', false);
        $current->update(['discount_code_id' => null]);
        $this->get(route('orders.show', $current))->assertOk()->assertDontSee('data-bs-target="#groupOrdersModal"', false);
    }

    private function createOrderWithGroup(): Order
    {
        $order = $this->signInSupervisorWithOrderAssignedToAnotherDesigner();
        $this->createOrderDetailsCatalog();
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('group_pricing_batch_id')->nullable());
        Schema::table('discount_codes', function (Blueprint $table) {
            $table->boolean('is_group')->default(true);
            $table->unsignedBigInteger('plan_id')->default(1);
        });
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('min_orders')->nullable();
            $table->unsignedInteger('person_number');
        });
        DB::table('plans')->insert(['person_number' => 5]);
        DB::table('discount_codes')->insert([
            ['id' => 1, 'discount_code' => 'CLASS1', 'code_name' => 'دفعة التخرج'],
            ['id' => 2, 'discount_code' => 'CLASS2', 'code_name' => 'دفعة التخرج'],
        ]);
        $order->update(['discount_code_id' => 1, 'username_ar' => 'جمان']);

        return $order;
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
            $table->string('designer_decoration_file')->nullable();
            $table->json('designer_internal_files')->nullable();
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
