<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\City;
use App\Models\DiscountCode;
use App\Models\Governorate;
use App\Models\Plan;
use App\Models\University;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiscountCodeController extends DiscountManagementController
{
    private const AVAILABILITY_RULES = [
        'is_active' => 'sometimes|required|boolean',
        'starts_on' => 'nullable|date_format:Y-m-d',
        'ends_on' => 'nullable|date_format:Y-m-d',
    ];
    private const EXPECTED_ORDER_COUNT_RULE = 'nullable|integer|min:1|max:1000000';

    public function index()
    {
        $discountCodes = DiscountCode::with(['plan', 'university', 'governorate', 'city', 'area'])
            ->withCount([
                'orders' => fn ($query) => $query->notCanceled(),
                'orders as canceled_orders_count' => fn ($query) => $query->whereIn('status', ['Canceled', 'canceled', 'Cancelled', 'cancelled']),
                'orders as pending_group_orders_count' => fn ($query) => $query->notCanceled()->notDispatched()->whereNull('group_pricing_batch_id'),
            ])
            ->orderByDesc('id')
            ->get();

        $workshopUsage = auth()->user()?->isAdmin() && \Illuminate\Support\Facades\Schema::hasColumn('workshop_orders', 'discount_code_id')
            ? \Illuminate\Support\Facades\DB::table('workshop_orders')->whereNotNull('discount_code_id')
                ->groupBy('discount_code_id')->selectRaw('discount_code_id, COUNT(*) AS usage_count')->pluck('usage_count', 'discount_code_id')
            : null;

        return $this->managementView('discount-codes.index', compact('discountCodes', 'workshopUsage'));
    }

    public function create()
    {
        $plans = Plan::all();
        $universities = University::all();
        $governorates = Governorate::all();
        $cities = City::all();
        $areas = Area::all();

        return $this->managementView('discount-codes.create', compact('plans', 'universities', 'governorates', 'cities', 'areas'));
    }

    public function store(Request $request)
    {
        $isGroup = $request->has('is_group') && $request->is_group == '1';

        $rules = [
            'code_name' => 'nullable|string|max:255',
            'discount_code' => 'required|string|unique:discount_codes,discount_code',
            'is_group' => 'required|boolean',
            ...self::AVAILABILITY_RULES,
        ];

        if ($isGroup) {
            $rules['plan_id'] = 'required|exists:plans,id';
            $rules['expected_order_count'] = self::EXPECTED_ORDER_COUNT_RULE;
            $rules['user_phone_number'] = 'required|string|max:20';
            $rules['delivery_number_two'] = 'nullable|string|max:20';
            $rules += $request->routeIs('workshop.*') ? $this->deliveryRules($request) : [
                'university_id' => 'nullable|exists:universities,id',
                'governorate_id' => 'nullable|exists:governorates,id',
                'city_id' => 'nullable|exists:cities,id',
                'area_id' => 'nullable|exists:areas,id',
            ];
        } else {
            $rules['discount_value'] = 'required|numeric|min:0';
            $rules['discount_type'] = 'required|in:percentage,byJd';

        }

        $validated = $request->validate($rules);
        $data = $request->only(['code_name', 'discount_code', 'is_group'])
            + array_intersect_key($validated, self::AVAILABILITY_RULES);
        $this->validateAvailabilityDates($data);

        if ($isGroup) {
            $data['plan_id'] = $request->plan_id;
            $data['expected_order_count'] = $validated['expected_order_count'] ?? null;
            $data['discount_value'] = null;
            $data['discount_type'] = null;
            $data['user_phone_number'] = $request->user_phone_number;
            $data['delivery_number_two'] = $request->delivery_number_two;
            foreach (['university_id', 'governorate_id', 'city_id', 'area_id'] as $key) {
                $data[$key] = $validated[$key] ?? null;
            }
        } else {
            $data['plan_id'] = null;
            $data['discount_value'] = $request->discount_value;
            $data['discount_type'] = $request->discount_type;
            $data['user_phone_number'] = '';
            $data['delivery_number_two'] = '';
            $data['university_id'] = null;
            $data['governorate_id'] = null;
            $data['city_id'] = null;
            $data['area_id'] = null;
        }

        DiscountCode::create($data);

        return $this->returnToList('discount-codes', 'Discount code created successfully.');
    }

    public function edit(DiscountCode $discountCode)
    {
        $discountCode->load('plan');
        $plans = Plan::all();
        $universities = University::all();
        $governorates = Governorate::all();
        $cities = City::all();
        $areas = Area::all();

        return $this->managementView('discount-codes.edit', compact('discountCode', 'plans', 'universities', 'governorates', 'cities', 'areas'));
    }

    public function update(Request $request, DiscountCode $discountCode)
    {
        $isGroup = $request->has('is_group') && $request->is_group == '1';

        $rules = [
            'code_name' => 'nullable|string|max:255',
            'discount_code' => 'required|string|unique:discount_codes,discount_code,'.$discountCode->id,
            'is_group' => 'required|boolean',
            ...self::AVAILABILITY_RULES,
        ];

        if ($isGroup) {
            $rules['plan_id'] = 'required|exists:plans,id';
            $rules['expected_order_count'] = self::EXPECTED_ORDER_COUNT_RULE;
            $rules['user_phone_number'] = 'required|string|max:20';
            $rules['delivery_number_two'] = 'nullable|string|max:20';

            $rules += $this->deliveryRules($request);
        } else {
            $rules['discount_value'] = 'required|numeric|min:0';
            $rules['discount_type'] = 'required|in:percentage,byJd';

        }

        $validated = $request->validate($rules);

        // جلب البيانات الأساسية
        $data = $request->only([
            'code_name', 'discount_code', 'is_group',
            'user_phone_number', 'delivery_number_two',
        ]) + array_intersect_key($validated, self::AVAILABILITY_RULES);

        if ($isGroup) {
            $data['plan_id'] = $request->plan_id;
            if (array_key_exists('expected_order_count', $validated)) {
                $data['expected_order_count'] = $validated['expected_order_count'];
            }
            $data['discount_value'] = null;
            $data['discount_type'] = null;

            // --- التصفير الإجباري والنهائي ---
            if ($request->delivery_target === 'university') {
                $data['university_id'] = $request->university_id;
                // تصفير بيانات المنزل
                $data['governorate_id'] = null;
                $data['city_id'] = null;
                $data['area_id'] = null;
            } else {
                // تصفير بيانات الجامعة
                $data['university_id'] = null;
                $data['governorate_id'] = $request->governorate_id;
                $data['city_id'] = $request->city_id;
                $data['area_id'] = $request->area_id;
            }
        } else {
            $data['plan_id'] = null;
            $data['expected_order_count'] = null;
            $data['discount_value'] = $request->discount_value;
            $data['discount_type'] = $request->discount_type;

            // تصفير كل شيء يخص المجموعات إذا تم تحويله لفردي (نص فارغ ليتوافق مع السيرفر حتى قبل تشغيل الـ migration)
            $data['user_phone_number'] = '';
            $data['delivery_number_two'] = null;
            $data['university_id'] = null;
            $data['governorate_id'] = null;
            $data['city_id'] = null;
            $data['area_id'] = null;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($discountCode, $data) {
            $locked = DiscountCode::lockForUpdate()->findOrFail($discountCode->id);
            $this->validateAvailabilityDates($data, $locked);
            if (($locked->orders()->withTrashed()->exists() || $this->usedByWorkshop($locked)) && ($locked->is_group || $data['is_group'])) {
                $switchesType = (bool) $data['is_group'] !== $locked->is_group;
                // Once plans have ranges, a group code's plan is only shown to customers, so it may change.
                // Before that, the code's plan still sets its flat discount.
                $changesPricingPlan = (int) ($data['plan_id'] ?? 0) !== (int) $locked->plan_id && ! \App\Models\Plan::hasRanges();
                abort_if($switchesType || $changesPricingPlan, 422,
                    'لا يمكن تحويل كود له طلبات بين فردي وجماعي، ولا تغيير خطته قبل تحديد مدى الخطط. أنشئ كوداً جديداً.');
            }
            $locked->update($data);
            if ($locked->is_active !== false && $locked->wasChanged(['plan_id', 'is_group', 'discount_value', 'discount_type'])) {
                app(\App\Services\GroupPricing::class)->reprice($locked);
            }
        }, 3);

        return $this->returnToList('discount-codes', 'Discount code updated successfully.');
    }

    private function deliveryRules(Request $request): array
    {
        $rules = ['delivery_target' => 'required|in:university,home'];
        if ($request->delivery_target === 'university') {
            return $rules + ['university_id' => 'required|integer|exists:universities,id'];
        }

        $rules += [
            'governorate_id' => 'required|integer|exists:governorates,id',
            'city_id' => 'required|integer|exists:cities,id',
            'area_id' => 'required|integer|exists:areas,id',
        ];
        if ($request->routeIs('workshop.*')) {
            $rules['city_id'] = ['required', 'integer', Rule::exists('cities', 'id')->where('governorate_id', $request->integer('governorate_id'))];
            $rules['area_id'] = ['required', 'integer', Rule::exists('areas', 'id')->where('city_id', $request->integer('city_id'))];
        }

        return $rules;
    }

    private function validateAvailabilityDates(array $data, ?DiscountCode $code = null): void
    {
        $dates = $data + [
            'starts_on' => $code?->starts_on?->toDateString(),
            'ends_on' => $code?->ends_on?->toDateString(),
        ];
        if ($dates['starts_on'] && $dates['ends_on'] && $dates['ends_on'] < $dates['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => 'تاريخ الانتهاء لازم يكون بنفس يوم البدء أو بعده.']);
        }
    }

    private function usedByWorkshop(DiscountCode $code): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('workshop_orders', 'discount_code_id')
            && \Illuminate\Support\Facades\DB::table('workshop_orders')->where('discount_code_id', $code->id)->exists();
    }

    public function destroy(DiscountCode $discountCode)
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($discountCode) {
            $locked = DiscountCode::lockForUpdate()->findOrFail($discountCode->id);
            abort_if($locked->is_group && $locked->orders()->withTrashed()->exists(), 422, 'لا يمكن حذف كود جماعي مرتبط بطلبات.');
            abort_if($this->usedByWorkshop($locked), 422, 'هذا الكود مرتبط بطلبات المشغل. يمكنك تعطيله.');
            $locked->delete();
        });

        return $this->returnToList('discount-codes', 'Discount code deleted successfully.');
    }
    public function reviewGroup(DiscountCode $discountCode)
    {
        abort_unless($discountCode->is_group, 404);
        $orders = $discountCode->orders()->notCanceled()->orderBy('id')->get();
        $revision = app(\App\Services\GroupPricing::class)->revision($discountCode);
        $events = \Illuminate\Support\Facades\DB::table('group_pricing_events')->where('discount_code_id', $discountCode->id)->latest('id')->limit(30)->get();
        return view('admin.discount-codes.group', compact('discountCode', 'orders', 'revision', 'events'));
    }

    public function closeGroup(Request $request, DiscountCode $discountCode)
    {
        $request->validate(['revision' => 'required|string|size:64']);
        app(\App\Services\GroupPricing::class)->close($discountCode, $request->revision);
        return redirect()->route('discount-codes.group', $discountCode)->with('success', 'تم تثبيت أسعار الدفعة وتجهيزها للشحن.');
    }
}
