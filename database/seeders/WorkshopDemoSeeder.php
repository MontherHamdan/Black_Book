<?php

namespace Database\Seeders;

use App\Models\DiscountCode;
use App\Models\InventorySashes\Product;
use App\Models\User;
use App\Services\InventorySashes\WorkshopDelivery;
use App\Services\InventorySashes\WorkshopOrders;
use App\Services\InventorySashes\WorkshopPricing;
use App\Services\InventorySashes\WorkshopProduction;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/** Run explicitly on a local workshop. All amounts in this fixture are integer fils. */
class WorkshopDemoSeeder extends Seeder
{
    private const FIRST_ORDER = '63ca4214-99f9-4190-98e9-74d265ec6346';

    private const FIRST_CHECKOUT = '60dfa0ba-abe8-4b93-a3be-33cfa66edee6';

    private const PRODUCTS = ['sash', 'american_sash', 'robe', 'cap'];

    // Login prefix, production stage, employee names, piece rates (regular / royal).
    private const TEAM = [
        'cut' => ['DEMO-CUT', 'عمر القص', 'رامي القص', [80, 120], [100, 150]],
        'sew' => ['DEMO-SEW', 'سارة الخياطة', 'هناء الخياطة', [150, 250], [180, 300]],
        'plan' => ['DEMO-PLAN', 'دانيا التخطيط', 'نور التخطيط', [100, 160], [125, 200]],
        'emb' => ['DEMO-EMBROIDERY', 'يارا التطريز', 'رنا التطريز', [300, 500], [350, 550]],
        'pack' => ['DEMO-PACK', 'وسام التغليف', 'آية التغليف', [50, 75], [60, 90]],
    ];

    private Collection $products;

    private array $users = [];

    private array $stages = [];

    private array $locations = [];

    private array $examples = [];

    private array $checkoutVariants = [];

    private User $reviewer;

    public function __construct(
        private WorkshopStock $stock,
        private WorkshopProduction $work,
        private WorkshopOrders $orders,
        private WorkshopPricing $pricing,
    ) {}

    public function run(): void
    {
        // These fixtures demonstrate the supervised flow, including pending reviews.
        $current = config('workshop.self_service', true);
        config(['workshop.self_service' => false]);
        try {
            $this->seedSupervisedOrders();
        } finally {
            config(['workshop.self_service' => $current]);
        }
    }

    private function seedSupervisedOrders(): void
    {
        $db = DB::connection();
        if (! app()->environment('local', 'testing') || ($db->getDriverName() !== 'sqlite'
            && ! in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true))) {
            throw new RuntimeException('بيانات التدريب متاحة لقاعدة التطوير المحلية فقط.');
        }

