<?php

namespace App\Services\InventorySashes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DashboardProduction
{
    public function __construct(private DashboardScope $scope) {}

    public function summary(DashboardPeriod $period, CarbonImmutable $now): array
    {
        $month = $period->end->subDay()->startOfMonth();
        $next = $month->addMonth();
        $today = $now->startOfDay();
        $tomorrow = $today->addDay();

        $stages = DB::table('production_stages')->orderBy('id')->get(['id', 'name_ar', 'is_active'])
            ->mapWithKeys(fn ($stage) => [$stage->id => [
                'name' => $stage->name_ar, 'active' => $stage->is_active, 'waiting' => 0, 'working' => 0,
                'help' => 0, 'review' => 0, 'today' => 0, 'approved' => 0,
            ]])->all();

        $jobs = $this->scope->units(DB::table('workshop_units as u'))
            ->leftJoin('workshop_lines as l', 'l.id', 'u.line_id')->leftJoin('workshop_orders as o', 'o.id', 'l.order_id')
            // A stock pick is a handoff of a finished blank, not a second production job.
            ->where('u.stock_pick', false)
            ->whereNull('u.withdrawal_id')->whereNull('u.picked_at')->whereNull('o.dispatched_at')->whereNotNull('u.stage_id')
            ->selectRaw("u.stage_id, u.worker_id, u.self_service, COUNT(*) AS qty, CASE
                WHEN u.report_id IS NOT NULL THEN 'review'
                WHEN u.help_id IS NOT NULL THEN 'help'
                WHEN u.worker_id IS NULL THEN 'waiting' ELSE 'working' END AS state")
            ->groupBy('u.stage_id', 'u.worker_id', 'u.self_service', 'state')->get();

        $work = [];
        foreach (DB::table('stage_users')->get(['stage_id', 'user_id']) as $membership) {
            $work[$membership->user_id][$membership->stage_id] = [];
        }
        $unassigned = 0;
        foreach ($jobs as $job) {
            $stages[$job->stage_id][$job->state] += $job->qty;
            if ($job->state === 'waiting' && ! $job->self_service) {
                $unassigned += $job->qty;
            }
            if ($job->state === 'working') {
                $work[$job->worker_id][$job->stage_id]['working'] =
                    ($work[$job->worker_id][$job->stage_id]['working'] ?? 0) + $job->qty;
            }
        }

        // A pending report may already have been forwarded to another stage.
        // Count reviews separately from physical pieces to avoid counting those pieces twice.
        $reports = $this->scope->batches(DB::table('workshop_reports'), 'batch_id')
            ->whereIntegerNotInRaw('worker_id', $this->scope->trainingStaff)
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhereBetween('reviewed_at', [min($month, $period->start), $next])
                ->orWhere('reviewed_at', '>=', $today))
            ->groupBy('stage_id', 'worker_id', 'status')
            ->selectRaw('stage_id, worker_id, status, COUNT(*) AS reports, SUM(quantity) AS qty,
                SUM(CASE WHEN reviewed_at >= ? AND reviewed_at < ? THEN quantity ELSE 0 END) AS period_qty,
                SUM(CASE WHEN reviewed_at >= ? AND reviewed_at < ? THEN quantity ELSE 0 END) AS today_qty,
                SUM(CASE WHEN reviewed_at >= ? AND reviewed_at < ? THEN commission_fils ELSE 0 END) AS commission',
                [$period->start, $period->end, $today, $tomorrow, $month, $next])->get();

        $approvals = 0;
        $earnings = [];
        foreach ($reports as $report) {
            $id = $report->worker_id;
            $stage = $report->stage_id;
            if ($report->status === 'pending') {
                $approvals += $report->reports;
                $work[$id][$stage]['pending'] = (int) $report->qty;
            } elseif ($report->status === 'approved') {
                $stages[$stage]['today'] += $report->today_qty;
                $stages[$stage]['approved'] += $report->period_qty;
                $work[$id][$stage]['approved'] = (int) $report->period_qty;
                $earnings[$id] = ($earnings[$id] ?? 0) + $report->commission;
            } elseif ($report->status === 'rejected') {
                $work[$id][$stage]['rejected'] = (int) $report->period_qty;
            }
        }
        foreach ($stages as $key => $stage) {
            $stages[$key]['load'] = $stage['waiting'] + $stage['working'] + $stage['review'] + $stage['help'];
            if (! $stage['active'] && ! $stages[$key]['load'] && ! $stage['today'] && ! $stage['approved']) {
                unset($stages[$key]);
            }
        }
        $maxLoad = max([0, ...array_column($stages, 'load')]);
        $inProduction = $jobs->sum('qty');
        $help = $this->scope->batches(DB::table('workshop_help'), 'batch_id')
            ->whereIntegerNotInRaw('worker_id', $this->scope->trainingStaff)->whereNull('answered_at')->count();

        // WorkshopPay statements are monthly. Use the last month in the selection, never prorate a salary.
        $latest = DB::table('workshop_salaries')->where('effective_month', '<=', $month->toDateString())
            ->groupBy('user_id')->selectRaw('user_id, MAX(effective_month) AS effective_month');
        $salaries = DB::table('workshop_salaries as s')->joinSub($latest, 'latest', fn ($join) => $join->on('s.user_id', 'latest.user_id')->on('s.effective_month', 'latest.effective_month'))
            ->pluck('s.salary_fils', 's.user_id');
        $sales = $this->scope->orders()->whereNotNull('o.created_by')->where('o.created_at', '>=', $month)
            ->where('o.created_at', '<', $next)->groupBy('o.created_by')
            ->selectRaw('o.created_by, SUM(o.commission_fils) AS commission')->pluck('commission', 'created_by');
        $staff = DB::table('workshop_staff as s')->join('users as u', 'u.id', 's.user_id')
            ->whereIntegerNotInRaw('u.id', $this->scope->trainingStaff)
            ->orderBy('u.name')->get(['u.id', 'u.name', 's.active'])
            ->map(function ($person) use ($work, $earnings, $sales, $salaries) {
                $id = $person->id;
                $person->stages = $work[$id] ?? [];
                foreach (['approved', 'working', 'pending', 'rejected'] as $key) {
                    $person->$key = array_sum(array_column($person->stages, $key));
                }
                $person->pay = ($salaries[$id] ?? 0) + ($sales[$id] ?? 0) + ($earnings[$id] ?? 0);

                return $person;
            })->filter(fn ($person) => $person->active || $person->approved || $person->working || $person->pending || $person->rejected || $person->pay)
            ->sortByDesc('approved')->values();

        return compact('stages', 'staff', 'month', 'inProduction', 'maxLoad', 'unassigned', 'approvals', 'help');
    }
}
