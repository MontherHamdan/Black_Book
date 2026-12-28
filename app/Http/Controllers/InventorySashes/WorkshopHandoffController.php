<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Services\InventorySashes\WorkshopHandoffs;
use App\Services\InventorySashes\WorkshopLineDetails;
use App\Services\InventorySashes\WorkshopOrderStages;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkshopHandoffController extends Controller
{
    private const SELECTION = [
        'amounts' => 'sometimes|array|max:500', 'amounts.*' => 'integer|between:1,10000',
        'stage_id' => 'required|integer|min:1', 'jobs' => 'required|array|min:1|max:500',
        'jobs.*' => 'required|integer|min:1|distinct',
    ];

    public function __construct(private WorkshopHandoffs $work) {}

    private function helpStages(Request $request): Collection
    {
        return $request->attributes->get('workshopStages')
            ->filter(fn ($stage) => in_array(WorkshopOrderStages::role($stage), ['التخطيط', 'التطريز'], true))->pluck('id');
    }

    public function index(Request $request)
    {
        $actor = $request->user()->id;
        $manager = $request->attributes->get('workshop')['supervise'];
        $names = DB::table('production_stages')->pluck('name_ar', 'id')->map(fn ($name) => preg_replace('/\s*\(تجريبي\)$/u', '', $name));
        $stages = $names->only($request->attributes->get('workshopStages')->pluck('id')->all());
        $cutOnly = $request->attributes->get('workshopCutOnly');
        $createdBags = DB::table('workshop_bags')->whereIn('id', session('bags', []))->where('created_by', $actor)->pluck('to_stage', 'id');
        $cuts = $this->work->cuts($actor, $stages->keys()->all());
        $jobs = $cutOnly ? collect() : $this->work->jobs($actor, $stages->keys()->all());
        $assigned = $jobs->filter(fn ($job) => $job->first()->worker_id);
        $lines = DB::table('workshop_lines')->whereIn('id', $assigned->flatten(1)->pluck('line_id')->filter()->unique())->get()->keyBy('id');
        $helpStages = $this->helpStages($request);
        $tickets = $helpStages->isEmpty() || $lines->isEmpty() ? collect() : DB::table('workshop_help')
            ->where('worker_id', $actor)->whereIn('stage_id', $helpStages)->whereIn('line_id', $lines->keys())
            ->orderBy('id')->get(['id', 'stage_id', 'line_id', 'question', 'answer', 'answered_at'])
            ->keyBy(fn ($ticket) => $ticket->stage_id.'-'.$ticket->line_id);
        $products = Product::with(['colors', 'optionGroups.values', 'questions', 'detailedQuestions'])
            ->whereIn('id', $lines->pluck('product_id'))->get()->keyBy('id');
        $cards = $lines->map(fn ($line) => WorkshopLineDetails::card($line, $products[$line->product_id], [], forTask: true));
        $places = DB::table('workshop_locations')->where(function ($q) use ($jobs) {
            $q->where(fn ($q) => $q->where('kind', 'plain')->whereNull('order_id'))
                ->orWhereIn('id', array_values(session('locations', [])))
                ->orWhereIn('id', $jobs->flatten(1)->pluck('location_id')->filter()->unique());
        })->get()->keyBy('id');
        $history = DB::table('workshop_bags as b')->join('users as sender', 'sender.id', 'b.created_by')
            ->leftJoin('users as recipient', 'recipient.id', 'b.received_by')
            ->when(! $manager, fn ($q) => $q->where(fn ($q) => $q->where('b.created_by', $actor)->orWhere('b.received_by', $actor)))
            ->orderByDesc('b.id')->paginate(20, ['b.id', 'b.from_stage', 'b.to_stage', 'b.created_at', 'b.created_by',
                'b.received_at', 'sender.name as sender', 'recipient.name as recipient'])->fragment('history');
        $contents = $this->contents($history->pluck('id')->all());
        $progress = $manager ? DB::table('workshop_units as u')->join('workshop_batches as b', 'b.id', 'u.batch_id')
            ->leftJoin('users as w', 'w.id', 'u.worker_id')->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')
            ->leftJoin('workshop_sewing_runs as run', 'run.id', 'u.sewing_run_id')
            ->leftJoin('workshop_blank_profiles as bp', 'bp.id', 'u.blank_id')
            ->where('u.self_service', true)->whereNotNull('u.stage_id')
            ->groupBy('u.stage_id', 'u.worker_id', 'w.name', 'u.bag_id', 'l.order_id', 'u.sewing_run_id', 'u.batch_id', 'b.label', 'run.label', 'bp.label', 'u.stock_pick')
            ->orderBy('u.stage_id')->orderBy('u.batch_id')
            ->selectRaw('u.stage_id, w.name, u.bag_id, l.order_id, u.sewing_run_id, u.batch_id, u.stock_pick, COALESCE(bp.label, run.label, b.label) AS label, COUNT(*) AS qty')
            ->paginate(30, ['*'], 'progress')->fragment('progress') : null;

        return view('inventory_sashes.workshop.bags', compact('createdBags', 'jobs', 'cuts', 'cutOnly', 'stages', 'names', 'manager', 'places', 'cards',
            'history', 'contents', 'progress', 'helpStages', 'tickets'));
    }

    private function contents(array $ids)
    {
        return DB::table('workshop_bag_lines as bl')->join('workshop_lines as l', 'l.id', 'bl.line_id')
            ->join('workshop_orders as o', 'o.id', 'l.order_id')->join('products as p', 'p.id', 'l.product_id')
            ->whereIn('bl.bag_id', $ids)->orderBy('l.order_id')
            ->get(['bl.bag_id', 'bl.quantity', 'l.order_id', 'o.customer', 'p.name'])->groupBy('bag_id');
    }

    public function claim(Request $request)
    {
        $data = $request->validate(self::SELECTION, ['jobs.required' => 'حدّد طلبًا واحدًا على الأقل للحجز.']);
        $this->work->claim($request->user()->id, $data['stage_id'], $data['jobs'], $data['amounts'] ?? []);

        return redirect()->route('workshop.bags')->with('success', 'تم الحجز. افتح تفاصيل التنفيذ تحت «شغلي».');
    }

    public function help(Request $request)
    {
        $data = $request->validate([
            'stage_id' => 'required|integer|min:1', 'job_id' => 'required|integer|min:1',
            'line_id' => 'required|integer|min:1', 'question' => 'required|string|max:2000',
        ], ['question.required' => 'اكتب سؤالك لفريق المتابعة.', 'question.max' => 'اكتب السؤال في ٢٠٠٠ حرف أو أقل.']);
        abort_unless($this->helpStages($request)->contains((int) $data['stage_id']), 403);
        $this->work->help($request->user()->id, $data['stage_id'], $data['job_id'], $data['line_id'], $data['question']);

        return redirect()->route('workshop.bags')->with('success', 'وصل سؤالك لفريق المتابعة. سيظهر الرد على الطلب في «شغلي».');
    }

    public function finish(Request $request)
    {
        $data = $request->validate(self::SELECTION + [
            'shelf' => 'nullable|integer|min:1', 'quantity' => 'sometimes|required|integer|min:1',
        ], [
            'jobs.required' => 'حدّد الشغل المنجز أولًا.',
            'quantity.*' => 'أدخل عدد القطع المنجزة كعدد صحيح أكبر من صفر.',
        ]);
        $quantity = $data['quantity'] ?? null;
        $result = $this->work->finish($request->user()->id, $data['stage_id'], $data['jobs'], $data['shelf'] ?? null, $quantity, $data['amounts'] ?? []);
        $redirect = count($result['bags']) === 1
            ? redirect()->route('workshop.bags.label', $result['bags'][0]) : redirect()->route('workshop.bags');

        return $redirect->with($result)->with('success', $quantity
            ? 'تم تسجيل قص '.$quantity.' قطعة.'
            : ($result['picked'] ? 'تم تجهيز الكيس. من المخزون '.$result['picked'].' · إنجاز جديد '.$result['worked'] : 'تم إنهاء الشغل وتسجيل الإنجاز.'));
    }

    public function receive(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:64']);
        $id = $this->work->receive($request->user()->id, $data['code']);

        return redirect()->route('workshop.bags')->with('success', 'استلمت الكيس رقم '.$id.' وبدأ العمل على كل طلباته.');
    }

    public function label(Request $request, int $bag)
    {
        $bag = DB::table('workshop_bags')->find($bag);
        abort_unless($bag && ($request->attributes->get('workshop')['supervise'] || $bag->created_by === $request->user()->id), 404);
        $lines = $this->contents([$bag->id])[$bag->id];
        $names = DB::table('production_stages')->pluck('name_ar', 'id')->map(fn ($name) => preg_replace('/\s*\(تجريبي\)$/u', '', $name));
        $places = DB::table('workshop_locations')->whereIn('id', array_values(session('locations', [])))->get()->keyBy('id');

        return response()->view('inventory_sashes.workshop.bag-label', compact('bag', 'lines', 'names', 'places'))
            ->header('Cache-Control', 'private, no-store');
    }
}