        $this->examples = $this->checkoutVariants = [];
        $password = Str::random(16);
        $checkout = Schema::hasTable('discount_codes') && Schema::hasTable('universities');
        $created = DB::transaction(function () use ($password, $checkout) {
            $existing = DB::table('workshop_orders')->where('submission', self::FIRST_ORDER)->lockForUpdate()->first();
            if ($existing && (! $checkout || DB::table('workshop_orders')->where('submission', self::FIRST_CHECKOUT)->exists())) {
                return false;
            }
            $this->reviewer = User::where('role', User::ROLE_ADMIN)->orWhere('is_admin', true)->orderBy('id')->firstOrFail();
            if (! $existing) {
                if (Product::whereIn('demo_key', self::PRODUCTS)->count() !== count(self::PRODUCTS)) {
                    $this->call(InventorySashesSeeder::class);
                }
                $this->call(WorkshopSeeder::class);
            }
            $this->products = Product::with(['colors', 'optionGroups.values', 'detailedQuestions', 'questions'])
                ->whereIn('demo_key', self::PRODUCTS)->lockForUpdate()->get()->keyBy('demo_key');

            // Never let FIFO reservations consume other orders or stock in this workspace.
            $ids = $this->products->pluck('id');
            if (! $existing && (DB::table('workshop_batches')->whereIn('product_id', $ids)->exists()
                || DB::table('workshop_lines')->whereIn('product_id', $ids)->exists())) {
                throw new RuntimeException('لمنتجات التدريب أوامر أو طلبات سابقة. أُوقف التحميل لحماية حجوزاتها.');
            }
            $materials = DB::table('product_stages as s')->join('product_stage_materials as m', 'm.product_stage_id', 's.id')
                ->join('stock_items as i', 'i.id', 'm.stock_item_id')->whereIn('s.product_id', $ids)->lockForUpdate()->pluck('i.name');
            if ($materials->contains(fn ($name) => ! str_ends_with($name, ' (تجريبي)'))) {
                throw new RuntimeException('توجد مادة غير تجريبية في وصفات التدريب.');
            }
            if ($existing) {
                $this->loadTeam();
            } else {
                $this->staff($password);
            }
            $this->locations = DB::table('workshop_locations')->whereNull('order_id')
                ->where(fn ($q) => $q->where('stand', 'السادة')->where('shelf', '')->orWhere('stand', 'المطرّز'))
                ->pluck('id', 'shelf')->all();
            if (! $existing) {
                $this->scenarios();
            }
            if ($checkout) {
                $this->call(DeliveryLocationSeeder::class);
                $this->checkouts(new WorkshopDemoCatalog);
            }

            return ! $existing;
        });

