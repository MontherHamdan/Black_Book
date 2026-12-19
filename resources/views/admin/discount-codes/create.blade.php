@extends('admin.discount-codes.layout')

@section('discountContent')
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form action="{{ route($discountPrefix.'discount-codes.store') }}" method="POST">
                        @csrf
                        <h4 class="mb-4 text-primary"><i class="fas fa-tag me-2"></i>Add New Discount Code</h4>

                        @include('admin.discount-codes.availability')

                        <div class="mb-4 p-3 bg-light rounded border border-light-subtle">
                            <label class="form-label fw-bold d-block mb-3 text-dark">Code Type (نوع الكود)</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input shadow-sm" type="radio" name="is_group" id="type_individual"
                                    value="0" {{ old('is_group', '0') == '0' ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold text-secondary" for="type_individual"
                                    style="cursor: pointer;">Individual (فردي)</label>
                            </div>
                            <div class="form-check form-check-inline ms-4">
                                <input class="form-check-input shadow-sm" type="radio" name="is_group" id="type_group"
                                    value="1" {{ old('is_group') == '1' ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold text-secondary" for="type_group"
                                    style="cursor: pointer;">Group (مجموعة)</label>
                            </div>
                        </div>

                        {{-- ═══ Base Info ═══ --}}
                        <div class="row mb-4">
                            <div class="col-md-3 mb-3">
                                <label class="form-label fw-bold" for="discount_code">Discount Code</label>
                                <input type="text" name="discount_code" id="discount_code" class="form-control shadow-sm"
                                    value="{{ old('discount_code') }}" required placeholder="e.g. SUMMER2026">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label fw-bold" for="code_name">Code Name</label>
                                <input type="text" name="code_name" id="code_name" class="form-control shadow-sm"
                                    value="{{ old('code_name') }}" placeholder="e.g. JUST Graduation">
                            </div>

                            <div class="col-md-3 mb-3 individual-fields">
                                <label class="form-label fw-bold" for="discount_value">Base Discount Value</label>
                                <input type="number" step="0.01" name="discount_value" id="discount_value"
                                    class="form-control shadow-sm" value="{{ old('discount_value') }}" min="0" required>
                            </div>
                            <div class="col-md-3 mb-3 individual-fields">
                                <label class="form-label fw-bold" for="discount_type">Discount Type</label>
                                <select name="discount_type" id="discount_type" class="form-select shadow-sm" required>
                                    <option value="" disabled selected>Select Type</option>
                                    <option value="percentage" {{ old('discount_type') == 'percentage' ? 'selected' : '' }}>
                                        Percentage (%)</option>
                                    <option value="byJd" {{ old('discount_type') == 'byJd' ? 'selected' : '' }}>By JOD
                                    </option>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3 group-fields" style="display: none;">
                                <label class="form-label fw-bold text-primary" for="plan_id"><i
                                        class="fas fa-crown me-1"></i>Select Plan (اختر الخطة)</label>
                                <select name="plan_id" id="plan_id" class="form-select border-primary shadow-sm"
                                    style="background-color: #f8faff;">
                                    <option value="" disabled selected>Select a Plan</option>
                                    @if(isset($plans))
                                        @foreach($plans as $plan)
                                            <option value="{{ $plan->id }}" {{ old('plan_id') == $plan->id ? 'selected' : '' }}>
                                                {{ $plan->title }} ({{ $plan->rangeLabel() }} — {{ $plan->discount_price }} JOD)
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                                <div class="form-text">الخطة تظهر للعميل فقط. الخصم الفعلي يتغير تلقائياً حسب عدد طلبات الكود ومدى كل خطة في صفحة الخطط.</div>
                            </div>
                            @include('admin.discount-codes.expected-order-count')
                        </div>

                        {{-- ═══ Contact & Delivery Info (Group ONLY) ═══ --}}
                        <div class="card border rounded-4 mb-4 group-fields shadow-sm" style="display: none;">
                            <div class="card-header bg-light rounded-top-4 border-bottom-0">
                                <h5 class="mb-0 text-primary"><i class="fas fa-truck me-2"></i>Contact & Delivery Details
                                </h5>
                            </div>
                            <div class="card-body p-4 bg-white rounded-bottom-4">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label fw-bold">Primary Phone (رقم الطالب) <span
                                                class="text-danger">*</span></label>
                                        <input type="text" name="user_phone_number" id="user_phone_number"
                                            class="form-control shadow-sm" value="{{ old('user_phone_number') }}"
                                            placeholder="079xxxxxxx">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label fw-bold">Secondary Phone (رقم احتياطي)</label>
                                        <input type="text" name="delivery_number_two" class="form-control shadow-sm"
                                            value="{{ old('delivery_number_two') }}" placeholder="078xxxxxxx (Optional)">
                                    </div>

                                    <div class="col-12 mb-3 mt-2 border-top pt-3">
                                        <label class="form-label fw-bold d-block mb-2">Delivery Target (مكان
                                            التوصيل)</label>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="delivery_target"
                                                id="target_university" value="university" {{ old('delivery_target', 'university') == 'university' ? 'checked' : '' }}>
                                            <label class="form-check-label fw-bold text-secondary"
                                                for="target_university">University (للجامعة)</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="delivery_target"
                                                id="target_home" value="home" {{ old('delivery_target') == 'home' ? 'checked' : '' }}>
                                            <label class="form-check-label fw-bold text-secondary" for="target_home">Home
                                                (للمنزل)</label>
                                        </div>
                                    </div>

                                    <div class="col-12 mb-3 delivery-uni-fields">
                                        <label class="form-label fw-bold">University (الجامعة)</label>
                                        <select name="university_id" id="university_id" class="form-select shadow-sm">
                                            <option value="" selected disabled>Select University</option>
                                            @foreach($universities as $uni)
                                                <option value="{{ $uni->id }}" {{ old('university_id') == $uni->id ? 'selected' : '' }}>
                                                    {{ $uni->name_ar ?? $uni->name ?? 'بدون اسم' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="col-md-4 mb-3 delivery-home-fields" style="display: none;">
                                        <label class="form-label fw-bold">Governorate (المحافظة)</label>
                                        <select name="governorate_id" id="governorate_id" class="form-select shadow-sm">
                                            <option value="" selected disabled>Select Governorate</option>
                                            @foreach($governorates as $gov)
                                                <option value="{{ $gov->id }}" {{ old('governorate_id') == $gov->id ? 'selected' : '' }}>
                                                    {{ $gov->name_ar }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3 delivery-home-fields" style="display: none;">
                                        <label class="form-label fw-bold">City (المدينة)</label>
                                        <select name="city_id" id="city_id" class="form-select shadow-sm" disabled>
                                            <option value="" selected disabled>Select City</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3 delivery-home-fields" style="display: none;">
                                        <label class="form-label fw-bold">Area (الحي)</label>
                                        <select name="area_id" id="area_id" class="form-select shadow-sm" disabled>
                                            <option value="" selected disabled>Select Area</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="text-end">
                            <a href="{{ route($discountPrefix.'discount-codes.index') }}" class="btn btn-outline-secondary me-2">Cancel</a>
                            <button type="submit" class="btn btn-success px-4"><i class="fas fa-save me-1"></i>Create
                                Discount Code</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('admin.discount-codes.form-script')
@endsection
