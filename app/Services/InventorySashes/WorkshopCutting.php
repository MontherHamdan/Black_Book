<?php

namespace App\Services\InventorySashes;

use Illuminate\Support\Facades\DB;

final class WorkshopCutting
{
    /** Never choose an arbitrary employee if an older stage still has multiple cutters. */
    public static function worker(int $stage): ?int
    {
        $workers = DB::table('stage_users as m')
            ->join('workshop_staff as w', 'w.user_id', 'm.user_id')
            ->where('m.stage_id', $stage)->where('w.active', true)
            ->orderBy('m.user_id')->limit(2)->lockForUpdate()->pluck('m.user_id');

        return $workers->count() === 1 ? $workers->first() : null;
    }

    /** Assign cuts that arrived before the stage had a single active employee. */
    public static function assignWaiting(array $stageIds): void
    {
        if (! $stageIds || ! config('workshop.self_service', true)) {
            return;
        }

        $stages = DB::table('production_stages')->whereIn('id', $stageIds)
            ->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
        foreach ($stages as $stage) {
            if (! WorkshopStock::isCut($stage) || ! ($worker = self::worker($stage->id))) {
                continue;
            }

            DB::table('workshop_units')->where('self_service', true)->where('stage_id', $stage->id)
                ->whereNull('worker_id')->whereNull('line_id')->whereNull('sewing_run_id')
                ->whereNull('bag_id')->whereNull('picked_at')->whereNull('withdrawal_id')
                ->whereNull('report_id')->whereNull('help_id')
                ->update(['worker_id' => $worker]);
        }
    }
}
