<?php

namespace App\Http\Controllers\InventorySashes;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Models\User;
use App\Services\InventorySashes\WorkshopCutting;
use App\Services\InventorySashes\WorkshopPay;
use App\Services\InventorySashes\WorkshopStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class WorkshopStaffController extends Controller
{
    private const PRICE = ['required', 'regex:/^\d{1,7}(\.\d{1,3})?$/D'];

    public function index(Request $request)
    {
        $users = DB::table('users as u')->leftJoin('workshop_staff as w', 'u.id', 'w.user_id')
            ->orderBy('u.name')->get(['u.id', 'u.name', 'u.email', 'u.role', 'w.*'])->keyBy('id');
        $stages = DB::table('production_stages')->orderBy('name_ar')->get();
        if (! $request->filled('user')) {
            $departments = $stages->mapWithKeys(fn ($stage) => ['stage-'.$stage->id => $stage->name_ar])
                ->all() + WorkshopPay::ROLES;
            $members = DB::table('stage_users')->get(['user_id', 'stage_id'])->groupBy('user_id');
            $staff = $users->filter(fn ($user) => $user->user_id || $user->role === User::ROLE_WORKSHOP);
            $accounts = $users->diffKeys($staff);
            $filter = $request->query('department');
            $filter = is_string($filter) && isset($departments[$filter]) ? $filter : '';
            foreach ($staff as $person) {
                $roles = array_keys(array_filter(WorkshopPay::ROLES, fn ($role) => $person->$role, ARRAY_FILTER_USE_KEY));
                $assigned = $members->get($person->id, collect())->map(fn ($row) => 'stage-'.$row->stage_id);
                $person->departments = array_intersect_key($departments, array_flip($assigned->merge($roles)->all()));
            }
            $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
            $staff = $staff->filter(fn ($user) => (! $filter || isset($user->departments[$filter]))
                && ($search === '' || mb_stripos($user->name.' '.$user->email, $search) !== false));

            return view('inventory_sashes.workshop.team', compact('staff', 'accounts', 'departments', 'filter', 'search'));
        }

        $person = $users->get($request->integer('user'));
        abort_unless($person, 404);
        $memberships = DB::table('stage_users')->where('user_id', $person->id)->pluck('stage_id');
        $salary = DB::table('workshop_salaries')->where('user_id', $person->id)
            ->where('effective_month', '<=', now()->startOfMonth()->toDateString())->latest('effective_month')->value('salary_fils') ?? 0;
        $products = Product::with('optionGroups.values')->inDisplayOrder()->get();
        $steps = DB::table('product_stages')->orderBy('position')->get()->groupBy('product_id');
        $rates = DB::table('workshop_rates')->where('user_id', $person->id)->get();

        return view('inventory_sashes.workshop.staff', compact('person', 'stages', 'memberships', 'salary', 'products', 'steps', 'rates'));
    }

    public function create(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:8|max:100|confirmed']);
        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password']),
            'role' => User::ROLE_WORKSHOP, 'is_admin' => false]);

        return redirect()->route('workshop.staff', ['user' => $user->id])->with('success', 'تم إنشاء الحساب. حدّد الصلاحيات والأجر لتفعيل الدخول.');
    }

    public function save(Request $request, User $user)
    {
        $data = $request->validate([
            'pay_type' => ['required', Rule::in(array_keys(WorkshopPay::TYPES))],
            'salary' => self::PRICE, 'order_rate' => self::PRICE,
            'stages' => 'sometimes|array', 'stages.*' => 'integer|distinct|exists:production_stages,id',
        ]);
        DB::transaction(function () use ($request, $data, $user) {
            User::lockForUpdate()->findOrFail($user->id);
            DB::table('workshop_staff')->where('user_id', $user->id)->lockForUpdate()->first();
            $profile = ['active' => $request->boolean('active'), 'pay_type' => $data['pay_type'],
                'order_fils' => $data['pay_type'] === 'salary' ? 0 : WorkshopPay::fils($data['order_rate'])];
            foreach (WorkshopPay::ROLES as $key => $_) {
                $profile[$key] = $request->boolean($key);
            }
            $stages = $data['stages'] ?? [];
            $busy = DB::table('workshop_units')->where('worker_id', $user->id);
            if ($profile['active']) {
                $busy->whereNotIn('stage_id', $stages);
            }
            WorkshopStock::check(! $busy->exists(), 'أعد توزيع مهام الموظف المفتوحة قبل تعطيله أو إزالته من المرحلة.');
            $pending = DB::table('workshop_reports')->where('worker_id', $user->id)->where('status', 'pending')
                ->whereNotNull('forwarded_at')->when($profile['active'], fn ($q) => $q->whereNotIn('stage_id', $stages));
            WorkshopStock::check(! $pending->exists(), 'راجع إنجازات التخطيط المعلّقة قبل تعطيل الموظف أو إزالته من المرحلة.');
            DB::table('workshop_staff')->updateOrInsert(['user_id' => $user->id], $profile);
            $month = now()->startOfMonth();
            $nextMonth = $month->copy()->addMonth()->toDateString();
            if ($profile['active']) {
                $salary = $data['pay_type'] === 'commission' ? 0 : WorkshopPay::fils($data['salary']);
                DB::table('workshop_salaries')->updateOrInsert(['user_id' => $user->id, 'effective_month' => $month->toDateString()],
                    ['salary_fils' => $salary]);
                DB::table('workshop_salaries')->where('user_id', $user->id)->where('effective_month', $nextMonth)->delete();
            } else {
                DB::table('workshop_order_assignments')->where('worker_id', $user->id)->delete();
                // Revoking access must not erase the current month's recorded pay.
                DB::table('workshop_salaries')->updateOrInsert(['user_id' => $user->id, 'effective_month' => $nextMonth], ['salary_fils' => 0]);
            }
            $previous = DB::table('stage_users')->where('user_id', $user->id)->pluck('stage_id');
            DB::table('stage_users')->where('user_id', $user->id)->whereNotIn('stage_id', $stages)->delete();
            foreach ($stages as $stage) {
                DB::table('stage_users')->insertOrIgnore(['stage_id' => $stage, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            WorkshopCutting::assignWaiting($previous->merge($stages)->unique()->all());
        });

        return back()->with('success', 'تم حفظ الأجر والصلاحيات.');
    }

    public function rate(Request $request, User $user)
    {
        $data = $request->validate(['product_id' => 'required|integer', 'stage_id' => 'required|integer',
            'option_id' => 'nullable|integer|min:0', 'price' => self::PRICE]);
        DB::transaction(function () use ($user, $data) {
            $product = Product::lockForUpdate()->findOrFail($data['product_id']);
            WorkshopPay::employee($user->id);
            $stage = $data['stage_id'];
            $option = $data['option_id'] ?? 0;
            WorkshopStock::check(DB::table('stage_users')->where('user_id', $user->id)->where('stage_id', $stage)->exists()
                && DB::table('product_stages')->where('product_id', $product->id)->where('stage_id', $stage)->exists(),
                'اختر مرحلة مشتركة بين الموظف والمنتج.');
            $key = ['user_id' => $user->id, 'product_id' => $product->id, 'stage_id' => $stage];
            if ($option) {
                $group = $product->optionGroups()->where('display', 'choice')->whereHas('values', fn ($q) => $q->whereKey($option))->first();
                WorkshopStock::check((bool) $group, 'الخيار لا يتبع المنتج.');
                $existing = DB::table('workshop_rates as r')->join('product_option_values as v', 'v.id', 'r.option_id')
                    ->where($key)->where('v.product_option_group_id', '!=', $group->id)->exists();
                WorkshopStock::check(! $existing, 'استخدم مجموعة مواصفات واحدة لكل منتج ومرحلة، لتجنب تعارض سعرين.');
            }
            DB::table('workshop_rates')->updateOrInsert($key + ['option_id' => $option], ['rate_fils' => WorkshopPay::fils($data['price'])]);
        });

        return back()->with('success', 'تم حفظ سعر القطعة للإنجازات القادمة.');
    }

    public function removeRate(User $user, int $rate)
    {
        DB::table('workshop_rates')->where('user_id', $user->id)->where('id', $rate)->delete();

        return back()->with('success', 'أزيل السعر من إعدادات الموظف.');
    }

    public function statement(Request $request)
    {
        $request->validate(['month' => 'sometimes|date_format:Y-m']);
        $admin = $request->user()->isAdmin();
        $id = $admin ? $request->integer('user', $request->user()->id) : $request->user()->id;
        $user = User::findOrFail($id);
        $users = $admin ? User::whereIn('id', DB::table('workshop_staff')->select('user_id'))
            ->orWhere('id', $id)->orderBy('name')->get(['id', 'name']) : collect();

        return view('inventory_sashes.workshop.statement', compact('user', 'users') + WorkshopPay::statement($id, $request->input('month', now()->format('Y-m'))));
    }
}
