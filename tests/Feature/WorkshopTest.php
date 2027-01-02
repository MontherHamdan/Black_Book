<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\Customer;
use App\Models\InventorySashes\Product;
use App\Models\Plan;
use App\Models\User;
use App\Services\GroupPricing;
use App\Services\InventorySashes\ProductRecipe;
use App\Services\InventorySashes\WorkshopPay;
use App\Services\InventorySashes\WorkshopPayment;
use App\Services\InventorySashes\WorkshopProduction;
use App\Services\InventorySashes\WorkshopStock;
use Database\Seeders\DeliveryLocationSeeder;
use Database\Seeders\InventorySashesSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Database\Seeders\WorkshopSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class WorkshopTest extends TestCase
{
    private User $admin;

    private User $worker;

    private User $other;

    private Product $sash;

    private array $spec;

    private $stages;

    private int $shelf;

    protected function setUp(): void
    {
        parent::setUp();
        // Existing fixtures exercise orders created before the bag workflow.
        config(['workshop.self_service' => false]);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        (require database_path('migrations/2026_03_14_223501_create_settings_table.php'))->up();
        Storage::fake('local');
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role');
            $t->boolean('is_admin')->default(false);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone');
            $t->string('password');
            $t->timestamps();
        });
        foreach (['2026_12_07_*', '2026_12_08_*', '2026_12_14_*', '2026_12_16_010000*', '2026_12_16_020000*', '2026_12_17_010000*', '2026_12_17_020000*', '2026_12_18_010000*', '2026_12_18_020000*', '2026_12_19_010000*', '2026_12_19_040000*', '2026_12_19_050000*', '2026_12_20_010000*', '2026_12_22_010000*', '2026_12_22_020000*', '2026_12_23_010000*', '2026_12_23_020000*', '2026_12_23_030000*'] as $pattern) {
            foreach (glob(database_path("migrations/$pattern")) as $file) {
                (require $file)->up();
            }
        }
        $this->seed(InventorySashesSeeder::class);
        (require database_path('migrations/2027_01_01_180000_link_workshop_orders_to_customers.php'))->up();
        $this->seed(WorkshopSeeder::class);
        $this->stages = DB::table('production_stages')->pluck('id', 'code');
        $this->shelf = DB::table('workshop_locations')->where('kind', 'plain')->value('id');
        $this->sash = Product::firstWhere('demo_key', 'sash');
        $options = [];
        foreach ($this->sash->optionGroups as $group) {
            $options[$group->id] = $group->values->first()->id;
        }
        $this->spec = ['product_id' => $this->sash->id, 'color' => $this->sash->colors->first()->id,
            'options' => $options, 'answers' => [$this->sash->detailedQuestions->first()->id => 'خريج']];
        foreach (['admin', 'worker', 'other'] as $name) {
            $this->$name = User::create(['name' => $name, 'email' => "$name@test.invalid", 'password' => bcrypt('password'),
                'role' => $name === 'admin' ? 'admin' : 'workshop']);
        }
        foreach ([$this->worker, $this->other] as $person) {
            $this->actingAs($this->admin)->put(route('workshop.staff.save', $person), [
                'active' => 1, 'pay_type' => 'both', 'salary' => '300', 'order_rate' => '1.125', 'stages' => $this->stages->values()->all(),
            ])->assertSessionHasNoErrors();
        }
    }

    private function rate(User $user, int $stage, string $price, int $option = 0): void
    {
        $this->actingAs($this->admin)->post(route('workshop.rate', $user), ['product_id' => $this->sash->id,
            'stage_id' => $stage, 'option_id' => $option, 'price' => $price])->assertSessionHasNoErrors();
    }

    private function start(int $quantity): int
    {
        $this->actingAs($this->admin)->post(route('workshop.batch'), $this->spec + [
            'quantity' => $quantity, 'submission' => Str::uuid()->toString()])->assertSessionHasNoErrors()->assertRedirect(route('workshop.index'));

        return DB::table('workshop_batches')->max('id');
    }

    private function order(int $quantity): array
    {
        return ['submission' => Str::uuid()->toString(), 'customer' => 'test buyer', 'phone' => '1234567890', 'address' => 'Amman',
            'lines' => [$this->spec + ['quantity' => $quantity, 'details' => 'customer initials']]];
    }

    private function report(int $batch, int $stage, int $quantity, User $person, ?int $unit = null, ?int $place = null): int
    {
        $input = ['submission' => Str::uuid()->toString(), 'batch_id' => $batch, 'stage_id' => $stage, 'quantity' => $quantity,
            'location_id' => $place ?? $this->shelf, 'unit_id' => $unit];
        $this->actingAs($person)->post(route('workshop.report'), $input)->assertSessionHasNoErrors()->assertRedirect();

        return DB::table('workshop_reports')->where('submission', $input['submission'])->value('id');
    }

    private function approve(int $id): void
    {
        $this->actingAs($this->admin)->post(route('workshop.review', [$id, 'approve']))->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_staff_access_and_pages(): void
    {
        $this->assertCount(29, DB::table('workshop_locations')->get());
        $this->assertCount(5, DB::table('product_stages')->where('product_id', $this->sash->id)->get());
        $this->actingAs($this->worker)->get('/')->assertRedirect(route('workshop.index'));
        foreach (['orders', 'production', 'locations', 'staff'] as $page) {
            $this->get(route('workshop.'.$page))->assertForbidden();
        }
        $this->get(route('workshop.index'))->assertOk()->assertDontSee($this->other->email);
        $this->get(route('workshop.statement', ['user' => $this->other->id]))->assertOk()->assertViewHas('user', fn ($user) => $user->is($this->worker));
        $this->actingAs($this->admin);
        foreach (['staff', 'index', 'production', 'locations', 'statement', 'orders'] as $page) {
            $this->get(route('workshop.'.$page, ['user' => $this->worker->id]))->assertOk();
        }
        $this->post(route('workshop.staff.create'), ['name' => 'new member', 'email' => 'new@example.org', 'password' => 'long-password', 'password_confirmation' => 'long-password'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new@example.org', 'role' => 'workshop', 'is_admin' => false]);
    }

    public function test_sidebar_expands_the_current_section_and_omits_restricted_sections(): void
    {
        $this->actingAs($this->admin)->get(route('workshop.staff'))->assertOk()
            ->assertSee('id="sash-nav-office" class="collapse show"', false)
            ->assertSee('id="sash-nav-workshop" class="collapse"', false)
            ->assertSee('aria-controls="sash-nav-discounts"', false)
            ->assertSee('aria-controls="sash-nav-catalog"', false);

        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()
            ->assertSee('id="sash-nav-workshop" class="collapse show"', false)
            ->assertSee('id="sash-nav-office" class="collapse"', false)
            ->assertDontSee('aria-controls="sash-nav-discounts"', false)
            ->assertDontSee('aria-controls="sash-nav-catalog"', false)
            ->assertDontSee('aria-controls="sash-nav-navigation"', false)
            ->assertDontSee(route('workshop.staff'));
    }

    public function test_distribution_separates_unassigned_work_from_staff_and_pending_reports(): void
    {
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        $batch = $this->start(50);
        $cut = $this->stages['DEMO-CUT'];
        $sew = $this->stages['DEMO-SEW'];
        $unit = DB::table('workshop_units')->where('batch_id', $batch)->min('id');
        $this->post(route('workshop.assign'), [
            'batch_id' => $batch, 'stage_id' => $cut, 'unit_id' => $unit, 'worker_id' => $this->worker->id, 'quantity' => 20,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, '20') && str_contains($message, $this->worker->name));

        $index = fn ($query = []) => $this->get(route('workshop.index', $query + ['view' => 'tasks']))->assertOk();
        $page = $index()->assertSee('بانتظار التوزيع')->assertSee('تأكيد التوزيع')
            ->assertViewHas('counts', ['tasks' => 50, 'unassigned' => 30, 'assigned' => 20]);
        $row = $page->viewData('allocation')->first();
        $this->assertSame(30, $row['free']);
        $this->assertSame(['name' => $this->worker->name, 'quantity' => 20], $row['workers'][$this->worker->id]);
        $index(['view' => 'unassigned'])->assertViewHas('tasks', fn ($units) => $units->count() === 30 && $units->whereNotNull('worker_id')->isEmpty());
        $index(['view' => 'assigned'])->assertViewHas('tasks', fn ($units) => $units->count() === 20 && $units->whereNull('worker_id')->isEmpty());
        $this->actingAs($this->other);
        $index(['view' => 'assigned'])->assertViewHas('tasks', fn ($units) => $units->isEmpty())->assertDontSee('تأكيد التوزيع');

        $report = $this->report($batch, $cut, 20, $this->worker, $unit);
        $this->actingAs($this->admin);
        $index()->assertViewHas('counts', ['tasks' => 30, 'unassigned' => 30, 'assigned' => 0]);
        $this->approve($report);
        $index(['category' => 'stage-'.$cut])->assertViewHas('stageFilter', $cut)
            ->assertViewHas('groups', fn ($groups) => $groups->count() === 1 && $groups->first()->count() === 30);
        $index(['stage' => $sew])->assertViewHas('stageCounts', fn ($stages) => $stages[$cut]['quantity'] === 30 && $stages[$sew]['quantity'] === 20)
            ->assertViewHas('groups', fn ($groups) => $groups->count() === 1 && $groups->first()->count() === 20);

        $this->spec['color'] = $this->sash->colors[1]->id;
        $this->start(6);
        $index(['stage' => $sew, 'category' => 'color-'.$this->spec['color']])
            ->assertViewHas('stageCounts', fn ($stages) => $stages[$cut]['quantity'] === 6 && $stages[$sew]['quantity'] === 0)
            ->assertSee('لا توجد قطع بهذه المواصفات في المرحلة المختارة.')->assertSee('مسح الفلاتر');
    }

    private function splitQueue(int $stage, int $batch): array
    {
        $variant = DB::table('workshop_batches')->where('id', $batch)->value('variant');
        $page = $this->get(route('workshop.index', ['view' => 'unassigned']))->assertOk();
        $snapshot = $page->viewData('allocation')[$stage.'-'.$variant]['snapshot'];
        $page->assertSee(route('workshop.assign-split'))->assertSee('المتبقي بدون توزيع')
            ->assertSee('data-snapshot="'.$snapshot.'"', false);

        return ['stage_id' => $stage, 'variant' => $variant, 'snapshot' => $snapshot];
    }

    public function test_split_assigns_only_free_matching_pieces_and_reports_the_remaining_quantity(): void
    {
        $cut = $this->stages['DEMO-CUT'];
        $batch = $this->start(25);
        $this->start(25);
        $this->spec['color'] = $this->sash->colors[1]->id;
        $different = $this->start(6);
        $url = route('workshop.assign-split');
        $queue = $this->splitQueue($cut, $batch);
        $first = $this->worker->id;
        $second = $this->other->id;

        $this->post($url, $queue + ['allocations' => [$first => '20', $second => '30']])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'المتبقي بدون توزيع 0'));
        $this->assertSame(20, DB::table('workshop_units')->where('worker_id', $first)->count());
        $this->assertSame(30, DB::table('workshop_units')->where('worker_id', $second)->count());
        $this->assertSame(6, DB::table('workshop_units')->where('batch_id', $different)->whereNull('worker_id')->count());
        $this->get(route('workshop.index'))->assertViewHas('counts', ['tasks' => 56, 'unassigned' => 6, 'assigned' => 50]);

        $queue = $this->splitQueue($cut, $different);
        $this->post($url, $queue + ['allocations' => [$first => 2, $second => 1]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'المتبقي بدون توزيع 3'));
        // A second submission still fits the remaining quantity but must not run twice.
        $this->post($url, $queue + ['allocations' => [$first => 2, $second => 1]])->assertSessionHasErrors('workshop');
        $this->assertSame(3, DB::table('workshop_units')->whereNull('worker_id')->count());
        $this->post($url, $this->splitQueue($cut, $different) + ['allocations' => [$first => '', $second => '3']])
            ->assertSessionHasNoErrors();
        $this->assertSame(22, DB::table('workshop_units')->where('worker_id', $first)->count());
        $this->assertSame(34, DB::table('workshop_units')->where('worker_id', $second)->count());
        $this->get(route('workshop.index'))->assertDontSee('data-distribute=', false);
    }

    public function test_invalid_splits_and_unauthorized_users_cannot_change_any_assignments(): void
    {
        $cut = $this->stages['DEMO-CUT'];
        $queue = $this->splitQueue($cut, $this->start(50));
        $url = route('workshop.assign-split');
        $one = $this->worker->id;
        $two = $this->other->id;
        $this->actingAs($this->worker)->post($url, $queue + ['allocations' => [$one => 1]])->assertForbidden();
        $this->actingAs($this->admin);
        foreach ([[$one => 30, $two => 21], [$one => 0, $two => null], [$one => 20, 'invalid' => 3],
            [$one => 20, $two => -1], [$one => 20, $two => '1.5']] as $invalid) {
            $this->post($url, $queue + ['allocations' => $invalid])->assertSessionHasErrors();
        }
        DB::table('stage_users')->where('user_id', $two)->where('stage_id', $cut)->delete();
        $this->post($url, $queue + ['allocations' => [$one => 20, $two => 30]])->assertSessionHasErrors('workshop');
        $this->assertSame(50, DB::table('workshop_units')->whereNull('worker_id')->count());
    }

    public function test_supervisor_can_split_personalized_pieces_across_pages_in_customer_order(): void
    {
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['supervise' => true]);
        $batch = $this->start(30);
        $this->post(route('workshop.order.create'), $this->order(20))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(10))->assertSessionHasNoErrors();
        foreach (['DEMO-CUT', 'DEMO-SEW'] as $stage) {
            $this->approve($this->report($batch, $this->stages[$stage], 30, $this->worker));
        }
        $this->actingAs($this->other);
        $queue = $this->splitQueue($this->stages['DEMO-PLAN'], $batch);
        $this->post(route('workshop.assign-split'), $queue + ['allocations' => [$this->worker->id => 20, $this->other->id => 8]])
            ->assertSessionHasNoErrors();
        $this->assertSame(range(1, 20), DB::table('workshop_units')->where('worker_id', $this->worker->id)->orderBy('id')->pluck('id')->all());
        $this->assertSame(range(21, 28), DB::table('workshop_units')->where('worker_id', $this->other->id)->orderBy('id')->pluck('id')->all());
        $this->assertSame(2, DB::table('workshop_units')->whereNull('worker_id')->count());
    }

    public function test_partial_approvals_employee_prices_materials_and_shortage(): void
    {
        $cut = $this->stages['DEMO-CUT'];
        $sew = $this->stages['DEMO-SEW'];
        $this->rate($this->worker, $cut, '0.101');
        $this->rate($this->worker, $cut, '0.145', $this->spec['options'][$this->sash->optionGroups[1]->id]);
        $this->rate($this->other, $cut, '0.200');
        $this->rate($this->worker, $sew, '0.250');
        $batch = $this->start(50);
        $fabric = json_decode(DB::table('workshop_batches')->value('recipe'), true)[0]['materials'][0]['stock_item_id'];
        $stock = fn () => (float) DB::table('stock_items')->where('id', $fabric)->value('quantity');
        $before = $stock();
        $task = ['stage_id' => $cut, 'batch_id' => $batch, 'quantity' => 20, 'unit_id' => 1, 'worker_id' => $this->worker->id];
        $this->post(route('workshop.assign'), $task)->assertSessionHasNoErrors();
        $this->actingAs($this->other)->get(route('workshop.index'))->assertDontSee($this->sash->name);
        $this->post(route('workshop.report'), $task + ['submission' => (string) Str::uuid(), 'location_id' => $this->shelf])->assertForbidden();
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertSee('20 قطعة');
        $id = $this->report($batch, $cut, 20, $this->worker, 1);
        $this->assertSame($before, $stock());
        $this->post(route('workshop.review', [$id, 'approve']))->assertForbidden();
        $this->approve($id);
        $this->assertSame(20, DB::table('workshop_units')->where('stage_id', $sew)->count());
        $this->post(route('workshop.review', [$id, 'approve']))->assertSessionHasErrors();
        $this->assertSame($before - 15, $stock());
        $this->rate($this->worker, $cut, '0.500', $this->spec['options'][$this->sash->optionGroups[1]->id]);
        $this->approve($this->report($batch, $cut, 30, $this->other));
        $this->approve($this->report($batch, $sew, 40, $this->worker));
        $this->assertSame(300000 + 20 * 145 + 40 * 250, WorkshopPay::statement($this->worker->id, now()->format('Y-m'))['total']);
        $this->assertSame(306000, WorkshopPay::statement($this->other->id, now()->format('Y-m'))['total']);
        $this->post(route('workshop.order.create'), $this->order(60))->assertSessionHasNoErrors();
        $needs = app(WorkshopStock::class)->needs()[0];
        $this->assertEquals([60, 40, [10], 10], [$needs['demand'], $needs['ready'], array_values($needs['working']), $needs['missing']]);
        $this->get(route('workshop.production'))->assertOk()
            ->assertViewHas('totals', ['demand' => 60, 'ready' => 40, 'missing' => 20])
            ->assertViewHas('needs', fn ($rows) => $rows->first()['missing'] === 20 && $rows->first()['toProduce'] === 10)
            ->assertDontSee('قيد الإنتاج')
            ->assertSee('data-coverage="missing"', false);
        $this->get(route('workshop.production.new', ['line' => 1]))->assertOk()
            ->assertSee('data-field="product_id" data-search-select="ابحث باسم المنتج"', false)
            ->assertViewHas('prefill', fn ($row) => $row['missing'] === 10)
            ->assertSee('10 قطعة ناقصة');
        $this->get(route('workshop.index'))->assertOk()->assertViewHas('shortages', 10)->assertSee('10 قطع إضافية');
        $this->get(route('workshop.staff', ['user' => $this->worker->id]))->assertOk();
    }

    public function test_production_tabs_and_standalone_order_form_keep_the_same_permissions_and_history(): void
    {
        $overview = route('workshop.production');
        $create = route('workshop.production.new');
        $this->actingAs($this->worker)->get($create)->assertForbidden();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['supervise' => true]);
        $this->get($create)->assertOk()->assertSee($overview)->assertSee($overview.'#history')
            ->assertSee('action="'.route('workshop.batch').'"', false)->assertSee('data-preview', false)
            ->assertDontSee('احتياج الطلبات قبل بدء العمل')->assertViewMissing('batches')->assertViewMissing('needs');
        $this->get($overview)->assertOk()->assertSee($create)->assertSee('لا توجد أوامر بعد.')
            ->assertSee('aria-controls="needs-panel"', false)->assertSee('aria-controls="history-panel"', false)
            ->assertDontSee('توقيت المراحل وشروط التنفيذ')->assertDontSee('إنشاء الأمر وتوزيع العمل')->assertViewMissing('materials');
        $this->from($create)->post(route('workshop.batch'), $this->spec + ['submission' => (string) Str::uuid(), 'quantity' => 0])
            ->assertSessionHasErrors('quantity')->assertRedirect($create);
        $this->assertDatabaseCount('workshop_batches', 0);
        $this->actingAs($this->admin);
        for ($i = 0; $i < 21; $i++) {
            app(WorkshopStock::class)->start($this->spec + ['submission' => (string) Str::uuid(), 'quantity' => 1], $this->admin->id);
        }
        $this->get($overview)->assertOk()->assertSee('توقيت المراحل وشروط التنفيذ')->assertSee($overview.'?page=2#history')
            ->assertSee('احتياج الطلبات قبل بدء العمل')->assertSee('سجل أوامر الإنتاج')->assertDontSee('id="lines"', false);
        $this->get($overview.'?page=2')->assertOk()->assertSee($overview.'?page=1#history')
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 1 && $batches->first()->id === 1);
        $filters = ['date_from' => '2020-01-01', 'date_to' => '2099-12-31', 'product_id' => $this->sash->id];
        $this->get(route('workshop.production', $filters))->assertOk()
            ->assertSee(route('workshop.production', $filters + ['page' => 2]).'#history');
        $this->get(route('workshop.index'))->assertOk()->assertSee($create);
    }

    public function test_production_history_filters_include_whole_days_and_only_matching_production_batches(): void
    {
        $first = $this->start(1);
        $last = $this->start(2);
        $next = $this->start(3);
        $cap = Product::firstWhere('demo_key', 'cap');
        $capBatch = app(WorkshopStock::class)->start([
            'product_id' => $cap->id, 'quantity' => 1, 'submission' => (string) Str::uuid(),
            'options' => $cap->optionGroups->mapWithKeys(fn ($group) => [$group->id => $group->values->first()->id])->all(),
        ], $this->admin->id);
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        DB::table('workshop_batches')->update(['created_at' => '2026-12-18 12:00:00']);
        DB::table('workshop_batches')->where('id', $first)->update(['created_at' => '2026-12-17 00:00:00']);
        DB::table('workshop_batches')->where('id', $last)->update(['created_at' => '2026-12-19 23:59:59']);
        DB::table('workshop_batches')->where('id', $next)->update(['created_at' => '2026-12-20 00:00:00']);
        $cap->update(['is_active' => false]);
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['supervise' => true]);
        $this->actingAs($this->worker);

        $history = fn (array $filters) => $this->get(route('workshop.production', $filters))->assertOk();
        $history(['date_from' => '2026-12-17', 'date_to' => '2026-12-19', 'product_id' => $this->sash->id])
            ->assertSee('action="'.route('workshop.production').'#history"', false)
            ->assertSee('value="'.$this->sash->id.'" selected', false)
            ->assertSee($cap->name)
            ->assertViewHas('batches', fn ($rows) => $rows->pluck('id')->all() === [$last, $first]);
        $history(['date_from' => '2026-12-19'])->assertViewHas('batches', fn ($rows) => $rows->pluck('id')->all() === [$next, $last]);
        $history(['date_to' => '2026-12-18'])->assertViewHas('batches', fn ($rows) => $rows->pluck('id')->all() === [$capBatch, $first]);
        $history(['product_id' => $cap->id])->assertViewHas('batches', fn ($rows) => $rows->pluck('id')->all() === [$capBatch]);
        $history(['date_from' => '2026-12-18', 'date_to' => '2026-12-18', 'product_id' => $this->sash->id])
            ->assertSee('لا توجد أوامر إنتاج تطابق الفلاتر.');
        $this->get(route('workshop.production', ['date_from' => '2026-12-19', 'date_to' => '2026-12-18']))
            ->assertRedirect(route('workshop.production').'#history')->assertSessionHasErrorsIn('historyFilters', 'date_to');
    }

    public function test_production_coverage_groups_matching_orders_and_stops_suggesting_batches_when_covered(): void
    {
        $url = route('workshop.production');
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('لا توجد طلبات مفتوحة');
        $this->post(route('workshop.order.create'), $this->order(4))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->start(5);
        $link = route('workshop.production.new', ['line' => 1]);
        $this->get(route('workshop.production', ['line' => 1]))->assertRedirect($link);
        $this->get(route('workshop.inventory'))->assertOk()->assertSee($link);
        $this->get($url)->assertOk()->assertViewHas('needs', fn ($rows) => $rows->count() === 1)
            ->assertViewHas('totals', ['demand' => 6, 'ready' => 0, 'missing' => 6])
            ->assertSee($link);
        $this->start(1);
        $this->get($url)->assertOk()->assertDontSee($link)
            ->assertViewHas('totals', ['demand' => 6, 'ready' => 0, 'missing' => 6])
            ->assertSee('data-coverage="covered"', false)->assertSee('تغطّيه أوامر قائمة');
        $this->get($link)->assertOk()->assertViewHas('prefill', fn ($row) => $row === null)
            ->assertSee('لم يعد هناك نقص');
    }

    public function test_production_action_starts_at_the_first_stage_matching_each_variant(): void
    {
        $type = $this->sash->optionGroups->firstWhere('name', 'نوع الوشاح');
        $royal = $type->values->firstWhere('name', 'ملكي')->id;
        $this->actingAs($this->admin)->post(route('workshop.condition'), [
            'product_id' => $this->sash->id, 'stage_id' => $this->stages['DEMO-CUT'], 'option_id' => $royal,
        ])->assertSessionHasNoErrors();
        $order = $this->order(1);
        $order['lines'][1] = $order['lines'][0];
        $order['lines'][1]['options'][$type->id] = $royal;
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();

        $stages = DB::table('production_stages')->pluck('name_ar', 'code');
        $this->get(route('workshop.production'))->assertOk()
            ->assertViewHas('needs', fn ($rows) => $rows->pluck('firstStage', 'line.id')->all() == [
                1 => $stages['DEMO-SEW'], 2 => $stages['DEMO-CUT'],
            ]);
    }

    public function test_planning_hands_off_to_the_assigned_embroiderer_before_review(): void
    {
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        $plan = $this->stages['DEMO-PLAN'];
        $emb = $this->stages['DEMO-EMBROIDERY'];
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $url = route('workshop.order', 1);
        $save = route('workshop.order.assign', 1);
        $this->get($url)->assertOk()->assertSee($save)->assertSee('موظف التخطيط')->assertSee('موظف التطريز');
        $this->put($save, ['workers' => [$plan => $this->worker->id, $emb => $this->other->id]])
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertDatabaseCount('workshop_units', 0);
        $this->get($url)->assertViewHas('assignmentStages', fn ($stages) =>
            $stages[$plan]['selected'] === $this->worker->id && $stages[$emb]['selected'] === $this->other->id);

        $batch = $this->start(2);
        foreach (['DEMO-CUT', 'DEMO-SEW'] as $code) {
            $this->assertDatabaseMissing('workshop_units', ['worker_id' => $this->worker->id]);
            $this->approve($this->report($batch, $this->stages[$code], 2, $this->worker));
        }
        $this->assertDatabaseHas('workshop_units', ['line_id' => 1, 'stage_id' => $plan, 'worker_id' => $this->worker->id]);
        $this->assertDatabaseHas('workshop_units', ['line_id' => 2, 'stage_id' => $plan, 'worker_id' => null]);
        $this->get($url)->assertOk()->assertSee('حالة القطعة')->assertSee('مع تطريز')
            ->assertViewHas('statuses', fn ($rows) => $rows[1][0]['title'] === 'التخطيط');
        $this->openFirstTask($this->worker)->assertSee('customer initials');
        $this->actingAs($this->other)->get(route('workshop.index'))->assertOk()->assertDontSee('customer initials');
        $planReport = $this->report($batch, $plan, 1, $this->worker, 1);
        $this->assertDatabaseHas('workshop_reports', ['id' => $planReport, 'status' => 'pending', 'commission_fils' => null]);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'stage_id' => $emb, 'worker_id' => $this->other->id, 'report_id' => null]);
        $this->get(route('workshop.index'))->assertViewHas('tasks', fn ($tasks) => $tasks->isEmpty());
        $this->actingAs($this->admin)->get($url)->assertOk()->assertDontSee('موظف التخطيط')->assertSee('موظف التطريز');
        $this->get(route('workshop.index', ['view' => 'approvals']))->assertOk()->assertSee('انتقلت القطعة إلى التطريز')
            ->assertSee('رفض الإنجاز')->assertDontSee('إعادة للموظف');
        $this->get(route('workshop.inventory.units', DB::table('workshop_batches')->value('variant')))
            ->assertOk()->assertSee('انتقلت من التخطيط إلى التطريز');
        $this->openFirstTask($this->other)->assertSee('customer initials');
        $embReport = $this->report($batch, $emb, 1, $this->other, 1);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('بانتظار الاعتماد')
            ->assertViewHas('statuses', fn ($rows) => $rows[1][0]['title'] === 'التطريز' && $rows[1][0]['kind'] === 'review');
        $this->approve($planReport);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'stage_id' => $emb, 'report_id' => $embReport, 'worker_id' => $this->other->id]);
        $this->approve($embReport);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'stage_id' => $this->stages['DEMO-PACK'], 'worker_id' => null]);
        $this->get($url)->assertOk()->assertDontSee($save);
        $this->put($save, ['workers' => [$plan => $this->other->id]])->assertSessionHasErrors();
    }

    public function test_planning_moves_the_piece_to_the_customer_initial_on_both_order_and_location_screens(): void
    {
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        $plan = $this->stages['DEMO-PLAN'];
        $emb = $this->stages['DEMO-EMBROIDERY'];
        $this->post(route('workshop.order.create'), ['customer' => 'عُمَر رامي'] + $this->order(1))->assertSessionHasNoErrors();
        $this->put(route('workshop.order.assign', 1), ['workers' => [$plan => $this->worker->id, $emb => $this->other->id]])
            ->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'location_id' => $this->shelf, 'stage_id' => $plan]);
        $this->openFirstTask($this->worker)->assertSee('من السادة')->assertDontSee('عُمَر رامي');
        $this->post(route('workshop.report'), [
            'batch_id' => 1, 'unit_id' => 1, 'stage_id' => $plan, 'quantity' => 1,
            'submission' => (string) Str::uuid(), 'location_id' => $this->shelf,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'رف ع'));

        $shelf = DB::table('workshop_locations')->where('shelf', 'ع')->value('id');
        $this->assertDatabaseHas('workshop_reports', ['id' => 1, 'location_id' => $shelf, 'status' => 'pending']);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'location_id' => $shelf, 'stage_id' => $emb, 'worker_id' => $this->other->id]);
        $this->assertDatabaseHas('workshop_units', ['id' => 2, 'location_id' => $this->shelf, 'line_id' => null]);
        $this->openFirstTask($this->other)->assertSee('من المطرّز ع')
            ->assertSee('name="location_id" value="'.$shelf.'"', false);
        $this->approve(1);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('ستاند المطرّز · رف ع')->assertDontSee('ستاند السادة');
        $this->get(route('workshop.locations', ['search' => '#1']))->assertOk()
            ->assertSee('رف <bdi>ع</bdi>', false)->assertDontSee('السادة');
    }

    public function test_handoff_prioritizes_dedicated_locations_and_never_takes_another_orders_shelf(): void
    {
        $plan = $this->stages['DEMO-PLAN'];
        foreach (['عمر', 'إيمان', 'عماد', 'سارة'] as $index => $name) {
            $this->post(route('workshop.order.create'), ['customer' => $name] + $this->order(1))->assertSessionHasNoErrors();
            $this->put(route('workshop.order.assign', $index + 1), ['workers' => [$plan => $this->worker->id]])
                ->assertSessionHasNoErrors();
        }
        $this->post(route('workshop.inventory.store'), $this->opening(4))->assertSessionHasNoErrors();
        $this->post(route('workshop.location'), ['stand' => 'المجموعة', 'kind' => 'embroidered', 'order_id' => 1])
            ->assertSessionHasNoErrors();
        $special = DB::table('workshop_locations')->where('stand', 'المجموعة')->value('id');
        $letters = DB::table('workshop_locations')->where('kind', 'embroidered')->pluck('id', 'shelf');
        $this->report(1, $plan, 1, $this->worker, 1);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'location_id' => $special]);
        $this->actingAs($this->admin)->put(route('workshop.reserve', $letters['ع']), ['order_id' => 1])->assertSessionHasNoErrors();
        $this->report(1, $plan, 1, $this->worker, 2);
        $this->assertDatabaseHas('workshop_units', ['id' => 2, 'location_id' => $letters['أ']]);
        $this->report(1, $plan, 1, $this->worker, 3);
        $this->assertDatabaseHas('workshop_units', ['id' => 3, 'location_id' => $this->shelf]);
        $this->report(1, $plan, 1, $this->admin, 4, $letters['م']);
        $this->assertDatabaseHas('workshop_units', ['id' => 4, 'location_id' => $letters['م']]);
    }

    public function test_order_assignment_changes_only_open_pieces_and_applies_to_new_stock(): void
    {
        $plan = $this->stages['DEMO-PLAN'];
        $save = route('workshop.order.assign', 1);
        $this->post(route('workshop.order.create'), $this->order(4))->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(3))->assertSessionHasNoErrors();
        $this->put($save, ['workers' => [$plan => $this->worker->id]])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $report = $this->report(1, $plan, 1, $this->worker, 1);
        $this->post(route('workshop.help'), ['batch_id' => 1, 'stage_id' => $plan, 'unit_id' => 2, 'quantity' => 1,
            'question' => 'Which name?'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('workshop.order', 1))->assertOk()->assertSee('بانتظار رد المتابعة')
            ->assertViewHas('statuses', fn ($rows) => array_column($rows[1], 'quantity', 'kind') === [
                'unassigned' => 1, 'help' => 1, 'assigned' => 1, 'missing' => 1,
            ]);
        $this->actingAs($this->admin)->put($save, ['workers' => [$plan => $this->other->id]])->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), ['location_id' => 'new', 'stand' => 'B'] + $this->opening(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_reports', ['id' => $report, 'worker_id' => $this->worker->id, 'status' => 'pending']);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'report_id' => null, 'worker_id' => null, 'stage_id' => $this->stages['DEMO-EMBROIDERY']]);
        $this->assertDatabaseHas('workshop_units', ['id' => 2, 'help_id' => 1, 'worker_id' => $this->worker->id]);
        $this->assertSame([3, 4], DB::table('workshop_units')->where('worker_id', $this->other->id)->orderBy('id')->pluck('id')->all());
        $this->put($save, ['workers' => [$plan => '']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_order_assignments', 0);
        $this->assertSame(2, DB::table('workshop_units')->where('stage_id', $plan)->whereNull('worker_id')->count());
        $this->put($save, ['workers' => [$this->stages['DEMO-EMBROIDERY'] => $this->other->id]])->assertSessionHasNoErrors();
        $this->post(route('workshop.review', [$report, 'reject']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_reports', ['id' => $report, 'status' => 'rejected', 'commission_fils' => null]);
        $this->openFirstTask($this->other)->assertSee('طلب #1');
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'worker_id' => $this->other->id, 'stage_id' => $this->stages['DEMO-EMBROIDERY']]);
    }

    public function test_repeated_planning_submission_and_late_accounting_do_not_move_the_piece_twice(): void
    {
        $plan = $this->stages['DEMO-PLAN'];
        $emb = $this->stages['DEMO-EMBROIDERY'];
        $this->rate($this->worker, $plan, '0.125');
        $this->rate($this->other, $emb, '0.500');
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->put(route('workshop.order.assign', 1), ['workers' => [$plan => $this->worker->id, $emb => $this->other->id]])
            ->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        $recipe = json_decode(DB::table('workshop_batches')->value('recipe'), true);
        $item = $recipe[3]['materials'][0]['stock_item_id'];
        $recipe[2]['materials'] = [['stock_item_id' => $item, 'quantity_per_piece' => '0.5']];
        DB::table('workshop_batches')->where('id', 1)->update(['recipe' => json_encode($recipe)]);
        $balance = fn () => (float) DB::table('stock_items')->where('id', $item)->value('quantity');
        $before = $balance();
        $input = ['batch_id' => 1, 'stage_id' => $plan, 'quantity' => 1, 'unit_id' => 1,
            'location_id' => $this->shelf, 'submission' => (string) Str::uuid()];
        $this->actingAs($this->worker);
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('workshop.report'), $input)->assertSessionHasNoErrors()
                ->assertSessionHas('success', 'تم التخطيط وانتقلت القطعة إلى التطريز.');
        }
        $this->assertDatabaseCount('workshop_reports', 1);
        $this->assertFalse(app(WorkshopProduction::class)->forwardPlanning(1));
        $this->assertSame($before, $balance());
        $this->assertEmpty(WorkshopPay::statement($this->worker->id, now()->format('Y-m'))['work']);
        $this->post(route('workshop.review', [1, 'approve']))->assertForbidden();
        $this->actingAs($this->admin)->put(route('workshop.staff.save', $this->worker), [
            'active' => 0, 'pay_type' => 'salary', 'salary' => 300, 'order_rate' => 0,
        ])->assertSessionHasErrors('workshop');
        $shelf = DB::table('workshop_locations')->where('kind', 'embroidered')->value('id');
        $this->approve($this->report(1, $emb, 1, $this->other, 1, $shelf));
        $afterEmbroidery = $balance();
        $this->approve(1);
        $this->post(route('workshop.review', [1, 'approve']))->assertSessionHasErrors('workshop');
        $this->assertSame($afterEmbroidery - 0.5, $balance());
        $this->assertDatabaseHas('workshop_reports', ['id' => 1, 'status' => 'approved', 'commission_fils' => 125]);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'stage_id' => $this->stages['DEMO-PACK'], 'location_id' => $shelf]);
    }

    public function test_order_assignment_requires_supervisor_active_member_and_matching_phase(): void
    {
        $plan = $this->stages['DEMO-PLAN'];
        $emb = $this->stages['DEMO-EMBROIDERY'];
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $save = route('workshop.order.assign', 1);
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['collect' => true]);
        DB::table('stage_users')->where('stage_id', $emb)->where('user_id', $this->worker->id)->delete();
        $this->actingAs($this->worker)->get(route('workshop.order', 1))->assertOk()->assertDontSee($save)
            ->assertDontSee(route('workshop.production.new'))->assertSee('مشرف الإنتاج');
        $this->put($save, ['workers' => [$plan => $this->worker->id]])->assertForbidden();
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['supervise' => true]);
        $this->actingAs($this->other)->get(route('workshop.order', 1))->assertSee($save)
            ->assertViewHas('assignmentStages', fn ($stages) => $stages[$emb]['workers']->pluck('id')->all() === [$this->other->id]);
        $this->put($save, ['workers' => [$plan => $this->worker->id, $emb => $this->worker->id]])->assertSessionHasErrors();
        $this->put($save, ['workers' => [$this->stages['DEMO-PACK'] => $this->worker->id]])->assertSessionHasErrors();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['active' => false]);
        $this->put($save, ['workers' => [$plan => $this->worker->id]])->assertSessionHasErrors();
        $this->assertDatabaseCount('workshop_order_assignments', 0);
        $this->put($save, ['workers' => [$plan => $this->other->id]])->assertSessionHasNoErrors();
        DB::table('workshop_orders')->where('id', 1)->update(['dispatched_at' => now()]);
        $this->put($save, ['workers' => [$plan => null]])->assertSessionHasErrors();
        $this->get(route('workshop.order', 1))->assertDontSee($save)->assertDontSee('نقص في المخزون');
    }

    public function test_order_shortages_use_fifo_and_recheck_the_variant_and_quantity_on_submit(): void
    {
        $this->post(route('workshop.order.create'), $this->order(4))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->start(5);
        $link = route('workshop.production.new', ['order_line' => 2]);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('لا يلزم أمر جديد')->assertDontSee('إنشاء أمر إنتاج');
        $this->get(route('workshop.order', 2))->assertOk()->assertSee($link)->assertSee('1 قطعة تحتاج إلى إنتاج');
        $this->get($link)->assertOk()->assertViewHas('prefill', fn ($row) => $row['line']->id === 2 && $row['missing'] === 1)
            ->assertSee('name="order_line" value="2"', false);
        $input = $this->spec + ['order_line' => 2, 'quantity' => 1, 'submission' => (string) Str::uuid()];
        $this->from($link)->post(route('workshop.batch'), ['quantity' => 2] + $input)->assertSessionHasErrors();
        $this->post(route('workshop.batch'), ['color' => $this->sash->colors[1]->id] + $input)->assertSessionHasErrors();
        $this->post(route('workshop.batch'), $input)->assertSessionHasNoErrors();
        $this->post(route('workshop.batch'), ['submission' => (string) Str::uuid()] + $input)->assertSessionHasErrors();
        $this->assertDatabaseCount('workshop_batches', 2);
        $this->get($link)->assertOk()->assertDontSee('name="order_line"', false)->assertSee('لم يعد هذا الطلب يحتاج');
        $this->get(route('workshop.order', 2))->assertOk()->assertDontSee($link);
    }

    public function test_order_details_separate_plain_stock_in_production_and_missing_from_embroidered_items(): void
    {
        $cap = Product::firstWhere('demo_key', 'cap');
        $shape = $cap->optionGroups[0];
        $decoration = $cap->optionGroups[1];
        $plain = ['product_id' => $cap->id, 'options' => [
            $shape->id => $shape->values[0]->id, $decoration->id => $decoration->values[0]->id,
        ]];
        $stitched = $plain;
        $stitched['options'][$decoration->id] = $decoration->values[1]->id;
        $order = $this->order(1);
        $order['lines'] = [$plain + ['quantity' => 5], $stitched + ['quantity' => 1]];
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $open = route('workshop.inventory.store');
        $otherShape = $plain;
        $otherShape['options'][$shape->id] = $shape->values[1]->id;
        $this->post($open, $otherShape + $this->opening(8))->assertSessionHasNoErrors();
        $this->post($open, $stitched + $this->opening(1))->assertSessionHasNoErrors();
        $url = route('workshop.order', 1);
        $this->get($url)->assertOk()->assertSee('5 قطعة تحتاج إلى إنتاج')->assertSee('مع تطريز')
            ->assertSee('بدون تطريز')->assertSee('غير متوفرة في المخزون');
        $this->post($open, $plain + $this->opening(2))->assertSessionHasNoErrors();
        $this->post(route('workshop.batch'), $plain + ['quantity' => 1, 'submission' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $rows = $this->get($url)->assertOk()->assertSee('متوفرة في المخزون')->assertSee('محجوزة للطلب')
            ->assertSee('قيد الإنتاج')->assertSee('2 قطعة تحتاج إلى إنتاج')->assertSee('إنشاء أمر إنتاج')
            ->viewData('statuses');
        $this->assertCount(2, $rows);
        $plainRows = $rows->first(fn ($states) => ! $states[0]['embroidered']);
        $this->assertSame(['unassigned' => 2, 'production' => 1, 'missing' => 2], array_column($plainRows, 'quantity', 'kind'));
        $this->assertSame('قص القماش (تجريبي)', $plainRows[1]['stage']);
        $this->assertSame('التخطيط', $rows->first(fn ($states) => $states[0]['embroidered'])[0]['title']);
        $this->assertDatabaseCount('workshop_reports', 0);
    }

    public function test_viewing_an_order_projects_free_blanks_before_batches_without_reserving_an_earlier_orders_stock(): void
    {
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->start(1);
        $stock = app(WorkshopStock::class);
        $spec = $stock->specification($this->sash, $this->spec);
        $stock->batch($spec, $stock->recipe($this->sash, $spec), 1, $this->admin->id, (string) Str::uuid(), readyLocation: $this->shelf);
        $this->get(route('workshop.order', 2))->assertOk()->assertSee('قيد الإنتاج')->assertSee('1 قطعة تحتاج إلى إنتاج')
            ->assertViewHas('statuses', fn ($rows) => array_column($rows[2], 'quantity', 'kind') === ['production' => 1, 'missing' => 1]);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('متوفرة في المخزون')
            ->assertSee('بانتظار الحجز')->assertDontSee('إنشاء أمر إنتاج');
        $this->assertSame(0, DB::table('workshop_units')->whereNotNull('line_id')->count());
    }

    public function test_order_shortage_form_explains_and_covers_earlier_unmet_lines_but_not_later_lines(): void
    {
        foreach ([3, 2, 4] as $quantity) {
            $this->post(route('workshop.order.create'), $this->order($quantity))->assertSessionHasNoErrors();
        }
        $this->start(2);
        $this->get(route('workshop.production.new', ['order_line' => 2]))->assertOk()
            ->assertViewHas('prefill', fn ($row) => $row['missing'] === 3 && $row['earlier'] === 1)
            ->assertSee('1 قطعة لبنود أسبق');
        $this->post(route('workshop.batch'), $this->spec + ['order_line' => 2, 'quantity' => 3,
            'submission' => (string) Str::uuid()])->assertSessionHasNoErrors();
        foreach ([1, 2] as $order) {
            $this->get(route('workshop.order', $order))->assertOk()->assertSee('لا يلزم أمر جديد');
        }
        $this->get(route('workshop.order', 3))->assertSee('4 قطعة تحتاج إلى إنتاج');
    }

    public function test_order_assignment_respects_product_conditions_and_revoked_memberships(): void
    {
        $cap = Product::firstWhere('demo_key', 'cap');
        $input = $this->order(1);
        $input['lines'][0] = ['product_id' => $cap->id, 'quantity' => 1, 'options' => [
            $cap->optionGroups[0]->id => $cap->optionGroups[0]->values[0]->id,
            $cap->optionGroups[1]->id => $cap->optionGroups[1]->values[0]->id,
        ]];
        $this->post(route('workshop.order.create'), $input)->assertSessionHasNoErrors();
        $plan = $this->stages['DEMO-PLAN'];
        $this->get(route('workshop.order', 1))->assertOk()->assertDontSee('موظف التخطيط')->assertDontSee('موظف التطريز');
        $this->put(route('workshop.order.assign', 1), ['workers' => [$plan => $this->worker->id]])->assertSessionHasErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->put(route('workshop.order.assign', 2), ['workers' => [
            $plan => $this->worker->id, $this->stages['DEMO-EMBROIDERY'] => $this->other->id,
        ]])->assertSessionHasNoErrors();
        $this->put(route('workshop.staff.save', $this->worker), [
            'active' => 1, 'pay_type' => 'salary', 'salary' => 300, 'order_rate' => 0, 'stages' => [$this->stages['DEMO-SEW']],
        ])->assertSessionHasNoErrors();
        $this->put(route('workshop.staff.save', $this->other), ['active' => 0, 'pay_type' => 'salary',
            'salary' => 300, 'order_rate' => 0, 'stages' => [$this->stages['DEMO-EMBROIDERY']]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_order_assignments', 0);
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['line_id' => 2, 'stage_id' => $plan, 'worker_id' => null]);
    }

    private function openFirstTask(User $worker): \Illuminate\Testing\TestResponse
    {
        $overview = $this->actingAs($worker)->get(route('workshop.index'))->assertOk();
        $url = route('workshop.index', ['group' => $overview->viewData('groups')->keys()->first()]);
        $overview->assertSee($url);

        return $this->get($url)->assertOk();
    }

    public function test_employee_filters_and_steps_through_only_their_remaining_pieces(): void
    {
        $plan = $this->stages['DEMO-PLAN'];
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        foreach ([1, 2, 3] as $orderId) {
            $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
            $this->put(route('workshop.order.assign', $orderId), ['workers' => [$plan => $this->worker->id]])->assertSessionHasNoErrors();
        }
        $this->post(route('workshop.inventory.store'), $this->opening(3))->assertSessionHasNoErrors();
        $type = $this->sash->optionGroups->firstWhere('name', 'نوع الوشاح');
        $filters = ['product' => 'product-'.$this->sash->id, 'category' => 'option-'.$this->spec['options'][$type->id]];
        $overview = $this->actingAs($this->worker)->get(route('workshop.index', $filters))->assertOk()
            ->assertSee('حجم الخط')->assertSee('تكبير الخط')->assertSee('تصغير الخط')
            ->assertSee('الوشاح × 3')->assertSee('نوع الوشاح · عادي × 3')->assertSee('3 قطع')->assertDontSee('customer initials');
        $key = $overview->viewData('groups')->keys()->first();
        $query = ['group' => $key] + $filters;
        $first = route('workshop.index', $query);
        $second = route('workshop.index', $query + ['job' => 2]);
        $overview->assertSee($first);
        $this->get($first)->assertOk()->assertSee('طلب #1')->assertDontSee('طلب #2')->assertSee($second);
        $this->get($second)->assertOk()->assertSee('طلب #2')->assertSee('2 من 3')
            ->assertSee('تكبير الخط')->assertSee('تصغير الخط')->assertSee('استعادة الحجم الأساسي')
            ->assertSee(route('workshop.index', $query + ['job' => 1]))->assertDontSee('المكان بعد الإنجاز')
            ->assertDontSee('<select name="location_id"', false)
            ->assertSee('type="hidden" name="location_id" value="'.$this->shelf.'"', false)->assertSee('mdi-check');
        $image = route('workshop.task.media', [2, 'product', 0]);
        $this->get($image)->assertOk();
        $this->actingAs($this->other)->get($image)->assertNotFound();
        $this->get($second)->assertOk()->assertDontSee('customer initials')->assertViewHas('activeGroup', null);

        $input = ['batch_id' => 1, 'stage_id' => $plan, 'quantity' => 1, 'unit_id' => 2, 'submission' => (string) Str::uuid()];
        $this->actingAs($this->worker)->from($second)->post(route('workshop.report'), $input)->assertSessionHasErrors('location_id');
        $this->get($second)->assertOk()->assertSee('طلب #2')->assertSee('2 من 3');
        $this->from($second)->post(route('workshop.report'), $input + ['location_id' => $this->shelf])
            ->assertSessionHasNoErrors()->assertRedirect($second);
        $this->get($second)->assertOk()->assertSee('طلب #3')->assertDontSee('طلب #2')->assertSee('2 من 2');
        $this->get($image)->assertNotFound();
        $this->assertDatabaseHas('workshop_reports', ['quantity' => 1, 'status' => 'pending', 'worker_id' => $this->worker->id]);
        $this->report(1, $plan, 1, $this->worker, 3);
        $this->get($second)->assertOk()->assertSee('طلب #1')->assertDontSee('طلب #3');
        $this->report(1, $plan, 1, $this->worker, 1);
        $this->get($second)->assertOk()->assertSee('لا توجد مهام جاهزة الآن')->assertDontSee('customer initials');
    }

    public function test_employee_partial_stock_completion_keeps_the_balance_and_respects_the_color_filter(): void
    {
        $cut = $this->stages['DEMO-CUT'];
        $robe = Product::firstWhere('demo_key', 'robe');
        $color = $this->spec['color'];
        $red = $this->spec;
        $red['color'] = $this->sash->colors[1]->id;
        $specs = [$this->spec, $red, ['product_id' => $robe->id, 'color' => $robe->colors->first()->id]];
        foreach ($specs as $spec) {
            $this->spec = $spec;
            $batch = $this->start(2);
            $this->post(route('workshop.assign'), [
                'batch_id' => $batch, 'stage_id' => $cut, 'unit_id' => DB::table('workshop_units')->max('id'),
                'worker_id' => $this->worker->id, 'quantity' => 2,
            ])->assertSessionHasNoErrors();
        }

        $filters = ['product' => 'product-'.$this->sash->id];
        $this->actingAs($this->worker)->get(route('workshop.index', $filters))->assertOk()
            ->assertSee('الوشاح × 4')->assertSee('الروب × 2')->assertSee('4 قطع')
            ->assertViewHas('groups', fn ($groups) => $groups->count() === 1);
        $filters['category'] = 'color-'.$color;
        $overview = $this->get(route('workshop.index', $filters))->assertOk()->assertSee('2 قطعة');
        $url = route('workshop.index', ['group' => $overview->viewData('groups')->keys()->first()] + $filters);
        $this->get($url)->assertOk()->assertSee('أمر #1')->assertDontSee('أمر #2')->assertSee('max="2"', false)
            ->assertDontSee('المكان بعد الإنجاز')->assertSee('type="hidden" name="location_id" value="'.$this->shelf.'"', false);
        $this->report(1, $cut, 1, $this->worker, 1);
        $this->get($url)->assertOk()->assertSee('1 قطعة')->assertSee('أمر #1')->assertDontSee('أمر #2');
        $this->report(1, $cut, 1, $this->worker, 2);
        $this->get($url)->assertOk()->assertSee('اختر الفئة')->assertViewHas('activeGroup', null)
            ->assertSee('الوشاح × 2')->assertViewHas('filters', ['product' => 'product-'.$this->sash->id]);
    }

    private function opening(int $quantity): array
    {
        return $this->spec + ['submission' => (string) Str::uuid(), 'quantity' => $quantity,
            'location_id' => $this->shelf, 'kind' => 'opening'];
    }

    public function test_inventory_opening_matches_only_exact_variants_and_bypasses_production(): void
    {
        $create = route('workshop.order.create');
        $this->actingAs($this->admin)->post($create, $this->order(2))->assertSessionHasNoErrors();
        $different = $this->order(3);
        $different['lines'][0]['color'] = $this->sash->colors[1]->id;
        $this->post($create, $different)->assertSessionHasNoErrors();
        $royal = $this->order(1);
        $type = $this->sash->optionGroups->firstWhere('name', 'نوع الوشاح');
        $royal['lines'][0]['options'][$type->id] = $type->values->firstWhere('name', 'ملكي')->id;
        $this->post($create, $royal)->assertSessionHasNoErrors();
        $link = route('workshop.inventory.new', ['line' => 1]);
        $this->get(route('workshop.production.new', ['line' => 1]))->assertOk()->assertSee($link);
        $this->get($link)->assertOk()->assertViewHas('prefill', fn ($row) => $row['line']->id === 1);
        $stock = DB::table('stock_items')->pluck('quantity', 'id');
        $opening = $this->opening(8);
        foreach ([1, 2] as $_) {
            $this->post(route('workshop.inventory.store'), $opening)->assertSessionHasNoErrors()
                ->assertRedirect(route('workshop.inventory'));
        }
        $this->assertDatabaseCount('workshop_stock_entries', 1);
        $this->assertDatabaseHas('workshop_stock_entries', ['allocated' => 2, 'delta' => 8, 'created_by' => $this->admin->id]);
        $this->assertDatabaseCount('workshop_units', 8);
        $this->assertDatabaseCount('workshop_reports', 0);
        $this->assertEquals($stock, DB::table('stock_items')->pluck('quantity', 'id'));
        $variant = DB::table('workshop_lines')->where('id', 1)->value('variant');
        $this->assertSame(6, app(WorkshopStock::class)->available($variant)->count());
        $this->assertSame(2, DB::table('workshop_units')->where('line_id', 1)->where('location_id', $this->shelf)
            ->where('stage_id', $this->stages['DEMO-PLAN'])->where('step', 2)->count());
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', function ($rows) use ($variant) {
            $item = $rows->firstWhere('variant', $variant);

            return $rows->count() === 3 && $item['available'] === 8 && $item['reserved'] === 2 && $item['missing'] === 0;
        });
        $this->get(route('workshop.inventory.units', $variant))->assertOk()->assertSee('رصيد افتتاحي')->assertSee('للطلب');
        $this->get(route('workshop.production'))->assertOk()->assertViewHas('batches', fn ($batches) => $batches->isEmpty())
            ->assertViewHas('totals', ['demand' => 6, 'ready' => 2, 'missing' => 4]);
        $this->post($create, $this->order(7))->assertSessionHasNoErrors();
        $this->assertSame(6, DB::table('workshop_units')->where('line_id', 4)->count());
        $this->assertSame(1, collect(app(WorkshopStock::class)->needs())->keyBy('line.variant')[$variant]['missing']);
    }

    public function test_inventory_and_production_agree_on_opening_stock_and_partially_finished_work(): void
    {
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'salary']);
        $this->actingAs($this->admin)->post(route('workshop.order.create'), $this->order(60))->assertSessionHasNoErrors();
        $batch = $this->start(10);
        $this->approve($this->report($batch, $this->stages['DEMO-CUT'], 10, $this->worker));
        $this->post(route('workshop.inventory.store'), $this->opening(40))->assertSessionHasNoErrors();
        $this->get(route('workshop.production'))->assertOk()
            ->assertViewHas('totals', ['demand' => 60, 'ready' => 40, 'missing' => 20]);
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows[0]['available'] === 40 && $rows[0]['reserved'] === 60 && $rows[0]['missing'] === 20 && $rows[0]['toProduce'] === 10);
        $this->approve($this->report($batch, $this->stages['DEMO-SEW'], 4, $this->worker));
        $this->get(route('workshop.production'))->assertOk()
            ->assertViewHas('totals', ['demand' => 60, 'ready' => 44, 'missing' => 16]);
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows[0]['available'] === 44 && $rows[0]['reserved'] === 60 && $rows[0]['missing'] === 16 && $rows[0]['toProduce'] === 10);
    }

    public function test_inventory_tracks_opening_stock_through_personalization_pick_and_dispatch(): void
    {
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'salary']);
        $this->actingAs($this->admin)->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $variant = DB::table('workshop_batches')->value('variant');
        $shelf = DB::table('workshop_locations')->where('kind', 'embroidered')->value('id');
        foreach (['DEMO-PLAN', 'DEMO-EMBROIDERY', 'DEMO-PACK'] as $code) {
            $stage = $this->stages[$code];
            $this->post(route('workshop.assign'), ['unit_id' => 1, 'batch_id' => 1, 'stage_id' => $stage,
                'quantity' => 1, 'worker_id' => $this->worker->id])->assertSessionHasNoErrors();
            $report = $this->report(1, $stage, 1, $this->worker, 1, $shelf);
            $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'preparing']);
            $this->approve($report);
        }
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('data-state="collect"', false)->assertSee('جاهز للتجميع');
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows[0]['available'] === 1 && $rows[0]['reserved'] === 0 && $rows[0]['locations']->count() === 1);
        $this->post(route('workshop.pick', [1, 1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'dispatch', 'dispatched_at' => null]);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('تم تجميعها')->assertDontSee('جمعت القطعة')
            ->assertSee('data-state="dispatch"', false)->assertSee('جاهز للتوصيل');
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows[0]['available'] === 1 && $rows[0]['reserved'] === 0 && $rows[0]['missing'] === 0);
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('خرجت للتوصيل')->assertDontSee('إنشاء أمر إنتاج');
        $this->get(route('workshop.inventory.units', $variant))->assertOk()->assertSee('خرجت للتوصيل')
            ->assertViewHas('steps', fn ($steps) => count($steps[1]) === 3 && $steps[1][2]->location_id === $shelf);
    }

    public function test_inventory_counts_are_per_shelf_preserve_reservations_and_reject_stale_balances(): void
    {
        $save = route('workshop.inventory.store');
        $this->actingAs($this->admin)->post($save, $this->opening(8))->assertSessionHasNoErrors();
        $this->post($save, $this->opening(4))->assertSessionHasErrors('workshop');
        $this->post($save, ['location_id' => 'new', 'stand' => 'أوشحة', 'shelf' => 'ب'] + $this->opening(3))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_locations', ['stand' => 'أوشحة', 'shelf' => 'ب', 'kind' => 'plain']);
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $variant = DB::table('workshop_batches')->value('variant');
        $this->get(route('workshop.inventory.new', ['variant' => $variant, 'location' => $this->shelf]))
            ->assertOk()->assertViewHas('count', 6);
        $count = ['kind' => 'count', 'expected' => 6, 'variant' => $variant, 'note' => 'تالف'];
        $this->post($save, $count + $this->opening(0))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_stock_entries', ['delta' => -6, 'before_qty' => 6, 'note' => 'تالف']);
        $this->assertSame(6, DB::table('workshop_units')->whereNotNull('withdrawal_id')->count());
        $this->assertSame(2, DB::table('workshop_units')->whereNull('withdrawal_id')->where('line_id', 1)->count());
        $this->assertSame(3, app(WorkshopStock::class)->available($variant)->count());
        $this->get(route('workshop.inventory.units', $variant))->assertOk()->assertSee('مسحوبة بالجرد');
        $this->post($save, $count + $this->opening(3))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.order.create'), $this->order(5))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(3))->assertSessionHasNoErrors();
        $this->assertEquals(5, app(WorkshopStock::class)->needs()[0]['missing']);
        $this->post($save, ['expected' => 0] + $count + $this->opening(3))->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('workshop_units')->where('line_id', 2)->count());
        $this->assertSame(1, DB::table('workshop_units')->where('line_id', 3)->count());
        $this->assertEquals(2, app(WorkshopStock::class)->needs()[0]['missing']);
        $this->get(route('workshop.inventory'))->assertOk()->assertSee('رف ب')->assertSee('تالف');
    }

    public function test_inventory_opening_permissions_and_location_validation(): void
    {
        $url = route('workshop.inventory');
        $save = route('workshop.inventory.store');
        $this->actingAs($this->worker)->get($url)->assertForbidden();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['supervise' => true]);
        $this->get($url)->assertOk()->assertDontSee(route('workshop.inventory.new'));
        $this->get(route('workshop.inventory.new'))->assertForbidden();
        $this->post($save, $this->opening(2))->assertForbidden();
        $this->actingAs($this->admin)->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->put(route('workshop.reserve', $this->shelf), ['order_id' => 1])->assertSessionHasNoErrors();
        $this->post($save, $this->opening(2))->assertSessionHasErrors('workshop');
        $embroidered = DB::table('workshop_locations')->where('kind', 'embroidered')->value('id');
        $this->post($save, ['location_id' => $embroidered] + $this->opening(2))->assertSessionHasErrors('workshop');
        $this->post($save, ['location_id' => 'new', 'stand' => 'جديد', 'color' => 99999] + $this->opening(2))
            ->assertSessionHasErrors('workshop');
        $this->assertDatabaseMissing('workshop_locations', ['stand' => 'جديد']);
        $this->assertDatabaseCount('workshop_stock_entries', 0);
        $this->assertDatabaseCount('workshop_units', 0);
    }

    public function test_inventory_opening_before_route_setup_still_requires_personalization(): void
    {
        DB::table('product_stages')->where('product_id', $this->sash->id)->delete();
        $this->actingAs($this->admin)->get(route('workshop.inventory.new'))->assertOk()->assertSee('يمكنك تسجيل الرصيد الآن');
        $this->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasErrors('workshop');
        foreach (['DEMO-CUT', 'DEMO-PLAN'] as $index => $code) {
            DB::table('product_stages')->insert(['product_id' => $this->sash->id, 'stage_id' => $this->stages[$code], 'position' => $index + 1]);
        }
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['stage_id' => $this->stages['DEMO-PLAN'], 'step' => 1, 'line_id' => 1]);
        $this->assertDatabaseHas('workshop_units', ['stage_id' => null, 'step' => 1, 'line_id' => null]);
    }

    public function test_inventory_personalization_only_product_uses_available_blanks_before_creating_more(): void
    {
        DB::table('product_stages')->where('product_id', $this->sash->id)->whereIn('stage_id',
            [$this->stages['DEMO-CUT'], $this->stages['DEMO-SEW']])->delete();
        $this->actingAs($this->admin)->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(3))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_units', 3);
        $this->assertSame(3, DB::table('workshop_units')->where('line_id', 1)->where('stage_id', $this->stages['DEMO-PLAN'])->count());
        $this->assertDatabaseHas('workshop_batches', ['id' => 2, 'quantity' => 1]);
    }

    public function test_message_group_is_atomic_confirmed_once_and_respects_quotes_and_deposits(): void
    {
        $this->checkoutDirectory();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        $member = ['delivery_target' => 'group', 'code' => 'GRAD', 'expected_cents' => 500, 'confirmed' => '1',
            'agreed' => '10', 'deposit' => '2', 'deposit_paid' => '0', 'second_phone' => '0790000002'] + $this->order(1);
        $request = ['submission' => (string) Str::uuid(), 'member_count' => 4, 'name' => 'دفعة التخرج',
            'total' => '40.00', 'confirmed' => '1', 'members' => array_fill(0, 4, $member)];
        $request['members'][0]['customer'] = 'مَيّ';
        $request['members'][0]['deposit_paid'] = '1';
        $request['members'][0]['lines'][0]['answers'] = [$this->sash->detailedQuestions->first()->id => 'مَيّ. 2𓂆26'];
        $url = route('workshop.order.set');
        $this->actingAs($this->other)->postJson($url, $request)->assertForbidden();
        $this->actingAs($this->worker)->getJson(route('workshop.order.discount', ['code' => 'GRAD', 'members' => 4]))
            ->assertOk()->assertJson(['discount_value' => 2, 'group_phone' => null]);
        $invalid = $request;
        unset($invalid['members'][0]['confirmed']);
        $this->postJson($url, $invalid)->assertJsonValidationErrors('members.0.confirmed');
        $this->postJson($url, ['confirmed' => '0'] + $request)->assertJsonValidationErrors('confirmed');
        $this->postJson($url, ['member_count' => 5] + $request)->assertUnprocessable();
        $this->postJson($url, ['total' => '41'] + $request)->assertUnprocessable();
        $invalid = $request;
        $invalid['members'][3]['deposit'] = '15';
        $this->postJson($url, $invalid)->assertUnprocessable();
        $this->assertDatabaseCount('workshop_orders', 0);
        $this->assertDatabaseCount('workshop_order_sets', 0);
        $this->assertDatabaseCount('workshop_lines', 0);
        $this->postJson($url, $request)->assertOk()->assertJson(['url' => route('workshop.order', 1)]);
        $this->postJson($url, $request)->assertOk();
        $this->assertDatabaseCount('workshop_order_sets', 1);
        $rows = DB::table('workshop_orders')->orderBy('id')->get();
        $this->assertCount(4, $rows);
        $this->assertSame(4, $rows->where('order_set_id', 1)->whereNotNull('member_confirmed_at')
            ->where('created_by', $this->worker->id)->where('discount_cents', 200)->where('agreed_cents', 1000)->count());
        $this->assertSame('0790000001', json_decode($rows[0]->destination)->phone);
        $this->assertSame(3800, $rows->sum(fn ($row) => \App\Services\InventorySashes\WorkshopPayment::due($row)));
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('دفعة التخرج')->assertSee('مَيّ. 2𓂆26')
            ->assertSee('8.00')->assertSee('38.00')->assertSee('مدفوع');
        $this->actingAs($this->admin)->get(route('workshop.group', 1))->assertOk()->assertSee('38.00');
        $edit = $this->get(route('workshop.order.edit', 1))->assertOk();
        $this->put(route('workshop.order.update', 1), [
            'customer' => 'مي المثال', 'phone' => '0790000003', 'code' => 'GRAD', 'delivery_target' => 'group',
            'revision' => $edit->viewData('revision'), 'expected_cents' => 500, 'lines' => $edit->viewData('initialLines'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', [
            'id' => 1, 'customer' => 'مي المثال', 'second_phone' => '0790000002', 'order_set_id' => 1,
            'created_by' => $this->worker->id, 'agreed_cents' => 1000, 'deposit_cents' => 200, 'deposit_paid' => true,
        ]);
    }

    public function test_sales_can_approve_the_written_total_once_for_nine_confirmed_orders(): void
    {
        $this->checkoutDirectory();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        $this->actingAs($this->worker);
        $member = ['confirmed' => '1', 'delivery_target' => 'home', 'governorate_id' => 1,
            'city_id' => 1, 'area_id' => 1, 'expected_cents' => 700, 'agreed' => '13'] + $this->order(1);
        $request = ['submission' => (string) Str::uuid(), 'name' => 'دفعة مشتركة', 'member_count' => 9,
            'total' => '60', 'approve_total' => '1', 'confirmed' => '1', 'members' => array_fill(0, 9, $member)];
        unset($request['members'][2]['agreed']);
        $url = route('workshop.order.set');
        $this->postJson($url, ['total' => ''] + $request)->assertJsonValidationErrors('total');
        $this->postJson($url, ['total' => '-1'] + $request)->assertJsonValidationErrors('total');
        $invalid = $request;
        $invalid['members'][2]['confirmed'] = '0';
        $this->postJson($url, $invalid)->assertJsonValidationErrors('members.2.confirmed');
        $invalid = $request;
        $invalid['members'][2]['expected_cents'] = 600;
        $this->postJson($url, $invalid)->assertUnprocessable();
        $this->assertDatabaseCount('workshop_order_sets', 0);
        $this->postJson($url, $request)->assertOk();
        $this->postJson($url, $request)->assertOk();
        $set = DB::table('workshop_order_sets')->sole();
        $this->assertSame(6000, $set->approved_total_cents);
        $this->assertSame(11100, array_sum(json_decode($set->confirmed_prices, true)));
        $orders = DB::table('workshop_orders')->where('order_set_id', $set->id)->orderBy('id')->get();
        $this->assertCount(9, $orders);
        $this->assertSame(6000, $orders->sum(fn ($order) => WorkshopPayment::due($order)));
        $this->assertEqualsWithDelta(6000 * 7 / 111, $orders[2]->agreed_cents, 1);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('السعر المعتمد للمجموعة عند الإنشاء 60.00')
            ->assertSee('مجموع الطلبات قبل الاعتماد 111.00')->assertSee('المتبقي للمجموعة 60.00');
    }

    public function test_approved_group_price_respects_deposits_and_is_used_for_delivery(): void
    {
        $this->checkoutDirectory();
        $member = ['confirmed' => '1', 'delivery_target' => 'group', 'code' => 'GRAD',
            'expected_cents' => 500, 'deposit' => '1', 'deposit_paid' => '0'] + $this->order(1);
        $request = ['submission' => (string) Str::uuid(), 'name' => 'دفعة التخرج', 'member_count' => 2,
            'total' => '6.25', 'approve_total' => '1', 'confirmed' => '1', 'members' => [
                ['deposit' => '4', 'deposit_paid' => '1'] + $member, $member,
            ]];
        $url = route('workshop.order.set');
        $this->postJson($url, ['total' => '4.99'] + $request)->assertUnprocessable();
        $this->assertDatabaseCount('workshop_orders', 0);
        $this->postJson($url, $request)->assertOk();
        $this->assertSame([400, 225], DB::table('workshop_orders')->orderBy('id')->pluck('agreed_cents')->all());
        $group = $this->get(route('workshop.group', 1))->assertOk()->assertSee('2.25');
        $this->post(route('workshop.group.approve', 1), ['revision' => $group->viewData('revision')])->assertSessionHasNoErrors();
        $batch = $this->start(2);
        foreach (DB::table('workshop_units')->where('batch_id', $batch)->get() as $i => $unit) {
            DB::table('workshop_units')->where('id', $unit->id)->update(['line_id' => $i + 1, 'stage_id' => null, 'picked_at' => now()]);
        }
        Http::fakeSequence()->push(['id' => 875]);
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request['pkg']['cod'] == 2.25);
    }

    public function test_set_price_handles_an_increase_free_orders_and_rounding(): void
    {
        $this->assertSame([1 => 1200, 2 => 600], WorkshopPayment::allocateTotal(1800, [1 => 800, 2 => 400], []));
        $this->assertSame([1 => 0, 2 => 0], WorkshopPayment::allocateTotal(0, [1 => 800, 2 => 400], []));
        $this->assertSame([1 => 334, 2 => 333, 3 => 334], WorkshopPayment::allocateTotal(1001, [1 => 0, 2 => 0, 3 => 0], []));
    }

    public function test_message_without_a_coupon_keeps_each_students_artwork_and_rolls_back_files_together(): void
    {
        $this->checkoutDirectory();
        $image = $this->sash->detailedQuestions->firstWhere('answer_type', 'image');
        $request = ['submission' => (string) Str::uuid(), 'name' => 'طلب مشترك', 'confirmed' => '1',
            'member_count' => 2, 'total' => '14', 'members' => []];
        foreach (['هدى', 'سما'] as $i => $name) {
            $member = ['confirmed' => '1', 'customer' => $name, 'delivery_target' => 'home', 'governorate_id' => 1,
                'city_id' => 1, 'area_id' => 1, 'expected_cents' => 700] + $this->order(1);
            $member['lines'][0]['images'][$image->id] = UploadedFile::fake()->createWithContent("logo-$i.png",
                file_get_contents(public_path('assets/images/logo/logo.png')));
            $request['members'][] = $member;
        }
        $url = route('workshop.order.set');
        $this->post($url, ['total' => '10'] + $request, ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertEmpty(Storage::disk('local')->allFiles('workshop'));
        $this->post($url, $request, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, DB::table('workshop_orders')->where('order_set_id', 1)->where('is_group', false)->count());
        $this->assertCount(2, Storage::disk('local')->allFiles('workshop'));
        foreach (DB::table('workshop_lines')->orderBy('order_id')->get() as $i => $line) {
            $file = $request['members'][$i]['lines'][0]['images'][$image->id];
            $this->assertSame($file->hashName('workshop'), json_decode($line->images)[0]->path);
        }
    }

    public function test_staff_quote_not_catalog_controls_cod_and_deposit_must_be_paid(): void
    {
        $this->checkoutDirectory();
        $input = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1,
            'code' => 'SAVE', 'expected_cents' => 630, 'agreed' => '10.50', 'deposit_paid' => '1',
            'second_phone' => '0791111111'] + $this->order(1);
        $this->post(route('workshop.order.create'), $input)->assertSessionHasErrors('workshop');
        $this->post(route('workshop.order.create'), ['deposit' => '2.25'] + $input)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['agreed_cents' => 1050, 'deposit_cents' => 225, 'deposit_paid' => true]);
        $batch = $this->start(1);
        DB::table('workshop_units')->where('batch_id', $batch)->update(['line_id' => 1, 'stage_id' => null, 'picked_at' => now()]);
        Http::fakeSequence()->push(['id' => 123]);
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request['pkg']['cod'] == 8.25);
    }

    public function test_order_entry_has_its_own_sales_page_and_does_not_reserve_an_order_number(): void
    {
        $this->checkoutDirectory();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        Product::firstWhere('demo_key', 'robe')->update(['is_active' => false]);
        $url = route('workshop.order.new');
        $this->get($url)->assertOk()->assertSee('إدخال طلب جديد');
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertSee($url);
        $this->get(route('workshop.orders'))->assertOk()->assertSee($url)->assertViewMissing('products')
            ->assertDontSee('id="line"', false)->assertDontSee('name="submission"', false);
        $this->get($url)->assertOk()->assertSee('name="phone"', false)->assertSee('name="customer"', false)
            ->assertSee('id="member-tabs" role="tablist"', false)->assertSee('id="set-overview"', false)
            ->assertSee('رقم التوصيل')->assertSee('تأكيد الطلبات وإنشاء الطلب الرئيسي')
            ->assertDontSee('id="split-total"', false)
            ->assertSee('name="code"', false)->assertSee('رقم الطلب تلقائيًا عند الحفظ')
            ->assertSee('إضافة منتج آخر')->assertSee('صورة أو شعار للوشاح')->assertSee('يمين')->assertSee('شمال')->assertDontSee('يمين بالعرض')->assertDontSee('يمين بالطول')
            ->assertSee('على الجنب')->assertDontSee('الطول (سم)')->assertDontSee('name="order_id"', false)
            ->assertDontSee('name="number"', false)->assertSee('action="'.route('workshop.order.create').'"', false);
        $this->assertDatabaseCount('workshop_orders', 0);
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['collect' => true]);
        $this->actingAs($this->other)->get(route('workshop.orders'))->assertOk()->assertDontSee($url);
        $this->get($url)->assertForbidden();
        $this->post(route('workshop.order.create'), $this->order(1))->assertForbidden();
    }

    public function test_new_sales_order_keeps_each_products_answers_and_images_and_generates_the_id_on_save(): void
    {
        $this->checkoutDirectory();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        $basic = DB::table('product_questions')->insertGetId([
            'product_id' => $this->sash->id, 'position' => 1, 'prompt' => 'اسم الخريج',
        ]);
        $image = $this->sash->detailedQuestions->firstWhere('answer_type', 'image');
        $this->actingAs($this->worker)->get(route('workshop.order.new'))->assertOk()->assertSee('اسم الخريج');
        $data = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1,
            'id' => 451, 'number' => '451', 'created_by' => $this->other->id] + $this->order(2);
        $data['lines'][0]['basic'] = [$basic => 'محمد'];
        $data['lines'][1] = $this->spec + ['quantity' => 1, 'basic' => [$basic => 'خالد'], 'details' => 'خط عريض'];
        $this->from(route('workshop.order.new'))->post(route('workshop.order.create'), ['code' => 'invalid'] + $data)
            ->assertRedirect(route('workshop.order.new'))->assertSessionHasErrors('code')
            ->assertSessionHasInput('lines.1.basic.'.$basic, 'خالد');
        $this->assertDatabaseCount('workshop_orders', 0);
        $data['lines'][1]['images'][$image->id] = UploadedFile::fake()->createWithContent('logo.png',
            file_get_contents(public_path('assets/images/logo/logo.png')));
        $this->post(route('workshop.order.create'), ['code' => 'SAVE'] + $data)
            ->assertSessionHasNoErrors()->assertRedirect(route('workshop.order', 1))->assertSessionHas('success', 'تم تسجيل الطلب رقم 1');
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'created_by' => $this->worker->id, 'customer' => 'test buyer',
            'phone' => '1234567890', 'coupon' => 'SAVE', 'subtotal_cents' => 2100, 'discount_cents' => 210]);
        [$first, $second] = DB::table('workshop_lines')->where('order_id', 1)->orderBy('id')->get();
        $this->assertStringContainsString('اسم الخريج • محمد', $first->details);
        $this->assertNull($first->images);
        $this->assertStringContainsString('اسم الخريج • خالد', $second->details);
        $this->assertStringContainsString('خط عريض', $second->details);
        $this->assertSame($image->prompt, json_decode($second->images)[0]->label);
        $this->get(route('workshop.file', ['line' => $second->id, 'image' => 0]))->assertOk();
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('طلب #1')->assertSee('خط عريض');

        $data['submission'] = Str::uuid()->toString();
        unset($data['lines'][1]);
        $this->post(route('workshop.order.create'), $data)->assertSessionHasNoErrors()->assertRedirect(route('workshop.order', 2));
        $this->assertDatabaseHas('workshop_orders', ['id' => 2, 'coupon' => null, 'discount_cents' => 0]);
    }

    public function test_sash_has_one_text_per_side_one_trim_and_writing_color_and_a_royal_only_back(): void
    {
        $this->checkoutDirectory();
        $catalog = $this->getJson(self::CHECKOUT.'?customization=1')->assertOk()->json('data.0');
        $questions = collect($catalog['detailed_questions'])->where('is_placement', true)->keyBy('prompt');
        $this->assertSame(['من اليمين', 'من اليسار', 'من الخلف'], $questions->keys()->all());
        $this->assertCount(2, $questions->whereNull('show_when_value_id'));
        $this->assertTrue($questions['من اليمين']['is_required']);
        $this->assertFalse($questions['من اليسار']['is_required']);
        $this->assertContains('الخريج', $questions['من اليمين']['suggestions']);
        $this->assertContains('الحمد لله حتى يبلغ الحمد منتهاه', $questions['من اليمين']['suggestions']);
        $this->assertContains('SE', $questions['من اليسار']['suggestions']);
        $this->assertSame('image', $catalog['detailed_questions'][3]['answer_type']);
        $this->assertSame('لون الأطراف والكتابة', $catalog['option_groups'][0]['name']);
        $type = $this->sash->optionGroups->firstWhere('name', 'نوع الوشاح');
        $royal = $type->values->firstWhere('name', 'ملكي')->id;
        $this->assertSame($royal, $questions['من الخلف']['show_when_value_id']);
        $input = ['code' => null, 'delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->webOrder();
        foreach (['من اليمين' => 'أحمد محمد', 'من اليسار' => 'هندسة البرمجيات', 'من الخلف' => 'كلمة خلفية'] as $label => $text) {
            $input['lines'][0]['answers'][$questions[$label]['id']] = $text;
        }
        $this->postJson(self::CHECKOUT.'/orders', $input)->assertCreated()->assertJsonPath('total_cents', 700);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('أحمد محمد')->assertSee('هندسة البرمجيات')
            ->assertDontSee('بالطول')->assertDontSee('بالعرض')->assertDontSee('كلمة خلفية');
        $this->assertStringContainsString("من اليمين • أحمد محمد\nمن اليسار • هندسة البرمجيات", DB::table('workshop_lines')->find(1)->details);
        $form = $this->get(route('workshop.order.edit', 1))->assertOk();
        $this->assertCount(2, $form->viewData('initialLines')[0]['answers']);
        $input['lines'][0]['id'] = 1;
        $input['lines'][0]['options'][$type->id] = $royal;
        $input['customer'] = $input['full_name'];
        $input['revision'] = $form->viewData('revision');
        $input['expected_cents'] = 1100;
        $this->put(route('workshop.order.update', 1), $input)->assertSessionHasNoErrors();
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('كلمة خلفية')->assertSee('11.00');
        $input['lines'][0]['options'][$type->id] = $type->values->firstWhere('name', 'عادي')->id;
        $input['revision'] = $this->get(route('workshop.order.edit', 1))->viewData('revision');
        $input['expected_cents'] = 700;
        $this->put(route('workshop.order.update', 1), $input)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('كلمة خلفية', DB::table('workshop_lines')->find(1)->details);
    }

    public function test_storefront_sash_note_is_saved_as_workshop_instructions_outside_embroidery_answers(): void
    {
        $this->checkoutDirectory();
        $input = $this->webOrder();
        $input['lines'][0]['details'] = str_repeat('ن', 4001);
        $this->postJson(self::CHECKOUT.'/orders', $input)->assertJsonValidationErrors('lines.0.details');

        $note = "الشعار فوق الاسم\nبخط صغير";
        $input['lines'][0]['details'] = $note;
        $this->post(self::CHECKOUT.'/orders', $input, ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('total_cents', 700);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('ملاحظات التنفيذ')->assertSee($note);
        $line = $this->get(route('workshop.order.edit', 1))->assertOk()->viewData('initialLines')[0];
        $this->assertSame($note, $line['details']);
        $this->assertSame($input['lines'][0]['answers'], $line['answers']);
    }

    public function test_existing_sash_orders_keep_separate_horizontal_texts_when_viewed_and_edited(): void
    {
        $this->checkoutDirectory();
        $input = $this->webOrder();
        $placements = $this->sash->detailedQuestions->pluck('id', 'prompt');
        $input['lines'][0]['answers'] = [
            $placements['يمين بالطول'] => 'أحمد محمد', $placements['يسار بالطول'] => 'هندسة البرمجيات',
            $placements['يمين بالعرض'] => '2026', $placements['يسار بالعرض'] => 'SE',
        ];
        $this->postJson(self::CHECKOUT.'/orders', $input)->assertCreated();
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('يمين بالعرض')->assertSee('يسار بالعرض');
        $line = $this->get(route('workshop.order.edit', 1))->assertOk()->viewData('initialLines')[0];
        $this->assertEquals($input['lines'][0]['answers'], $line['answers']);
    }

    public function test_sash_catalog_upgrade_preserves_the_original_order_without_guessing_a_side(): void
    {
        $this->checkoutDirectory();
        $sash = $this->sash;
        $sash->optionGroups()->where('display', 'swatch')->update(['name' => 'لون التطريز والشراشيب']);
        $sash->detailedQuestions()->where('prompt', 'يسار بالعرض')->delete();
        foreach (['يمين بالطول' => 'من اليمين', 'يسار بالطول' => 'من الشمال', 'يمين بالعرض' => 'بالعرض', 'من الخلف' => 'من الخلف'] as $new => $old) {
            $sash->detailedQuestions()->where('prompt', $new)->update(['prompt' => $old, 'show_when_value_id' => null, 'is_placement' => false]);
        }
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $oldText = "لون التطريز والشراشيب • ذهبي\nمن اليمين • أحمد\nمن الشمال • التخصص\nبالعرض • دفعة 2026\nمن الخلف • نص سابق\nملاحظة";
        DB::table('workshop_lines')->where('id', 1)->update(['details' => $oldText, 'configuration' => null]);
        $migration = require database_path('migrations/2026_12_19_030000_split_sash_embroidery_positions.php');
        $migration->up();
        $migration->up();
        $this->assertSame(6, $sash->detailedQuestions()->count());
        $this->assertSame($oldText, DB::table('workshop_lines')->find(1)->details);
        $line = $this->get(route('workshop.order.edit', 1))->assertOk()->viewData('initialLines')[0];
        $this->assertSame(['أحمد', 'التخصص'], array_values($line['answers']));
        $this->assertStringContainsString('بالعرض (الجهة غير محددة) • دفعة 2026', $line['details']);
        $this->assertStringContainsString('نص سابق', $line['details']);
        $this->assertStringContainsString('ملاحظة', $line['details']);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('ذهبي')->assertSee('يمين بالطول');
        $batch = $this->start(1);
        DB::table('workshop_units')->where('batch_id', $batch)->update(['line_id' => 1, 'worker_id' => $this->worker->id]);
        $this->put(route('workshop.order.update', 1), [
            'revision' => $this->get(route('workshop.order.edit', 1))->viewData('revision'),
            'delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1,
            'lines' => [$line, $this->spec + ['quantity' => 1]], 'expected_cents' => 1400,
        ] + $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['line_id' => 1, 'worker_id' => $this->worker->id]);
    }

    public function test_workshop_edit_restores_legacy_embroidery_and_reprices_the_same_order_with_new_products(): void
    {
        $this->checkoutDirectory(true);
        $this->seed(WorkshopDemoSeeder::class);
        DB::table('workshop_lines')->where('order_id', 23)->update(['configuration' => null]);
        $before = DB::table('workshop_orders')->find(23);
        $show = $this->get(route('workshop.order', 23))->assertOk()->assertSee('أماكن التطريز')
            ->assertSee('ذهبي')->assertSee('11.70')->assertSee(route('workshop.order.edit', 23));
        $media = $show->viewData('cards')->first()['photos'][0]['url'];
        $this->get($media)->assertOk()->assertSee('<svg', false);
        $form = $this->get(route('workshop.order.edit', 23))->assertOk();
        $lines = $form->viewData('initialLines');
        $this->assertContains('هندسة البرمجيات', $lines[0]['answers']);
        $this->assertSame('', $lines[0]['details']);
        $lines[] = array_diff_key($lines[1], ['id' => true]);
        $cap = Product::firstWhere('demo_key', 'cap');
        $embroidery = $cap->optionGroups[1];
        $lines[1]['quantity'] = 2;
        $lines[1]['options'][$embroidery->id] = $embroidery->values[1]->id;
        $lines[1]['answers'] = $cap->detailedQuestions->where('is_placement', true)
            ->mapWithKeys(fn ($q) => [$q->id => 'تخرج'])->all();
        $input = $form->viewData('delivery') + [
            'customer' => 'لينا حسن', 'phone' => $before->phone, 'code' => 'GRAD10', 'lines' => $lines,
            'revision' => $form->viewData('revision'), 'expected_cents' => 2970,
        ];
        $url = route('workshop.order.update', 23);
        $this->put($url, ['expected_cents' => 1170] + $input)->assertSessionHasErrors('workshop');
        $this->assertSame(2, DB::table('workshop_lines')->where('order_id', 23)->count());
        $this->assertDatabaseHas('workshop_orders', ['id' => 23, 'subtotal_cents' => 1300]);
        $this->put($url, $input)->assertSessionHasNoErrors()->assertRedirect(route('workshop.order', 23));
        $this->assertDatabaseCount('workshop_orders', 23);
        $this->assertDatabaseHas('workshop_orders', ['id' => 23, 'customer' => 'لينا حسن', 'address' => $before->address,
            'created_by' => $before->created_by, 'commission_fils' => $before->commission_fils,
            'subtotal_cents' => 3300, 'discount_cents' => 330, 'email' => $before->email]);
        $this->assertDatabaseHas('workshop_lines', ['id' => $lines[1]['id'], 'quantity' => 2, 'unit_cents' => 1000]);
        $this->get(route('workshop.order', 23))->assertOk()->assertSee('طلب تدريب')->assertSee('29.70')
            ->assertSeeInOrder(['سعر القطعة', '6.00', 'الإضافات', '4.00', 'القطعة مع الإضافات', '10.00']);
        $this->put($url, $input)->assertSessionHasErrors('workshop');
        $this->assertSame(3, DB::table('workshop_lines')->where('order_id', 23)->count());
        $this->actingAs(User::firstWhere('email', 'sales2@workshop.test'))->get($media)->assertNotFound();
        $this->put($url, $input)->assertNotFound();
    }

    public function test_workshop_edit_does_not_double_count_a_group_member_or_reopen_an_approved_shipment(): void
    {
        $this->checkoutDirectory(true);
        $this->seed(WorkshopDemoSeeder::class);
        $this->getJson(route('workshop.order.discount', ['code' => 'JU26', 'order' => 10]))
            ->assertOk()->assertJson(['orders' => 2, 'discount_value' => 1]);
        $this->getJson(route('workshop.order.discount', ['code' => 'JU26', 'order' => 23]))
            ->assertOk()->assertJson(['orders' => 2, 'discount_value' => 3]);
        $form = $this->get(route('workshop.order.edit', 23))->assertOk();
        $input = ['customer' => 'لينا', 'phone' => '0000001014', 'code' => 'JU26', 'delivery_target' => 'group',
            'revision' => $form->viewData('revision'), 'expected_cents' => 1000, 'lines' => $form->viewData('initialLines')];
        $this->put(route('workshop.order.update', 23), $input)->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('workshop_orders')->where('coupon', 'JU26')->where('discount_cents', 300)->count());
        $this->assertDatabaseHas('workshop_orders', ['id' => 23, 'address' => DB::table('workshop_orders')->find(10)->address]);
        $input['revision'] = $this->get(route('workshop.order.edit', 23))->viewData('revision');
        $this->put(route('workshop.order.update', 23), ['code' => null, 'expected_cents' => 1300] + $form->viewData('delivery') + $input)
            ->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('workshop_orders')->where('coupon', 'JU26')->where('discount_cents', 100)->count());
        $this->get(route('workshop.order.edit', 12))->assertStatus(409);
        $this->put(route('workshop.order.update', 12), $input)->assertStatus(409);
    }

    public function test_workshop_edit_keeps_uploads_releases_only_unused_stock_and_protects_active_work(): void
    {
        $this->checkoutDirectory();
        $batch = $this->start(2);
        DB::table('workshop_units')->where('batch_id', $batch)->update(['location_id' => $this->shelf, 'stage_id' => null, 'step' => 2]);
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        $order = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->order(2);
        $image = $this->sash->detailedQuestions->firstWhere('answer_type', 'image');
        $order['lines'][0]['images'][$image->id] = UploadedFile::fake()->createWithContent('logo.png',
            file_get_contents(public_path('assets/images/logo/logo.png')));
        $this->actingAs($this->worker)->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('workshop_units')->where('line_id', 1)->count());
        $path = json_decode(DB::table('workshop_lines')->find(1)->images)[0]->path;
        $form = $this->get(route('workshop.order.edit', 1))->assertOk();
        $input = ['revision' => $form->viewData('revision'), 'lines' => $form->viewData('initialLines'), 'expected_cents' => 700] + $order;
        $input['lines'][0]['quantity'] = 1;
        $url = route('workshop.order.update', 1);
        $this->put($url, $input)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('workshop_units')->whereNull('line_id')->whereNull('stage_id')->count());
        $this->assertSame($path, json_decode(DB::table('workshop_lines')->find(1)->images)[0]->path);
        Storage::disk('local')->assertExists($path);
        DB::table('workshop_units')->where('line_id', 1)->update(['worker_id' => $this->other->id]);
        $input['revision'] = $this->get(route('workshop.order.edit', 1))->viewData('revision');
        $input['lines'][0]['details'] = 'تغيير التصميم';
        $this->put($url, $input)->assertSessionHasErrors('workshop');
        $input['lines'][0]['details'] = 'customer initials';
        $input['lines'][] = $this->spec + ['quantity' => 1];
        $this->put($url, ['expected_cents' => 1400] + $input)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['line_id' => 1, 'worker_id' => $this->other->id]);
        $this->assertDatabaseHas('workshop_units', ['line_id' => 2]);
        $this->actingAs($this->other)->put($url, $input)->assertForbidden();
    }

    public function test_workshop_edit_scopes_line_ids_and_keeps_original_photos_until_a_successful_save(): void
    {
        $this->checkoutDirectory();
        $png = file_get_contents(public_path('assets/images/logo/logo.png'));
        Storage::disk('local')->put('catalog/example.png', $png);
        $gallery = DB::table('product_media')->insertGetId(['product_id' => $this->sash->id,
            'path' => 'catalog/example.png', 'mime_type' => 'image/png']);
        $placement = $this->sash->detailedQuestions->first();
        $placement->illustration_path = 'catalog/example.png';
        $placement->save();
        $style = $this->sash->optionGroups->firstWhere('name', 'نوع الوشاح');
        $style->values[0]->image_path = 'catalog/example.png';
        $style->values[0]->save();
        $input = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->order(1);
        $input['lines'][0]['attachment'] = UploadedFile::fake()->createWithContent('design.png', $png);
        $this->post(route('workshop.order.create'), $input)->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $show = $this->get(route('workshop.order', 1))->assertOk();
        foreach (['gallery' => $gallery, 'question' => $placement->id, 'option' => $style->values[0]->id] as $type => $id) {
            $url = route('workshop.order.media', [1, $type, $id]);
            $show->assertSee($url);
            $this->get($url)->assertOk();
        }
        $original = DB::table('workshop_lines')->find(1)->attachment;
        $form = $this->get(route('workshop.order.edit', 1))->assertOk();
        $input['revision'] = $form->viewData('revision');
        $input['lines'] = $form->viewData('initialLines');
        $input['lines'][0]['options'][$style->id] = $style->values[1]->id;
        $input['lines'][0]['remove_attachment'] = 1;
        $input['lines'][0]['id'] = 2;
        $update = route('workshop.order.update', 1);
        $this->put($update, ['expected_cents' => 1100] + $input)->assertSessionHasErrors('workshop');
        $input['lines'][0]['id'] = 1;
        $this->put($update, ['expected_cents' => 700] + $input)->assertSessionHasErrors('workshop');
        Storage::disk('local')->assertExists($original);
        $this->put($update, ['expected_cents' => 1100] + $input)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($original);
        $this->assertDatabaseHas('workshop_lines', ['id' => 1, 'unit_cents' => 1100, 'attachment' => null]);
        $this->assertDatabaseHas('workshop_lines', ['id' => 2, 'order_id' => 2]);
    }

    public function test_sales_price_preview_matches_selected_details_and_home_address_reaches_the_waybill(): void
    {
        $this->checkoutDirectory();
        $preview = route('workshop.order.discount', ['code' => 'save']);
        $this->actingAs($this->worker)->getJson($preview)->assertForbidden();
        $this->actingAs($this->admin)->getJson($preview)->assertOk()
            ->assertJson(['discount_type' => 'percentage', 'discount_value' => 10, 'is_group' => false]);
        $this->getJson(route('workshop.order.discount', ['code' => 'unknown']))->assertJsonValidationErrors('code');
        $this->get(route('workshop.order.new'))->assertOk()
            ->assertSeeInOrder(['سعر القطعة', 'الإضافات', 'السعر النهائي', 'مجموع الكمية', 'المجموع قبل الخصم'])
            ->assertSee('المجموع بعد الخصم')->assertDontSee('name="delivery_time"', false)->assertSee('data-delta="400"', false);

        $data = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1,
            'code' => 'SAVE', 'expected_cents' => 1980] + $this->order(2);
        $royal = $this->sash->optionGroups->firstWhere('name', 'نوع الوشاح');
        $data['lines'][0]['options'][$royal->id] = $royal->values->firstWhere('name', 'ملكي')->id;
        $create = route('workshop.order.create');
        $this->post($create, ['expected_cents' => 1260] + $data)->assertSessionHasErrors('expected_cents');
        $this->assertDatabaseCount('workshop_orders', 0);
        $this->post($create, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_lines', ['unit_cents' => 1100, 'quantity' => 2]);
        $this->assertDatabaseHas('workshop_orders', ['subtotal_cents' => 2200, 'discount_cents' => 220]);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('Amman')->assertSee('19.80');
        $this->assertSame('عنوان', $this->exportedOrders(['number' => 1])->getCell('Q2')->getValue());

        $batch = $this->start(2);
        DB::table('workshop_units')->where('batch_id', $batch)->update(['line_id' => 1, 'stage_id' => null, 'picked_at' => now()]);
        Http::fakeSequence()->push(['id' => 123]);
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request['pkg']['cod'] == 19.8 && str_contains($request['destinationAddress']['addressLine1'], 'Amman'));
    }

    public function test_sales_delivery_uses_the_selected_directory_even_for_identical_campus_ids(): void
    {
        $this->checkoutDirectory();
        $location = ['governorate_id' => 1, 'city_id' => 1, 'area_id' => 1];
        DB::table('universities')->insert(['name' => 'جامعة الاختبار'] + $location);
        DB::table('diplomas')->insert(['name' => 'كلية الاختبار'] + $location);
        DB::table('diplomas')->insert(['name' => 'كلية بلا عنوان']);
        $this->get(route('workshop.order.new'))->assertOk()->assertSee('جامعة الاختبار')->assertSee('كلية الاختبار');
        $create = route('workshop.order.create');
        $this->post($create, ['delivery_target' => 'college'] + $this->order(1))->assertSessionHasErrors('institution_id');
        $this->post($create, ['delivery_target' => 'university', 'institution_id' => 2] + $this->order(1))
            ->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_orders', 0);

        foreach (['university' => 'جامعة الاختبار', 'college' => 'كلية الاختبار'] as $type => $name) {
            $this->post($create, ['delivery_target' => $type, 'institution_id' => 1, 'area_id' => 999,
                'code' => 'SAVE', 'expected_cents' => 630] + $this->order(1))->assertSessionHasNoErrors();
            $order = DB::table('workshop_orders')->latest('id')->first();
            $destination = json_decode($order->destination);
            $this->assertSame([$type, 1, 123], [$destination->institution_type, $destination->institution_id, $destination->village]);
            $this->assertStringContainsString($name, $order->address);
            $this->assertStringNotContainsString('Amman', $order->address);
            $this->get(route('workshop.order', $order->id))->assertOk()->assertSee($name);
        }
        $this->assertSame('كلية', $this->exportedOrders(['number' => 2])->getCell('Q2')->getValue());
        $this->post($create, ['delivery_target' => 'college', 'institution_id' => 2] + $this->order(1))->assertSessionHasNoErrors();
        $this->get(route('workshop.order', 3))->assertOk()->assertSee(route('diplomas.edit', 2));

        $batch = $this->start(3);
        foreach ([1, 2, 3] as $id) {
            DB::table('workshop_units')->where('batch_id', $batch)->where('id', $id)
                ->update(['line_id' => $id, 'stage_id' => null, 'picked_at' => now()]);
        }
        $this->post(route('workshop.dispatch', 3))->assertSessionHasErrors('workshop');
        Http::assertNothingSent();
        DB::table('diplomas')->where('id', 2)->update($location);
        Http::fakeSequence()->push(['id' => 555])->push(['id' => 556]);
        $this->post(route('workshop.dispatch', 2))->assertSessionHasNoErrors();
        $this->post(route('workshop.dispatch', 3))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request['destinationAddress']['villageId'] === 123
            && str_contains($request['destinationAddress']['addressLine1'], 'كلية الاختبار'));
        Http::assertSent(fn ($request) => str_contains($request['destinationAddress']['addressLine1'], 'كلية بلا عنوان'));
    }

    public function test_sales_group_code_uses_the_group_address_and_current_tier(): void
    {
        $this->checkoutDirectory();
        $this->postJson(self::CHECKOUT.'/orders', $this->webOrder())->assertCreated();
        $this->getJson(route('workshop.order.discount', ['code' => 'GRAD']))->assertOk()
            ->assertJson(['orders' => 1, 'discount_value' => 2, 'group_address' => 'governorates، cities، areas',
                'group_phone' => '0790000001']);
        $this->getJson(self::CHECKOUT.'/discount?code=GRAD')->assertOk()->assertJsonMissingPath('group_address');
        $this->post(route('workshop.order.create'), ['code' => 'GRAD', 'delivery_target' => 'group',
            'institution_id' => 9, 'expected_cents' => 500] + $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 2, 'is_group' => true,
            'discount_cents' => 200, 'address' => 'governorates، cities، areas']);
    }

    public function test_sales_creation_is_paid_once_per_order_and_private(): void
    {
        DB::table('workshop_staff')->update(['sales' => true]);
        $data = $this->order(2);
        $data['lines'][] = $this->spec + ['quantity' => 5];
        $this->actingAs($this->worker)->post(route('workshop.order.create'), $data)->assertSessionHasNoErrors()->assertRedirect(route('workshop.order', 1));
        DB::table('workshop_staff')->update(['order_fils' => 2500]);
        $this->post(route('workshop.order.create'), $data)->assertSessionHasNoErrors()->assertRedirect(route('workshop.order', 1));
        $this->assertDatabaseCount('workshop_orders', 1);
        $this->assertDatabaseCount('workshop_lines', 2);
        $this->assertSame(301125, WorkshopPay::statement($this->worker->id, now()->format('Y-m'))['total']);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('1.125');
        $this->actingAs($this->other)->get(route('workshop.order', 1))->assertNotFound();
        $this->get(route('workshop.orders'))->assertOk()->assertDontSee('test buyer');
        $this->post(route('workshop.order.create'), $data)->assertForbidden();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->assertSame(302500, WorkshopPay::statement($this->other->id, now()->format('Y-m'))['total']);
        $this->actingAs($this->admin)->get(route('workshop.orders'))->assertOk()->assertSee('test buyer');
        $this->get(route('workshop.statement', ['user' => $this->worker->id]))->assertOk()->assertSee('301.125');
    }

    public function test_stock_shortage_or_missing_rate_rolls_back_and_rejection_releases_units(): void
    {
        $batch = $this->start(5);
        $cut = $this->stages['DEMO-CUT'];
        $id = $this->report($batch, $cut, 3, $this->worker);
        $this->actingAs($this->admin)->post(route('workshop.review', [$id, 'approve']))->assertSessionHasErrors('rate');
        $this->rate($this->worker, $cut, '0.10');
        DB::table('stock_items')->update(['quantity' => 1]);
        $this->post(route('workshop.review', [$id, 'approve']))->assertSessionHasErrors('workshop');
        $this->assertDatabaseHas('workshop_reports', ['id' => $id, 'status' => 'pending', 'commission_fils' => null]);
        $this->assertSame(3, DB::table('workshop_units')->where('report_id', $id)->count());
        $this->assertSame(0, DB::table('stock_items')->where('quantity', '!=', 1)->count());
        $this->post(route('workshop.review', [$id, 'reject']))->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('workshop_units')->whereNull('report_id')->where('stage_id', $cut)->count());
    }

    public function test_personal_work_help_dedicated_shelf_and_dispatch(): void
    {
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'salary']);
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['follow' => true, 'collect' => true]);
        $batch = $this->start(1);
        $data = $this->order(1);
        $data['lines'][0]['attachment'] = UploadedFile::fake()->createWithContent('logo.png', file_get_contents(public_path('assets/images/logo/logo.png')));
        $this->post(route('workshop.order.create'), $data)->assertSessionHasNoErrors();
        $this->post(route('workshop.location'), ['stand' => 'Large', 'kind' => 'embroidered', 'order_id' => 1])->assertSessionHasNoErrors();
        $this->post(route('workshop.location'), ['stand' => 'Large', 'shelf' => 'A', 'kind' => 'embroidered'])->assertSessionHasErrors();
        $place = DB::table('workshop_locations')->where('stand', 'Large')->value('id');
        $this->post(route('workshop.dispatch', 1))->assertSessionHasErrors();
        $this->approve($this->report($batch, $this->stages['DEMO-CUT'], 1, $this->worker));
        $this->approve($this->report($batch, $this->stages['DEMO-SEW'], 1, $this->worker));
        $plan = $this->stages['DEMO-PLAN'];
        $this->assertDatabaseHas('workshop_units', ['line_id' => 1, 'stage_id' => $plan]);
        $task = ['unit_id' => 1, 'batch_id' => $batch, 'stage_id' => $plan, 'quantity' => 1, 'worker_id' => $this->worker->id];
        $this->actingAs($this->worker)->get(route('workshop.file', 1))->assertForbidden();
        $this->actingAs($this->admin)->post(route('workshop.assign'), $task)->assertSessionHasNoErrors();
        $this->openFirstTask($this->worker)->assertSee('customer initials')->assertDontSee('test buyer');
        $this->get(route('workshop.file', 1))->assertOk();
        $this->post(route('workshop.help'), $task + ['question' => 'Which name?'])->assertSessionHasNoErrors();
        $this->post(route('workshop.report'), $task + ['submission' => (string) Str::uuid(), 'location_id' => $place])->assertSessionHasErrors();
        $this->post(route('workshop.answer', 1), ['answer' => 'x'])->assertForbidden();
        $this->actingAs($this->other)->get(route('workshop.index'))->assertOk()->assertSee('Which name?');
        $this->post(route('workshop.answer', 1), ['answer' => 'Corrected', 'correction' => 'Updated text'])->assertSessionHasNoErrors();
        $this->openFirstTask($this->worker)->assertSee('Updated text');
        $this->get(route('workshop.index'))->assertOk()->assertSee('Corrected');
        $this->approve($this->report($batch, $plan, 1, $this->worker, 1, $place));
        foreach (['DEMO-EMBROIDERY', 'DEMO-PACK'] as $key) {
            $task['stage_id'] = $this->stages[$key];
            $this->post(route('workshop.assign'), $task)->assertSessionHasNoErrors();
            $this->approve($this->report($batch, $task['stage_id'], 1, $this->worker, 1, $place));
        }
        $this->get(route('workshop.locations'))->assertOk()->assertSee('Large');
        $this->actingAs($this->other)->get(route('workshop.order', 1))->assertOk()->assertSee('Large');
        $this->post(route('workshop.pick', [1, 1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.pick', [1, 1]))->assertSessionHasErrors();
        $this->post(route('workshop.dispatch', 1))->assertForbidden();
        $this->actingAs($this->admin)->get(route('workshop.order', 1))->assertOk()->assertSee('خرج للتوصيل');
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        $this->post(route('workshop.dispatch', 1))->assertSessionHasErrors();
        $this->assertDatabaseHas('workshop_locations', ['id' => $place, 'order_id' => null]);
        $this->assertSame([], app(WorkshopStock::class)->needs());
    }

    public function test_plain_cap_skips_customization_and_embroidered_cap_routes_to_planning(): void
    {
        $cap = Product::firstWhere('demo_key', 'cap');
        $stock = app(WorkshopStock::class);
        foreach ([['CUT', 'SEW'], ['CUT', 'PLAN', 'EMBROIDERY', 'SEW']] as $i => $expected) {
            $spec = $stock->specification($cap, ['options' => [
                $cap->optionGroups[0]->id => $cap->optionGroups[0]->values[0]->id,
                $cap->optionGroups[1]->id => $cap->optionGroups[1]->values[$i]->id,
            ]]);
            $route = $stock->recipe($cap, $spec);
            $this->assertSame(1, $route['stock_steps']);
            $this->assertSame(array_map(fn ($stage) => $this->stages['DEMO-'.$stage], $expected),
                array_column(json_decode($route['recipe'], true), 'stage_id'));
        }
    }

    public function test_cap_upgrade_keeps_existing_orders_and_materials_with_or_without_an_initial_cut(): void
    {
        $this->bags();
        $migration = require database_path('migrations/2027_01_01_190000_sew_caps_after_embroidery.php');
        $cap = Product::firstWhere('demo_key', 'cap');
        $otherSteps = fn () => DB::table('product_stages')->where('product_id', '!=', $cap->id)->orderBy('id')->get();
        $before = $otherSteps();
        [$cut, $plan, $embroidery, $sew] = ProductRecipe::read($cap);
        $sew['stock_after'] = true;
        $pack = ['stage_id' => $this->stages['DEMO-PACK'], 'materials' => []];
        $spec = ['product_id' => $cap->id, 'quantity' => 1,
            'options' => $cap->optionGroups->mapWithKeys(fn ($g) => [$g->id => $g->values->last()->id])->all()];
        foreach ([[], [$cut]] as $prefix) {
            ProductRecipe::save($cap, json_encode([...$prefix, $sew, $plan, $embroidery, $pack]));
            $this->post(route('workshop.order.create'), ['lines' => [$spec]] + $this->order(1))->assertSessionHasNoErrors();
            $orders = DB::table('workshop_lines')->pluck('work_route', 'id');
            $batches = DB::table('workshop_batches')->pluck('recipe', 'id');
            $migration->up();
            $this->assertSame([$cut, $plan, $embroidery, $sew], ProductRecipe::read($cap));
            $this->assertEquals($orders, DB::table('workshop_lines')->pluck('work_route', 'id'));
            $this->assertEquals($batches, DB::table('workshop_batches')->pluck('recipe', 'id'));
            $this->assertEquals($before, $otherSteps());
        }
        $this->assertEqualsCanonicalizing([$plan['stage_id'], $embroidery['stage_id']], ProductRecipe::conditionalStages($cap));
    }

    public function test_supervisor_distribution_and_personalized_queue(): void
    {
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['supervise' => true]);
        $batch = $this->start(30);
        $this->post(route('workshop.order.create'), $this->order(30))->assertSessionHasNoErrors();
        $this->actingAs($this->other)->get(route('workshop.staff'))->assertForbidden();
        $this->post(route('workshop.report'), ['unit_id' => 1, 'submission' => (string) Str::uuid(), 'batch_id' => $batch, 'stage_id' => $this->stages['DEMO-CUT'],
            'location_id' => $this->shelf, 'quantity' => 30, 'worker_id' => $this->worker->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_reports', ['reported_by' => $this->other->id, 'worker_id' => $this->worker->id, 'quantity' => 30]);
        $this->post(route('workshop.review', [1, 'approve']))->assertForbidden();
        $this->approve(1);
        $this->approve($this->report($batch, $this->stages['DEMO-SEW'], 30, $this->worker));
        $variant = DB::table('workshop_batches')->value('variant');
        $group = $this->stages['DEMO-PLAN'].'-'.$variant;
        $this->actingAs($this->other)->get(route('workshop.index', ['view' => 'unassigned']))->assertOk()
            ->assertSee('توزيع طلبات الزبائن من الأقدم للأحدث')->assertSee(route('workshop.assign-next'))
            ->assertViewHas('allocation', fn ($rows) => $rows->first()['personalized'] === 30);
        $this->post(route('workshop.assign-next'), ['stage_id' => $this->stages['DEMO-PLAN'],
            'variant' => $variant, 'worker_id' => $this->worker->id, 'quantity' => 23])->assertSessionHasNoErrors();
        $this->get(route('workshop.index'))->assertOk()->assertViewHas('counts', ['tasks' => 30, 'unassigned' => 7, 'assigned' => 23]);
        $this->assertSame(range(1, 23), DB::table('workshop_units')->where('worker_id', $this->worker->id)->orderBy('id')->pluck('id')->all());
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertSee('23 قطعة')->assertDontSee('قطعة #21');
        $this->get(route('workshop.index', ['group' => $group, 'page' => 2]))->assertOk()->assertSee('قطعة #21')->assertSee('21 من 23');
        $this->get(route('workshop.index', ['group' => $group, 'job' => 23]))->assertOk()->assertSee('قطعة #23')->assertDontSee('قطعة #24');
        $this->actingAs($this->admin)->put(route('workshop.staff.save', $this->worker),
            ['pay_type' => 'salary', 'salary' => 0, 'order_rate' => 0])->assertSessionHasErrors('workshop');
        $this->assertDatabaseHas('workshop_staff', ['user_id' => $this->worker->id, 'active' => 1]);
        $this->put(route('workshop.reserve', $this->shelf), ['order_id' => 1])->assertSessionHasErrors('workshop');
        $empty = DB::table('workshop_locations')->where('kind', 'embroidered')->value('id');
        $this->put(route('workshop.reserve', $empty), ['order_id' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_locations', ['id' => $empty, 'order_id' => 1]);
    }

    public function test_login_revocation_and_historical_months(): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $this->worker->email, 'password' => 'password'])->assertRedirect(route('workshop.index'));
        $this->get('/orders')->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->actingAs($this->admin)->put(route('workshop.staff.save', $this->worker),
            ['pay_type' => 'salary', 'salary' => 0, 'order_rate' => 0])->assertSessionHasNoErrors();
        $this->assertSame(300000, WorkshopPay::statement($this->worker->id, now()->format('Y-m'))['total']);
        $this->assertSame(0, WorkshopPay::statement($this->worker->id, now()->startOfMonth()->addMonth()->format('Y-m'))['total']);
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertForbidden();
        $this->post('/logout');
        $this->post('/login', ['email' => $this->worker->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_variant_categories_and_commission_only_sewing_rates(): void
    {
        $type = $this->sash->optionGroups[1];
        $sew = $this->stages['DEMO-SEW'];
        $cut = $this->stages['DEMO-CUT'];
        $this->actingAs($this->admin)->put(route('workshop.staff.save', $this->worker), [
            'active' => 1, 'pay_type' => 'commission', 'salary' => 100, 'order_rate' => 0, 'stages' => [$sew],
        ])->assertSessionHasNoErrors();
        $this->rate($this->other, $cut, '0');
        $this->rate($this->worker, $sew, '0.150', $type->values[0]->id);
        $this->rate($this->worker, $sew, '0.275', $type->values[1]->id);
        $batches = [];
        foreach ([2, 3, 4] as $i => $qty) {
            $this->spec['options'][$type->id] = $type->values[(int) ($i > 0)]->id;
            $this->spec['color'] = $this->sash->colors[(int) ($i === 2)]->id;
            $batch = $this->start($qty);
            $this->approve($this->report($batch, $cut, $qty, $this->other));
            $unit = DB::table('workshop_units')->where('batch_id', $batch)->min('id');
            $this->post(route('workshop.assign'), ['batch_id' => $batch, 'stage_id' => $sew, 'quantity' => $qty, 'worker_id' => $this->worker->id, 'unit_id' => $unit])->assertSessionHasNoErrors();
            $batches[] = [$batch, $qty, $unit];
        }
        $filters = ['category' => 'option-'.$type->values[1]->id];
        $royal = $this->actingAs($this->worker)->get(route('workshop.index', $filters))
            ->assertOk()->assertSee('نوع الوشاح · ملكي × 7')->assertSee('الوشاح · خمري × 5')->assertSee('7 قطع')
            ->assertViewHas('groups', fn ($groups) => $groups->count() === 1 && $groups->first()->pluck('variant')->unique()->count() === 2);
        $group = $royal->viewData('groups')->keys()->first();
        $this->get(route('workshop.index', $filters + ['group' => $group]))->assertOk()->assertSee('1 من 2')->assertSee('3 قطع');
        $this->get(route('workshop.index', $filters + ['group' => $group, 'job' => 2]))->assertOk()->assertSee('2 من 2')->assertSee('4 قطع');
        foreach ($batches as [$batch,$qty,$unit]) {
            $this->approve($this->report($batch, $sew, $qty, $this->worker, $unit));
        }
        $this->assertSame(2 * 150 + 7 * 275, WorkshopPay::statement($this->worker->id, now()->format('Y-m'))['total']);
    }

    public function test_demo_accounts_stages_and_safe_repeat(): void
    {
        $this->withoutMockingConsoleOutput();
        $this->assertSame(0, Artisan::call('db:seed', ['--class' => WorkshopDemoSeeder::class]));
        $output = Artisan::output();
        $this->assertSame(1, preg_match('/\(تظهر مرة واحدة\) ([a-zA-Z0-9]{16})/u', $output, $matches));
        $team = User::where('email', 'like', '%@workshop.test')->get();
        $this->assertCount(19, $team);
        $this->assertDatabaseCount('workshop_orders', 9);
        $this->assertDatabaseCount('workshop_batches', 11);
        $this->assertDatabaseCount('workshop_help', 1);
        $this->assertDatabaseHas('workshop_orders', ['id' => 6, 'commission_fils' => 1250]);
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'commission_fils' => 750]);
        $this->assertSame(2, DB::table('workshop_lines')->where('order_id', 6)->count());
        $this->assertNotNull(DB::table('workshop_orders')->where('id', 9)->value('dispatched_at'));
        $this->assertDatabaseHas('workshop_locations', ['order_id' => 2, 'shelf' => '']);
        $this->assertSame(1, DB::table('workshop_reports')->where('status', 'pending')->count());
        $needs = collect(app(WorkshopStock::class)->needs())->firstWhere('line.order_id', 2);
        // Four of six pieces have already been claimed. One open batch covers half the remaining need.
        $this->assertEquals([2, 0, [1], 1], [$needs['demand'], $needs['ready'], array_values($needs['working']), $needs['missing']]);
        $batch = DB::table('workshop_batches')->where('quantity', 50)->value('id');
        $this->assertSame(30, DB::table('workshop_units')->where('batch_id', $batch)->where('stage_id', $this->stages['DEMO-CUT'])->count());
        $this->assertSame(20, DB::table('workshop_units')->where('batch_id', $batch)->where('stage_id', $this->stages['DEMO-SEW'])->count());
        $this->post('/logout');
        foreach ($team as $user) {
            $this->assertFalse($user->isAdmin());
            $this->post('/login', ['email' => $user->email, 'password' => $matches[1]])->assertRedirect(route('workshop.index'));
            $this->get(route('workshop.index'))->assertOk();
            $this->get(route('workshop.statement'))->assertOk();
            $this->post('/logout');
        }
        $snap = fn () => collect(['users', 'workshop_staff', 'workshop_salaries', 'workshop_rates', 'workshop_orders', 'workshop_lines',
            'workshop_reports', 'workshop_batches', 'workshop_locations', 'workshop_units', 'stock_items', 'workshop_help'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->toJson()])->all();
        $before = $snap();
        $this->seed(WorkshopDemoSeeder::class);
        $this->assertSame($before, $snap());
    }

    public function test_demo_first_order_can_be_completed_through_the_dashboard(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $user = fn ($key) => User::firstWhere('email', $key.'@workshop.test');
        $unit = DB::table('workshop_units')->where('batch_id', 1)->first();
        $this->assertSame($user('cut1')->id, $unit->worker_id);
        $this->assertNull($unit->line_id);
        $shelf = DB::table('workshop_locations')->where('shelf', 'ل')->value('id');
        $lead = $user('lead');
        $this->actingAs($lead)->get(route('workshop.production'))->assertOk();
        $this->get(route('workshop.locations'))->assertOk();
        $this->actingAs($user('follow1'))->get(route('workshop.index'))->assertOk()->assertSee('هل نطرّز سلمى');
        $this->actingAs($user('delivery1'))->get(route('workshop.order', 7))->assertOk()->assertSee('خرج للتوصيل');
        $this->actingAs($user('collect1'))->get(route('workshop.order', 6))->assertOk()->assertSee('جمعت القطعة');
        foreach (['cut1' => ['CUT', 80], 'sew1' => ['SEW', 150], 'plan1' => ['PLAN', 100], 'emb1' => ['EMBROIDERY', 300], 'pack1' => ['PACK', 50]] as $key => [$stage,$price]) {
            $actor = $user($key);
            $stageId = $this->stages['DEMO-'.$stage];
            if ($key !== 'cut1') {
                $this->actingAs($lead)->post(route('workshop.assign'), ['worker_id' => $actor->id, 'unit_id' => $unit->id, 'stage_id' => $stageId,
                    'batch_id' => 1, 'quantity' => 1])->assertSessionHasNoErrors();
            }
            $page = $this->openFirstTask($actor)->assertSee('أمر #1');
            if (in_array($key, ['plan1', 'emb1', 'pack1'])) {
                $page->assertSee('ليان العلي');
            }
            $report = $this->report(1, $stageId, 1, $actor, $unit->id, in_array($key, ['emb1', 'pack1']) ? $shelf : $this->shelf);
            $this->approve($report);
            $this->assertDatabaseHas('workshop_reports', ['id' => $report, 'commission_fils' => $price]);
        }
        $this->actingAs($user('collect1'))->post(route('workshop.pick', [1, $unit->id]))->assertSessionHasNoErrors();
        $this->actingAs($user('delivery1'))->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'dispatched_by' => $user('delivery1')->id]);
    }

    public function test_demo_never_overwrites_existing_accounts_or_other_work(): void
    {
        $existing = User::create(['name' => 'Original', 'email' => 'cut1@workshop.test', 'password' => bcrypt('original-password'), 'role' => 'designer']);
        try {
            $this->seed(WorkshopDemoSeeder::class);
            $this->fail('Seeding must not claim an existing email');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString($existing->email, $error->getMessage());
        }
        $this->assertSame('designer', $existing->fresh()->role);
        $this->assertDatabaseMissing('users', ['email' => 'lead@workshop.test']);
        $this->start(3);
        try {
            $this->seed(WorkshopDemoSeeder::class);
            $this->fail('Seeding must not use existing batches');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('حجوزاتها', $error->getMessage());
        }
        $this->assertDatabaseCount('workshop_units', 3);
        $this->assertDatabaseCount('workshop_orders', 0);
    }

    public function test_training_seeder_is_disabled_outside_development_and_tests(): void
    {
        $this->app->instance('env', 'staging');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('بيانات التدريب متاحة لقاعدة التطوير المحلية فقط.');
        app(WorkshopDemoSeeder::class)->run();
    }

    public function test_dashboard_totals_use_real_prices_dates_and_quantities_without_double_counting(): void
    {
        $this->checkoutDirectory(true);
        $this->travelTo(now()->setTime(15, 30));
        $this->actingAs($this->admin);
        $demo = DB::table('discount_codes')->insertGetId(['discount_code' => 'TRAIN', 'is_workshop_demo' => true]);
        $place = function (array $fields, array $qty = [1]) {
            $id = DB::table('workshop_orders')->insertGetId($fields + [
                'submission' => (string) Str::uuid(), 'customer' => 'Customer', 'created_at' => now(), 'phone' => '07',
                'address' => 'Amman', 'commission_fils' => 0, 'subtotal_cents' => 1000, 'discount_cents' => 100,
            ]);
            foreach ($qty as $n) {
                DB::table('workshop_lines')->insert([
                    'product_id' => $this->sash->id, 'variant' => str_repeat('a', 64), 'label' => 'Sash',
                    'options' => json_encode(['color' => $this->spec['color']]), 'order_id' => $id, 'quantity' => $n,
                ]);
            }

            return $id;
        };
        $place(['created_at' => today(), 'agreed_cents' => 1250, 'deposit_cents' => 500, 'deposit_paid' => true], [2, 3]);
        $place(['deposit_cents' => 200, 'deposit_paid' => false], [2]);
        $place(['subtotal_cents' => null, 'discount_cents' => 0]);
        $place(['created_at' => today()->subSecond(), 'dispatched_at' => now()]);
        $place(['discount_code_id' => $demo], [80]);
        $place(['status' => 'returned']);
        $place(['status' => 'Canceled']);
        $place(['status' => 'canceled_after_design']);
        $place(['created_at' => now()->subHours(48)]);
        $place(['created_at' => now()->subDays(4), 'status' => 'postponed']);

        $url = route('inventory-sashes.dashboard', ['period' => 'today']);
        $response = $this->get($url)->assertOk()->assertViewHas('late', 1);
        $sales = $response->viewData('sales');
        $this->assertSame(['orders' => 3, 'pieces' => 8, 'value' => 2150, 'paid' => 500,
            'balance' => 1650, 'unpriced' => 1, 'sent' => 1], $sales['totals']);
        $this->assertSame(900, $sales['previous']['value']);
        $this->assertSame(1250, $sales['points'][0]['current']['value']);
        $this->assertSame(900, $sales['points'][23]['before']['value']);
        $this->assertCount(24, $sales['points']);
        $this->assertEquals(8, $sales['products']->first()->qty);
        $this->assertEquals(8, $sales['colors']->first()->qty);
        $this->assertSame(10, $response->viewData('stock')->sum('toProduce'));
        foreach (['orders' => 3, 'value' => 2, 'paid' => 1, 'sent' => 1, 'late' => 1, 'postponed' => 1, 'unpriced' => 1] as $detail => $rows) {
            $this->get($url.'&detail='.$detail)->assertOk()->assertViewHas('items', fn ($items) => $items->total() === $rows);
        }
        $this->getJson($url)->assertOk()->assertJsonStructure(['html', 'recent', 'updated', 'date'])->assertSee('21.50');
        $this->get(route('inventory-sashes.dashboard', ['period' => 'custom', 'from' => today()->subDay()->toDateString(),
            'to' => today()->toDateString()]))->assertOk()->assertViewHas('sales', fn ($data) =>
            count($data['points']) === 2 && $data['totals']['value'] === 3050);
        $this->getJson(route('inventory-sashes.dashboard', ['period' => 'custom', 'from' => '2025-02-12', 'to' => '2025-02-11']))
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($this->worker)->getJson($url)->assertForbidden();
    }

    public function test_dashboard_separates_physical_pieces_reports_and_monthly_pay(): void
    {
        $batch = $this->start(5);
        $cut = $this->stages['DEMO-CUT'];
        $this->rate($this->worker, $cut, '0.125');
        $unit = fn () => DB::table('workshop_units')->where('stage_id', $cut)->min('id');
        $this->post(route('workshop.assign'), ['unit_id' => $unit(), 'batch_id' => $batch, 'stage_id' => $cut,
            'quantity' => 4, 'worker_id' => $this->worker->id])->assertSessionHasNoErrors();
        $this->approve($this->report($batch, $cut, 2, $this->worker, $unit()));
        $id = $this->report($batch, $cut, 1, $this->worker, $unit());
        $this->actingAs($this->admin)->post(route('workshop.review', [$id, 'reject']))->assertSessionHasNoErrors();
        $this->report($batch, $cut, 1, $this->worker, $unit());

        $response = $this->actingAs($this->admin)->get(route('inventory-sashes.dashboard'))->assertOk();
        $data = $response->viewData('production');
        $this->assertSame(5, $data['inProduction']);
        $this->assertSame(2, $data['stages'][$cut]['today']);
        $this->assertSame(1, $data['stages'][$cut]['waiting']);
        $this->assertSame(1, $data['stages'][$cut]['working']);
        $this->assertSame(1, $data['stages'][$cut]['review']);
        $person = $data['staff']->firstWhere('id', $this->worker->id);
        $this->assertSame(2, $person->approved);
        $this->assertSame(1, $person->rejected);
        $this->assertSame(1, $person->pending);
        $this->assertSame(300250, $person->pay);
        $this->assertSame(WorkshopPay::statement($this->worker->id, now()->format('Y-m'))['total'], $person->pay);
    }

    public function test_dashboard_counts_open_work_and_links_to_matching_queues(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $this->actingAs($this->admin)->get(route('inventory-sashes.dashboard'))->assertOk()
            ->assertViewHas('counts', ['unassigned' => 0, 'approvals' => 0, 'help' => 0, 'dispatch' => 0, 'missing' => 0])
            ->assertViewHas('recent', fn ($rows) => $rows->isEmpty())
            ->assertViewHas('sales', fn ($data) => $data['totals']['orders'] === 0);
        // Exercise the same queues as ordinary workshop records after removing the training account marker.
        DB::table('users')->where('email', 'like', '%@workshop.test')
            ->update(['email' => DB::raw("REPLACE(email, '@workshop.test', '@team.test')")]);
        $this->start(3);
        $this->get(route('inventory-sashes.dashboard'))->assertOk()
            ->assertViewHas('counts', ['unassigned' => 3, 'approvals' => 1, 'help' => 1, 'dispatch' => 1, 'missing' => 3])
            ->assertViewHas('recent', fn ($rows) => $rows->pluck('id')->all() === [8, 7, 6, 5, 4])
            ->assertSee(route('workshop.orders', ['status' => 'dispatch']))
            ->assertSee(route('workshop.index', ['view' => 'approvals']))
            ->assertSee(route('workshop.index', ['view' => 'help']))
            ->assertSee(route('workshop.index', ['view' => 'unassigned']))
            ->assertSee(route('workshop.staff'))->assertSee(route('workshop.statement'))
            ->assertSee(route('workshop.locations'))->assertSee(route('workshop.production.new'))
            ->assertSee(route('workshop.order.new'))->assertDontSee('هاشم عيسى');
        $this->get(route('workshop.index', ['view' => 'unassigned']))->assertOk()
            ->assertViewHas('tasks', fn ($items) => $items->count() === 3 && $items->every(fn ($unit) => is_null($unit->worker_id)))
            ->assertViewMissing('reports')->assertViewMissing('tickets');
        $this->get(route('workshop.index', ['view' => 'approvals']))->assertOk()
            ->assertViewHas('reports', fn ($rows) => $rows->total() === 1 && $rows->first()->status === 'pending')
            ->assertViewMissing('tasks')->assertSee('إعادة للموظف');
        $this->get(route('workshop.index', ['view' => 'help']))->assertOk()
            ->assertViewHas('tickets', fn ($rows) => $rows->total() === 1)->assertSee('هل نطرّز سلمى');
        $this->post(route('workshop.answer', DB::table('workshop_help')->value('id')), ['answer' => 'الاسم الأول فقط'])
            ->assertSessionHasNoErrors();
        $this->approve(DB::table('workshop_reports')->where('status', 'pending')->value('id'));
        $this->post(route('workshop.dispatch', 7))->assertSessionHasNoErrors();
        $this->get(route('inventory-sashes.dashboard'))->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts['approvals'] === 0 && $counts['help'] === 0 && $counts['dispatch'] === 0);
        $this->get(route('workshop.index', ['view' => 'answered']))->assertOk()->assertSee('الاسم الأول فقط');
    }

    public function test_stock_and_edits_recheck_every_line_and_the_last_pick_advances_the_order(): void
    {
        $this->checkoutDirectory();
        // This route finishes on the shelf. Reserving a blank requires no additional work.
        DB::table('product_stages')->where('product_id', $this->sash->id)->where('position', '>', 2)->delete();
        $order = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->order(2);
        $order['lines'][] = ['color' => $this->sash->colors[1]->id, 'quantity' => 1] + $this->spec;
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'preparing']);
        $this->post(route('workshop.inventory.store'), ['color' => $this->sash->colors[1]->id] + $this->opening(1))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->post(route('workshop.pick', [1, 1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.pick', [1, 2]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->post(route('workshop.pick', [1, 3]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'dispatch', 'dispatched_at' => null]);
        $form = $this->get(route('workshop.order.edit', 1))->assertOk();
        $lines = $form->viewData('initialLines');
        $lines[] = $this->spec + ['quantity' => 1];
        $this->put(route('workshop.order.update', 1), ['revision' => $form->viewData('revision'),
            'lines' => $lines, 'expected_cents' => 2800] + $order)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'preparing']);
        $this->assertSame(3, DB::table('workshop_units')->whereNotNull('picked_at')->count());
    }

    public function test_automatic_readiness_filters_preserve_manual_holds_and_existing_dispatches(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $this->actingAs($this->admin);
        $this->assertDatabaseHas('workshop_orders', ['id' => 6, 'status' => 'collect']);
        $this->assertDatabaseHas('workshop_orders', ['id' => 7, 'status' => 'dispatch']);
        $this->assertDatabaseHas('workshop_orders', ['id' => 8, 'status' => 'preparing']);
        $save = route('workshop.order.status', 6);
        $this->patch($save, ['previous_status' => 'collect', 'status' => 'postponed'])->assertSessionHasNoErrors();
        $units = DB::table('workshop_units')->whereIn('line_id', DB::table('workshop_lines')->where('order_id', 6)->select('id'))->pluck('id');
        $this->post(route('workshop.pick', [6, $units[0]]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 6, 'status' => 'postponed']);
        $this->patch($save, ['previous_status' => 'postponed', 'status' => 'preparing'])->assertSessionHasNoErrors();
        $this->get(route('workshop.orders', ['order_status' => 'collect']))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [6]);
        $this->assertSame('جاهز للتجميع', $this->exportedOrders(['order_status' => 'collect'])->getCell('R2')->getValue());
        $this->post(route('workshop.pick', [6, $units[1]]))->assertSessionHasNoErrors();
        $this->get(route('workshop.orders', ['order_status' => 'dispatch']))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [7, 6]);
        $this->patch($save, ['previous_status' => 'collect', 'status' => 'postponed'])->assertSessionHasErrors('workshop');
        $this->assertDatabaseHas('workshop_orders', ['id' => 6, 'status' => 'dispatch']);
        DB::table('workshop_orders')->where('id', 6)->update(['status' => 'preparing']);
        DB::table('workshop_orders')->where('id', 7)->update(['status' => 'needs_modification']);
        (require database_path('migrations/2026_12_20_020000_sync_workshop_order_readiness.php'))->up();
        $this->assertDatabaseHas('workshop_orders', ['id' => 6, 'status' => 'dispatch']);
        $this->assertDatabaseHas('workshop_orders', ['id' => 7, 'status' => 'needs_modification']);
        $this->assertDatabaseHas('workshop_orders', ['id' => 9, 'status' => 'out_for_delivery']);
    }

    public function test_follow_up_uses_the_notebook_status_options_independently_of_fulfillment(): void
    {
        $this->actingAs($this->admin)->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['follow' => true]);
        $this->actingAs($this->worker);
        $details = route('workshop.order', 1);
        $save = route('workshop.order.status', 1);
        $page = $this->get($details)->assertOk()->assertSee('data-state="new_order"', false)
            ->assertSee('حالة القطعة')->assertSee('غير متوفرة في المخزون')->assertSee('حفظ الحالة');
        $options = ['new_order', 'postponed', 'needs_modification', 'Pending', 'Completed', 'preparing', 'Printed', 'Received', 'returned', 'Canceled', 'canceled_after_design'];
        $this->assertSame($options, array_keys(\App\Support\OrderStatuses::manual()));
        foreach ($options as $status) {
            $page->assertSee('name="status" value="'.$status.'"', false);
        }
        $page->assertDontSee('name="status" value="out_for_delivery"', false);
        Http::fake();
        $this->from($details)->patch($save, ['status' => 'postponed', 'previous_status' => 'new_order'])
            ->assertRedirect($details)->assertSessionHasNoErrors();
        $this->get($details)->assertOk()->assertSee('data-state="postponed"', false)->assertSee('غير متوفرة في المخزون');
        $filters = ['order_status' => 'postponed', 'status' => 'preparing'];
        $this->get(route('workshop.orders', $filters))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [1]);
        $sheet = $this->exportedOrders($filters);
        $this->assertSame(2, $sheet->getHighestRow());
        $this->assertSame('مؤجل', $sheet->getCell('R2')->getValue());
        $this->assertSame('قيد التجهيز', $sheet->getCell('J2')->getValue());
        $this->patch($save, ['status' => 'Printed', 'previous_status' => 'new_order'])->assertSessionHasErrors('workshop');
        foreach (['out_for_delivery', 'dispatch', 'collect', 'invalid', 'pending'] as $status) {
            $this->patchJson($save, ['status' => $status, 'previous_status' => 'postponed'])
                ->assertUnprocessable()->assertJsonValidationErrors('status');
        }
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'postponed', 'dispatched_at' => null]);
        $this->assertDatabaseHas('workshop_orders', ['id' => 2, 'status' => 'new_order']);
        $this->assertDatabaseCount('workshop_units', 0);
        Http::assertNothingSent();
    }

    public function test_collectors_can_change_all_order_statuses_without_picking_or_shipping(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $this->actingAs(User::firstWhere('email', 'collect1@workshop.test'));
        $details = route('workshop.order', 4);
        $save = route('workshop.order.status', 4);
        $units = DB::table('workshop_units')->whereIn('line_id', DB::table('workshop_lines')->where('order_id', 4)->select('id'));
        $before = $units->first();
        $this->assertNotNull($before->stage_id);
        Http::fake();
        foreach ([$details, route('workshop.orders', ['number' => 4])] as $url) {
            $page = $this->get($url)->assertOk()->assertSee('data-status-url="'.$save.'"', false)
                ->assertSee('جاهز للتوصيل')->assertSee('خرج للتوصيل');
            foreach (['dispatch', 'collect', ...array_keys(\App\Support\OrderStatuses::ALL)] as $status) {
                $page->assertSee('name="status" value="'.$status.'"', false);
            }
        }

        $previous = 'preparing';
        foreach (['dispatch', 'out_for_delivery', 'Received', 'returned', 'collect'] as $status) {
            $this->from($details)->patch($save, ['previous_status' => $previous, 'status' => $status])
                ->assertRedirect($details)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('workshop_orders', ['id' => 4, 'status' => $status,
                'dispatched_at' => null, 'dispatched_by' => null, 'logestechs_order_id' => null]);
            $this->get($details)->assertOk()->assertSee('data-state="'.$status.'"', false);
            $previous = $status;
        }
        $this->assertEquals($before, $units->first());
        $this->patchJson($save, ['previous_status' => 'collect', 'status' => 'sent'])->assertJsonValidationErrors('status');
        $this->patch($save, ['previous_status' => 'preparing', 'status' => 'dispatch'])->assertSessionHasErrors('workshop');
        $this->assertDatabaseHas('workshop_orders', ['id' => 4, 'status' => 'collect']);
        $this->post(route('workshop.dispatch', 7))->assertForbidden();
        $this->post(route('workshop.waybill', 7))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_sales_cannot_change_other_orders_or_set_delivery_status_without_collection_permission(): void
    {
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        $this->actingAs($this->worker)->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $save = route('workshop.order.status', 1);
        $input = ['previous_status' => 'new_order', 'status' => 'needs_modification'];
        $this->actingAs($this->other)->patch($save, $input)->assertForbidden();
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['sales' => true]);
        $this->patch($save, $input)->assertNotFound();
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['supervise' => true]);
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('حالة الطلب')->assertDontSee('data-status-url', false);
        $this->patch($save, $input)->assertNotFound();
        $this->actingAs($this->worker)->patchJson($save, ['status' => 'out_for_delivery'] + $input)
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patch($save, $input)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'needs_modification']);
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['follow' => true, 'sales' => false]);
        $this->actingAs($this->other)->patch($save, ['previous_status' => 'needs_modification', 'status' => 'Completed'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'Completed']);
    }

    public function test_location_search_finds_all_matching_orders_and_respects_phone_access(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        $phone = '+962 79-123-4567';
        DB::table('workshop_orders')->where('id', 6)->update(['phone' => $phone]);
        $search = fn ($term, $ids) => $this->get(route('workshop.locations', ['search' => $term]))->assertOk()
            ->assertViewHas('matches', fn ($orders) => $orders->pluck('id')->all() === $ids);

        $this->get(route('workshop.locations'))->assertOk()->assertSee('name="search"', false)
            ->assertSee('إضافة موقع تخزين')->assertViewMissing('matches');
        $search('  مَرْيم حسن  ', [6])->assertSee($phone)->assertSee('الوشاح الأمريكي')->assertSee('الطاقية')
            ->assertSee('المطرّز')->assertSee('رف <bdi>م</bdi>', false)->assertSee('جاهزة للتجميع')
            ->assertSee(route('workshop.order', 6))->assertSee('مسح البحث')->assertDontSee('إضافة موقع تخزين');
        $search('٠٧٩١٢٣٤٥٦٧', [6]);
        $search('#٦', [6]);
        $search('6', [6]);
        $search('grad10', [23, 21])->assertSee('GRAD10')->assertSee('غير متوفرة في المخزون')->assertSee('تم تجميعها');
        $search('#2', [2])->assertSee('التخطيط')->assertSee('التطريز')->assertSee('السادة')->assertSee('بالكامل')
            ->assertSee('قيد الإنتاج · الخياطة')->assertSee('تحتاج إلى إنتاج');
        $search('#3', [3])->assertSee('بانتظار رد المتابعة');
        $search('#8', [8])->assertSee('بانتظار الاعتماد');
        $search('#7', [7])->assertSee('تم تجميعها')->assertDontSee('السادة');
        $search('#9', [9])->assertSee('خرجت للتوصيل')->assertDontSee('السادة');
        $search('%', [])->assertSee('لا توجد طلبات مطابقة.');
        $pages = $this->get(route('workshop.locations', ['search' => 'ا']))->assertOk()->viewData('matches');
        $this->assertTrue($pages->hasMorePages());
        $this->get($pages->nextPageUrl())->assertOk()->assertViewHas('search', 'ا')
            ->assertViewHas('matches', fn ($rows) => $rows->currentPage() === 2 && $rows->total() === $pages->total());

        $this->actingAs($this->worker)->get(route('workshop.locations', ['search' => '#6']))->assertForbidden();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['supervise' => true]);
        $search('مريم', [6])->assertDontSee($phone);
        $search('0791234567', []);
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['supervise' => false, 'follow' => true]);
        $search('0791234567', [6])->assertSee($phone);
    }

    public function test_location_search_separates_shelves_picked_units_and_missing_quantities_on_one_line(): void
    {
        $this->post(route('workshop.order.create'), $this->order(6))->assertSessionHasNoErrors();
        DB::table('workshop_orders')->where('id', 1)->update(['coupon' => '4823']);
        foreach (['أ' => 3, 'ب' => 2] as $shelf => $quantity) {
            $this->post(route('workshop.inventory.store'), [
                'location_id' => 'new', 'stand' => 'الزاوية', 'shelf' => $shelf,
            ] + $this->opening($quantity))->assertSessionHasNoErrors();
        }
        DB::table('workshop_units')->where('line_id', 1)->update(['stage_id' => null]);
        $this->post(route('workshop.pick', [1, 1]))->assertSessionHasNoErrors();
        $url = route('workshop.locations', ['search' => '٤٨٢٣']);
        $this->get($url)->assertOk()->assertSee('الزاوية')->assertSee('تم تجميعها')
            ->assertSee('رف <bdi>أ</bdi>', false)->assertSee('رف <bdi>ب</bdi>', false)
            ->assertSee('غير متوفرة في المخزون')->assertViewHas('pieces', function ($pieces) {
                $this->assertEquals(['أ' => 2, 'ب' => 2], $pieces[1]->where('picked', 0)->pluck('quantity', 'shelf')->all());

                return $pieces[1]->sum('picked') === 1;
            });
        $this->post(route('workshop.pick', [1, 2]))->assertSessionHasNoErrors();
        $this->post(route('workshop.pick', [1, 3]))->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertDontSee('رف <bdi>أ</bdi>', false)->assertSee('رف <bdi>ب</bdi>', false);
        DB::table('workshop_units')->where('id', 4)->update(['stage_id' => $this->stages['DEMO-PLAN'], 'location_id' => null]);
        $this->get($url)->assertOk()->assertSee('لم يُحدّد موقع بعد')->assertSee('التخطيط')->assertSee('رف <bdi>ب</bdi>', false);
    }

    public function test_order_search_and_collection_filters_keep_sales_access_scoped(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $this->actingAs($this->admin);
        $results = fn ($query, $ids) => $this->get(route('workshop.orders', $query))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === $ids);
        $results(['status' => 'dispatch'], [7]);
        $results(['status' => 'sent'], [9]);
        $results(['status' => 'collect'], [6]);
        $results(['search' => 'مريم'], [6]);
        $results(['search' => '#7'], [7]);
        $results(['search' => DB::table('workshop_orders')->where('id', 6)->value('phone')], [6]);
        $results(['number' => 6], [6]);
        $results(['search' => '6'], [6]);
        $unit = DB::table('workshop_units')->whereIn('line_id', DB::table('workshop_lines')->where('order_id', 6)->select('id'))->value('id');
        $this->post(route('workshop.pick', [6, $unit]))->assertSessionHasNoErrors();
        $results(['status' => 'dispatch'], [7]);
        $results(['status' => 'collect'], [6]);
        $this->actingAs(User::firstWhere('email', 'sales1@workshop.test'));
        $results(['search' => 'مريم'], []);
        $results(['status' => 'collect'], []);
        $results(['status' => 'dispatch'], [7]);
    }

    public function test_workshop_filters_combine_across_all_lines_and_keep_group_counts_and_pagination(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        $cap = Product::firstWhere('demo_key', 'cap');
        $cap->update(['is_active' => false]);
        $list = fn ($filters) => $this->get(route('workshop.orders', $filters))->assertOk();
        $filters = ['product_id' => $cap->id, 'status' => 'preparing', 'number' => '#١٠',
            'customer' => 'سما خل', 'phone' => '١٠٠١', 'code' => 'ju2'];
        $page = $list($filters)->assertSee('مسح الفلاتر')->assertSee('name="product_id"', false);
        $this->assertSame([10], $page->viewData('orders')->pluck('id')->all());
        $this->assertEquals(2, $page->viewData('orders')->first()->quantity);
        $this->assertEquals(2, $page->viewData('discountsByOrder')[10]['group_count']);
        $this->assertSame($cap->name, $page->viewData('filterProducts')->get($cap->id));
        $this->assertSame([23, 21], $list(['code' => 'grad10'])->viewData('orders')->pluck('id')->all());
        $this->assertSame([11], $list(['code' => 'JU26', 'customer' => 'احمد'])->viewData('orders')->pluck('id')->all());
        $this->assertSame([14, 13, 12], $list(['status' => 'dispatch', 'code' => 'petra'])->viewData('orders')->pluck('id')->all());
        $this->assertSame([2], $list(['product_id' => $this->sash->id, 'customer' => 'الهندسة'])->viewData('orders')->pluck('id')->all());
        $id = DB::table('workshop_orders')->where('id', 10)->value('discount_code_id');
        $this->assertSame([10], $list(['discount_code_id' => $id, 'product_id' => $cap->id])->viewData('orders')->pluck('id')->all());
        foreach (['product_id' => Product::firstWhere('demo_key', 'robe')->id, 'status' => 'sent', 'number' => '11', 'customer' => 'سند',
            'phone' => '1002', 'code' => 'GRAD10', 'search' => '#11'] as $key => $value) {
            $list([$key => $value] + $filters)->assertSee('لا توجد طلبات مطابقة.')->assertViewHas('hasFilters', true);
        }

        $pages = $list(['code' => '26', 'per_page' => 10])->viewData('orders');
        $this->assertSame(11, $pages->total());
        $this->assertCount(10, $pages);
        $this->get($pages->nextPageUrl())->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [10]);
        $this->assertSame(25, $list(['per_page' => 10000])->viewData('orders')->perPage());
    }

    public function test_workshop_phone_and_code_filters_respect_staff_access(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        DB::table('workshop_orders')->where('id', 6)->update(['phone' => '+962 79-123-4567']);
        DB::table('workshop_orders')->where('id', 7)->update(['phone' => '0781234567']);
        $results = fn ($filters, $ids) => $this->get(route('workshop.orders', $filters))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === $ids);

        $results(['phone' => '٠٧٩١٢٣٤٥٦٧'], [6]);
        $results(['phone' => '+962 78 123 4567'], [7]);
        $results(['phone' => '1234567'], [7, 6]);
        $results(['phone' => '%'], []);
        $results(['code' => '_'], []);
        $this->actingAs(User::firstWhere('email', 'collect1@workshop.test'));
        $results(['customer' => 'مريم'], [6])->assertDontSee('+962 79-123-4567');
        $results(['phone' => '1234567'], []);
        $results(['search' => '0791234567'], []);
        $this->actingAs(User::firstWhere('email', 'sales1@workshop.test'));
        $results(['phone' => '1234567'], [7]);
        $results(['code' => 'GRAD10'], [23])->assertViewHas('codes', fn ($codes) => $codes->all() === ['GRAD10']);
        $results(['code' => 'JU26'], []);
        $this->actingAs(User::firstWhere('email', 'delivery1@workshop.test'));
        $results(['phone' => '1234567', 'status' => 'collect'], [6])->assertSee('+962 79-123-4567');
    }

    public function test_workshop_order_creator_and_date_range_include_the_entire_last_day(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        $sales = User::firstWhere('email', 'sales1@workshop.test');
        $other = User::firstWhere('email', 'sales2@workshop.test');
        DB::table('workshop_orders')->update(['created_at' => '2026-12-01 23:59:59']);
        DB::table('workshop_orders')->whereIn('id', [1, 2, 10])->update(['created_at' => '2026-12-02 00:00:00']);
        DB::table('workshop_orders')->where('id', 3)->update(['created_at' => '2026-12-03 23:59:59']);
        DB::table('workshop_orders')->where('id', 5)->update(['created_at' => '2026-12-04 00:00:00']);
        $results = fn ($filters, $ids) => $this->get(route('workshop.orders', $filters))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === $ids);
        $range = ['date_from' => '2026-12-02', 'date_to' => '2026-12-03'];
        $results($range + ['created_by' => $sales->id], [3, 1])->assertSee(route('workshop.orders.export'))
            ->assertSee('name="date_from"', false)->assertSee('name="date_to"', false)->assertSee('name="created_by"', false);
        $results($range + ['created_by' => 'web'], [10]);
        $results(['date_from' => '2026-12-03'], [5, 3]);
        $results(['date_to' => '2026-12-03', 'number' => 5], []);
        $results(['date_to' => '2026-12-02'] + $range, [10, 2, 1]);
        $this->actingAs($sales);
        $results($range, [3, 1])->assertViewHas('creators', fn ($rows) => $rows->pluck('created_by')->all() === [$sales->id]);
        $results(['created_by' => $other->id], []);
        $results(['created_by' => 'web'], []);
        foreach (['workshop.orders', 'workshop.orders.export'] as $route) {
            $this->get(route($route, ['date_to' => '2026-12-01'] + $range))
                ->assertSessionHasErrorsIn('orderFilters', 'date_to');
            $this->getJson(route($route, ['created_by' => 'invalid', 'date_from' => '2026-02-30']))
                ->assertUnprocessable()->assertJsonValidationErrors(['created_by', 'date_from']);
        }
    }

    private function exportedOrders(array $filters): Worksheet
    {
        $response = $this->get(route('workshop.orders.export', $filters))->assertOk()->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            unlink($path);
        }
    }

    public function test_workshop_excel_matches_the_filtered_list_across_pages_and_preserves_cell_types(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        DB::table('workshop_orders')->update(['created_at' => '2026-12-10 23:59:59']);
        DB::table('workshop_orders')->where('id', 10)->update(['customer' => '=1+2']);
        DB::table('workshop_orders')->where('id', 11)->update(['created_at' => '2026-12-11 00:00:00']);
        $filters = ['date_from' => '2026-12-10', 'date_to' => '2026-12-10', 'created_by' => 'web',
            'per_page' => 10, 'page' => 2];
        $page = $this->get(route('workshop.orders', $filters))->assertOk()->viewData('orders');
        $this->assertSame(12, $page->total());
        $this->assertCount(2, $page);
        $sheet = $this->exportedOrders($filters);
        $this->assertSame(13, $sheet->getHighestRow());
        $this->assertSame([...range(22, 12), 10], array_column($sheet->rangeToArray('A2:A13', null, false, false), 0));
        $this->assertSame('رقم الطلب', $sheet->getCell('A1')->getValue());
        $this->assertSame('=1+2', $sheet->getCell('C13')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C13')->getDataType());
        $this->assertSame('0000001001', $sheet->getCell('D13')->getValue());
        $this->assertSame('المتجر الإلكتروني', $sheet->getCell('E13')->getValue());
        $this->assertSame('الوشاح، الطاقية', $sheet->getCell('F13')->getValue());
        $this->assertSame(2, $sheet->getCell('G13')->getValue());
        $this->assertSame(0, $sheet->getCell('I13')->getValue());

        $single = $this->exportedOrders(['code' => 'petra', 'status' => 'dispatch', 'customer' => 'ندي',
            'product_id' => Product::firstWhere('demo_key', 'robe')->id, 'phone' => '1004', 'number' => '#١٣'] + $filters);
        $this->assertSame(2, $single->getHighestRow());
        $this->assertSame(13, $single->getCell('A2')->getValue());
        $this->assertSame('جاهز للتوصيل', $single->getCell('J2')->getValue());
        $this->assertSame('PETRA26', $single->getCell('K2')->getValue());
        $this->assertEquals([15, 3, 12], $single->rangeToArray('M2:O2', null, false, false)[0]);
        $this->assertStringContainsString('البتراء', $single->getCell('P2')->getValue());
    }

    public function test_workshop_excel_enforces_order_and_contact_visibility(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $sales = User::firstWhere('email', 'sales1@workshop.test');
        $this->actingAs($sales);
        $this->assertSame(1, $this->exportedOrders(['number' => 6])->getHighestRow());
        $sheet = $this->exportedOrders(['number' => 7, 'created_by' => $sales->id]);
        $this->assertSame($sales->name, $sheet->getCell('E2')->getValue());
        $this->assertSame(DB::table('workshop_orders')->where('id', 7)->value('phone'), $sheet->getCell('D2')->getValue());
        $this->assertNull($sheet->getCell('O2')->getValue());
        $this->actingAs(User::firstWhere('email', 'collect1@workshop.test'));
        $sheet = $this->exportedOrders(['number' => 7]);
        $this->assertSame(7, $sheet->getCell('A2')->getValue());
        $this->assertNull($sheet->getCell('D2')->getValue());
        $this->assertNull($sheet->getCell('P2')->getValue());
        $this->actingAs(User::firstWhere('email', 'cut1@workshop.test'))
            ->get(route('workshop.orders.export'))->assertForbidden();
    }

    public function test_admin_can_browse_staff_by_department_without_exposing_the_admin_menu_to_staff(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $sew = User::firstWhere('email', 'sew1@workshop.test');
        $this->actingAs($this->admin)->get(route('workshop.staff', ['department' => 'stage-'.$this->stages['DEMO-SEW']]))
            ->assertOk()->assertSee($sew->name)->assertDontSee('عمر القص')
            ->assertSee(route('workshop.staff', ['user' => $sew->id]))
            ->assertSee(route('workshop.statement', ['user' => $sew->id]));
        $this->get(route('workshop.staff', ['department' => 'sales']))->assertOk()
            ->assertViewHas('staff', fn ($staff) => $staff->count() === 2 && $staff->every(fn ($employee) => $employee->sales));
        $this->get(route('workshop.staff', ['search' => 'sew1@']))->assertOk()
            ->assertViewHas('staff', fn ($staff) => $staff->keys()->all() === [$sew->id]);
        $this->actingAs($sew)->get(route('workshop.index', ['view' => 'approvals']))->assertOk()
            ->assertViewHas('view', 'employee')->assertSee('القطع المطلوبة منك')
            ->assertDontSee(route('workshop.staff'))->assertDontSee(route('workshop.orders'))
            ->assertDontSee('href="'.route('admin.dashboard').'"', false)->assertDontSee('اعتماد الإنجازات')->assertDontSee('تبديل اللوحة');
        $this->get(route('inventory-sashes.dashboard'))->assertForbidden();
    }

    private const CHECKOUT = '/api/v1/sashes/graduation-wear';

    private function checkoutDirectory(bool $empty = false): void
    {
        Http::preventStrayRequests();
        config(['services.logestechs.email' => 'demo@example.invalid', 'services.logestechs.password' => 'test']);
        foreach (['governorates' => 'country_id', 'cities' => 'governorate_id', 'areas' => 'city_id'] as $table => $parent) {
            Schema::create($table, function (Blueprint $t) use ($parent) {
                $t->id();
                $t->unsignedBigInteger($parent)->nullable();
                $t->string('name_en')->nullable();
                $t->timestamps();
                $t->unsignedInteger('logestechs_id');
                $t->string('name_ar');
                $t->boolean('is_active')->default(true);
            });
            if (! $empty) {
                DB::table($table)->insert([$parent => 1, 'logestechs_id' => 123, 'name_ar' => $table]);
            }
        }
        Schema::create('discount_codes', function (Blueprint $t) {
            $t->id();
            foreach (['discount_code', 'code_name', 'discount_type', 'user_phone_number', 'delivery_number_two'] as $field) {
                $t->string($field)->nullable();
            }
            foreach (['plan_id', 'governorate_id', 'city_id', 'area_id', 'university_id'] as $field) {
                $t->unsignedBigInteger($field)->nullable();
            }
            $t->decimal('discount_value', 10, 2)->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('is_group')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unsignedBigInteger('discount_code_id');
            $t->string('status')->nullable();
            $t->softDeletes();
        });
        (require database_path('migrations/2026_02_19_205151_create_plans_table.php'))->up();
        Schema::table('plans', function (Blueprint $t) {
            $t->integer('min_orders')->nullable();
            $t->integer('max_orders')->nullable();
            $t->json('tiers')->nullable();
        });
        foreach (['2024_11_22_113117_create_universities_table', '2024_12_06_124951_add_governorate_name_to_universities_table',
            '2026_05_02_220749_add_location_to_universities_table', '2024_12_07_200311_create_diplomas_table',
            '2026_10_31_150000_add_location_to_diplomas_table'] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        if ($empty) {
            foreach (['2024_11_22_113225_create_majors_table', '2026_12_12_000000_add_expected_order_count_to_discount_codes',
                '2026_12_17_030000_mark_workshop_training_codes'] as $migration) {
                (require database_path("migrations/$migration.php"))->up();
            }

            return;
        }
        Plan::create(['title' => 'طلبان فأكثر', 'min_orders' => 2, 'discount_price' => 2]);
        DiscountCode::create(['discount_code' => 'GRAD', 'code_name' => 'فوج التخرج', 'is_group' => true,
            'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'plan_id' => 1, 'user_phone_number' => '0790000001']);
        DiscountCode::create(['discount_code' => 'SAVE', 'discount_type' => 'percentage', 'discount_value' => 10]);
    }

    public function test_discount_lists_use_workshop_orders_and_stay_in_the_admin_workspace(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->get(route('workshop.discount-codes.index'))->assertOk()->assertSee('الخصومات')
            ->assertSee(route('workshop.plans.index'))->assertSee('id="discount-filters"', false);
        $this->seed(WorkshopDemoSeeder::class);
        $code = DiscountCode::firstWhere('discount_code', 'PETRA26');
        DB::table('orders')->insert(['discount_code_id' => $code->id]);

        $list = $this->get(route('workshop.discount-codes.index'))->assertOk()
            ->assertSee('GRAD10')->assertSee('PETRA26')->assertSee('بانتظار تثبيت السعر')
            ->assertSee(route('workshop.discount-codes.create'))->assertSee(route('workshop.discount-codes.edit', $code))
            ->assertSee(route('workshop.group', $code))->assertSee(route('workshop.orders', ['discount_code_id' => $code->id]))
            ->assertDontSee(route('discount-codes.edit', $code))->assertDontSee(route('discount-codes.group', $code));
        $this->assertEquals(3, $list->viewData('details')[$code->id]['group_count']);
        $this->assertEquals(3, $list->viewData('details')[$code->id]['group_discount']);
        $this->assertEquals(0, $list->viewData('discountCodes')->find($code->id)->pending_group_orders_count);
        $this->get(route('workshop.plans.index'))->assertOk()->assertSee('name="count"', false)
            ->assertSee(route('workshop.plans.create'))->assertSee(route('workshop.plans.edit', $code->plan_id));
        $this->delete(route('workshop.discount-codes.destroy', $code))->assertUnprocessable();
        $this->delete(route('workshop.plans.destroy', $code->plan_id))->assertUnprocessable();

        $this->actingAs($this->worker)->get(route('workshop.discount-codes.index'))->assertForbidden();
        $this->get(route('workshop.plans.index'))->assertForbidden();
        $this->post(route('workshop.discount-codes.store'))->assertForbidden();
        $this->delete(route('workshop.plans.destroy', $code->plan_id))->assertForbidden();
    }

    public function test_workshop_admin_can_manage_codes_and_plans_without_leaving_the_workshop(): void
    {
        $this->checkoutDirectory(empty: true);
        $plans = route('workshop.plans.index');
        $codes = route('workshop.discount-codes.index');
        $this->get(route('workshop.plans.create'))->assertOk()->assertSee(route('workshop.plans.store'));
        $plan = ['title' => 'دفعة 2026', 'book_price' => 12, 'features' => ['تغليف'], 'min_orders' => 3, 'max_orders' => 5, 'discount_price' => 2];
        $this->post(route('workshop.plans.store'), $plan)->assertRedirect($plans);
        $id = Plan::firstOrFail()->id;
        $this->get(route('workshop.plans.edit', $id))->assertOk()->assertSee(route('workshop.plans.update', $id))->assertSee('تغليف');
        $this->post(route('workshop.plans.store'), ['min_orders' => 5] + $plan)->assertSessionHasErrors('min_orders');
        $this->put(route('workshop.plans.update', $id), ['discount_price' => 3] + $plan)->assertRedirect($plans);
        $this->assertEquals(3, Plan::findOrFail($id)->discount_price);

        $this->get(route('workshop.discount-codes.create'))->assertOk()->assertSee(route('workshop.discount-codes.store'));
        $individual = ['discount_code' => 'OFF10', 'is_group' => '0', 'discount_type' => 'percentage',
            'discount_value' => 10, 'is_active' => '1', 'starts_on' => '2026-02-01', 'ends_on' => '2026-02-28'];
        $this->post(route('workshop.discount-codes.store'), ['ends_on' => '2026-01-01'] + $individual)->assertSessionHasErrors('ends_on');
        $this->post(route('workshop.discount-codes.store'), $individual)->assertRedirect($codes);
        $code = DiscountCode::firstWhere('discount_code', 'OFF10');
        $this->get(route('workshop.discount-codes.edit', $code))->assertOk()->assertSee(route('workshop.discount-codes.update', $code));
        $this->put(route('workshop.discount-codes.update', $code), ['discount_type' => 'byJd', 'is_active' => '0'] + $individual)
            ->assertRedirect($codes);
        $this->assertSame('inactive', $code->fresh()->availabilityStatus());
        $this->assertSame('byJd', $code->fresh()->discount_type);
        $this->delete(route('workshop.discount-codes.destroy', $code))->assertRedirect($codes);

        $uni = DB::table('universities')->insertGetId(['name' => 'جامعة تجريبية']);
        $group = ['discount_code' => 'GROUP26', 'is_group' => '1', 'plan_id' => $id, 'expected_order_count' => 6,
            'user_phone_number' => '0790000000', 'delivery_target' => 'university', 'governorate_id' => 999];
        $this->post(route('workshop.discount-codes.store'), $group)->assertSessionHasErrors('university_id');
        $this->post(route('workshop.discount-codes.store'), ['university_id' => $uni] + $group)->assertRedirect($codes);
        $code = DiscountCode::firstWhere('discount_code', 'GROUP26');
        $this->assertSame(6, $code->expected_order_count);
        $this->assertNull($code->governorate_id);
        $this->assertSame($uni, $code->university_id);
        $this->delete(route('workshop.discount-codes.destroy', $code))->assertRedirect($codes);
        $this->delete(route('workshop.plans.destroy', $id))->assertRedirect($plans);
        $this->assertDatabaseCount('plans', 0);
    }

    public function test_plan_edits_record_workshop_price_changes_only_for_unapproved_orders(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        $locked = DiscountCode::firstWhere('discount_code', 'PETRA26');
        $pending = DiscountCode::firstWhere('discount_code', 'JU26');
        $rows = fn ($code) => DB::table('workshop_orders')->where('discount_code_id', $code->id)->pluck('discount_cents', 'id');
        $before = $rows($locked);
        $this->get(route('workshop.group', $locked))->assertOk()->assertSee('تثبيت أسعار الدفعة')->assertSee('مثبّت');
        foreach (Plan::whereIn('min_orders', [2, 3])->get() as $plan) {
            $this->put(route('workshop.plans.update', $plan), ['discount_price' => 0.5] + $plan->toArray())
                ->assertSessionHasNoErrors()->assertRedirect(route('workshop.plans.index'));
        }
        $this->assertEquals($before, $rows($locked));
        $this->assertSame([50, 50], $rows($pending)->values()->all());
        $review = $this->get(route('workshop.group', $pending))->assertOk()
            ->assertSee('آخر تغييرات الأسعار')->assertSee('المجموع المطلوب')->assertSee('مبدئي');
        $changes = json_decode($review->viewData('events')->first()->changes, true);
        $this->assertEqualsCanonicalizing($rows($pending)->keys()->all(), array_keys($changes));
        foreach ($changes as $change) {
            $this->assertSame(50, $change['after'] - $change['before']);
        }
    }

    public function test_demo_checkout_upgrades_existing_training_and_never_sends_live_parcels(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $before = DB::table('workshop_orders')->orderBy('id')->get();
        $this->checkoutDirectory(empty: true);
        DB::table('universities')->insert(['name' => 'الجامعة الأردنية']);
        $this->seed(WorkshopDemoSeeder::class);
        $this->assertEquals($before, DB::table('workshop_orders')->orderBy('id')->limit(9)->get());
        $this->assertDatabaseCount('workshop_orders', 23);
        $this->assertDatabaseCount('universities', 7);
        $this->assertDatabaseCount('discount_codes', 5);
        $this->assertDatabaseCount('plans', 3);
        $this->assertDatabaseCount('workshop_shipments', 1);
        $this->assertSame(7, DB::table('universities')->whereNotNull('area_id')->count());
        $orders = fn ($code) => DB::table('workshop_orders')->where('coupon', $code)->orderBy('id')->get();
        foreach (['JU26' => [2, 100, 6254], 'PETRA26' => [3, 300, 6185], 'HOME26' => [6, 500, 6209]] as $code => [$count, $discount, $village]) {
            $group = $orders($code);
            $this->assertCount($count, $group);
            $this->assertTrue($group->every(fn ($o) => $o->is_group && $o->discount_cents === $discount
                && $o->created_by === null && json_decode($o->destination)->village === $village));
            $this->get(route('workshop.group', $group->first()->discount_code_id))->assertOk()->assertSee('مجموعة تدريب')->assertDontSee('تعديل عنوان الجامعة');
        }
        $this->getJson(self::CHECKOUT.'/discount?code=ju26')->assertOk()->assertJson(['orders' => 2, 'discount_value' => 3]);
        $home = $orders('GRAD10');
        $this->assertEquals([150, 130], $home->pluck('discount_cents')->all());
        $this->assertStringContainsString('الصويفية', $home->first()->address);
        $this->assertStringContainsString('الصريح', $home->last()->address);
        $this->assertEquals(750, $home->last()->commission_fils);
        $this->assertDatabaseHas('workshop_orders', ['coupon' => 'SAVE2', 'discount_cents' => 200]);
        $this->assertStringContainsString('جامعة جرش', $orders('SAVE2')->first()->address);
        $petra = $orders('PETRA26')->first();
        $this->assertNotNull($petra->shipment_id);
        $this->get(route('workshop.order', $petra->id))->assertOk()->assertSee('تجربة توصيل الدفعة كاملة');
        foreach ([$petra, $home->first()] as $ready) {
            $this->post(route('workshop.dispatch', $ready->id))->assertSessionHasNoErrors();
        }
        $this->assertCount(3, $orders('PETRA26')->whereNotNull('dispatched_at')->whereNull('logestechs_order_id'));
        $this->assertNotNull($orders('GRAD10')->first()->dispatched_at);
        $this->get(route('workshop.group', $petra->discount_code_id))->assertOk()->assertSee('خرجت للتوصيل التجريبي');
        $this->postJson(self::CHECKOUT.'/orders', ['code' => 'JU26'] + $this->webOrder(400))->assertCreated();
        $this->assertTrue($orders('JU26')->every(fn ($o) => $o->discount_cents === 300 && json_decode($o->destination)->training));
        $this->seed(WorkshopDemoSeeder::class);
        $this->assertDatabaseCount('workshop_orders', 24);
        $this->assertDatabaseCount('workshop_shipments', 1);
        $this->assertDatabaseCount('discount_codes', 5);
        Http::assertNothingSent();
    }

    public function test_demo_checkout_on_fresh_workshop_preserves_custom_pricing_and_locations(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(DeliveryLocationSeeder::class);
        $area = DB::table('areas')->where('logestechs_id', 6253)->first();
        $town = DB::table('cities')->find($area->city_id);
        DB::table('universities')->insert(['name' => 'الجامعة الأردنية', 'governorate_id' => $town->governorate_id,
            'city_id' => $town->id, 'area_id' => $area->id]);
        Plan::create(['title' => 'خطة المحل', 'min_orders' => 2, 'discount_price' => 1.25]);
        $this->seed(WorkshopDemoSeeder::class);
        $this->assertDatabaseCount('plans', 1);
        $this->assertDatabaseCount('workshop_orders', 23);
        $this->assertDatabaseCount('universities', 7);
        $this->assertDatabaseHas('universities', ['name' => 'الجامعة الأردنية', 'area_id' => $area->id]);
        $this->assertDatabaseHas('workshop_orders', ['coupon' => 'PETRA26', 'discount_cents' => 125]);
        $this->assertDatabaseHas('workshop_orders', ['coupon' => 'HOME26', 'discount_cents' => 125]);
        $this->get(route('workshop.groups'))->assertOk()->assertSee('PETRA26')->assertSee('GRAD10');
        Http::assertNothingSent();
    }

    public function test_demo_checkout_does_not_claim_a_shop_code(): void
    {
        $this->checkoutDirectory(empty: true);
        DiscountCode::create(['discount_code' => 'grad10', 'discount_type' => 'percentage', 'discount_value' => 15]);
        try {
            $this->seed(WorkshopDemoSeeder::class);
            $this->fail('Expected the occupied code to stop the transaction.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('GRAD10', $error->getMessage());
        }
        $this->assertDatabaseCount('discount_codes', 1);
        $this->assertDatabaseHas('discount_codes', ['discount_code' => 'grad10', 'discount_value' => 15, 'is_workshop_demo' => false]);
        $this->assertDatabaseCount('workshop_orders', 0);
        $this->assertDatabaseCount('workshop_shipments', 0);
        $this->assertDatabaseCount('universities', 0);
        Http::assertNothingSent();
    }

    private function webOrder(int $expected = 700): array
    {
        return ['submission' => (string) Str::uuid(), 'full_name' => 'خريج تجريبي', 'phone' => '+962790000000',
            'payment_method' => 'cod', 'delivery_target' => 'group', 'code' => 'GRAD', 'expected_cents' => $expected,
            'lines' => [$this->spec + ['quantity' => 1]]];
    }

    public function test_wear_checkout_and_tracking_are_scoped_to_the_signed_in_customer_not_the_recipient(): void
    {
        $this->checkoutDirectory();
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        $owner = Customer::create(['name' => 'المشتري', 'phone' => '0791111111', 'password' => bcrypt('password')]);
        $recipient = Customer::create(['name' => 'المستلم', 'phone' => '0790000000', 'password' => bcrypt('password')]);
        $login = function (?Customer $customer) {
            \Illuminate\Support\Facades\Auth::forgetGuards();
            $this->withHeader('Authorization', $customer ? 'Bearer '.$customer->createToken('customer')->plainTextToken : 'Bearer expired');
        };
        $checkout = self::CHECKOUT.'/orders';
        $api = '/api/v1/customer/orders';
        $input = $this->webOrder() + ['customer_id' => $recipient->id];
        $login(null);
        $this->postJson($checkout, $input)->assertUnauthorized();
        $this->assertDatabaseCount('workshop_orders', 0);
        $login($owner);
        $result = $this->postJson($checkout, $input)->assertCreated();
        $id = $result->json('order_id');
        $ref = 'wear-'.$id;
        $result->assertJsonPath('account_ref', $ref);
        $this->assertDatabaseHas('workshop_orders', ['id' => $id, 'customer_id' => $owner->id]);
        $this->postJson($checkout, $input)->assertCreated()->assertJsonPath('order_id', $id);
        $this->assertDatabaseCount('workshop_orders', 1);
        $this->getJson($api)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.ref', $ref)
            ->assertJsonPath('data.0.product', $this->sash->name)->assertJsonPath('data.0.total', 7)
            ->assertJsonPath('data.0.group_pricing.locked', false)->assertJsonMissingPath('data.0.details');
        $this->getJson("$api/$ref")->assertOk()->assertJsonPath('order.details.items.0.name', $this->sash->name)
            ->assertJsonPath('order.details.delivery_target', 'group')->assertJsonPath('order.details.address', null)
            ->assertJsonMissingPath('order.destination')->assertJsonMissingPath('order.submission')
            ->assertJsonMissingPath('order.details.items.0.details')->assertJsonMissingPath('order.commission_fils');
        $this->getJson("$api/$ref/invoice")->assertNotFound();
        $login($recipient);
        $this->getJson($api)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$api/$ref")->assertNotFound();
        $this->postJson($checkout, $input)->assertForbidden();
        $this->assertDatabaseHas('workshop_orders', ['id' => $id, 'customer_id' => $owner->id]);
    }

    public function test_guest_wear_checkout_does_not_assign_ownership_by_phone_or_an_input_id(): void
    {
        $this->checkoutDirectory();
        $customer = Customer::create(['name' => 'خريج تجريبي', 'phone' => '0790000000', 'password' => bcrypt('password')]);
        $result = $this->postJson(self::CHECKOUT.'/orders', $this->webOrder() + ['customer_id' => $customer->id]);
        $result->assertCreated()->assertJsonPath('account_ref', null);
        $this->assertDatabaseHas('workshop_orders', ['id' => $result->json('order_id'), 'customer_id' => null]);
    }

    public function test_shipment_dialog_contains_only_approved_members_and_uses_frozen_prices_and_address(): void
    {
        $this->checkoutDirectory(empty: true);
        $this->seed(WorkshopDemoSeeder::class);
        $orders = DB::table('workshop_orders')->where('coupon', 'PETRA26')->orderBy('id')->get();
        $first = $orders->first();
        $url = route('workshop.shipment', $first->shipment_id);
        $this->get(route('workshop.orders', ['number' => $first->id]))->assertOk()->assertSee($url);
        $this->get(route('workshop.order', $first->id))->assertOk()->assertSee($url);
        $this->get(route('workshop.group', $first->discount_code_id))->assertOk()->assertSee($url);
        $this->assertSame(1, substr_count($this->get(route('workshop.orders'))->getContent(), 'id="wsShipmentModal"'));

        // A later student, a changed address and a different plan cannot change this shipment.
        $this->postJson(self::CHECKOUT.'/orders', ['code' => 'PETRA26'] + $this->webOrder(400))->assertCreated();
        DB::table('universities')->where('name', 'جامعة البتراء')->update(['name' => 'عنوان آخر']);
        Plan::query()->update(['discount_price' => 1]);
        $this->getJson($url)->assertOk()->assertExactJson([
            'code' => 'PETRA26', 'address' => $first->address, 'total_cents' => 3600,
            'orders' => $orders->map(fn ($o) => ['id' => $o->id, 'name' => $o->customer, 'amount_cents' => 1200,
                'url' => route('workshop.order', $o->id)])->all(),
        ]);
        $this->getJson(route('workshop.shipment', 999))->assertNotFound();

        foreach (['follow1', 'delivery1'] as $key) {
            $this->actingAs(User::firstWhere('email', $key.'@workshop.test'))->getJson($url)->assertOk();
        }
        foreach (['sales1', 'collect1', 'lead', 'cut1'] as $key) {
            $this->actingAs(User::firstWhere('email', $key.'@workshop.test'))->getJson($url)->assertForbidden();
        }
        $this->actingAs(User::firstWhere('email', 'collect1@workshop.test'))
            ->get(route('workshop.orders'))->assertOk()->assertDontSee($url);
        Http::assertNothingSent();
    }

    public function test_workshop_discount_dialog_counts_clothing_orders_and_preserves_the_approved_price(): void
    {
        $this->checkoutDirectory();
        DB::table('orders')->insert(['discount_code_id' => 1]);
        Plan::first()->update(['title' => 'طلبان', 'max_orders' => 2]);
        $next = Plan::create(['title' => 'ثلاثة فأكثر', 'min_orders' => 3, 'discount_price' => 3]);
        DiscountCode::first()->update(['plan_id' => $next->id]);
        $api = self::CHECKOUT.'/orders';
        $this->postJson($api, $this->webOrder())->assertCreated();
        $this->postJson($api, $this->webOrder(500))->assertCreated();
        $page = $this->get(route('workshop.orders', ['number' => 1]))->assertOk()->assertSee('data-order-discount-cell', false);
        $badges = $page->viewData('discountsByOrder');
        $this->assertSame([1], array_keys($badges));
        $this->assertEquals(2, $badges[1]['group_count']);
        $this->assertSame('طلبان', $badges[1]['group_plans']['current']['title']);
        $this->assertSame(1, $badges[1]['group_plans']['next']['remaining']);
        $this->assertSame('pending', $badges[1]['group_plans']['linked']['status']);
        $this->assertFalse($badges[1]['locked']);

        $group = $this->get(route('workshop.group', 1))->assertOk();
        $this->assertEquals(2, $group->viewData('codeDetails')['summary']['count']);
        $this->post(route('workshop.group.approve', 1), ['revision' => $group->viewData('revision')])->assertSessionHasNoErrors();
        $this->postJson($api, $this->webOrder(400))->assertCreated();
        $locked = $this->get(route('workshop.order', 1))->assertOk()->viewData('discount');
        $this->assertTrue($locked['locked']);
        $this->assertSame('ثلاثة فأكثر', $locked['group_plans']['current']['title']);
        $this->assertEquals([7, 2, 5], [$locked['original_price'], $locked['discount_amount'], $locked['applied_price']]);

        $this->postJson($api, ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1,
            'area_id' => 1, 'code' => 'SAVE'] + $this->webOrder(630))->assertCreated();
        $list = $this->get(route('workshop.orders'))->assertOk();
        $this->assertSame(1, substr_count($list->getContent(), 'id="orderDiscountModal"'));
        $individual = $list->viewData('discountsByOrder')[4];
        $this->assertNull($individual['group_plans']);
        $this->assertEquals([7, 0.7, 6.3], [$individual['original_price'], $individual['discount_amount'], $individual['applied_price']]);
    }

    public function test_web_checkout_reprices_pending_students_and_ships_the_approved_batch_once(): void
    {
        $this->checkoutDirectory();
        $api = self::CHECKOUT.'/orders';
        $first = $this->webOrder();
        $this->getJson(self::CHECKOUT.'/discount?code=grad')->assertOk()->assertJson(['discount_value' => 0, 'is_group' => true])
            ->assertJsonMissingPath('user_phone_number');
        $this->postJson($api, $first)->assertCreated()->assertJson(['order_id' => 1, 'total_cents' => 700]);
        $this->postJson($api, $first)->assertCreated()->assertJson(['order_id' => 1]);
        $this->assertDatabaseCount('workshop_orders', 1);
        $this->assertDatabaseHas('workshop_orders', ['created_by' => null, 'commission_fils' => 0, 'discount_cents' => 0]);
        $this->getJson(self::CHECKOUT.'/discount?code=GRAD')->assertOk()->assertJson(['discount_value' => 2, 'orders' => 1]);
        $this->actingAs($this->worker)->get(route('workshop.groups'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('workshop.groups'))->assertOk()->assertSee('GRAD');
        $review = fn () => $this->get(route('workshop.group', 1))->assertOk()->viewData('revision');
        $stale = $review();
        $this->postJson($api, $this->webOrder(700))->assertJsonValidationErrors('expected_cents');
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'discount_cents' => 0]);
        $this->postJson($api, ['full_name' => 'طالبة ثانية', 'phone' => '+962790000002'] + $this->webOrder(500))
            ->assertCreated()->assertJson(['total_cents' => 500]);
        $this->assertSame([200, 200], DB::table('workshop_orders')->pluck('discount_cents')->all());
        $this->assertSame(2, app(WorkshopStock::class)->needs()[0]['missing']);
        $this->post(route('workshop.group.approve', 1), ['revision' => $stale])->assertSessionHasErrors();
        $this->post(route('workshop.dispatch', 1))->assertSessionHasErrors();
        $this->post(route('workshop.group.approve', 1), ['revision' => $review()])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_shipments', 1);
        $this->postJson($api, $this->webOrder(500))->assertCreated();
        app(GroupPricing::class)->changeLadder(fn () => Plan::whereKey(1)->update(['discount_price' => 3]));
        $this->assertSame([200, 200, 300], DB::table('workshop_orders')->orderBy('id')->pluck('discount_cents')->all());
        $this->assertDatabaseHas('workshop_orders', ['id' => 3, 'shipment_id' => null]);

        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'salary']);
        $batch = $this->start(2);
        foreach (['DEMO-CUT', 'DEMO-SEW'] as $stage) {
            $this->approve($this->report($batch, $this->stages[$stage], 2, $this->worker));
        }
        foreach ([1, 2] as $id) {
            foreach (['DEMO-PLAN', 'DEMO-EMBROIDERY', 'DEMO-PACK'] as $stage) {
                $task = ['batch_id' => $batch, 'stage_id' => $this->stages[$stage], 'quantity' => 1,
                    'unit_id' => $id, 'worker_id' => $this->worker->id];
                $this->post(route('workshop.assign'), $task)->assertSessionHasNoErrors();
                $this->approve($this->report($batch, $task['stage_id'], 1, $this->worker, $id));
            }
            $this->post(route('workshop.pick', [$id, $id]))->assertSessionHasNoErrors();
            if ($id === 1) {
                $this->get(route('workshop.orders', ['status' => 'dispatch']))->assertOk()->assertDontSee('خريج تجريبي');
                $this->post(route('workshop.dispatch', 1))->assertSessionHasErrors();
                Http::assertNothingSent();
            }
        }
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('إرسال الدفعة كاملة')->assertSee('10.00');
        Http::fakeSequence()->pushStatus(500)->push(['id' => 875])->push(['url' => 'https://example.org/test.pdf']);
        $this->post(route('workshop.dispatch', 2))->assertSessionHasErrors();
        $this->assertSame(0, DB::table('workshop_orders')->whereNotNull('dispatched_at')->count());
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        $this->post(route('workshop.dispatch', 2))->assertSessionHasErrors();
        $this->assertSame(2, DB::table('workshop_orders')->where('logestechs_order_id', '875')->count());
        $this->assertDatabaseHas('workshop_orders', ['id' => 3, 'dispatched_at' => null]);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['pkg']['quantity'] === 2 && $request['pkg']['cod'] == 10
            && $request['pkg']['receiverPhone'] === '0790000001' && $request['pkg']['invoiceNumber'] === 'WS-G-1'
            && $request['destinationAddress']['villageId'] === 123);
        $this->post(route('workshop.waybill', 2))->assertRedirect('https://example.org/test.pdf');
        $this->get(route('workshop.group', 1))->assertOk()->assertSee('875');
    }

    public function test_storefront_recomputes_prices_and_keeps_personalization_private(): void
    {
        $this->checkoutDirectory();
        $api = self::CHECKOUT.'/orders';
        $input = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'code' => 'SAVE'] + $this->webOrder(630);
        $this->postJson($api, ['payment_method' => 'card'] + $input)->assertJsonValidationErrors('payment_method');
        $this->postJson($api, ['city_id' => 45] + $input)->assertJsonValidationErrors('city_id');
        $this->postJson($api, ['code' => 'invalid'] + $input)->assertJsonValidationErrors('code');
        $this->postJson($api, ['expected_cents' => 1, 'discount_value' => 699] + $input)->assertJsonValidationErrors('expected_cents');
        $this->assertDatabaseCount('workshop_orders', 0);
        $question = $this->sash->detailedQuestions->firstWhere('answer_type', 'image');
        $input['lines'][0]['images'][$question->id] = UploadedFile::fake()->createWithContent('logo.png',
            file_get_contents(public_path('assets/images/logo/logo.png')));
        $this->post($api, $input, ['Accept' => 'application/json'])->assertCreated()->assertJson(['total_cents' => 630]);
        $this->assertDatabaseHas('workshop_orders', ['discount_cents' => 70, 'subtotal_cents' => 700, 'is_group' => false]);
        $link = route('workshop.file', [1, 'image' => 0]);
        $this->actingAs($this->worker)->get($link)->assertForbidden();
        $this->actingAs($this->admin)->get($link)->assertOk();
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('المتجر الإلكتروني')->assertSee('6.30');
        $this->post(route('discount-codes.destroy', 2), ['_method' => 'delete'])->assertStatus(422);
        $batch = $this->start(1);
        DB::table('workshop_units')->where('batch_id', $batch)->update(['line_id' => 1, 'stage_id' => null, 'picked_at' => now()]);
        Http::fakeSequence()->push(['message' => 'موجود مسبقا'], 403)->push(['data' => [
            ['invoiceNumber' => 'ORD-1', 'id' => 23], ['invoiceNumber' => 'WS-1', 'id' => 24],
        ]]);
        $this->post(route('workshop.dispatch', 1))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['pkg']['cod'] == 6.30
            && $request['pkg']['receiverPhone'] === '+962790000000' && $request['pkg']['quantity'] === 1);
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'logestechs_order_id' => '24']);
    }

    public function test_unmapped_group_campus_accepts_orders_but_requires_a_valid_link_before_approval(): void
    {
        $this->checkoutDirectory();
        DB::table('universities')->insert(['name' => 'جامعة تجريبية']);
        DiscountCode::whereKey(1)->update(['university_id' => 1, 'governorate_id' => null, 'city_id' => null, 'area_id' => null]);
        $this->getJson(self::CHECKOUT.'/discount?code=GRAD')->assertOk();
        $this->postJson(self::CHECKOUT.'/orders', $this->webOrder())->assertCreated();
        $this->actingAs($this->admin);
        $url = route('workshop.group', 1);
        $approval = route('workshop.group.approve', 1);
        $page = $this->get($url)->assertOk()->assertSee(route('universities.edit', 1));
        $this->post($approval, ['revision' => $page->viewData('revision')])->assertSessionHasErrors();
        $this->assertDatabaseCount('workshop_shipments', 0);
        DB::table('universities')->update(['governorate_id' => 1, 'city_id' => 1, 'area_id' => 1]);
        $this->post($approval, ['revision' => $this->get($url)->viewData('revision')])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_shipments', 1);
        $this->assertSame(123, json_decode(DB::table('workshop_shipments')->value('destination'))->village);
        Http::assertNothingSent();
    }

    public function test_flat_groups_batch_on_confirmation_and_sales_credit_stays_with_the_creator(): void
    {
        $this->checkoutDirectory();
        Plan::whereKey(1)->update(['min_orders' => null]);
        $this->postJson(self::CHECKOUT.'/orders', $this->webOrder(500))->assertCreated();
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['sales' => true]);
        $this->actingAs($this->other)->post(route('workshop.order.create'), ['delivery_target' => 'group', 'code' => 'GRAD'] + $this->order(1))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 2, 'commission_fils' => 1125, 'discount_cents' => 200]);
        $this->get(route('workshop.order', 1))->assertNotFound();
        $this->post(route('workshop.dispatch', 2))->assertForbidden();
        $this->actingAs($this->admin);
        $batch = $this->start(2);
        foreach ([1, 2] as $id) {
            DB::table('workshop_units')->where('batch_id', $batch)->where('id', $id)
                ->update(['line_id' => $id, 'stage_id' => null, 'location_id' => $this->shelf]);
            $this->post(route('workshop.pick', [$id, $id]))->assertSessionHasNoErrors();
            if ($id === 1) {
                $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'dispatch', 'dispatched_at' => null]);
                $this->get(route('workshop.orders', ['order_status' => 'dispatch', 'status' => 'group']))->assertOk()
                    ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [1]);
            }
        }
        $revision = $this->get(route('workshop.order', 1))->assertOk()->assertSee('إرسال الدفعة كاملة')->viewData('revision');
        $this->post(route('workshop.dispatch', 1), ['revision' => str_repeat('x', 64)])->assertSessionHasErrors();
        $this->assertDatabaseCount('workshop_shipments', 0);
        Http::fakeSequence()->push(['id' => 1234])->pushStatus(500)->pushStatus(200)->push(['id' => 1235]);
        $this->post(route('workshop.dispatch', 1), ['revision' => $revision])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_shipments', 1);
        $this->assertSame(2, DB::table('workshop_orders')->where('logestechs_order_id', '1234')->count());
        $this->assertSame(2, DB::table('workshop_orders')->where('status', 'out_for_delivery')->count());
        Http::assertSentCount(1);

        $cancel = route('workshop.waybill.cancel', 2);
        $this->actingAs($this->other)->post($cancel, ['waybill' => '1234'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('workshop.order', 1))->assertOk()->assertSee('إلغاء بوليصة الدفعة كاملة');
        $this->post($cancel, ['waybill' => 'incorrect'])->assertSessionHasErrors();
        $this->post($cancel, ['waybill' => '1234'])->assertSessionHasErrors();
        $this->assertSame(2, DB::table('workshop_orders')->where('logestechs_order_id', '1234')->count());
        $this->post($cancel, ['waybill' => '1234'])->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/1234/cancel'));
        $this->assertDatabaseHas('workshop_waybill_cancellations', ['reference_order_id' => 1, 'waybill' => '1234']);
        $this->assertSame(2, DB::table('workshop_orders')->whereNull('dispatched_at')->where('shipment_id', 1)->count());
        $this->assertSame(2, DB::table('workshop_orders')->where('status', 'dispatch')->count());
        $this->post(route('workshop.dispatch', 2))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['pkg']['invoiceNumber'] === 'WS-G-1-R1');
        $this->assertSame(2, DB::table('workshop_orders')->where('logestechs_order_id', '1235')->count());
        Http::assertSentCount(4);
    }

    public function test_storefront_caps_start_with_cutting_and_follow_the_selected_embroidery_option(): void
    {
        $this->bags();
        $this->checkoutDirectory();
        $cap = Product::firstWhere('demo_key', 'cap');
        [$shape, $style] = $cap->optionGroups;
        foreach ([['SEW'], ['PLAN', 'EMBROIDERY', 'SEW']] as $i => $expected) {
            $line = ['product_id' => $cap->id, 'quantity' => 1,
                'options' => [$shape->id => $shape->values[1]->id, $style->id => $style->values[$i]->id]];
            if ($i) {
                $line['answers'] = [$cap->detailedQuestions->firstWhere('is_placement', true)->id => 'دفعة ٢٠٢٧'];
            }
            $payload = ['code' => null, 'delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1,
                'area_id' => 1, 'lines' => [$line]] + $this->webOrder(600);
            $id = $this->postJson(self::CHECKOUT.'/orders', $payload)->assertCreated()->json('order_id');
            $route = DB::table('workshop_lines')->where('order_id', $id)->value('work_route');
            $this->assertSame(array_map(fn ($stage) => $this->stages['DEMO-'.$stage], $expected),
                array_column(json_decode($route, true), 'stage_id'));
        }
        $this->assertSame(2, DB::table('workshop_units')->where('stage_id', $this->stages['DEMO-CUT'])->count());
    }

    public function test_cap_placement_charges_paid_extras_gifts_and_fixed_discount_are_calculated_server_side(): void
    {
        $this->checkoutDirectory();
        $cap = Product::firstWhere('demo_key', 'cap');
        $extra = Product::where('product_type', 'accessory')->where('is_active', true)->firstOrFail();
        $capLine = ['product_id' => $cap->id, 'quantity' => 1, 'options' => [
            $cap->optionGroups[0]->id => $cap->optionGroups[0]->values[0]->id,
            $cap->optionGroups[1]->id => $cap->optionGroups[1]->values[1]->id,
        ]];
        foreach ($cap->detailedQuestions->where('is_placement', true) as $placement) {
            $capLine['answers'][$placement->id] = 'دفعة التخرج';
        }
        $payload = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'code' => 'SAVE',
            'gifts' => [$extra->id], 'lines' => [$capLine, ['product_id' => $extra->id, 'quantity' => 2]]] + $this->webOrder(1300);
        DiscountCode::whereKey(2)->update(['discount_type' => 'byJd', 'discount_value' => 1, 'is_active' => false]);
        $this->postJson(self::CHECKOUT.'/orders', $payload)->assertJsonValidationErrors('code');
        DiscountCode::whereKey(2)->update(['is_active' => true]);
        $this->postJson(self::CHECKOUT.'/orders', $payload)->assertCreated()->assertJson(['total_cents' => 1300]);
        $this->assertDatabaseHas('workshop_lines', ['product_id' => $cap->id, 'unit_cents' => 1000]);
        $this->assertDatabaseHas('workshop_lines', ['quantity' => 2, 'unit_cents' => 200]);
        $this->assertDatabaseHas('workshop_orders', ['subtotal_cents' => 1400, 'discount_cents' => 100]);
        $this->assertSame($extra->id, json_decode(DB::table('workshop_orders')->value('gifts'))[0]->id);
    }

    public function test_employee_switch_applies_permissions_and_pays_for_actual_work_then_restores_admin(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->rate($this->worker, $this->stages['DEMO-SEW'], '0.250');
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'both']);
        $this->get(route('workshop.bags'))->assertOk()->assertSee('الدخول كموظف');
        $this->getJson(route('workshop.switch.index'))->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['email' => $this->worker->email])->assertJsonMissingPath('0.password');
        $token = session()->token();
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->worker->id])
            ->assertRedirect(route('workshop.bags'));
        $this->assertNotSame($token, session()->token());
        $this->get(route('workshop.bags'))->assertOk()->assertViewHas('manager', false)
            ->assertSee('أنت تعمل باسم worker')->assertSee('تبديل الموظف')->assertSee('الرجوع لحسابي')
            ->assertDontSee(route('workshop.staff'));
        $this->get(route('workshop.staff'))->assertForbidden();
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertForbidden();
        $this->get(route('inventory-sashes.stock.index'))->assertForbidden();
        $this->get('/')->assertRedirect(route('workshop.bags'));
        $job = $this->job('SEW', [1]);
        $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['worker_id' => $this->worker->id]);
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_reports', ['worker_id' => $this->worker->id, 'reported_by' => $this->worker->id,
            'status' => 'approved', 'commission_fils' => 250]);
        $this->assertDatabaseHas('workshop_bags', ['created_by' => $this->worker->id]);

        $this->post(route('workshop.switch.store'), ['employee_id' => $this->other->id])->assertRedirect(route('workshop.bags'));
        $this->get(route('workshop.statement', ['user' => $this->worker->id]))
            ->assertViewHas('user', fn ($user) => $user->is($this->other));
        $this->get(route('workshop.bags.label', 1))->assertNotFound();
        $this->post(route('workshop.switch.return'))->assertRedirect(route('inventory-sashes.dashboard'))
            ->assertSessionMissing('workshop_impersonation');
        $this->get(route('workshop.staff'))->assertOk()->assertDontSee('الرجوع لحسابي');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_employee_switch_is_for_admins_only_and_rejects_privileged_or_inactive_targets(): void
    {
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertDontSee('data-switch-employee');
        $this->getJson(route('workshop.switch.index'))->assertForbidden();
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->other->id])->assertForbidden();
        $this->post(route('workshop.switch.return'), ['admin_id' => $this->admin->id])->assertForbidden();

        $this->actingAs($this->admin);
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['active' => false]);
        $this->other->update(['is_admin' => true]);
        $this->getJson(route('workshop.switch.index'))->assertOk()->assertExactJson([]);
        foreach ([$this->admin, $this->worker, $this->other] as $person) {
            $this->post(route('workshop.switch.store'), ['employee_id' => $person->id])->assertNotFound();
        }
        $this->other->update(['role' => 'admin', 'is_admin' => false]);
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->other->id])->assertNotFound();
        $this->post(route('workshop.switch.return'))->assertForbidden();
    }

    public function test_employee_switch_rechecks_both_accounts_and_never_replays_a_request_as_admin(): void
    {
        $this->bags();
        $this->checkoutDirectory();
        DB::table('stage_users')->where('user_id', $this->worker->id)->delete();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => true]);
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->worker->id])->assertRedirect(route('workshop.index'));
        $this->get(route('workshop.order.new'))->assertOk();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['sales' => false]);
        $this->get(route('workshop.order.new'))->assertForbidden();
        $this->worker->update(['role' => 'admin']);
        $this->post(route('workshop.order.create'), $this->order(1))->assertRedirect(route('inventory-sashes.dashboard'))
            ->assertSessionMissing('workshop_impersonation');
        $this->assertDatabaseCount('workshop_orders', 0);

        $this->post(route('workshop.switch.store'), ['employee_id' => $this->other->id]);
        $this->admin->update(['role' => 'workshop']);
        $this->get(route('workshop.bags'))->assertRedirect(route('auth.login'))->assertSessionMissing('workshop_impersonation');
        $this->getJson(route('workshop.switch.index'))->assertForbidden();
    }

    public function test_switching_employees_invalidates_forms_from_previous_tabs(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        // Exercise the real CSRF middleware, which Laravel bypasses in the testing environment.
        $this->app->instance('env', 'staging');
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->worker->id])->assertStatus(419);
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->worker->id, '_token' => session()->token()])
            ->assertRedirect(route('workshop.bags'));
        $oldToken = session()->token();
        $this->post(route('workshop.switch.store'), ['employee_id' => $this->other->id, '_token' => $oldToken])
            ->assertRedirect(route('workshop.bags'));
        $job = $this->job('SEW', [1]);
        $this->post(route('workshop.bags.claim'), $job + ['_token' => $oldToken])->assertStatus(419);
        $this->assertDatabaseMissing('workshop_units', ['worker_id' => $this->other->id]);
        $this->post(route('workshop.bags.claim'), $job + ['_token' => session()->token()])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['worker_id' => $this->other->id]);
    }

    public function test_logging_out_while_switched_discards_both_identities(): void
    {
        $this->actingAs($this->admin)->post(route('workshop.switch.store'), ['employee_id' => $this->worker->id])
            ->assertRedirect(route('workshop.index'));
        $this->post(route('auth.logout'))->assertRedirect(route('auth.login'))->assertSessionMissing('workshop_impersonation');
        $this->assertGuest();
        $this->post(route('workshop.switch.return'))->assertRedirect(route('auth.login'));
    }

    private function bags(): void
    {
        config(['workshop.self_service' => true]);
        DB::table('stage_users')->where('stage_id', $this->stages['DEMO-CUT'])->where('user_id', $this->other->id)->delete();
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        DB::table('stock_items')->update(['quantity' => 10000]);
        $this->actingAs($this->admin);
    }

    private function job(string $stage, array $jobs): array
    {
        return ['stage_id' => $this->stages['DEMO-'.$stage], 'jobs' => $jobs];
    }

    private function flowTotals(): array
    {
        $rows = $this->actingAs($this->admin)->get(route('workshop.production'))->assertOk()
            ->assertSee('متابعة المراحل')->viewData('flow');

        return array_map(fn ($key) => $rows->sum($key),
            ['cut', 'sew', 'stock', 'reserved', 'free', 'plan', 'embroidery', 'shelf', 'collect']);
    }

    private function stockRunWithPartialSewing(): void
    {
        $this->bags();
        $this->stockAfter($this->sash, ['DEMO-SEW'])->assertSessionHasNoErrors();
        $run = $this->spec + ['submission' => (string) Str::uuid(), 'quantity' => 50,
            'completed_stage' => $this->stages['DEMO-SEW'], 'from_start' => 1];
        $this->post(route('workshop.season.store'), $run)->assertSessionHasNoErrors();
        $this->assertSame([50,0,0,0,0,0,0,0,0], $this->flowTotals());
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('CUT', [1]) + ['quantity' => 30])->assertSessionHasNoErrors();
        $this->assertSame([20,30,0,0,0,0,0,0,0], $this->flowTotals());
        $job = $this->job('SEW', [1]);
        $this->actingAs($this->other)->get(route('workshop.bags'))->assertOk()->assertSee('الكمية للحجز');
        $this->post(route('workshop.bags.claim'), $job + ['amounts' => [1 => 31]])->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.claim'), $job + ['amounts' => [1 => 20]])->assertSessionHasNoErrors();
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [21]))->assertSessionHasNoErrors();
        $this->assertSame([20,30,0,0,0,0,0,0,0], $this->flowTotals());
        $this->actingAs($this->other)->post(route('workshop.bags.finish'), $job + ['amounts' => [1 => 15]])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job + ['amounts' => [1 => 15]])->assertSessionHasErrors('workshop');
        $this->assertDatabaseHas('workshop_reports', ['worker_id' => $this->other->id, 'quantity' => 15]);
        $this->assertSame([20,15,15,0,15,0,0,0,0], $this->flowTotals());
    }

    private function plainOrder(int $qty): array
    {
        $order = $this->order($qty);
        $order['lines'][0]['plain'] = 1;
        unset($order['lines'][0]['answers']);

        return $order;
    }

    public function test_fifty_mixed_orders_use_all_matching_supply_before_another_cut(): void
    {
        $this->stockRunWithPartialSewing();
        $this->post(route('workshop.order.create'), $this->order(30))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->plainOrder(20))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_batches', 1);
        $this->assertSame([20,15,0,0,0,15,0,0,0], $this->flowTotals());
        $this->assertSame(0, $this->get(route('workshop.inventory'))->assertOk()->viewData('rows')->sum('toProduce'));
        $this->actingAs($this->other)->post(route('workshop.bags.finish'), $this->job('SEW', [16]))->assertSessionHasNoErrors();
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('SEW', [21]))->assertSessionHasNoErrors();
        $this->assertSame(30, DB::table('workshop_units')->where('line_id', 1)->count());
        $this->assertSame([20,0,0,0,0,30,0,0,0], $this->flowTotals());
        $this->post(route('workshop.order.create'), $this->order(20))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'order_cut', 'quantity' => 20]);
    }

    public function test_plain_stock_stays_on_shelf_until_collection_and_cannot_cover_new_orders_twice(): void
    {
        $this->stockRunWithPartialSewing();
        $this->post(route('workshop.order.create'), $this->plainOrder(2))->assertSessionHasNoErrors();
        $this->assertSame([20,15,15,2,13,0,0,0,2], $this->flowTotals());
        $rows = $this->get(route('workshop.inventory'))->assertOk()->viewData('rows');
        $this->assertSame(13, $rows->sum('free'));
        $this->assertSame(2, $rows->sum('held'));
        $this->post(route('workshop.order.create'), $this->order(25))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->plainOrder(25))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_batches', 2);
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'order_cut', 'quantity' => 2]);
        $this->post(route('workshop.collect', 2))->assertSessionHasErrors('workshop');
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('تم تجميع الطلب');
        $this->post(route('workshop.collect', 1))->assertSessionHasNoErrors();
        $this->post(route('workshop.collect', 1))->assertSessionHasErrors('workshop');
        $this->assertSame([22,15,0,0,0,13,0,0,0], $this->flowTotals());
        $this->assertSame(2, DB::table('workshop_units')->whereNotNull('picked_at')->count());
    }

    public function test_run_for_wrong_trim_does_not_cover_customer_and_a_plain_cap_run_only_covers_plain_caps(): void
    {
        $this->stockRunWithPartialSewing();
        $other = $this->order(2);
        $trim = $this->sash->optionGroups->firstWhere('display', 'swatch');
        $other['lines'][0]['options'][$trim->id] = $trim->values->last()->id;
        $this->post(route('workshop.order.create'), $other)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'order_cut', 'quantity' => 2]);
        $cap = Product::firstWhere('demo_key', 'cap');
        [$shape, $style] = $cap->optionGroups;
        $spec = ['product_id' => $cap->id, 'quantity' => 2, 'options' => [$shape->id => $shape->values[0]->id, $style->id => $style->values[0]->id]];
        $this->post(route('workshop.season.store'), $spec + ['submission' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $fancy = $spec;
        $fancy['options'][$style->id] = $style->values[1]->id;
        $this->post(route('workshop.order.create'), ['lines' => [$fancy]] + $this->order(2))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_units', 56);
        $this->post(route('workshop.order.create'), ['lines' => [$spec]] + $this->order(2))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_units', 56);
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('CUT', [53]) + ['quantity' => 2])
            ->assertSessionHasNoErrors();
        $job = $this->job('SEW', [53]);
        $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('workshop_units', ['line_id' => 2]);
        $this->assertSame(2, DB::table('workshop_units')->where('line_id', 3)->whereNull('stage_id')->count());
        $this->assertDatabaseHas('workshop_orders', ['id' => 3, 'status' => 'collect']);
    }

    public function test_fifty_separate_storefront_orders_share_one_physical_balance_and_only_two_more_cuts_are_sent(): void
    {
        $this->stockRunWithPartialSewing();
        $this->checkoutDirectory();
        $this->post(route('workshop.order.create'), $this->plainOrder(2))->assertSessionHasNoErrors();
        for ($i = 0; $i < 50; $i++) {
            // Simulate a night of orders without bypassing checkout rate limits.
            $this->travel(2)->minutes();
            $input = ['code' => null, 'delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->webOrder();
            if ($i % 2 === 0) {
                $input['lines'][0]['plain'] = 1;
                unset($input['lines'][0]['answers']);
            }
            $this->postJson(self::CHECKOUT.'/orders', $input)->assertCreated();
        }
        $this->travelBack();
        $this->assertDatabaseCount('workshop_orders', 51);
        $this->assertDatabaseCount('workshop_units', 52);
        $this->assertSame([22, 15, 9, 9, 0, 6, 0, 0, 9], $this->flowTotals());
        $this->assertSame(2, DB::table('workshop_batches')->where('origin', 'order_cut')->sum('quantity'));
        $this->assertSame(0, $this->get(route('workshop.inventory'))->assertOk()->viewData('rows')->sum('toProduce'));
        $this->assertSame(22, $this->actingAs($this->worker)->get(route('workshop.bags'))->assertOk()->viewData('cuts')->sole()->quantity);
    }

    public function test_plain_product_with_cut_as_its_only_stage_is_held_until_collection(): void
    {
        $this->bags();
        DB::table('product_stages')->where('product_id', $this->sash->id)
            ->where('stage_id', '!=', $this->stages['DEMO-CUT'])->delete();
        $this->post(route('workshop.inventory.store'), $this->opening(3))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 3, 1, 2, 0, 0, 0, 1], $this->flowTotals());
        $rows = $this->get(route('workshop.inventory'))->assertOk()->viewData('rows');
        $this->assertSame(2, $rows->sum('free'));
        $this->assertSame(1, $rows->sum('held'));
        $this->post(route('workshop.collect', 1))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 2, 0, 2, 0, 0, 0, 0], $this->flowTotals());
    }

    public function test_one_ready_sash_is_deducted_at_customization_and_not_again_at_collection(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(15) + ['completed_stage' => $this->stages['DEMO-SEW']])->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 14, 0, 14, 1, 0, 0, 0], $this->flowTotals());
        $this->assertSame(14, $this->get(route('workshop.inventory'))->assertOk()->viewData('rows')->sum('free'));
        $job = $this->job('SEW', [1]);
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors()->assertSessionHas('worked', 0);
        foreach (['PLAN', 'EMBROIDERY'] as $stage) {
            $this->actingAs($this->other)->post(route('workshop.bags.receive'), ['code' => DB::table('workshop_bags')->latest('id')->value('token')])->assertSessionHasNoErrors();
            $this->post(route('workshop.bags.finish'), $this->job($stage, [1]))->assertSessionHasNoErrors();
            $this->assertSame($stage === 'PLAN' ? [0, 0, 14, 0, 14, 0, 1, 0, 0] : [0, 0, 14, 0, 14, 0, 0, 1, 1], $this->flowTotals());
        }
        $this->post(route('workshop.collect', 1))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 14, 0, 14, 0, 0, 0, 0], $this->flowTotals());
        $this->assertDatabaseCount('workshop_reports', 2);
    }

    private function stockAfter(Product $product, array $stages): \Illuminate\Testing\TestResponse
    {
        $steps = ProductRecipe::read($product);
        $ids = $this->stages->only($stages);
        foreach ($steps as &$step) {
            $step['stock_after'] = $ids->containsStrict($step['stage_id']);
        }

        return $this->actingAs($this->admin)->put(route('inventory-sashes.products.updateStages', $product), [
            'recipe' => json_encode($steps, JSON_THROW_ON_ERROR),
        ]);
    }

    public function test_stock_checkpoints_belong_to_the_product_and_cannot_include_personalization(): void
    {
        $this->bags();
        $other = Product::firstWhere('demo_key', 'american_sash');
        $cut = $this->stages['DEMO-CUT'];
        $sew = $this->stages['DEMO-SEW'];
        $this->stockAfter($this->sash, ['DEMO-SEW'])->assertSessionHasNoErrors();
        $this->stockAfter($other, ['DEMO-CUT', 'DEMO-SEW'])->assertSessionHasNoErrors();
        $this->get(route('inventory-sashes.products.show', $this->sash))->assertOk()->assertSee('إدخال للمخزون بعد المرحلة');
        foreach (['DEMO-PLAN', 'DEMO-EMBROIDERY', 'DEMO-PACK'] as $stage) {
            $this->stockAfter($this->sash, [$stage])->assertSessionHasErrors('recipe');
        }
        $this->assertSame([false, true, false, false, false], array_column(ProductRecipe::read($this->sash), 'stock_after'));
        $choices = $this->get(route('workshop.inventory.new'))->assertOk()->viewData('stockStages');
        $this->assertSame([$sew], $choices[$this->sash->id]->pluck('id')->all());
        $this->assertSame([$cut, $sew], $choices[$other->id]->pluck('id')->all());
        $this->post(route('workshop.inventory.store'), $this->opening(2) + ['completed_stage' => $cut])->assertSessionHasErrors('workshop');
        $this->post(route('workshop.batch'), $this->spec + ['quantity' => 2, 'submission' => (string) Str::uuid()])->assertSessionHasErrors('workshop');
        $this->post(route('workshop.inventory.store'), $this->opening(2) + ['completed_stage' => $sew])->assertSessionHasNoErrors();
        $this->stockAfter($this->sash, [])->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(3))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.season.store'), $this->spec + ['quantity' => 1, 'submission' => (string) Str::uuid()])->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_units', 2);
        $this->assertDatabaseCount('workshop_stock_entries', 1);
    }

    public function test_stock_run_bypasses_unselected_cut_and_keeps_its_original_destination_after_an_edit(): void
    {
        $this->bags();
        $this->stockAfter($this->sash, ['DEMO-SEW'])->assertSessionHasNoErrors();
        $run = $this->spec + ['quantity' => 2, 'submission' => (string) Str::uuid(), 'completed_stage' => $this->stages['DEMO-SEW']];
        $this->post(route('workshop.season.store'), $run)->assertSessionHasNoErrors();
        $this->stockAfter($this->sash, ['DEMO-CUT'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
        $this->actingAs($this->worker)->get(route('workshop.bags'))->assertOk()
            ->assertViewHas('cuts', fn ($cuts) => $cuts->sole()->quantity === 2)->assertViewHas('jobs', fn ($jobs) => $jobs->isEmpty());
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [1]) + ['quantity' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'stage_id' => $this->stages['DEMO-SEW'], 'location_id' => null, 'worker_id' => null]);
        $this->assertSame(0, $this->actingAs($this->admin)->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
        $job = $this->job('SEW', [1]);
        $this->actingAs($this->other)->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job + ['shelf' => $this->shelf])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_bags', 0);
        $this->assertDatabaseCount('workshop_reports', 2);
        $this->assertSame(2, $this->actingAs($this->admin)->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->actingAs($this->other)->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors()->assertSessionHas('worked', 0)->assertSessionHas('picked', 2);
        $this->assertDatabaseCount('workshop_reports', 2);
        $this->assertDatabaseHas('workshop_bags', ['to_stage' => $this->stages['DEMO-PLAN']]);
    }

    public function test_customer_cut_with_storage_disabled_stays_out_of_inventory_and_continues_to_sewing(): void
    {
        $this->bags();
        $this->stockAfter($this->sash, ['DEMO-SEW'])->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('CUT', [1]) + ['quantity' => 2])
            ->assertSessionHasNoErrors()->assertSessionHas('locations', []);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'line_id' => 1, 'location_id' => null, 'stage_id' => $this->stages['DEMO-SEW']]);
        $this->assertSame(0, $this->actingAs($this->admin)->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_bag_lines', ['line_id' => 1, 'quantity' => 2]);
        $this->assertSame(0, $this->actingAs($this->admin)->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
    }

    public function test_stock_after_sewing_for_a_plain_cap_respects_conditional_customization_and_charges_each_step_once(): void
    {
        $this->bags();
        $cap = Product::firstWhere('demo_key', 'cap');
        [$shape, $embroidery] = $cap->optionGroups;
        $this->stockAfter($cap, ['DEMO-SEW'])->assertSessionHasNoErrors();
        $spec = ['product_id' => $cap->id, 'quantity' => 3, 'completed_stage' => $this->stages['DEMO-SEW'],
            'submission' => (string) Str::uuid(), 'options' => [$shape->id => $shape->values[0]->id, $embroidery->id => $embroidery->values[1]->id]];
        $this->post(route('workshop.season.store'), $spec)->assertSessionHasErrors('workshop');
        $spec['options'][$embroidery->id] = $embroidery->values[0]->id;
        $this->post(route('workshop.season.store'), $spec)->assertSessionHasNoErrors();
        foreach (['CUT', 'SEW'] as $code) {
            $this->assertSame(0, $this->actingAs($this->admin)->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
            $job = $this->job($code, [1]);
            $this->actingAs($this->worker);
            if ($code === 'CUT') {
                $job['quantity'] = 3;
            } else {
                $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
            }
            $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('workshop_reports', 2);
        $this->assertDatabaseCount('workshop_bags', 0);
        $this->assertSame(3, $this->actingAs($this->admin)->get(route('workshop.inventory'))->viewData('rows')->sum('available'));
        $this->post(route('workshop.order.create'), ['lines' => [$spec]] + $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->assertDatabaseCount('workshop_units', 3);
    }

    public function test_piece_stored_after_a_custom_stage_joins_the_order_at_that_stage_without_duplicate_work(): void
    {
        $this->bags();
        $press = DB::table('production_stages')->insertGetId(['name_ar' => 'الكي', 'code' => 'PRESS', 'is_active' => true]);
        DB::table('stage_users')->insert(['stage_id' => $press, 'user_id' => $this->other->id]);
        $steps = ProductRecipe::read($this->sash);
        array_splice($steps, 2, 0, [['stage_id' => $press, 'materials' => [], 'stock_after' => true]]);
        $this->put(route('inventory-sashes.products.updateStages', $this->sash), ['recipe' => json_encode($steps)])
            ->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(1) + ['completed_stage' => $press])->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->actingAs($this->other)->get(route('workshop.bags'))->assertViewHas('jobs', fn ($jobs) => ! $jobs->has(1));
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [2]))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [2]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_bag_lines', ['bag_id' => 1, 'quantity' => 1]);
        $this->actingAs($this->other)->post(route('workshop.bags.receive'), ['code' => DB::table('workshop_bags')->sole()->token])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('workshop_units')->where('worker_id', $this->other->id)->count());
        $this->post(route('workshop.bags.finish'), ['stage_id' => $press, 'jobs' => [1]])
            ->assertSessionHasNoErrors()->assertSessionHas('picked', 1)->assertSessionHas('worked', 1);
        $this->assertDatabaseHas('workshop_bag_lines', ['bag_id' => 2, 'quantity' => 2]);
        $this->assertDatabaseHas('workshop_reports', ['stage_id' => $press, 'quantity' => 1]);
    }

    public function test_cutting_goes_straight_to_the_only_active_cutter_and_pays_on_finish_only(): void
    {
        $this->bags();
        $stage = $this->stages['DEMO-CUT'];
        DB::table('stage_users')->where('user_id', $this->worker->id)->where('stage_id', '!=', $stage)->delete();
        DB::table('stage_users')->insert(['stage_id' => $stage, 'user_id' => $this->other->id]);
        DB::table('workshop_staff')->where('user_id', $this->other->id)->update(['active' => false]);
        $this->rate($this->worker, $stage, '0.080');
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'both']);

        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->post(route('workshop.batch'), $this->spec + ['quantity' => 3, 'submission' => (string) Str::uuid()])
            ->assertSessionHasNoErrors()->assertRedirect(route('workshop.bags'));
        $this->assertSame(5, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $this->assertDatabaseCount('workshop_reports', 0);
        $this->get(route('workshop.bags'))->assertOk()->assertSee('worker');
        $this->actingAs($this->worker)->get(route('workshop.bags'))->assertOk()
            ->assertSee('أوامر القص')->assertSee('تغطية نقص الطلبات')->assertSee('للمخزون')
            ->assertSee('تسجيل المنجز')->assertSee('الكمية المنجزة')->assertDontSee('حجز المحدد')->assertDontSee('تحديد الكل')
            ->assertDontSee('استلام كيس')->assertDontSee('متاح للحجز')
            ->assertViewHas('cuts', fn ($cuts) => $cuts->sole()->quantity === 5 && (int) $cuts->sole()->for_orders === 2);

        $job = $this->job('CUT', [1]) + ['quantity' => 2];
        $this->post(route('workshop.bags.claim'), $job)->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_reports', 1);
        $this->assertDatabaseHas('workshop_reports', ['worker_id' => $this->worker->id, 'quantity' => 2, 'commission_fils' => 160]);
        $this->assertSame(3, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $this->assertSame(2, DB::table('workshop_units')->where('stage_id', $this->stages['DEMO-SEW'])->whereNull('worker_id')->count());
    }

    public function test_partial_cut_spans_matching_batches_oldest_first_and_keeps_other_variants_separate(): void
    {
        $this->bags();
        $stage = $this->stages['DEMO-CUT'];
        $this->rate($this->worker, $stage, '0.080');
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'both']);
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $other = $this->order(1);
        $other['lines'][0]['color'] = $this->sash->colors[1]->id;
        $this->post(route('workshop.order.create'), $other)->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(5))->assertSessionHasNoErrors();

        $this->actingAs($this->worker);
        $queue = fn () => $this->get(route('workshop.bags'))->assertOk()->viewData('cuts')->pluck('quantity', 'id')->all();
        $this->assertSame([1 => 7, 3 => 1], $queue());
        $job = $this->job('CUT', [1]) + ['quantity' => 4, 'shelf' => $this->shelf];
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->assertSame([3 => 1, 6 => 3], $queue());
        $this->assertSame([1 => 2, 3 => 2], DB::table('workshop_reports')->orderBy('batch_id')->pluck('quantity', 'batch_id')->all());
        $this->assertSame(320, DB::table('workshop_reports')->sum('commission_fils'));
        $fabric = json_decode(DB::table('workshop_batches')->value('recipe'), true)[0]['materials'][0]['stock_item_id'];
        $this->assertEquals(9997, DB::table('stock_items')->where('id', $fabric)->value('quantity'));
        $this->assertSame([1, 2, 4, 5], DB::table('workshop_units')->where('stage_id', $this->stages['DEMO-SEW'])
            ->whereNull('worker_id')->where('location_id', $this->shelf)->orderBy('id')->pluck('id')->all());
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [6]) + ['quantity' => 3])->assertSessionHasNoErrors();
        $this->assertSame([3 => 1], $queue());
        $this->assertSame(560, DB::table('workshop_reports')->sum('commission_fils'));
        $this->assertDatabaseCount('workshop_bags', 0);
    }

    public function test_cut_quantity_is_bounded_by_one_matching_row_and_cannot_split_sewing(): void
    {
        $this->bags();
        $this->post(route('workshop.order.create'), $this->order(3))->assertSessionHasNoErrors();
        $this->actingAs($this->worker);
        $job = $this->job('CUT', [1]);
        foreach (['', 0, -1, 1.5, 4] as $quantity) {
            $this->post(route('workshop.bags.finish'), $job + compact('quantity'))->assertSessionHasErrors();
        }
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasErrors();
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [2]) + ['quantity' => 1])->assertSessionHasErrors();
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [1, 2]) + ['quantity' => 1])->assertSessionHasErrors();
        $this->assertDatabaseCount('workshop_reports', 0);
        $this->post(route('workshop.bags.finish'), $job + ['quantity' => 3])->assertSessionHasNoErrors();
        $sew = $this->job('SEW', [1]);
        $this->post(route('workshop.bags.claim'), $sew)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $sew + ['quantity' => 1])->assertSessionHasErrors('workshop');
        $this->assertSame(3, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $this->assertDatabaseCount('workshop_reports', 1);
    }

    public function test_insufficient_fabric_in_second_cut_rolls_back_the_whole_submission(): void
    {
        $this->bags();
        foreach ([2, 5] as $quantity) {
            $this->post(route('workshop.order.create'), $this->order($quantity))->assertSessionHasNoErrors();
        }
        $fabric = json_decode(DB::table('workshop_batches')->value('recipe'), true)[0]['materials'][0]['stock_item_id'];
        DB::table('stock_items')->where('id', $fabric)->update(['quantity' => 2]);
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('CUT', [1]) + ['quantity' => 4])
            ->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_reports', 0);
        $this->assertDatabaseHas('stock_items', ['id' => $fabric, 'quantity' => 2]);
        $this->assertSame(7, DB::table('workshop_units')->where('worker_id', $this->worker->id)
            ->where('stage_id', $this->stages['DEMO-CUT'])->count());
    }

    public function test_unstaffed_or_ambiguous_cutting_waits_until_one_cutter_is_configured(): void
    {
        $this->bags();
        $stage = $this->stages['DEMO-CUT'];
        DB::table('stage_users')->where('stage_id', $stage)->delete();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee('حدّد موظفًا واحدًا');
        $this->put(route('workshop.staff.save', $this->worker), [
            'active' => 1, 'pay_type' => 'salary', 'salary' => '300', 'order_rate' => '0', 'stages' => [$stage],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'worker_id' => $this->worker->id]);

        DB::table('stage_users')->insert(['stage_id' => $stage, 'user_id' => $this->other->id]);
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 2, 'worker_id' => null]);
        $this->actingAs($this->other)->post(route('workshop.bags.claim'), $this->job('CUT', [2]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [1]) + ['quantity' => 1])->assertSessionHasErrors('workshop');
        $this->actingAs($this->admin)->put(route('inventory-sashes.stages.update', $stage), [
            'name_ar' => 'قص القماش', 'code' => 'DEMO-CUT', 'is_active' => 1, 'users' => [$this->worker->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
    }

    public function test_stock_deducts_customer_work_once_on_claim_and_counts_uncut_shortages_without_duplicate_orders(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(5))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(3))->assertSessionHasNoErrors();
        $check = function (int $available, int $reserved, int $shortage) {
            $this->actingAs($this->admin)->get(route('workshop.inventory'))->assertOk()
                ->assertDontSee('قيد الإنتاج')->assertDontSee('إنتاج الناقص')
                ->assertViewHas('rows', fn ($rows) => $rows->count() === 1
                    && [$rows[0]['available'], $rows[0]['reserved'], $rows[0]['missing'], $rows[0]['toProduce']]
                        === [$available, $reserved, $shortage, 0]);
            $this->get(route('workshop.production'))->assertOk()->assertDontSee('قيد الإنتاج')
                ->assertViewHas('totals', ['demand' => $reserved, 'ready' => min($reserved, $available), 'missing' => $shortage]);
            $this->actingAs($this->worker);
        };
        $check(5, 3, 0);
        $this->actingAs($this->admin)->post(route('workshop.order.create'), $this->order(4))->assertSessionHasNoErrors();
        $check(5, 7, 2);
        $this->actingAs($this->admin)->get(route('workshop.inventory'))->assertOk()
            ->assertSee('المطلوب 7 · ينقص المخزون 2')->assertSee('تغطّي الأوامر الحالية 2');
        $this->actingAs($this->worker);
        $this->assertDatabaseHas('workshop_units', ['id' => 6, 'worker_id' => $this->worker->id]);
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $check(2, 4, 2);
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $check(2, 4, 2);
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [6]) + ['quantity' => 2])->assertSessionHasNoErrors();
        $check(4, 4, 0);
        foreach (['PLAN', 'EMBROIDERY'] as $stage) {
            $code = DB::table('workshop_bags')->latest('id')->value('token');
            $this->post(route('workshop.bags.receive'), compact('code'))->assertSessionHasNoErrors();
            $check(4, 4, 0);
            $this->post(route('workshop.bags.finish'), $this->job($stage, [1]))->assertSessionHasNoErrors();
            $check(4, 4, 0);
        }
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [4]))->assertSessionHasNoErrors();
        $check(0, 0, 0);
        $this->assertDatabaseCount('workshop_units', 7);
        $this->assertSame(1, DB::table('workshop_batches')->where('origin', 'auto_cut')->count());
    }

    public function test_bags_cover_only_uncovered_demand_and_reserve_fifo_before_sewing(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(50))->assertSessionHasNoErrors();
        $first = $this->order(51);
        $this->post(route('workshop.order.create'), $first)->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $first)->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(100))->assertSessionHasNoErrors();
        $this->assertSame([1, 100], DB::table('workshop_batches')->where('origin', 'auto_cut')->orderBy('id')->pluck('quantity')->all());
        $this->get(route('workshop.bags'))->assertOk()->assertSee('أمر قص');
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $cut = $this->job('CUT', [51]) + ['quantity' => 100];
        $this->assertSame(101, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $this->post(route('workshop.bags.finish'), $cut)->assertSessionHasNoErrors();
        $this->assertSame(51, DB::table('workshop_units')->where('line_id', 1)->count());
        $this->assertSame(99, DB::table('workshop_units')->where('line_id', 2)->count());
        $this->assertDatabaseCount('workshop_bags', 0);
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [53]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->assertSame(51, DB::table('workshop_units')->where('stage_id', $this->stages['DEMO-SEW'])->where('worker_id', $this->worker->id)->count());
        $this->assertDatabaseHas('workshop_units', ['id' => 151, 'stage_id' => $this->stages['DEMO-CUT'], 'worker_id' => $this->worker->id]);
        $this->actingAs($this->other)->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $this->assertSame([1, 99], DB::table('workshop_reports')->orderBy('batch_id')->pluck('quantity')->all());
    }

    public function test_planning_help_holds_only_the_selected_job_and_returns_the_reply_to_its_owner(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $order = $this->order(2);
        $order['lines'][] = $this->spec + ['quantity' => 1, 'details' => 'Second design'];
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();

        $sew = $this->job('SEW', [1, 4]);
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('CUT', [3]) + ['quantity' => 2])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.claim'), $sew)->assertSessionHasNoErrors();
        $help = route('workshop.bags.help');
        $question = ['stage_id' => $this->stages['DEMO-PLAN'], 'job_id' => 1, 'line_id' => 2, 'question' => 'أي اسم أكتب على اليمين؟'];
        $this->get(route('workshop.bags'))->assertOk()->assertDontSee($help);
        $this->post($help, ['stage_id' => $sew['stage_id']] + $question)->assertForbidden();
        $this->post(route('workshop.bags.finish'), $sew)->assertSessionHasNoErrors();
        $this->actingAs($this->other)->post($help, $question)->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.receive'), ['code' => DB::table('workshop_bags')->sole()->token])->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee($help)->assertSee('طلب مساعدة')->assertSee('البند المعني بالسؤال');
        $this->post($help, ['question' => '   '] + $question)->assertSessionHasErrors('question');
        $this->post($help, ['line_id' => 3] + $question)->assertSessionHasErrors('workshop');
        $this->actingAs($this->worker)->post($help, $question)->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_help', 0);
        $this->actingAs($this->other)->post($help, $question)->assertSessionHasNoErrors()->assertRedirect(route('workshop.bags'));
        $this->post($help, $question)->assertSessionHasErrors('workshop');
        $ticket = DB::table('workshop_help')->sole();
        $this->assertSame(2, $ticket->line_id);
        $this->assertSame(2, $ticket->batch_id);
        $this->assertSame([1, 2, 3], json_decode($ticket->unit_ids, true));
        $this->assertSame(3, DB::table('workshop_units')->where('help_id', $ticket->id)->where('worker_id', $this->other->id)->count());
        $this->get(route('workshop.bags'))->assertOk()->assertSee($question['question'])->assertSee('بانتظار رد المتابعة')
            ->assertSee('disabled data-waiting', false)->assertSee('Second design');
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [1]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [4]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_bag_lines', ['bag_id' => 2, 'line_id' => 3, 'quantity' => 1]);

        $inbox = route('workshop.index', ['view' => 'help']);
        $reply = ['answer' => 'اكتب الاسم الأول فقط', 'correction' => 'يمين الوشاح الثاني سلمى'];
        $this->actingAs($this->worker)->get($inbox)->assertOk()->assertDontSee($question['question']);
        $this->post(route('workshop.answer', $ticket->id), $reply)->assertForbidden();
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['follow' => true]);
        $this->get(route('workshop.bags'))->assertOk()->assertSee($inbox);
        $this->get($inbox)->assertOk()->assertViewIs('inventory_sashes.workshop.index')->assertViewMissing('tasks')
            ->assertSee($question['question'])->assertSee('Second design')->assertSee(route('workshop.order', 1))
            ->assertSee(route('workshop.answer', $ticket->id));
        $this->post(route('workshop.answer', $ticket->id), $reply)->assertSessionHasNoErrors();
        $this->get($inbox)->assertOk()->assertDontSee($question['question'])->assertSee('لا توجد طلبات مساعدة بانتظار الرد.');
        $this->get(route('workshop.index', ['view' => 'answered']))->assertOk()->assertSee($reply['answer']);
        $this->assertStringNotContainsString($reply['correction'], DB::table('workshop_lines')->find(1)->details);
        $this->actingAs($this->other)->get(route('workshop.bags'))->assertOk()->assertSee($reply['answer'])
            ->assertSee($reply['correction'])->assertDontSee('data-waiting');
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [1]))->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('workshop_bag_lines')->where('bag_id', 3)->sum('quantity'));
    }

    public function test_embroidery_help_is_available_to_the_assigned_embroiderer_until_completion(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.receive'), ['code' => DB::table('workshop_bags')->sole()->token])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [1]))->assertSessionHasNoErrors();

        DB::table('stage_users')->where('user_id', $this->other->id)
            ->where('stage_id', '!=', $this->stages['DEMO-EMBROIDERY'])->delete();
        $code = DB::table('workshop_bags')->latest('id')->value('token');
        $this->actingAs($this->other)->post(route('workshop.bags.receive'), compact('code'))->assertSessionHasNoErrors();

        $help = route('workshop.bags.help');
        $job = $this->job('EMBROIDERY', [1]);
        $question = ['stage_id' => $job['stage_id'], 'job_id' => 1, 'line_id' => 1, 'question' => 'ما لون خيط التطريز؟'];
        $this->get(route('workshop.bags'))->assertOk()->assertSee($help)->assertSee('طلب مساعدة');
        $this->post($help, ['stage_id' => $this->stages['DEMO-PLAN']] + $question)->assertForbidden();
        $this->actingAs($this->worker)->post($help, $question)->assertSessionHasErrors('workshop');
        $this->actingAs($this->other)->post($help, $question)->assertSessionHasNoErrors();
        $ticket = DB::table('workshop_help')->sole();
        $this->assertSame($this->other->id, $ticket->worker_id);
        $this->assertSame($job['stage_id'], $ticket->stage_id);
        $this->get(route('workshop.bags'))->assertOk()->assertSee('بانتظار رد المتابعة')->assertSee($question['question']);
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasErrors('workshop');
        $this->assertDatabaseMissing('workshop_reports', ['stage_id' => $job['stage_id']]);

        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['follow' => true]);
        $this->actingAs($this->worker)->get(route('workshop.index', ['view' => 'help']))->assertOk()->assertSee($question['question']);
        $reply = ['answer' => 'استخدم الخيط الفضي'];
        $this->post(route('workshop.answer', $ticket->id), $reply)->assertSessionHasNoErrors();
        $this->actingAs($this->other)->get(route('workshop.bags'))->assertOk()->assertSee($reply['answer'])->assertDontSee('data-waiting');
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_reports', ['stage_id' => $job['stage_id'], 'worker_id' => $this->other->id]);
    }

    public function test_bags_scan_once_split_merge_and_credit_only_completed_jobs(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(5))->assertSessionHasNoErrors();
        foreach ([2, 1, 1, 1] as $qty) {
            $this->post(route('workshop.order.create'), ['customer' => 'أحمد'] + $this->order($qty))->assertSessionHasNoErrors();
        }
        $this->rate($this->worker, $this->stages['DEMO-SEW'], '0.250');
        DB::table('workshop_staff')->where('user_id', $this->worker->id)->update(['pay_type' => 'both']);
        $this->actingAs($this->worker)->get(route('workshop.bags'))->assertOk()->assertSee('متاح للحجز');
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1, 3, 4, 5]))->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee('تفاصيل التنفيذ')->assertSee('لون الأطراف والكتابة');
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [2]))->assertSessionHasErrors('workshop');
        foreach ([[1, 3], [4], [5]] as $jobs) {
            $this->post(route('workshop.bags.finish'), $this->job('SEW', $jobs))->assertSessionHasNoErrors();
        }
        $this->get(route('workshop.bags.label', 1))->assertOk()->assertSee('طباعة ملصق الكيس');
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_bags', 3);
        $this->assertSame(1250, DB::table('workshop_reports')->where('status', 'approved')->sum('commission_fils'));
        $this->actingAs($this->admin)->get(route('workshop.order', 1))->assertOk()->assertSee('بانتظار البدء بمرحلة التخطيط');
        $this->actingAs($this->other)->get(route('workshop.bags.label', 1))->assertNotFound();
        $this->post(route('workshop.bags.claim'), $this->job('PLAN', [1]))->assertSessionHasErrors('workshop');
        $tokens = DB::table('workshop_bags')->orderBy('id')->pluck('token');
        foreach ($tokens as $code) {
            $this->post(route('workshop.bags.receive'), ['code' => 'BB-'.$code])->assertSessionHasNoErrors();
            $this->post(route('workshop.bags.receive'), compact('code'))->assertSessionHasErrors('workshop');
        }
        $this->assertSame(5, DB::table('workshop_units')->where('worker_id', $this->other->id)->count());
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [1, 4, 5]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 3, 'worker_id' => $this->other->id, 'bag_id' => null]);
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [3]))->assertSessionHasNoErrors();
        $this->assertSame([1, 3, 4], DB::table('workshop_bag_lines')->where('bag_id', 4)->orderBy('line_id')->pluck('line_id')->all());
        $this->assertSame([2], DB::table('workshop_bag_lines')->where('bag_id', 5)->pluck('line_id')->all());
        $this->assertDatabaseCount('workshop_bags', 5);
        $this->rate($this->worker, $this->stages['DEMO-EMBROIDERY'], '0.5');
        $code = DB::table('workshop_bags')->find(4)->token;
        $this->actingAs($this->worker)->post(route('workshop.bags.receive'), compact('code'))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('EMBROIDERY', [1, 4, 5]))->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee('رف أ');
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->assertDatabaseMissing('workshop_orders', ['id' => 2, 'status' => 'collect']);
        $this->assertSame(3250, DB::table('workshop_reports')->sum('commission_fils'));
    }

    public function test_sewn_blanks_and_new_sewing_share_one_bag_but_keep_their_original_credits(): void
    {
        $this->bags();
        $sew = $this->stages['DEMO-SEW'];
        $this->rate($this->worker, $sew, '0.250');
        $this->rate($this->other, $sew, '0.400');
        DB::table('workshop_staff')->update(['pay_type' => 'both']);
        $this->post(route('workshop.inventory.store'), $this->opening(5))->assertSessionHasNoErrors();
        $run = $this->spec + ['submission' => (string) Str::uuid(), 'quantity' => 3];
        $this->post(route('workshop.season.store'), $run)->assertSessionHasNoErrors();
        $job = $this->job('SEW', [1]);
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('workshop.order.create'), $this->order(5))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_batches', 1);
        $this->assertSame(3, DB::table('workshop_units')->where('stock_pick', true)->where('line_id', 1)->count());
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows->sum('available') === 2 && $rows->sum('reserved') === 2 && !$rows->sum('missing'));
        $this->get(route('workshop.production'))->assertOk()->assertViewHas('totals', ['demand' => 2, 'ready' => 2, 'missing' => 0]);
        $this->actingAs($this->other)->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee('جاهز من المخزون 3')->assertSee('مطلوب خياطته 2');
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors()->assertSessionHas('picked', 3)->assertSessionHas('worked', 2)
            ->assertRedirect(route('workshop.bags.label', 1));
        $this->get(route('workshop.bags.label', 1))->assertOk()->assertSee('5 قطعة')->assertSee('طباعة ملصق الكيس');
        $this->assertDatabaseHas('workshop_reports', ['worker_id' => $this->worker->id, 'quantity' => 3, 'commission_fils' => 750]);
        $this->assertDatabaseHas('workshop_reports', ['worker_id' => $this->other->id, 'quantity' => 2, 'commission_fils' => 800]);
        $this->assertDatabaseCount('workshop_reports', 2);
        $this->assertDatabaseHas('workshop_bag_lines', ['bag_id' => 1, 'line_id' => 1, 'quantity' => 5]);
        $bag = DB::table('workshop_bags')->sole();
        $this->assertSame($this->other->id, $bag->created_by);
        $this->actingAs($this->worker)->post(route('workshop.bags.receive'), ['code' => $bag->token])->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('workshop_units')->where('worker_id', $this->worker->id)->where('stage_id', $this->stages['DEMO-PLAN'])->count());
        DB::table('workshop_staff')->update(['pay_type' => 'salary']);
        $this->post(route('workshop.bags.finish'), $this->job('PLAN', [1]))->assertSessionHasNoErrors()->assertSessionHas('worked', 5);
        $this->actingAs($this->admin)->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows->sum('available') === 0 && $rows->sum('reserved') === 0);
    }

    public function test_ready_blanks_are_used_before_older_cut_stock_and_only_the_tailor_prepares_the_qr(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(3))->assertSessionHasNoErrors();
        $sewn = $this->opening(2) + ['completed_stage' => $this->stages['DEMO-SEW']];
        $this->post(route('workshop.inventory.store'), $sewn)->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->assertSame([4, 5], DB::table('workshop_units')->where('line_id', 1)->orderBy('id')->pluck('id')->all());
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('PLAN', [4]))->assertSessionHasErrors('workshop');
        $job = $this->job('SEW', [4]);
        $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee('تجهيز كيس فقط');
        $materials = DB::table('stock_items')->pluck('quantity', 'id')->all();
        DB::table('workshop_staff')->update(['pay_type' => 'both']);
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors()->assertSessionHas('worked', 0)
            ->assertRedirect(route('workshop.bags.label', 1));
        $this->get(route('workshop.bags.label', 1))->assertOk()->assertSee('2 قطعة')->assertSee('طباعة ملصق الكيس');
        $this->assertSame($materials, DB::table('stock_items')->pluck('quantity', 'id')->all());
        $this->assertDatabaseCount('workshop_reports', 0);
        $this->assertDatabaseHas('workshop_bag_lines', ['quantity' => 2, 'line_id' => 1]);
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_bags', 1);
    }

    public function test_sewn_stock_is_counted_separately_and_released_when_trim_changes_before_claim(): void
    {
        $this->bags();
        $this->checkoutDirectory();
        $this->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $this->post(route('workshop.inventory.store'), $this->opening(3) + ['completed_stage' => $this->stages['DEMO-SEW']])
            ->assertSessionHasNoErrors();
        $profile = DB::table('workshop_blank_profiles')->sole();
        $order = ['delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->order(1);
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $this->get(route('workshop.order', 1))->assertOk()->assertSee('بانتظار تجهيز الكيس');
        $this->get(route('workshop.inventory.units', $profile->variant))->assertOk()->assertSee($profile->label);
        $this->get(route('workshop.inventory.new', ['variant' => $profile->variant, 'location' => $this->shelf]))
            ->assertOk()->assertViewHas('count', 2);
        $this->post(route('workshop.inventory.store'), [
            'kind' => 'count', 'variant' => $profile->variant, 'note' => 'جرد', 'expected' => 2,
        ] + $this->opening(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 3, 'line_id' => 1, 'stock_pick' => true, 'withdrawal_id' => null]);
        $this->assertDatabaseHas('workshop_units', ['id' => 5, 'withdrawal_id' => 3]);
        $form = $this->get(route('workshop.order.edit', 1))->assertOk();
        $input = ['revision' => $form->viewData('revision'), 'lines' => $form->viewData('initialLines'), 'expected_cents' => 700] + $order;
        $trim = $this->sash->optionGroups->firstWhere('display', 'swatch');
        $input['lines'][0]['options'][$trim->id] = $trim->values->firstWhere('name', 'فضي')->id;
        $this->put(route('workshop.order.update', 1), $input)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 3, 'blank_id' => $profile->id, 'stock_pick' => false, 'line_id' => null, 'stage_id' => null]);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'line_id' => 1, 'stock_pick' => false]);
        $this->assertDatabaseCount('workshop_batches', 2);
    }

    public function test_sewn_caps_only_cover_plain_orders_in_the_matching_shape(): void
    {
        $this->bags();
        $this->get(route('workshop.inventory.new'))->assertOk()->assertSee('آخر مرحلة مكتملة')->assertSee('الطول (سم)');
        $cap = Product::firstWhere('demo_key', 'cap');
        [$shape, $embroidery] = $cap->optionGroups;
        $spec = ['product_id' => $cap->id, 'quantity' => 2,
            'options' => [$shape->id => $shape->values[0]->id, $embroidery->id => $embroidery->values[0]->id]];
        $this->post(route('workshop.inventory.store'), $spec + ['completed_stage' => $this->stages['DEMO-SEW']] + $this->opening(2))
            ->assertSessionHasNoErrors();
        $spec['quantity'] = 1;
        $other = $spec;
        $other['options'][$shape->id] = $shape->values[1]->id;
        $fancy = $spec;
        $fancy['options'][$embroidery->id] = $embroidery->values[1]->id;
        $fancy['answers'] = [$cap->detailedQuestions->first()->id => 'سامي'];
        $this->post(route('workshop.order.create'), ['lines' => [$fancy, $other, $spec]] + $this->order(1))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'line_id' => 3, 'stage_id' => null, 'stock_pick' => false]);
        $this->assertDatabaseHas('workshop_units', ['id' => 2, 'line_id' => null, 'stage_id' => null]);
        $this->assertSame(2, DB::table('workshop_units')->where('stage_id', $this->stages['DEMO-CUT'])->count());
        $this->assertDatabaseCount('workshop_reports', 0);
    }

    public function test_plain_and_embroidered_caps_in_one_order_work_independently_and_both_finish_with_sewing(): void
    {
        $this->bags();
        $cap = Product::firstWhere('demo_key', 'cap');
        [$shape, $embroidery] = $cap->optionGroups;
        $plain = ['product_id' => $cap->id, 'quantity' => 1, 'answers' => [],
            'options' => [$shape->id => $shape->values[0]->id, $embroidery->id => $embroidery->values[0]->id]];
        $fancy = $plain;
        $fancy['options'][$embroidery->id] = $embroidery->values[1]->id;
        $fancy['answers'] = [$cap->detailedQuestions->first()->id => 'سامي'];
        $this->post(route('workshop.order.create'), ['customer' => 'سامي', 'lines' => [$plain, $fancy]] + $this->order(1))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->worker);
        foreach ([1, 2] as $id) {
            $this->post(route('workshop.bags.finish'), $this->job('CUT', [$id]) + ['quantity' => 1])->assertSessionHasNoErrors();
        }
        $jobs = $this->get(route('workshop.bags'))->assertOk()->viewData('jobs');
        $this->assertSame([1 => $this->stages['DEMO-SEW'], 2 => $this->stages['DEMO-PLAN']],
            $jobs->map(fn ($group) => $group->sole()->stage_id)->all());
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.claim'), $this->job('PLAN', [2]))->assertSessionHasNoErrors();
        foreach (['PLAN' => 'EMBROIDERY', 'EMBROIDERY' => 'SEW'] as $from => $to) {
            $this->post(route('workshop.bags.finish'), $this->job($from, [2]))->assertSessionHasNoErrors();
            $bag = DB::table('workshop_bags')->latest('id')->first();
            $this->assertSame($this->stages['DEMO-'.$to], $bag->to_stage);
            $this->actingAs($this->other)->post(route('workshop.bags.receive'), ['code' => $bag->token])->assertSessionHasNoErrors();
        }
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [2]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('workshop_orders', ['status' => 'collect']);
        $this->assertDatabaseHas('workshop_units', ['line_id' => 2, 'stage_id' => null,
            'location_id' => DB::table('workshop_locations')->where('shelf', 'س')->value('id')]);
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['line_id' => 1, 'stage_id' => null, 'location_id' => $this->shelf]);
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->assertDatabaseCount('workshop_bags', 2);
        $this->assertDatabaseCount('workshop_reports', 6);
    }

    public function test_finished_robes_match_measurements_and_do_not_repeat_finished_stages(): void
    {
        $this->bags();
        $robe = Product::firstWhere('demo_key', 'robe');
        [$height, $weight] = $robe->detailedQuestions;
        $spec = ['product_id' => $robe->id, 'color' => $robe->colors->first()->id, 'quantity' => 1,
            'answers' => [$height->id => '176', $weight->id => '70']];
        $this->post(route('workshop.inventory.store'), $spec + ['kind' => 'opening', 'location_id' => $this->shelf,
            'completed_stage' => $this->stages['DEMO-PACK'], 'submission' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $other = $spec;
        $other['answers'][$height->id] = '164';
        $this->post(route('workshop.order.create'), ['lines' => [$other]] + $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'auto_cut', 'quantity' => 1]);
        $this->post(route('workshop.order.create'), ['lines' => [$spec]] + $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'line_id' => 2, 'stage_id' => null, 'location_id' => $this->shelf]);
        $this->assertDatabaseHas('workshop_orders', ['id' => 2, 'status' => 'collect']);
        $this->assertDatabaseCount('workshop_reports', 0);
    }

    public function test_american_sash_rejects_personalized_stock_and_only_cuts_the_remainder(): void
    {
        $this->bags();
        $american = Product::firstWhere('demo_key', 'american_sash');
        $spec = ['product_id' => $american->id, 'color' => $american->colors->first()->id];
        $entry = $spec + ['quantity' => 2, 'kind' => 'opening', 'location_id' => $this->shelf, 'submission' => (string) Str::uuid()];
        $this->post(route('workshop.inventory.store'), $entry + ['completed_stage' => $this->stages['DEMO-PLAN']])
            ->assertSessionHasErrors('workshop');
        $this->post(route('workshop.inventory.store'), $entry + ['completed_stage' => $this->stages['DEMO-SEW']])
            ->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), ['lines' => [$spec + ['quantity' => 3]]] + $this->order(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'auto_cut', 'quantity' => 1]);
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [3]) + ['quantity' => 1])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_bag_lines', ['quantity' => 3]);
        $this->assertDatabaseHas('workshop_reports', ['stage_id' => $this->stages['DEMO-SEW'], 'quantity' => 1]);
    }

    public function test_bags_season_stock_respects_trim_and_does_not_fulfil_customer_cut_demand(): void
    {
        $this->bags();
        $this->get(route('workshop.season'))->assertOk()->assertSee('لون الأطراف والكتابة');
        $this->post(route('workshop.inventory.store'), $this->opening(3))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $spec = $this->spec;
        $trim = $this->sash->optionGroups->firstWhere('display', 'swatch');
        $spec['options'][$trim->id] = $trim->values->firstWhere('name', 'فضي')->id;
        $run = $spec + ['submission' => (string) Str::uuid(), 'quantity' => 2];
        $this->post(route('workshop.season.store'), ['quantity' => 3] + $run)->assertSessionHasErrors('workshop');
        $this->post(route('workshop.season.store'), $run)->assertSessionHasNoErrors();
        $this->post(route('workshop.season.store'), $run)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_sewing_runs', 1);
        $this->actingAs($this->worker)->get(route('workshop.bags'))->assertOk()->assertSee('فضي');
        $this->post(route('workshop.season.store'), $run)->assertForbidden();
        $job = $this->job('SEW', [2]);
        $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_bags', 0);
        $this->actingAs($this->admin)->get(route('workshop.inventory'))->assertOk()->assertSee('جاهز بالمخزون 2');
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['quantity' => 2, 'origin' => 'auto_cut']);
        $this->assertSame(2, DB::table('workshop_units')->where('sewing_run_id', 1)->whereNull('stage_id')->whereNull('line_id')->count());
    }

    public function test_bags_mixed_products_proceed_separately_and_wait_for_all_before_collection(): void
    {
        $this->bags();
        $order = $this->order(1);
        $cap = Product::firstWhere('demo_key', 'cap');
        $order['lines'][] = ['product_id' => $cap->id, 'quantity' => 1,
            'options' => $cap->optionGroups->mapWithKeys(fn ($g) => [$g->id => $g->values->first()->id])->all()];
        $this->post(route('workshop.inventory.store'), $order['lines'][1] + $this->opening(1))->assertSessionHasNoErrors();
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $this->get(route('workshop.production'))->assertOk()
            ->assertViewHas('totals', ['demand' => 2, 'ready' => 1, 'missing' => 1]);
        $this->actingAs($this->worker);
        $job = $this->job('SEW', [1]);
        $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
        // The cap leaves the balances on claim. The sash still needs one cut.
        $this->actingAs($this->admin)->get(route('workshop.production'))->assertOk()
            ->assertViewHas('totals', ['demand' => 1, 'ready' => 0, 'missing' => 1])
            ->assertViewHas('needs', fn ($rows) => $rows->firstWhere('line.product_id', $cap->id)['demand'] === 0);
        $this->actingAs($this->worker);
        $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_bags', 0);
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'stage_id' => null, 'location_id' => $this->shelf]);
        $this->assertDatabaseMissing('workshop_orders', ['status' => 'collect']);
        $this->actingAs($this->admin)->post(route('workshop.pick', [1, 1]))->assertSessionHasErrors('workshop');
        $this->actingAs($this->worker);
        foreach (['CUT', 'SEW', 'PLAN', 'EMBROIDERY'] as $stage) {
            $job = $this->job($stage, [2]);
            if ($stage === 'CUT') {
                $job['quantity'] = 1;
            } elseif ($stage === 'SEW') {
                $this->post(route('workshop.bags.claim'), $job)->assertSessionHasNoErrors();
            } else {
                $this->post(route('workshop.bags.receive'), ['code' => DB::table('workshop_bags')->latest('id')->value('token')])->assertSessionHasNoErrors();
            }
            $this->post(route('workshop.bags.finish'), $job)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('workshop_orders', ['id' => 1, 'status' => 'collect']);
        $this->actingAs($this->admin)->get(route('workshop.production'))->assertOk()
            ->assertViewHas('totals', ['demand' => 0, 'ready' => 0, 'missing' => 0]);
        $this->get(route('workshop.inventory'))->assertOk()->assertViewHas('rows', fn ($rows) =>
            $rows->sum('available') === 1 && $rows->sum('held') === 1 && $rows->sum('free') === 0 && $rows->sum('missing') === 0);
        $this->actingAs($this->admin)->post(route('workshop.pick', [1, 1]))->assertSessionHasNoErrors();
    }

    public function test_bags_each_student_can_be_claimed_alone_and_material_errors_do_not_pay_or_move_the_bag(): void
    {
        $this->bags();
        $this->checkoutDirectory();
        $this->post(route('workshop.inventory.store'), $this->opening(2))->assertSessionHasNoErrors();
        $set = ['submission' => (string) Str::uuid(), 'name' => 'طلب مشترك', 'confirmed' => '1',
            'member_count' => 2, 'total' => '14', 'members' => []];
        foreach (['هدى', 'سما'] as $name) {
            $set['members'][] = ['confirmed' => '1', 'customer' => $name, 'delivery_target' => 'home',
                'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'expected_cents' => 700] + $this->order(1);
        }
        $this->postJson(route('workshop.order.set'), $set)->assertOk();
        $this->get(route('workshop.production.new'))->assertOk()->assertSee('إنشاء أمر قص');
        $this->get(route('workshop.production'))->assertOk();
        $first = $this->job('SEW', ['1']);
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $first)->assertSessionHasNoErrors();
        $this->actingAs($this->other)->post(route('workshop.bags.claim'), $this->job('SEW', ['2']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['line_id' => 1, 'worker_id' => $this->worker->id]);
        $this->assertDatabaseHas('workshop_units', ['line_id' => 2, 'worker_id' => $this->other->id]);
        DB::table('stock_items')->update(['quantity' => 0]);
        $this->actingAs($this->worker)->post(route('workshop.bags.finish'), $first)->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_reports', 0);
        $this->assertDatabaseCount('workshop_bags', 0);
        DB::table('stock_items')->update(['quantity' => 100]);
        $this->post(route('workshop.bags.finish'), $first)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_reports', 1);
        $this->assertDatabaseHas('workshop_bag_lines', ['bag_id' => 1, 'line_id' => 1]);
        $this->actingAs($this->admin)->get(route('workshop.locations', ['search' => '#1']))->assertOk()->assertSee('كيس #1');
    }

    public function test_bags_one_sash_job_waits_for_every_fabric_and_separate_qr_for_each_destination(): void
    {
        $this->bags();
        $this->post(route('workshop.inventory.store'), $this->opening(5))->assertSessionHasNoErrors();
        $order = $this->order(2);
        $velvet = $this->spec;
        $fabric = $this->sash->optionGroups->firstWhere('name', 'نوع القماش');
        $velvet['options'][$fabric->id] = $fabric->values->firstWhere('name', 'مخمل')->id;
        $order['lines'][] = $velvet + ['quantity' => 1];
        // A separate, explicitly configured finishing station still needs its own QR.
        $robe = Product::firstWhere('demo_key', 'robe');
        $this->stockAfter($robe, ['DEMO-PACK'])->assertSessionHasNoErrors();
        $order['lines'][] = ['product_id' => $robe->id, 'quantity' => 1, 'color' => $robe->colors->first()->id,
            'answers' => [$robe->detailedQuestions[0]->id => '175', $robe->detailedQuestions[1]->id => '70']];
        $this->post(route('workshop.order.create'), $order)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'auto_cut', 'quantity' => 1]);
        $this->assertSame(3, DB::table('workshop_units')->whereNull('line_id')->whereNull('stage_id')->count());
        $this->actingAs($this->worker)->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [6]) + ['quantity' => 1])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [7]) + ['quantity' => 1])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1, 7]))->assertSessionHasNoErrors();
        $this->assertSame(4, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [1, 7]))->assertSessionHasNoErrors();
        $this->get(route('workshop.bags'))->assertOk()->assertSee('طباعة كيس #1')->assertSee('طباعة كيس #2');
        $this->assertDatabaseCount('workshop_bags', 2);
        $this->assertSame(3, DB::table('workshop_bag_lines')->where('bag_id', 1)->sum('quantity'));
        $this->assertSame(1, DB::table('workshop_bag_lines')->where('bag_id', 2)->sum('quantity'));
    }

    public function test_bags_web_order_and_edits_create_incremental_cut_demand_only(): void
    {
        $this->bags();
        $this->checkoutDirectory();
        $input = ['code' => null, 'delivery_target' => 'home', 'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1] + $this->webOrder();
        $this->postJson(self::CHECKOUT.'/orders', $input)->assertCreated();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'auto_cut', 'quantity' => 1, 'created_by' => null]);
        $form = $this->get(route('workshop.order.edit', 1))->assertOk();
        $edit = ['revision' => $form->viewData('revision'), 'customer' => $input['full_name'],
            'lines' => $form->viewData('initialLines'), 'expected_cents' => 2100] + $input;
        $edit['lines'][0]['quantity'] = 3;
        $this->put(route('workshop.order.update', 1), $edit)->assertSessionHasNoErrors();
        $this->assertSame([1, 2], DB::table('workshop_batches')->orderBy('id')->pluck('quantity')->all());
        $this->actingAs($this->worker);
        $this->assertSame(3, DB::table('workshop_units')->where('worker_id', $this->worker->id)->count());
        $this->post(route('workshop.bags.finish'), $this->job('CUT', [1]) + ['quantity' => 3])->assertSessionHasNoErrors();
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasNoErrors();
        $edit['revision'] = $this->actingAs($this->admin)->get(route('workshop.order.edit', 1))->viewData('revision');
        $edit['lines'][0]['quantity'] = 4;
        $this->put(route('workshop.order.update', 1), ['expected_cents' => 2800] + $edit)->assertSessionHasErrors('workshop');
        $this->assertDatabaseCount('workshop_batches', 2);
    }

    public function test_bags_log_in_to_stage_desk_and_preserve_old_work_with_new_stock(): void
    {
        $this->post(route('workshop.order.create'), $this->order(1))->assertSessionHasNoErrors();
        $this->bags();
        $this->post(route('workshop.order.create'), $this->order(2))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_batches', ['origin' => 'auto_cut', 'quantity' => 3]);
        auth()->logout();
        $this->post('/login', ['email' => $this->worker->email, 'password' => 'password'])->assertRedirect(route('workshop.bags'));
        $cut = $this->job('CUT', [1]) + ['quantity' => 3];
        $this->post(route('workshop.bags.finish'), $cut)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workshop_units', ['id' => 1, 'line_id' => 1, 'self_service' => false, 'stage_id' => $this->stages['DEMO-SEW']]);
        $this->assertSame(2, DB::table('workshop_units')->where('line_id', 2)->where('self_service', true)->count());
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [1]))->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.claim'), $this->job('SEW', [2]))->assertSessionHasNoErrors();
        $this->post(route('workshop.report'), [
            'batch_id' => 1, 'stage_id' => $this->stages['DEMO-SEW'], 'quantity' => 1, 'unit_id' => 2,
            'submission' => (string) Str::uuid(), 'location_id' => $this->shelf,
        ])->assertSessionHasErrors('workshop');
        $this->post(route('workshop.bags.finish'), $this->job('SEW', [2]))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('workshop.inventory.units', DB::table('workshop_batches')->value('variant')))
            ->assertOk()->assertSee('كيس #1');
        $this->get(route('workshop.locations'))->assertOk();
    }
}
