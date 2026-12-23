<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\ProductionStage;
use App\Models\User;
use App\Services\InventorySashes\WorkshopCutting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StageController extends Controller
{
    public function index(): View
    {
        return view('inventory_sashes.stages.index', [
            'stages' => ProductionStage::with('users:id,name')->orderBy('name_ar')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new ProductionStage(['is_active' => true]));
    }

    public function edit(ProductionStage $stage): View
    {
        return $this->form($stage->load('users:id,name'));
    }

    private function form(ProductionStage $stage): View
    {
        return view('inventory_sashes.stages.form', [
            'stage' => $stage,
            'users' => User::orderBy('name')->orderBy('id')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new ProductionStage());
    }

    public function update(Request $request, ProductionStage $stage): RedirectResponse
    {
        return $this->save($request, $stage);
    }

    public function destroy(ProductionStage $stage): RedirectResponse
    {
        return DB::transaction(function () use ($stage) {
            $stage = ProductionStage::lockForUpdate()->findOrFail($stage->id);
            if (DB::table('product_stages')->where('stage_id', $stage->id)->exists()
                || (\Illuminate\Support\Facades\Schema::hasTable('workshop_batches') &&
                DB::table('workshop_batches')->select('recipe')->cursor()->contains(fn ($batch) => in_array($stage->id, array_column(json_decode($batch->recipe, true), 'stage_id'))))) {
                return back()->withErrors(['stage' => __('inventory_sashes.stage_in_use')]);
            }
            $stage->delete();

            return redirect()->route('inventory-sashes.stages.index')->with('success', __('inventory_sashes.stage_deleted'));
        });
    }

    private function save(Request $request, ProductionStage $stage): RedirectResponse
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('production_stages')->ignore($stage)],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['required', 'boolean'],
            'users' => ['sometimes', 'array'],
            'users.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        DB::transaction(function () use ($stage, $data) {
            if ($stage->exists) {
                $stage = ProductionStage::lockForUpdate()->findOrFail($stage->id);
            }
            $members = $data['users'] ?? [];
            if ($stage->exists && \Illuminate\Support\Facades\Schema::hasTable('workshop_units')
                && DB::table('workshop_units')->where('stage_id', $stage->id)->whereNotNull('worker_id')->whereNotIn('worker_id', $members)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['users' => 'أعد توزيع المهام المفتوحة قبل إزالة الموظف.']);
            }
            unset($data['users']);
            $stage->fill($data)->save();
            $stage->users()->sync($members);
            if (\Illuminate\Support\Facades\Schema::hasColumn('workshop_units', 'self_service')) {
                WorkshopCutting::assignWaiting([$stage->id]);
            }
        });

        return redirect()->route('inventory-sashes.stages.index')->with('success', __('inventory_sashes.stage_saved'));
    }
}
