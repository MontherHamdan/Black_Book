<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Services\InventorySashes\WorkshopFlow;
use App\Services\InventorySashes\WorkshopLineDetails;
use App\Services\InventorySashes\WorkshopProduction;
use App\Services\InventorySashes\WorkshopStock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WorkshopController extends Controller
{
    public const SPEC = [
        'product_id' => 'required|integer|min:1', 'quantity' => 'required|integer|between:1,10000',
        'color' => 'nullable|integer|min:1', 'options' => 'sometimes|array', 'options.*' => 'nullable|integer|min:1',
    ];

    private const TASK = ['batch_id' => 'required|integer|min:1', 'stage_id' => 'required|integer|min:1',
        'quantity' => 'required|integer|between:1,10000'];

    public function __construct(private WorkshopProduction $work, private WorkshopStock $stock) {}

    public function index(Request $request)
    {
        $permissions = $request->attributes->get('workshop');
        $manager = $permissions['supervise'];
        $id = $request->user()->id;
        $view = $request->query('view');
        if (! $permissions['follow'] || ! in_array($view, ['help', 'answered'], true)) {
            $view = $permissions['admin']
                ? (in_array($view, ['unassigned', 'assigned', 'approvals', 'reports'], true) ? $view : 'tasks')
                : 'employee';
        }

        $data = compact('manager', 'view');
        if (in_array($view, ['tasks', 'unassigned', 'assigned', 'employee'], true)) {
            $data += $this->tasks($request, $manager);
            $data['shortages'] = $manager ? collect($this->stock->needs())->sum('missing') : 0;
        }
        if (! isset($data['activeGroup']) && in_array($view, ['approvals', 'reports', 'employee'], true)) {
            $data['reports'] = $this->reports($permissions, $id, $view);
        }
        if (! isset($data['activeGroup']) && in_array($view, ['help', 'answered', 'employee'], true)) {
            $data['tickets'] = $this->tickets($permissions, $id, $view);
        }

        return view('inventory_sashes.workshop.index', $data);
    }

    private function tasks(Request $request, bool $manager): array
    {
        $id = $request->user()->id;
        $stages = DB::table('production_stages as s')->join('stage_users as su', 'su.stage_id', 's.id')
            ->where('su.user_id', $id)->pluck('s.name_ar', 's.id');
        $workers = $manager ? DB::table('stage_users as m')->join('workshop_staff as p', 'm.user_id', 'p.user_id')
            ->join('users as w', 'm.user_id', 'w.id')->where('p.active', true)->orderBy('w.name')
            ->get(['m.stage_id', 'w.name', 'w.id'])->groupBy('stage_id') : collect();
        $scope = $manager && in_array($request->query('view'), ['unassigned', 'assigned'], true)
            ? $request->query('view') : 'tasks';
        $queue = DB::table('workshop_units as u')->where('u.self_service', false)->join('workshop_batches as b', 'u.batch_id', 'b.id')
            ->join('production_stages as s', 'u.stage_id', 's.id')
            ->leftJoin('users as w', 'w.id', 'u.worker_id')
            ->whereNull('u.report_id')->whereNull('u.help_id')
            ->when(! $manager, fn ($q) => $q->where('u.worker_id', $id)->whereIn('u.stage_id', $stages->keys()));

        $counts = [];
        if ($manager) {
            $totals = (clone $queue)->selectRaw('COUNT(*) AS total, COUNT(u.worker_id) AS assigned')->first();
            $counts = ['tasks' => (int) $totals->total, 'unassigned' => $totals->total - $totals->assigned, 'assigned' => (int) $totals->assigned];
        }
        $tasks = $queue->when($scope === 'unassigned', fn ($q) => $q->whereNull('u.worker_id'))
            ->when($scope === 'assigned', fn ($q) => $q->whereNotNull('u.worker_id'))
            ->orderBy('u.line_id')->orderBy('u.id')
            ->get(['u.id', 'u.batch_id', 'u.location_id', 'u.worker_id', 'u.line_id', 'u.stage_id', 's.name_ar', 'w.name', 'b.label', 'b.variant']);
        $queueData = $this->taskGroups($request, $tasks, $manager);
        $visible = $manager ? $queueData['groups'] : $queueData['groups']->only((array) $queueData['activeGroup']);
        $pages = $visible->map(function ($items, $key) use ($request, $manager, $queueData) {
            $piles = $items->groupBy(fn ($u) => $u->line_id ? 'u'.$u->id : implode('-', [$u->batch_id, $u->worker_id, $u->location_id]))->values();
            if (! $manager) {
                // A successful report removes this pile. The next one takes its position on refresh.
                $position = $request->integer('job', 1);
                if (! $request->has('job') && $request->integer('page') > 1) {
                    $position = 1 + 20 * ($request->integer('page') - 1);
                }
                $position = max(1, min($piles->count(), $position));

                return new LengthAwarePaginator($piles->forPage($position, 1), $piles->count(), 1, $position, [
                    'pageName' => 'job', 'path' => route('workshop.index'), 'query' => ['group' => $key] + $queueData['filters'],
                ]);
            }
            $piles = $piles->sortBy(fn ($pile) => $pile->first()->worker_id !== null)->values();
            $page = $key === $request->query('group') ? max(1, min((int) ceil($piles->count() / 20), $request->integer('page'))) : 1;

            return new LengthAwarePaginator($piles->forPage($page, 20), $piles->count(), 20, $page,
                ['path' => route('workshop.index'), 'query' => ['group' => $key] + $request->only('category', 'stage', 'view'), 'fragment' => 'group-'.$key]);
        });
        $lineIds = $pages->flatMap(fn ($page) => $page->getCollection()->map(fn ($pile) => $pile->first()->line_id))->filter()->unique();
        $lines = DB::table('workshop_lines')->whereIn('id', $lineIds)
            ->get(['id', 'order_id', 'product_id', 'options', 'configuration', 'label', 'quantity', 'details', 'attachment', 'images'])->keyBy('id');
        $taskCards = collect();
        if (! $manager && $lines->isNotEmpty()) {
            $products = Product::with(['colors', 'optionGroups.values', 'questions', 'detailedQuestions'])
                ->whereIn('id', $lines->pluck('product_id'))->get()->keyBy('id');
            $taskCards = $lines->map(fn ($line) => WorkshopLineDetails::card($line, $products[$line->product_id], [], forTask: true));
        }
        $stockStages = $manager ? $stages : $stages->only(DB::table('workshop_units')->where('self_service', false)->whereIn('stage_id', $stages->keys())
            ->whereNull('line_id')->whereNull('worker_id')->whereNull('report_id')->whereNull('help_id')->distinct()->pluck('stage_id'));
        $places = DB::table('workshop_locations')->when(! $manager, fn ($q) => $q->where(function ($q) use ($lines) {
            $q->whereNull('order_id')->orWhereIn('order_id', $lines->pluck('order_id'));
        }))->orderBy('stand')->orderBy('shelf')->get()->keyBy('id');

        return $queueData + compact('stages', 'workers', 'tasks', 'pages', 'lines', 'places', 'scope', 'counts', 'taskCards', 'stockStages');
    }

    /** Filter only the visible queue, preserving the FIFO order of individual customer pieces. */
    private function taskGroups(Request $request, Collection $tasks, bool $manager): array
    {
        $groups = $tasks->groupBy(fn ($unit) => $unit->stage_id.'-'.$unit->variant);
        [$categories, $variants] = $this->categories($groups, $manager);
        if (! $manager) {
            return $this->employeeGroups($request, $tasks, $categories, $variants);
        }

        $filter = $request->query('category');
        $stage = $request->query('stage');
        if (is_string($filter) && str_starts_with($filter, 'stage-')) {
            // Links saved before the separate stage filter.
            $stage = substr($filter, 6);
        }
        $filter = is_string($filter) && isset($categories[$filter]) ? $filter : null;
        if ($filter !== null) {
            $groups = $groups->only($categories[$filter]['groups']);
        }

        // A short recipe may skip intermediate steps. Keep shared finishing stages at the end.
        $stageNames = $tasks->pluck('name_ar', 'stage_id');
        $positions = DB::table('product_stages')->whereIn('stage_id', $stageNames->keys())
            ->groupBy('stage_id')->selectRaw('stage_id, MAX(position) AS last_position')->pluck('last_position', 'stage_id');
        $visible = $groups->groupBy(fn ($items) => $items->first()->stage_id);
        $stageCounts = $stageNames->sortBy(fn ($name, $id) => $positions->get($id, PHP_INT_MAX))
            ->map(fn ($name, $id) => [
                'name' => $name, 'quantity' => $visible->get($id, collect())->sum(fn ($items) => $items->count()),
            ]);
        $stageFilter = is_string($stage) && $stageCounts->has($stage) ? (int) $stage : null;
        if ($stageFilter !== null) {
            $groups = $groups->filter(fn ($items) => $items->first()->stage_id === $stageFilter);
        }
        $allocation = $groups->map(function ($items) {
            $free = $items->whereNull('worker_id');

            return [
                'free' => $free->count(),
                'snapshot' => WorkshopProduction::queueSnapshot($free->pluck('id')->all()),
                'personalized' => $free->whereNotNull('line_id')->count(),
                'workers' => $items->whereNotNull('worker_id')->groupBy('worker_id')->map(fn ($pieces) => [
                    'name' => $pieces->first()->name, 'quantity' => $pieces->count(),
                ]),
            ];
        });
        $groups = $groups->sortBy(fn ($items, $key) => $allocation[$key]['free'] === 0);

        return compact('groups', 'categories', 'filter', 'stageFilter', 'stageCounts', 'allocation');
    }

    /** Group an employee's work by product and type, keeping individual orders in queue order. */
    private function employeeGroups(Request $request, Collection $tasks, array $categories, array $variants): array
    {
        $filters = [];
        $product = $request->query('product');
        if (is_string($product) && str_starts_with($product, 'product-') && isset($categories[$product])) {
            $filters['product'] = $product;
            $variants = array_intersect_key($variants, array_flip($categories[$product]['groups']));
            foreach ($categories as $id => $category) {
                if (str_starts_with($id, 'product-')) {
                    continue;
                }
                $matches = array_intersect_key($variants, array_flip($category['groups']));
                if ($matches) {
                    $categories[$id]['quantity'] = array_sum(array_column($matches, 'quantity'));
                } else {
                    unset($categories[$id]);
                }
            }
        }
        $type = $request->query('category');
        if (is_string($type) && isset($categories[$type]) && ! str_starts_with($type, 'product-')) {
            $filters['category'] = $type;
            $variants = array_intersect_key($variants, array_flip($categories[$type]['groups']));
        }

        $summaries = collect($variants)->groupBy('key')->map(fn ($rows) => [
            'name' => $rows->first()['name'],
            'details' => $rows->count() === 1 ? $rows->first()['details'] : $rows->pluck('color')->filter()->unique()->implode('، '),
        ]);
        $groups = $tasks->groupBy(function ($unit) use ($variants) {
            $variant = $variants[$unit->stage_id.'-'.$unit->variant] ?? null;

            return $variant ? $variant['key'] : [];
        });
        $key = $request->query('group');
        // Also accept old links to a specific color and fabric.
        $key = is_string($key) ? ($variants[$key]['key'] ?? $key) : null;
        // When the last piece matching a filter is done, do not open an unrelated color.
        $filterExpired = ($request->filled('product') && ! isset($filters['product']))
            || ($request->filled('category') && ! isset($filters['category']));
        $activeGroup = ! $filterExpired && $key !== null && $groups->has($key) ? $key : null;

        return compact('groups', 'categories', 'filters', 'activeGroup', 'summaries');
    }

    private function reports(array $permissions, int $id, string $view): LengthAwarePaginator
    {
        return DB::table('workshop_reports as r')->join('workshop_batches as b', 'b.id', 'r.batch_id')
            ->join('production_stages as s', 'r.stage_id', 's.id')->join('users as w', 'w.id', 'r.worker_id')
            ->join('users as reporter', 'reporter.id', 'r.reported_by')->leftJoin('users as reviewer', 'reviewer.id', 'r.reviewed_by')
            ->join('workshop_locations as p', 'p.id', 'r.location_id')
            ->when(! $permissions['supervise'], fn ($q) => $q->where('r.worker_id', $id))
            ->when($view === 'approvals', fn ($q) => $q->where('r.status', 'pending'))
            ->orderByRaw("CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('r.id')
            ->paginate(30, ['r.id', 'r.batch_id', 'r.status', 'r.quantity', 'r.created_at', 'r.materials', 'r.reviewed_at', 'r.forwarded_at',
                's.name_ar', 'w.name', 'b.label', 'p.stand', 'p.shelf', 'reporter.name as reporter', 'reviewer.name as reviewer'], 'reports')->withQueryString()->fragment('reports');
    }

    private function tickets(array $permissions, int $id, string $view): LengthAwarePaginator
    {
        return DB::table('workshop_help as h')->join('users as w', 'h.worker_id', 'w.id')
            ->join('workshop_batches as b', 'h.batch_id', 'b.id')->join('production_stages as s', 'h.stage_id', 's.id')
            ->leftJoin('workshop_lines as l', 'h.line_id', 'l.id')
            ->when(! $permissions['follow'], fn ($q) => $q->where('h.worker_id', $id))
            ->when($view === 'help', fn ($q) => $q->whereNull('h.answered_at'))
            ->when($view === 'answered', fn ($q) => $q->whereNotNull('h.answered_at'))
            ->orderByRaw('CASE WHEN h.answered_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('h.id')
            ->paginate(20, ['h.*', 's.name_ar', 'b.label', 'w.name', 'l.order_id', 'l.details'], 'help')->withQueryString()->fragment('help');
    }

    /** Count filter choices and describe each employee variant using the product's ordered options. */
    private function categories(Collection $groups, bool $manager): array
    {
        if ($groups->isEmpty() || ($manager && $groups->count() < 2)) {
            return [[], []];
        }
        $batches = DB::table('workshop_batches')->whereIn('id', $groups->map(fn ($items) => $items->first()->batch_id))
            ->get(['id', 'product_id', 'options'])->keyBy('id');
        $products = Product::with('colors', 'optionGroups.values')->whereIn('id', $batches->pluck('product_id'))->get()->keyBy('id');
        $categories = $variants = [];
        foreach ($groups as $key => $items) {
            $batch = $batches[$items->first()->batch_id];
            $product = $products[$batch->product_id];
            $options = json_decode($batch->options, true);
            $labels = ['product-'.$product->id => $product->name];
            if (! $manager) {
                $labels['stage-'.$items->first()->stage_id] = $items->first()->name_ar;
            }
            $type = null;
            $details = [];
            if ($color = $product->colors->find($options['color'] ?? 0)) {
                $details[] = $color->name;
                $labels['color-'.$color->id] = $product->name.' · '.$color->name;
            }
            foreach ($product->optionGroups as $group) {
                if ($option = $group->values->find($options[$group->id] ?? 0)) {
                    $labels['option-'.$option->id] = $group->name.' · '.$option->name;
                    if (! $type) {
                        $type = $option;
                    } else {
                        $details[] = $group->name.' '.$option->name;
                    }
                }
            }
            if (! $manager) {
                $variants[$key] = [
                    'key' => $items->first()->stage_id.'-'.$product->id.'-'.($type?->id ?? 0),
                    'name' => $product->name.($type ? ' · '.$type->name : ''),
                    'details' => implode(' · ', $details),
                    'color' => $color?->name,
                    'quantity' => $items->count(),
                ];
            }
            foreach ($labels as $id => $label) {
                $categories[$id] ??= ['label' => $label, 'quantity' => 0, 'groups' => []];
                $categories[$id]['quantity'] += $items->count();
                $categories[$id]['groups'][] = $key;
            }
        }

        if ($manager) {
            $categories = array_filter($categories, fn ($entry) => count($entry['groups']) < $groups->count());
        }

        return [$categories, $variants];
    }

    private function productionSetup(): array
    {
        $stages = DB::table('production_stages')->orderBy('name_ar')->get()->keyBy('id');
        $steps = DB::table('product_stages')->orderBy('position')->get()->groupBy('product_id');
        $conditions = DB::table('workshop_conditions')->get()->groupBy('product_id')->map->keyBy('stage_id');

        return [$stages, $steps, $conditions];
    }

    private function productionHistory(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'product_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:products,id'],
        ], [
            'date_from.date_format' => 'تاريخ البداية غير صحيح.',
            'date_to.date_format' => 'تاريخ النهاية غير صحيح.',
            'date_to.after_or_equal' => 'تاريخ النهاية لازم يكون نفس تاريخ البداية أو بعده.',
            'product_id.*' => 'اختر منتجًا من القائمة.',
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->errorBag('historyFilters')
                ->redirectTo(route('workshop.production').'#history');
        }
        $filters = array_filter($validator->validated());

        $history = DB::table('workshop_batches')->whereNotExists(fn ($query) => $query->selectRaw('1')
            ->from('workshop_stock_entries')->whereColumn('batch_id', 'workshop_batches.id'));
        $historyProducts = Product::inDisplayOrder()->whereIn('id', (clone $history)->select('product_id'))->pluck('name', 'id');
        if (isset($filters['date_from'])) {
            $history->where('created_at', '>=', $filters['date_from'].' 00:00:00');
        }
        if (isset($filters['date_to'])) {
            $history->where('created_at', '<', CarbonImmutable::parse($filters['date_to'])->addDay()->startOfDay());
        }
        if (isset($filters['product_id'])) {
            $history->where('product_id', $filters['product_id']);
        }
        $batches = $history->orderByDesc('id')->paginate(20)->appends($filters)->fragment('history');

        return [$batches, $historyProducts, $filters];
    }

    public function production(Request $request)
    {
        // Older shortage links used /production?line=…#new.
        if ($request->filled('line')) {
            return redirect()->route('workshop.production.new', ['line' => $request->integer('line')]);
        }

        [$batches, $historyProducts, $filters] = $this->productionHistory($request);
        [$stages, $steps, $conditions] = $this->productionSetup();
        $products = $request->user()->isAdmin()
            ? Product::with('optionGroups.values')->where('is_active', true)->inDisplayOrder()->get()
            : collect();
        $needs = collect($this->stock->needs())->sortByDesc('shortage')->values()->map(function ($row) use ($steps, $conditions, $stages) {
            $options = json_decode($row['line']->options, true);
            $parts = explode(' · ', $row['line']->label);
            $row['name'] = implode(' · ', array_splice($parts, 0, isset($options['color']) ? 2 : 1));
            $row['details'] = implode(' · ', $parts);
            $row['toProduce'] = $row['missing'];
            $row['missing'] = $row['shortage'];
            if ($row['toProduce']) {
                $product = $row['line']->product_id;
                foreach ($steps->get($product, []) as $step) {
                    $condition = $conditions[$product][$step->stage_id] ?? null;
                    if (! $condition || ($options[$condition->group_id] ?? null) === $condition->option_id) {
                        $row['firstStage'] = $stages[$step->stage_id]->name_ar;
                        break;
                    }
                }
            }

            return $row;
        });
        $totals = [
            'demand' => $needs->sum('demand'), 'ready' => $needs->sum('ready'),
            'missing' => $needs->sum('missing'),
        ];

        $flow = WorkshopFlow::rows($stages);

        return view('inventory_sashes.workshop.production', compact('flow',
            'products', 'stages', 'needs', 'totals', 'steps', 'conditions', 'batches', 'historyProducts', 'filters'
        ));
    }

    public function createBatch(Request $request)
    {
        [$stages, $steps, $conditions] = $this->productionSetup();
        $products = Product::with(['colors', 'optionGroups.values'])->where('is_active', true)->inDisplayOrder()->get();
        if (config('workshop.self_service', true)) {
            $steps = $steps->map(fn ($route) => $route->take(1)->filter(fn ($step) =>
                ($step->stock_after ?? true) && WorkshopStock::isCut($stages[$step->stage_id])));
            $products = $products->filter(fn ($product) => $steps->get($product->id)?->isNotEmpty());
        }
        $line = $request->integer('line');
        $orderLine = $request->integer('order_line');
        $prefill = $orderLine ? $this->stock->orderLineNeed($orderLine)
            : ($line ? collect($this->stock->needs())->first(fn ($row) => $row['line']->id === $line && $row['missing']) : null);
        $materials = DB::table('product_stage_materials as m')->join('stock_items as i', 'm.stock_item_id', 'i.id')
            ->get(['m.product_stage_id', 'm.quantity_per_piece', 'i.name', 'i.unit', 'i.quantity'])->groupBy('product_stage_id');

        return view('inventory_sashes.workshop.production-create', compact('products', 'stages', 'steps', 'conditions', 'materials', 'prefill', 'orderLine'));
    }

    public function stage(int $stage, Request $request)
    {
        abort_if(config('workshop.self_service', true), 409);
        DB::table('production_stages')->where('id', $stage)->update(['per_order' => $request->boolean('per_order')]);

        return back()->with('success', 'تغيّر توقيت المرحلة لأوامر الإنتاج الجديدة.');
    }

    public function condition(Request $request)
    {
        $data = $request->validate(['product_id' => 'required|integer', 'stage_id' => 'required|integer', 'option_id' => 'nullable|integer|min:1']);
        $key = array_intersect_key($data, array_flip(['product_id', 'stage_id']));
        DB::transaction(function () use ($key, $data) {
            $product = Product::lockForUpdate()->findOrFail($data['product_id']);
            abort_unless(DB::table('product_stages')->where($key)->exists(), 404);
            if (! empty($data['option_id'])) {
                $group = $product->optionGroups()->where('display', 'choice')->whereHas('values', fn ($q) => $q->whereKey($data['option_id']))->firstOrFail();
                DB::table('workshop_conditions')->updateOrInsert($key, ['option_id' => $data['option_id'], 'group_id' => $group->id]);
            } else {
                DB::table('workshop_conditions')->where($key)->delete();
            }
        });

        return back()->with('success', 'تم حفظ شرط تنفيذ المرحلة للأوامر الجديدة.');
    }

    public function start(Request $request)
    {
        $id = $this->stock->start($request->validate(self::SPEC + [
            'submission' => 'required|uuid', 'order_line' => 'sometimes|integer|min:1',
        ]), $request->user()->id);

        if (config('workshop.self_service', true)) {
            return redirect()->route('workshop.bags')->with('success', 'تم إنشاء أمر القص رقم '.$id.'.');
        }

        return redirect()->route('workshop.index')->with('success', 'أمر إنتاج رقم '.$id.' جاهز للتوزيع.');
    }

    public function assign(Request $request)
    {
        $data = $request->validate(self::TASK + ['unit_id' => 'required|integer|min:1', 'worker_id' => 'nullable|integer|min:1']);
        $this->work->assign($data, $request->user()->id);

        return $this->assignmentResult($data);
    }

    public function assignSplit(Request $request)
    {
        $data = $request->validate([
            'stage_id' => 'required|integer|min:1',
            'variant' => 'required|string|size:64',
            'snapshot' => 'required|string|size:64',
            'allocations' => 'required|array',
            'allocations.*' => 'nullable|integer|min:0',
        ], [
            'allocations.required' => 'اكتب كمية لموظف واحد على الأقل.',
            'allocations.*.integer' => 'أدخل عددًا صحيحًا من القطع لكل موظف.',
            'allocations.*.min' => 'لا يمكن توزيع كمية سالبة.',
        ]);
        $allocations = array_filter(array_map('intval', $data['allocations']));
        $remaining = $this->work->assignSplit($data['stage_id'], $data['variant'], $data['snapshot'], $allocations);
        $quantity = array_sum($allocations);
        $pieces = $quantity.($quantity >= 3 && $quantity <= 10 ? ' قطع' : ' قطعة');

        return back()->with('success', "تم توزيع $pieces. المتبقي بدون توزيع $remaining.");
    }

    public function assignNext(Request $request)
    {
        $data = $request->validate(['variant' => 'required|string|size:64', 'worker_id' => 'required|integer|min:1',
            'stage_id' => 'required|integer|min:1', 'quantity' => 'required|integer|between:1,10000']);
        $this->work->assignNext($data);

        return $this->assignmentResult($data);
    }

    private function assignmentResult(array $data)
    {
        $quantity = (int) $data['quantity'];
        $pieces = $quantity.($quantity >= 3 && $quantity <= 10 ? ' قطع' : ' قطعة');
        if (empty($data['worker_id'])) {
            return back()->with('success', "أُعيدت $pieces إلى قائمة انتظار التوزيع.");
        }
        $worker = DB::table('users')->where('id', $data['worker_id'])->value('name');
        $stage = DB::table('production_stages')->where('id', $data['stage_id'])->value('name_ar');

        return back()->with('success', "تم إسناد $pieces إلى $worker في مرحلة $stage.");
    }

    public function report(Request $request)
    {
        $data = $request->validate(self::TASK + ['unit_id' => 'nullable|integer|min:1', 'worker_id' => 'nullable|integer|min:1',
            'submission' => 'required|uuid', 'location_id' => 'required|integer|min:1']);
        $id = $this->work->report($data, $request->user(), $request->attributes->get('workshop')['supervise']);
        $handoff = DB::table('workshop_reports as r')->join('workshop_locations as p', 'p.id', 'r.location_id')
            ->where('r.id', $id)->whereNotNull('r.forwarded_at')->first(['p.stand', 'p.shelf', 'p.kind', 'p.order_id', 'r.unit_ids']);
        if ($handoff) {
            $message = 'تم التخطيط وانتقلت القطعة إلى التطريز.';
            if ($handoff->kind === 'embroidered' || $handoff->order_id) {
                $piece = json_decode($handoff->unit_ids, true)[0];
                $message .= ' موقع القطعة #'.$piece.' · ستاند '.$handoff->stand.(filled($handoff->shelf) ? ' · رف '.$handoff->shelf : '');
            }

            return back()->with('success', $message);
        }

        return back()->with('success', 'سُجّل الإنجاز بانتظار اعتماد الإدارة.');
    }

    public function review(int $report, string $decision, Request $request)
    {
        $this->work->review($report, $request->user(), $decision === 'approve');

        return back()->with('success', $decision === 'approve' ? 'اعتُمد الإنجاز.' : 'رُفض الإنجاز.');
    }

    public function help(Request $request)
    {
        $data = $request->validate(self::TASK + ['unit_id' => 'required|integer|min:1', 'question' => 'required|string|max:2000']);
        $this->work->help($data, $request->user()->id);

        return back()->with('success', 'وصل سؤالك لفريق المتابعة. القطع معلّقة لحين الرد.');
    }

    public function answer(int $ticket, Request $request)
    {
        $this->work->answer($ticket, $request->validate(['answer' => 'required|string|max:2000', 'correction' => 'nullable|string|max:2000']), $request->user()->id);

        return back()->with('success', 'وصل الرد للموظف وعادت القطع لمهامه.');
    }
}