        if ($this->examples) {
            $this->command?->table(['الطلب', 'حالة التدريب'], $this->examples);
            if ($checkout) {
                Cache::forget('universities');
                $this->command?->info('توصيل المشغل محلي لأكواد التدريب JU26 · PETRA26 · HOME26 · GRAD10 · SAVE2');
            }
        }
        if (! $created) {
            $this->command?->info('تم الاحتفاظ بحسابات التدريب والطلبات السابقة.');

            return;
        }
        $this->command?->table(['الموظف', 'حساب المشغل'], array_map(fn (User $u) => [$u->name, $u->email], array_values($this->users)));
        $this->command?->line('كلمة مرور موظفي التجربة المحليين (تظهر مرة واحدة) '.$password);
    }

    private function loadTeam(): void
    {
        $stages = DB::table('production_stages')->where('is_active', true)->pluck('id', 'code');
        foreach (['lead', 'sales1', 'collect1', 'cut1', 'sew1', 'pack1'] as $key) {
            $this->users[$key] = User::where('email', $key.'@workshop.test')->where('role', User::ROLE_WORKSHOP)->firstOrFail();
            $prefix = rtrim($key, '1');
            if (isset(self::TEAM[$prefix])) {
                $this->stages[$key] = $stages[self::TEAM[$prefix][0]];
            }
        }
    }

    private function employee(string $key, string $name, string $password, int $salary, ?string $role = null, int $sale = 0): User
    {
        $email = $key.'@workshop.test';
        if (User::where('email', $email)->exists()) {
            throw new RuntimeException('الحساب موجود مسبقًا ولن يتم استبداله '.$email);
        }
        $user = User::create(['name' => $name.' (تجريبي)', 'email' => $email, 'password' => Hash::make($password),
            'role' => User::ROLE_WORKSHOP, 'is_admin' => false]);
        $profile = ['user_id' => $user->id, 'active' => true, 'pay_type' => ! $salary ? 'commission' : ((! $role || $sale) ? 'both' : 'salary'),
            'order_fils' => $sale];
        if ($role) {
            $profile[$role] = true;
        }
        DB::table('workshop_staff')->insert($profile);
        DB::table('workshop_salaries')->insert(['user_id' => $user->id, 'salary_fils' => $salary * 1000,
            'effective_month' => now()->startOfMonth()->toDateString()]);

        return $this->users[$key] = $user;
    }

    private function staff(string $password): void
    {
        $this->employee('lead', 'فادي الإشراف', $password, 550, 'supervise');
        $this->employee('sales1', 'ريم السوشيال', $password, 300, 'sales', 750);
        $this->employee('sales2', 'شهد السوشيال', $password, 0, 'sales', 1250);
        $this->employee('follow1', 'هدى المتابعة', $password, 380, 'follow');
        $this->employee('follow2', 'خالد المتابعة', $password, 400, 'follow');
        $this->employee('collect1', 'لينا التجميع', $password, 340, 'collect');
        $this->employee('collect2', 'مجد التجميع', $password, 355, 'collect');
        $this->employee('delivery1', 'أنس التوصيل', $password, 360, 'dispatch');
        $this->employee('delivery2', 'يزن التوصيل', $password, 375, 'dispatch');

        $sash = $this->products['sash'];
        $types = $sash->optionGroups->firstOrFail('name', 'نوع الوشاح')->values->pluck('id', 'name');
        $steps = DB::table('production_stages')->where('is_active', true)->get();
        $routes = DB::table('product_stages')->get()->groupBy('stage_id');
        foreach (self::TEAM as $prefix => [$code,$first,$second,$price1,$price2]) {
            $stage = $steps->firstOrFail('code', $code);
            $memberships = [$stage->id];
            if ($prefix === 'cut') {
                // Some installations also have an original "قص" stage.
                $memberships = array_unique([...$memberships, ...$steps->where('name_ar', 'قص')->pluck('id')->all()]);
            }
            foreach ([1 => [$first, $price1], 2 => [$second, $price2]] as $n => [$name,[$regular,$royal]]) {
                $key = $prefix.$n;
                $worker = $this->employee($key, $name, $password, $n === 1 ? 320 : 0);
                $this->stages[$key] = $stage->id;
                foreach ($memberships as $stageId) {
                    $actor = ['user_id' => $worker->id, 'stage_id' => $stageId];
                    DB::table('stage_users')->insert($actor + ['created_at' => now(), 'updated_at' => now()]);
                    foreach ($routes->get($stageId, []) as $route) {
                        $rates = [0 => $regular];
                        if ($route->product_id === $sash->id) {
                            $rates[$types['عادي']] = $regular;
                            $rates[$types['ملكي']] = $royal;
                        } elseif ($route->product_id === $this->products['robe']->id) {
                            $rates[0] = $regular * 2;
                        } elseif ($route->product_id === $this->products['cap']->id) {
                            $rates[0] = $regular + 25;
                        } elseif ($route->product_id === $this->products['american_sash']->id) {
                            $rates[0] = $royal;
                        }
                        foreach ($rates as $option => $rate) {
                            DB::table('workshop_rates')->insert($actor + ['product_id' => $route->product_id,
                                'option_id' => $option, 'rate_fils' => $rate]);
                        }
                    }
                }
            }
        }
    }

    private function item(string $key, ?string $color, array $options, array $answers = []): array
    {
        $product = $this->products[$key];
        $line = ['product_id' => $product->id, 'quantity' => 1, 'options' => [], 'answers' => []];
        if ($color) {
            $line['color'] = $product->colors->firstOrFail('name', $color)->id;
        }
        foreach ($options as $name => $choice) {
            $group = $product->optionGroups->firstOrFail('name', $name);
            $line['options'][$group->id] = $group->values->firstOrFail('name', $choice)->id;
        }
        foreach ($answers as $name => $value) {
            $line['answers'][$product->detailedQuestions->firstOrFail('prompt', $name)->id] = $value;
        }

        return $line;
    }

    private function sash(string $name, string $color, string $type = 'عادي', string $fabric = 'عادي'): array
    {
        $writing = ['يمين بالطول' => $name, 'يسار بالطول' => 'هندسة البرمجيات',
            'يمين بالعرض' => (string) now()->year, 'يسار بالعرض' => 'SE'];
        if ($type === 'ملكي') {
            $writing['من الخلف'] = 'الحمد لله';
        }

        return $this->item('sash', $color, ['نوع الوشاح' => $type, 'نوع القماش' => $fabric, 'لون الأطراف والكتابة' => 'ذهبي'], $writing);
    }

    private function order(string $sales, string $name, array $lines, string $status): int
    {
        $number = count($this->examples) + 1;
        $id = $this->orders->create(['submission' => $number === 1 ? self::FIRST_ORDER : (string) Str::uuid(),
            'customer' => $name.' (تجريبي)', 'phone' => sprintf('000000%04d', $number),
            'address' => 'عنوان تدريب فقط · عمّان · لا يتم الشحن', 'lines' => $lines], $this->users[$sales]);
        $this->examples[] = [$id, $name.' · '.$status];

        return $id;
    }

    private function batch(array $item, int $quantity = 1): int
    {
        return $this->stock->start(['quantity' => $quantity, 'submission' => (string) Str::uuid()] + $item, $this->users['lead']->id);
    }

    private function assign(int $batch, string $key, int $quantity = 1): array
    {
        $stage = $this->stages[$key];
        $unit = DB::table('workshop_units')->where('batch_id', $batch)->where('stage_id', $stage)
            ->whereNull('worker_id')->orderBy('id')->first();
        if (! $unit) {
            throw new RuntimeException("مسار أمر التدريب $batch لا يحتوي مهمة متاحة للحساب $key.");
        }
        $task = ['batch_id' => $batch, 'stage_id' => $stage, 'unit_id' => $unit->id, 'quantity' => $quantity, 'worker_id' => $this->users[$key]->id];
        $this->work->assign($task, $this->users['lead']->id);

        return $task;
    }

    private function complete(int $batch, string $key, int $quantity = 1, string $shelf = '', bool $pending = false): void
    {
        $task = $this->assign($batch, $key, $quantity);
        $report = $this->work->report($task + ['submission' => (string) Str::uuid(), 'location_id' => $this->locations[$shelf]],
            $this->users[$key], false);
        if (! $pending) {
            $this->work->review($report, $this->reviewer, true);
        }
    }

    private function pick(int $order, string $key): void
    {
        $lines = DB::table('workshop_lines')->where('order_id', $order)->pluck('id');
        foreach (DB::table('workshop_units')->whereIn('line_id', $lines)->pluck('id') as $id) {
            $this->orders->pick($order, $id, $this->users[$key]->id);
        }
    }

    private function checkout(int $number, string $name, DiscountCode $code, array $lines, array $delivery = [], ?User $sales = null): int
    {
        $input = $delivery + [
            'submission' => $number === 1 ? self::FIRST_CHECKOUT : (string) Str::uuid(),
            'customer' => $name.' (تجريبي)', 'phone' => sprintf('0000001%03d', $number),
            'email' => 'student'.$number.'@workshop.test', 'student' => 'طالب جامعي',
            'code' => $code->discount_code, 'delivery_target' => 'group', 'lines' => $lines,
        ];
        $subtotal = 0;
        foreach ($lines as $line) {
            $product = $this->products->firstOrFail('id', $line['product_id']);
            // Only this fixture may share a variant. An upgrade must not claim older FIFO stock.
            $variant = $this->stock->specification($product, $line)['variant'];
            if (! isset($this->checkoutVariants[$variant])) {
                if (DB::table('workshop_batches')->where('variant', $variant)->exists()
                    || DB::table('workshop_lines')->where('variant', $variant)->exists()) {
                    throw new RuntimeException('توجد حجوزات سابقة لنفس مواصفات تدريب التوصيل. لم تتغير الطلبات.');
                }
                $this->checkoutVariants[$variant] = true;
            }
            if (! $sales) {
                $subtotal += $this->pricing->unit($product, $line, true) * $line['quantity'];
            }
        }
        if (! $sales) {
            $discount = $code->is_group
                ? $this->pricing->cents($code->effectiveDiscount($this->pricing->count($code) + 1)['value'])
                : $this->pricing->discount($subtotal, $code);
            $input['expected_cents'] = max(0, $subtotal - $discount);
        }
        $id = $this->orders->create($input, $sales);
        $this->examples[] = [$id, $code->discount_code.' · '.$name.' · '.DB::table('workshop_orders')->where('id', $id)->value('address')];

        return $id;
    }

    private function readyRobe(int $order, array $robe): void
    {
        $batch = $this->batch($robe);
        foreach (['cut1', 'sew1', 'pack1'] as $worker) {
            $this->complete($batch, $worker);
        }
        $this->pick($order, 'collect1');
    }

    private function checkouts(WorkshopDemoCatalog $catalog): void
    {
        $codes = $catalog->create();
        $robe = fn ($color, $height, $weight) => $this->item('robe', $color, [],
            ['الطول (سم)' => (string) $height, 'الوزن (كغ)' => (string) $weight]);
        $plain = $this->item('cap', null, ['شكل الطاقية' => 'مثلث', 'التطريز' => 'سادة']);
        $american = $this->item('american_sash', 'أخضر', []);

        $this->checkout(1, 'سما خليل', $codes['JU26'], [$this->sash('سما خليل', 'أحمر'), $plain]);
        $this->checkout(2, 'سند أحمد', $codes['JU26'], [$this->sash('سند أحمد', 'أحمر')]);

        // Three separate student orders, ready for a single group dispatch.
        $petra = $codes['PETRA26'];
        foreach (['عمر علي', 'ندى سمير', 'فرح محمد'] as $i => $name) {
            $line = $robe('كحلي', 170 + $i * 3, 65 + $i * 2);
            $this->readyRobe($this->checkout(3 + $i, $name, $petra, [$line]), $line);
        }
        $this->pricing->approve($petra->id, $this->pricing->review($petra)['revision'], $this->reviewer->id);

        foreach (['بيان خالد', 'علاء عادل', 'علا سامر', 'علي سليم', 'ميس يوسف', 'ريم كريم'] as $i => $name) {
            $sash = $this->sash($name, 'أسود', 'ملكي');
            $this->checkout(6 + $i, $name, $codes['HOME26'], [$sash]);
        }
        $batch = $this->batch($this->sash('', 'أسود', 'ملكي'), 6);
        $this->complete($batch, 'cut1', 2);
        $this->assign($batch, 'sew1', 2);
        $this->assign($batch, 'cut1', 4);

        $line = $robe('عنابي', 168, 60);
        $this->readyRobe($this->checkout(12, 'دينا أحمد', $codes['GRAD10'], [$line],
            $catalog->home(6648, 'شارع التدريب، بناية ١٢، الطابق الثاني')), $line);
        $this->checkout(13, 'ياسر أنس', $codes['SAVE2'], [$american], $catalog->campus(583034));
        $this->checkout(14, 'لينا حسن', $codes['GRAD10'], [$this->sash('لينا حسن', 'خمري'), $plain],
            $catalog->home(204411, 'شارع المثال، بناية ٤، شقة ٣'), $this->users['sales1']);
    }

    private function scenarios(): void
    {
        // The walkthrough stays untouched, with its own specification and a single piece.
        $first = $this->sash('ليان العلي', 'أسود');
        $this->order('sales1', 'ليان العلي', [$first], 'ابدأ بالقص مع cut1');
        $this->assign($this->batch($first), 'cut1');

        $class = array_map(fn ($name) => $this->sash($name, 'خمري', 'ملكي'),
            ['أحمد سمير', 'سلمى ناصر', 'سيف طارق', 'روان محمود', 'بلال عمر', 'تالا يوسف']);
        $group = $this->order('sales2', 'دفعة الهندسة', $class, '٤ محجوزة، ١ بالخياطة، ١ بحاجة للقص');
        $this->orders->location(['stand' => 'دفعة الهندسة (تجريبي)', 'kind' => 'embroidered', 'order_id' => $group]);
        $batch = $this->batch($class[0], 5);
        $this->complete($batch, 'cut2', 5);
        $this->complete($batch, 'sew2', 4);
        $this->assign($batch, 'sew2');
        $this->assign($batch, 'plan1');
        $this->assign($batch, 'plan2');
        $this->assign($batch, 'plan2');
        $this->complete($batch, 'plan2');
        $this->assign($batch, 'emb2');

        $cap = $this->item('cap', null, ['شكل الطاقية' => 'مثلث', 'التطريز' => 'مطرّز'],
            ['على الجنب' => 'سلمى', 'من الأعلى' => 'دفعة '.now()->year, 'من الداخل' => 'شكرًا أمي']);
        $this->order('sales1', 'سلمى محمود', [$cap], 'طلب مساعدة بانتظار المتابعة');
        $batch = $this->batch($cap);
        $this->complete($batch, 'cut1');
        $this->work->help($this->assign($batch, 'plan1') + ['question' => 'هل نطرّز سلمى فقط على الجنب أم نضيف اسم العائلة؟'],
            $this->users['plan1']->id);

        $red = $this->sash('رنا حمدان', 'أحمر', 'ملكي', 'مخمل');
        $this->order('sales2', 'رنا حمدان', [$red], 'جاهز للتطريز مع emb1');
        $batch = $this->batch($red);
        foreach (['cut1', 'sew1', 'plan1'] as $key) {
            $this->complete($batch, $key);
        }
        $this->assign($batch, 'emb1');

        $robe = $this->item('robe', 'أسود', [], ['الطول (سم)' => '172', 'الوزن (كغ)' => '68']);
        $this->order('sales1', 'يوسف عادل', [$robe], 'جاهز للتغليف مع pack1');
        $batch = $this->batch($robe);
        $this->complete($batch, 'cut1');
        $this->complete($batch, 'sew2');
        $this->assign($batch, 'pack1');

        $american = $this->item('american_sash', 'كحلي', []) + ['details' => 'مريم حسن · تطريز ذهبي'];
        $round = $this->item('cap', null, ['شكل الطاقية' => 'مدور', 'التطريز' => 'مطرّز'], ['من الأعلى' => 'مريم حسن']);
        $this->order('sales2', 'مريم حسن', [$american, $round], 'قطعتان على رف م بانتظار التجميع');
        foreach ([$american, $round] as $line) {
            $batch = $this->batch($line);
            $this->complete($batch, 'cut2');
            if ($line === $american) {
                $this->complete($batch, 'sew1');
            }
            $this->complete($batch, 'plan2');
            $this->complete($batch, 'emb2', shelf: 'م');
            $this->complete($batch, $line === $american ? 'pack2' : 'sew1', shelf: 'م');
        }

        $plain = $this->item('cap', null, ['شكل الطاقية' => 'مدور', 'التطريز' => 'سادة']);
        $delivery = $this->order('sales1', 'زياد أنور', [$plain], 'مجمّع وجاهز للخروج للتوصيل');
        $batch = $this->batch($plain);
        $this->complete($batch, 'cut2');
        $this->complete($batch, 'sew2');
        $this->pick($delivery, 'collect1');

        $green = $this->item('robe', 'أخضر', [], ['الطول (سم)' => '165', 'الوزن (كغ)' => '60']);
        $this->order('sales2', 'سارة علي', [$green], 'إنجاز تغليف بانتظار الاعتماد');
        $batch = $this->batch($green);
        $this->complete($batch, 'cut1');
        $this->complete($batch, 'sew2');
        $this->complete($batch, 'pack2', pending: true);

        $finished = $this->order('sales1', 'هاشم عيسى', [$plain], 'مثال لطلب خرج للتوصيل');
        $batch = $this->batch($plain);
        $this->complete($batch, 'cut1');
        $this->complete($batch, 'sew1');
        $this->pick($finished, 'collect2');
        app(WorkshopDelivery::class)->dispatch($finished, $this->users['delivery2']->id);

        // A second independent stock batch demonstrates partial approval before a customer order.
        $stock = $this->batch($this->sash('', 'أسود', 'ملكي', 'مخمل'), 50);
        $this->complete($stock, 'cut2', 20);
        $this->assign($stock, 'cut2', 30);
        $this->assign($stock,'sew1',20);
    }
}
