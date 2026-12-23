<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Services\InventorySashes\WorkshopBlanks;
use App\Services\InventorySashes\WorkshopInventory;
use App\Services\InventorySashes\WorkshopOrderStages;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkshopInventoryController extends Controller
{
    public function __construct(private WorkshopInventory $inventory) {}

    public function index()
    {
        $rows = $this->inventory->inventory();
        $sewn = $this->inventory->sewn();
        $places = DB::table('workshop_locations')->get()->keyBy('id');
        $entries = DB::table('workshop_stock_entries as e')->join('users as a', 'a.id', 'e.created_by')
            ->select('e.*', 'a.name')->orderByDesc('e.id')->paginate(15)->fragment('entries');

        return view('inventory_sashes.workshop.inventory', compact('rows', 'places', 'entries', 'sewn'));
    }

    public function season()
    {
        $eligible = $this->stockStages()->filter(function ($steps) {
            $step = $steps->first();
            if ($step && WorkshopStock::isCut($step)) {
                $step = $steps->get(1);
            }

            return $step && WorkshopBlanks::sewing($step);
        });
        $products = Product::with(['colors', 'optionGroups.values', 'detailedQuestions'])->where('is_active', true)
            ->whereIn('id', $eligible->keys())->inDisplayOrder()->get();

        return view('inventory_sashes.workshop.season', compact('products'));
    }

    public function sew(Request $request)
    {
        $data = $request->validate(WorkshopController::SPEC + [
            'submission' => 'required|uuid', 'answers' => 'sometimes|array', 'answers.*' => 'nullable|string|max:50',
        ]);
        $id = $this->inventory->sew($data, $request->user()->id);

        return redirect()->route('workshop.inventory')->with('success', 'أمر خياطة المخزون رقم '.$id.' متاح للحجز.');
    }

    public function create(Request $request)
    {
        $shelves = $this->inventory->shelves()->get()->keyBy('id');
        $location = $shelves->get($request->integer('location'));
        $prefill = null;
        $count = null;
        if ($request->filled('variant')) {
            $variant = $request->query('variant');
            abort_unless(is_string($variant) && preg_match('/^[a-f0-9]{64}$/D', $variant), 404);
            $profile = DB::table('workshop_blank_profiles')->where('variant', $variant)->first();
            $item = $profile ? DB::table('workshop_batches as b')->join('workshop_units as u', 'u.batch_id', 'b.id')
                ->where('u.blank_id', $profile->id)->first(['b.*'])
                : DB::table('workshop_batches')->where('variant', $variant)->first();
            if ($item && $profile) {
                $item->variant = $variant;
                $item->label = $profile->label;
            }
            abort_unless($item, 404);
            if ($request->filled('location')) {
                abort_unless($location, 404);
                $count = $this->inventory->freeOnShelf($item->variant, $location->id)->count();
            }
        } elseif ($request->filled('line')) {
            $item = DB::table('workshop_lines')->find($request->integer('line'));
        }
        if (isset($item)) {
            $prefill = ['line' => $item];
        }
        $products = $count === null
            ? Product::with(['colors', 'optionGroups.values', 'detailedQuestions'])->select('products.*')
                ->selectSub(DB::table('product_stages')->selectRaw('1')->whereColumn('product_id', 'products.id')->limit(1), 'has_route')
                ->where('is_active', true)->inDisplayOrder()->get()
            : collect();

        $stockStages = $count === null && config('workshop.self_service', true) ? $this->stockStages() : collect();

        return view('inventory_sashes.workshop.inventory-form', compact('shelves', 'location', 'count', 'prefill', 'products', 'stockStages'));
    }

    private function stockStages(): Collection
    {
        // A conditional personalisation stage only blocks later stock stages when its option is selected.
        return DB::table('product_stages as ps')->join('production_stages as s', 's.id', 'ps.stage_id')
            ->leftJoin('workshop_conditions as c', fn ($join) => $join->on('ps.product_id', 'c.product_id')->on('ps.stage_id', 'c.stage_id'))
            ->orderBy('ps.position')->get(['ps.product_id', 's.id', 's.name_ar', 's.code', 's.is_active', 'c.option_id'])
            ->groupBy('product_id')->map(function ($steps) {
                $allowed = collect();
                $exclude = [];
                foreach ($steps as $stage) {
                    if (! $stage->is_active || WorkshopOrderStages::role($stage)) {
                        if (! $stage->option_id) {
                            break;
                        }
                        $exclude[] = $stage->option_id;

                        continue;
                    }
                    $stage->exclude = array_unique($exclude);
                    $allowed->push($stage);
                }

                return $allowed;
            });
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'completed_stage' => 'nullable|integer|min:1', 'answers' => 'sometimes|array', 'answers.*' => 'nullable|string|max:50',
            'submission' => 'required|uuid', 'kind' => 'required|in:opening,count',
            'location_id' => $request->input('kind') === 'opening' && $request->input('location_id') === 'new'
                ? 'required|in:new' : 'required|integer|min:1',
            'stand' => 'nullable|required_if:location_id,new|string|max:80', 'shelf' => 'nullable|string|max:80',
            'note' => 'nullable|required_if:kind,count|string|max:500',
            'quantity' => $request->input('kind') === 'count' ? 'required|integer|between:0,10000000' : 'required|integer|between:1,10000',
            'expected' => 'required_if:kind,count|integer|min:0', 'variant' => 'required_if:kind,count|string|size:64',
        ] + WorkshopController::SPEC);
        $entry = $this->inventory->record($data, $request->user()->id);
        $balance = $entry->before_qty + $entry->delta - $entry->allocated;
        $message = ($entry->kind === 'count' ? 'تم حفظ الجرد' : 'تم تسجيل الرصيد الافتتاحي').' · '.$entry->label;
        if ($entry->allocated) {
            $message .= ' · حُجز للطلبات المفتوحة '.$entry->allocated;
        }

        return redirect()->route('workshop.inventory')->with('success', $message.' · المتاح في الموقع بعد الحركة '.$balance);
    }

    public function units(string $variant)
    {
        $profile = DB::table('workshop_blank_profiles')->where('variant', $variant)->first();
        $units = DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('workshop_blank_profiles as bp', 'bp.id', 'u.blank_id')
            ->leftJoin('workshop_sewing_runs as run', 'run.id', 'u.sewing_run_id')
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            ->leftJoin('production_stages as s', 's.id', 'u.stage_id')
            ->leftJoin('workshop_stock_entries as e', 'e.batch_id', 'b.id')
            ->leftJoin('workshop_stock_entries as w', 'w.id', 'u.withdrawal_id')
            ->when($profile, fn ($q) => $q->where('u.blank_id', $profile->id), fn ($q) => $q->where('b.variant', $variant))
            ->select('u.*', 'b.label', 'bp.label as blank_label', 'run.label as sewn_label', 'b.created_at', 'l.order_id', 'o.dispatched_at', 's.name_ar',
                'e.kind', 'e.location_id as initial_location', 'w.created_at as removed_at')
            ->orderByRaw('u.withdrawal_id IS NOT NULL, u.picked_at IS NOT NULL')->orderByDesc('u.id')->paginate(25);
        abort_if($units->isEmpty(), 404);
        $places = DB::table('workshop_locations')->get()->keyBy('id');
        $reports = DB::table('workshop_reports as r')->join('production_stages as s', 's.id', 'r.stage_id')
            ->join('users as worker', 'worker.id', 'r.worker_id')
            ->whereIn('r.batch_id', $units->pluck('batch_id'))
            ->where(fn ($q) => $q->where('r.status', 'approved')->orWhereNotNull('r.forwarded_at'))
            ->orderBy('r.id')->get(['r.unit_ids', 'r.location_id', 'r.reviewed_at', 'r.reviewed_by', 'r.forwarded_at', 's.name_ar', 'worker.name as worker']);
        $steps = [];
        $visible = array_flip($units->pluck('id')->all());
        foreach ($reports as $report) {
            foreach (json_decode($report->unit_ids, true) as $id) {
                if (isset($visible[$id])) {
                    $steps[$id][] = $report;
                }
            }
        }

        return view('inventory_sashes.workshop.inventory-units', compact('units', 'places', 'steps', 'profile'));
    }
}
