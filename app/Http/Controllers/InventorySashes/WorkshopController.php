<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Services\InventorySashes\WorkshopProduction;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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
        $view = $permissions['admin']
            ? (in_array($view, ['unassigned', 'approvals', 'reports', 'help', 'answered'], true) ? $view : 'tasks')
            : 'employee';

        $data = compact('manager', 'view');
        if (in_array($view, ['tasks', 'unassigned', 'employee'], true)) {
            $data += $this->tasks($request, $manager, $view === 'unassigned');
            $data['shortages'] = $manager ? collect($this->stock->needs())->sum('missing') : 0;
        }
        if (in_array($view, ['approvals', 'reports', 'employee'], true)) {
            $data['reports'] = $this->reports($permissions, $id, $view);
        }
        if (in_array($view, ['help', 'answered', 'employee'], true)) {
            $data['tickets'] = $this->tickets($permissions, $id, $view);
        }

        return view('inventory_sashes.workshop.index', $data);
    }

    private function tasks(Request $request, bool $manager, bool $unassigned): array
    {
        $id = $request->user()->id;
        $stages = DB::table('production_stages as s')->join('stage_users as su', 'su.stage_id', 's.id')
            ->where('su.user_id', $id)->pluck('s.name_ar', 's.id');
        $workers = $manager ? DB::table('stage_users as m')->join('workshop_staff as p', 'm.user_id', 'p.user_id')
            ->join('users as w', 'm.user_id', 'w.id')->where('p.active', true)->orderBy('w.name')
            ->get(['m.stage_id', 'w.name', 'w.id'])->groupBy('stage_id') : collect();
        $tasks = DB::table('workshop_units as u')->join('workshop_batches as b', 'u.batch_id', 'b.id')
            ->join('production_stages as s', 'u.stage_id', 's.id')
            ->leftJoin('users as w', 'w.id', 'u.worker_id')
            ->whereNull('u.report_id')->whereNull('u.help_id')
            ->when($unassigned, fn ($q) => $q->whereNull('u.worker_id'))
            ->when(! $manager, fn ($q) => $q->where('u.worker_id', $id)->whereIn('u.stage_id', $stages->keys()))
            ->orderBy('u.line_id')->orderBy('u.id')
            ->get(['u.id', 'u.batch_id', 'u.location_id', 'u.worker_id', 'u.line_id', 'u.stage_id', 's.name_ar', 'w.name', 'b.label', 'b.variant']);
        $groups = $tasks->groupBy(fn ($u) => $u->stage_id.'-'.$u->variant);
        $categories = $this->categories($groups);
        $filter = $request->query('category');
        if (is_string($filter) && isset($categories[$filter])) {
            $groups = $groups->only($categories[$filter]['groups']);
        }
        $pages = $groups->map(function ($items, $key) use ($request) {
            $piles = $items->groupBy(fn ($u) => $u->line_id ? 'u'.$u->id : implode('-', [$u->batch_id, $u->worker_id, $u->location_id]))->values();
            $page = $key === $request->query('group') ? max(1, min((int) ceil($piles->count() / 20), $request->integer('page'))) : 1;

            return new LengthAwarePaginator($piles->forPage($page, 20), $piles->count(), 20, $page,
                ['path' => route('workshop.index'), 'query' => ['group' => $key] + $request->only('category', 'view'), 'fragment' => 'group-'.$key]);
        });
        $lineIds = $pages->flatMap(fn ($page) => $page->getCollection()->map(fn ($pile) => $pile->first()->line_id))->filter()->unique();
        $lines = DB::table('workshop_lines')->whereIn('id', $lineIds)->get(['id', 'order_id', 'details', 'attachment', 'images'])->keyBy('id');
        $places = DB::table('workshop_locations')->when(! $manager, fn ($q) => $q->where(function ($q) use ($lines) {
            $q->whereNull('order_id')->orWhereIn('order_id', $lines->pluck('order_id'));
        }))->orderBy('stand')->orderBy('shelf')->get()->keyBy('id');

        return compact('stages', 'workers', 'tasks', 'groups', 'categories', 'pages', 'lines', 'places');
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
            ->paginate(30, ['r.id', 'r.batch_id', 'r.status', 'r.quantity', 'r.created_at', 'r.materials', 'r.reviewed_at',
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

    /** Count each attribute within the employee's own queue, across combinations of fabric and color. */
    private function categories($groups): array
    {
        if ($groups->count() < 2) {
            return [];
        }
        $batches = DB::table('workshop_batches')->whereIn('id', $groups->map(fn ($items) => $items->first()->batch_id))
            ->get(['id', 'product_id', 'options'])->keyBy('id');
        $products = Product::with('colors', 'optionGroups.values')->whereIn('id', $batches->pluck('product_id'))->get()->keyBy('id');
        $categories = [];
        foreach ($groups as $key => $items) {
            $batch = $batches[$items->first()->batch_id];
            $product = $products[$batch->product_id];
            $options = json_decode($batch->options, true);
            $labels = ['stage-'.$items->first()->stage_id => $items->first()->name_ar];
            if ($color = $product->colors->find($options['color'] ?? 0)) {
                $labels['color-'.$color->id] = $product->name.' · '.$color->name;
            }
            foreach ($product->optionGroups as $group) {
                if ($option = $group->values->find($options[$group->id] ?? 0)) {
                    $labels['option-'.$option->id] = $group->name.' · '.$option->name;
                }
            }
            foreach ($labels as $id => $label) {
                $categories[$id] ??= ['label' => $label, 'quantity' => 0, 'groups' => []];
                $categories[$id]['quantity'] += $items->count();
                $categories[$id]['groups'][] = $key;
            }
        }

        return array_filter($categories, fn ($entry) => count($entry['groups']) < $groups->count());
    }

    public function production(Request $request)
    {
        $products = Product::with(['colors', 'optionGroups.values'])->where('is_active', true)->inDisplayOrder()->get();
        $stages = DB::table('production_stages')->orderBy('name_ar')->get()->keyBy('id');
        $needs = collect($this->stock->needs())->sortByDesc('missing')->values()->all();
        $prefill = collect($needs)->first(fn ($row) => $row['line']->id === $request->integer('line') && $row['missing']);
        $steps = DB::table('product_stages')->orderBy('position')->get()->groupBy('product_id');
        $conditions = DB::table('workshop_conditions')->get()->groupBy('product_id')->map->pluck('option_id', 'stage_id');
        $materials = DB::table('product_stage_materials as m')->join('stock_items as i', 'm.stock_item_id', 'i.id')
            ->get(['m.product_stage_id', 'm.quantity_per_piece', 'i.name', 'i.unit', 'i.quantity'])->groupBy('product_stage_id');
        $batches = DB::table('workshop_batches')->orderByDesc('id')->paginate(20);

        return view('inventory_sashes.workshop.production', compact('products', 'stages', 'needs', 'prefill', 'steps', 'conditions', 'materials', 'batches'));
    }

    public function stage(int $stage, Request $request)
    {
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
        $id = $this->stock->start($request->validate(self::SPEC + ['submission' => 'required|uuid']), $request->user()->id);

        return redirect()->route('workshop.index')->with('success', 'أمر إنتاج رقم '.$id.' جاهز للتوزيع.');
    }

    public function assign(Request $request)
    {
        $this->work->assign($request->validate(self::TASK + ['unit_id' => 'required|integer|min:1', 'worker_id' => 'nullable|integer|min:1']), $request->user()->id);

        return back()->with('success', 'تم تحديث توزيع القطع.');
    }

    public function assignNext(Request $request)
    {
        $this->work->assignNext($request->validate(['variant' => 'required|string|size:64', 'worker_id' => 'required|integer|min:1',
            'stage_id' => 'required|integer|min:1', 'quantity' => 'required|integer|between:1,10000']));

        return back()->with('success', 'تم توزيع القطع حسب أولوية دخول الطلبات.');
    }

    public function report(Request $request)
    {
        $data = $request->validate(self::TASK + ['unit_id' => 'nullable|integer|min:1', 'worker_id' => 'nullable|integer|min:1',
            'submission' => 'required|uuid', 'location_id' => 'required|integer|min:1']);
        $this->work->report($data, $request->user(), $request->attributes->get('workshop')['supervise']);

        return back()->with('success', 'سُجّل الإنجاز بانتظار اعتماد الإدارة.');
    }

    public function review(int $report, string $decision, Request $request)
    {
        $this->work->review($report, $request->user(), $decision === 'approve');

        return back()->with('success', $decision === 'approve' ? 'اعتُمد الإنجاز ورُحّلت الكمية.' : 'أعيدت القطع للموظف.');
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
