<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\InventorySashes\Product;
use App\Models\Plan;
use App\Models\User;
use App\Services\GroupPricing;
use App\Services\InventorySashes\WorkshopPay;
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
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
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
        foreach (['2026_12_07_*', '2026_12_08_*', '2026_12_14_*', '2026_12_16_010000*', '2026_12_16_020000*', '2026_12_17_010000*', '2026_12_17_020000*'] as $pattern) {
            foreach (glob(database_path("migrations/$pattern")) as $file) {
                (require $file)->up();
            }
        }
        $this->seed(InventorySashesSeeder::class);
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
        $this->get(route('workshop.production', ['line' => 1]))->assertOk()->assertSee('10 قطعة ناقصة');
        $this->get(route('workshop.index'))->assertOk();
        $this->get(route('workshop.staff', ['user' => $this->worker->id]))->assertOk();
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
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertSee('customer initials')->assertDontSee('test buyer');
        $this->get(route('workshop.file', 1))->assertOk();
        $this->post(route('workshop.help'), $task + ['question' => 'Which name?'])->assertSessionHasNoErrors();
        $this->post(route('workshop.report'), $task + ['submission' => (string) Str::uuid(), 'location_id' => $place])->assertSessionHasErrors();
        $this->post(route('workshop.answer', 1), ['answer' => 'x'])->assertForbidden();
        $this->actingAs($this->other)->get(route('workshop.index'))->assertOk()->assertSee('Which name?');
        $this->post(route('workshop.answer', 1), ['answer' => 'Corrected', 'correction' => 'Updated text'])->assertSessionHasNoErrors();
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertSee('Updated text')->assertSee('Corrected');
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
        foreach ([0 => 2, 1 => 4] as $i => $count) {
            $spec = $stock->specification($cap, ['options' => [
                $cap->optionGroups[0]->id => $cap->optionGroups[0]->values[0]->id,
                $cap->optionGroups[1]->id => $cap->optionGroups[1]->values[$i]->id,
            ]]);
            $route = $stock->recipe($cap, $spec);
            $this->assertSame(1, $route['stock_steps']);
            $this->assertCount($count, json_decode($route['recipe'], true));
        }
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
        $this->actingAs($this->other)->post(route('workshop.assign-next'), ['stage_id' => $this->stages['DEMO-PLAN'],
            'variant' => $variant, 'worker_id' => $this->worker->id, 'quantity' => 23])->assertSessionHasNoErrors();
        $this->assertSame(range(1, 23), DB::table('workshop_units')->where('worker_id', $this->worker->id)->orderBy('id')->pluck('id')->all());
        $this->actingAs($this->worker)->get(route('workshop.index'))->assertOk()->assertSee('23 قطعة')->assertDontSee('قطعة #21');
        $this->get(route('workshop.index', ['group' => $group, 'page' => 2]))->assertOk()->assertSee('قطعة #23')->assertDontSee('قطعة #24');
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
        $this->actingAs($this->worker)->get(route('workshop.index', ['category' => 'option-'.$type->values[1]->id]))
            ->assertOk()->assertSee('نوع الوشاح · ملكي × 7')->assertSee('الوشاح · خمري × 5')->assertViewHas('groups', fn ($groups) => $groups->count() === 2);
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
        $needs = collect(app(WorkshopStock::class)->needs())->firstWhere('demand', 6);
        $this->assertEquals([4, [1], 1], [$needs['ready'], array_values($needs['working']), $needs['missing']]);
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
            $page = $this->actingAs($actor)->get(route('workshop.index'))->assertOk()->assertSee('أمر #1');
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

    public function test_dashboard_counts_open_work_and_links_to_matching_queues(): void
    {
        $this->seed(WorkshopDemoSeeder::class);
        $this->start(3);
        $this->get(route('inventory-sashes.dashboard'))->assertOk()
            ->assertViewHas('counts', ['unassigned' => 3, 'approvals' => 1, 'help' => 1, 'dispatch' => 1, 'missing' => 1])
            ->assertViewHas('recent', fn ($rows) => $rows->pluck('id')->all() === [8, 7, 6, 5, 4])
            ->assertSee(route('workshop.orders', ['status' => 'dispatch']))
            ->assertSee(route('workshop.index', ['view' => 'approvals']))
            ->assertSee(route('workshop.index', ['view' => 'help']))
            ->assertSee(route('workshop.index', ['view' => 'unassigned']))
            ->assertSee(route('workshop.staff'))->assertSee(route('workshop.statement'))
            ->assertSee(route('workshop.locations'))->assertSee(route('workshop.production').'#new')
            ->assertSee(route('workshop.orders').'#create')->assertDontSee('هاشم عيسى');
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
            foreach (['discount_code', 'code_name', 'discount_type', 'user_phone_number'] as $field) {
                $t->string($field)->nullable();
            }
            foreach (['plan_id', 'governorate_id', 'city_id', 'area_id', 'university_id'] as $field) {
                $t->unsignedBigInteger($field)->nullable();
            }
            $t->decimal('discount_value', 10, 2)->nullable();
            $t->boolean('is_group')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('discount_code_id');
            $t->string('status')->nullable();
            $t->softDeletes();
        });
        (require database_path('migrations/2026_02_19_205151_create_plans_table.php'))->up();
        Schema::table('plans', function (Blueprint $t) {
            $t->integer('min_orders')->nullable();
            $t->integer('max_orders')->nullable();
        });
        if ($empty) {
            foreach (['2024_11_22_113117_create_universities_table', '2024_11_22_113225_create_majors_table',
                '2024_12_06_124951_add_governorate_name_to_universities_table', '2026_05_02_220749_add_location_to_universities_table',
                '2026_12_12_000000_add_expected_order_count_to_discount_codes', '2026_12_17_030000_mark_workshop_training_codes'] as $migration) {
                (require database_path("migrations/$migration.php"))->up();
            }

            return;
        }
        Plan::create(['title' => 'طلبان فأكثر', 'min_orders' => 2, 'discount_price' => 2]);
        DiscountCode::create(['discount_code' => 'GRAD', 'code_name' => 'فوج التخرج', 'is_group' => true,
            'governorate_id' => 1, 'city_id' => 1, 'area_id' => 1, 'plan_id' => 1, 'user_phone_number' => '0790000001']);
        DiscountCode::create(['discount_code' => 'SAVE', 'discount_type' => 'percentage', 'discount_value' => 10]);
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
        Schema::create('universities', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            foreach (['governorate_id', 'city_id', 'area_id'] as $field) {
                $t->unsignedBigInteger($field)->nullable();
            }
        });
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
                ->update(['line_id' => $id, 'stage_id' => null, 'picked_at' => now()]);
        }
        $revision = $this->get(route('workshop.order', 1))->assertOk()->assertSee('إرسال الدفعة كاملة')->viewData('revision');
        $this->post(route('workshop.dispatch', 1), ['revision' => str_repeat('x', 64)])->assertSessionHasErrors();
        $this->assertDatabaseCount('workshop_shipments', 0);
        Http::fakeSequence()->push(['id' => 1234])->pushStatus(500)->pushStatus(200)->push(['id' => 1235]);
        $this->post(route('workshop.dispatch', 1), ['revision' => $revision])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workshop_shipments', 1);
        $this->assertSame(2, DB::table('workshop_orders')->where('logestechs_order_id', '1234')->count());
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
        $this->post(route('workshop.dispatch', 2))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['pkg']['invoiceNumber'] === 'WS-G-1-R1');
        $this->assertSame(2, DB::table('workshop_orders')->where('logestechs_order_id', '1235')->count());
        Http::assertSentCount(4);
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
}
