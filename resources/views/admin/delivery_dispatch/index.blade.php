@extends('admin.layout')

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Google Font for Premium Arabic Typography --}}
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">

    <div class="delivery-dashboard" dir="rtl" style="font-family: 'Cairo', sans-serif;">
        <div class="row">
            <div class="col-12">
                {{-- 🌟 Premium Hero Header 🌟 --}}
                <div class="card border-0 mb-4 overflow-hidden shadow-sm"
                    style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); border-radius: 1rem;">
                    <div class="card-body p-4 p-md-5 text-white position-relative">
                        {{-- Decorative Element --}}
                        <div class="position-absolute top-0 start-0 opacity-10" style="transform: translate(-10%, -10%);">
                        </div>

                        @php
                            $stats = $deliveryStats;
                        @endphp

                        <div class="row align-items-center position-relative z-1 g-4">
                            <div class="col-xl-5">
                                <div class="d-flex align-items-center">
                                    <div class="rounded-3 d-flex align-items-center justify-content-center ms-4 shadow-sm flex-shrink-0"
                                        style="width: 75px; height: 75px; background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255,255,255,0.15);">
                                        <i class="fas fa-shipping-fast fs-2 text-white"></i>
                                    </div>
                                    <div>
                                        <h2 class="mb-2 fw-bold text-white">إدارة التوصيل والمتابعة</h2>
                                        <p class="mb-0 text-white-50 fs-6">تتبع وتحديث حالات طلبات التوصيل الفردية
                                            والمجموعات بضغطة زر.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-xl-7">
                                <div class="row g-2 g-sm-3 text-center">
                                    {{-- 1. عدد الطرود (إجمالي الشحنات) --}}
                                    <div class="col-6 col-sm-3">
                                        <div class="rounded-3 p-3 shadow-sm h-100 d-flex flex-column justify-content-center"
                                            style="background: rgba(0, 0, 0, 0.22); border: 1px solid rgba(56, 189, 248, 0.3);">
                                            <div class="fs-2 fw-bolder text-white mb-1">{{ $stats['total_parcels'] }}</div>
                                            <div class="small text-info fw-bold">
                                                <i class="fas fa-boxes-stacked ms-1"></i>عدد الطرود
                                            </div>
                                            <div class="text-white-50 mt-1" style="font-size: 0.72rem;">إجمالي الشحنات</div>
                                        </div>
                                    </div>

                                    {{-- 2. الطلبات الجماعية (المجموعات) --}}
                                    <div class="col-6 col-sm-3">
                                        <div class="rounded-3 p-3 shadow-sm h-100 d-flex flex-column justify-content-center"
                                            style="background: rgba(0, 0, 0, 0.22); border: 1px solid rgba(96, 165, 250, 0.3);">
                                            <div class="fs-2 fw-bolder text-white mb-1">{{ $stats['group_parcels'] }}</div>
                                            <div class="small fw-bold" style="color: #93c5fd;">
                                                <i class="fas fa-layer-group ms-1"></i>الطلبات الجماعية
                                            </div>
                                            <div class="text-white-50 mt-1" style="font-size: 0.72rem;">
                                                تضم {{ $stats['group_orders'] }} {{ $stats['group_orders'] >= 3 && $stats['group_orders'] <= 10 ? 'دفاتر' : 'دفتر' }}
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 3. الطلبات الفردية --}}
                                    <div class="col-6 col-sm-3">
                                        <div class="rounded-3 p-3 shadow-sm h-100 d-flex flex-column justify-content-center"
                                            style="background: rgba(0, 0, 0, 0.22); border: 1px solid rgba(251, 191, 36, 0.3);">
                                            <div class="fs-2 fw-bolder text-white mb-1">{{ $stats['individual_parcels'] }}</div>
                                            <div class="small text-warning fw-bold">
                                                <i class="fas fa-user ms-1"></i>الطلبات الفردية
                                            </div>
                                            <div class="text-white-50 mt-1" style="font-size: 0.72rem;">طرد لكل طلب</div>
                                        </div>
                                    </div>

                                    {{-- 4. إجمالي الدفاتر / الطلبات --}}
                                    <div class="col-6 col-sm-3">
                                        <div class="rounded-3 p-3 shadow-sm h-100 d-flex flex-column justify-content-center"
                                            style="background: rgba(0, 0, 0, 0.22); border: 1px solid rgba(52, 211, 153, 0.3);">
                                            <div class="fs-2 fw-bolder text-white mb-1">{{ $stats['total_orders'] }}</div>
                                            <div class="small fw-bold" style="color: #6ee7b7;">
                                                <i class="fas fa-book ms-1"></i>إجمالي الدفاتر
                                            </div>
                                            <div class="text-white-50 mt-1" style="font-size: 0.72rem;">جميع الطلبات</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <form class="d-flex flex-wrap align-items-center gap-2 mt-4 position-relative"
                            action="{{ route('delivery-dispatch.index') }}" method="GET" role="search"
                            style="max-width: 620px;">
                            <input class="form-control w-auto flex-grow-1 rounded-3" type="search" name="search"
                                value="{{ $search }}" dir="auto" style="flex-basis: 240px; min-width: 0;"
                                aria-label="بحث برقم الطلب أو رقم الهاتف أو اسم العميل أو كود الخصم"
                                placeholder="رقم الطلب، رقم الهاتف، اسم العميل أو كود الخصم">
                            <button class="btn btn-primary fw-bold rounded-3" type="submit">
                                <i class="fas fa-search ms-1" aria-hidden="true"></i> بحث
                            </button>
                            @if($search !== '')
                                <a class="btn btn-outline-light rounded-3" href="{{ route('delivery-dispatch.index') }}">مسح البحث</a>
                            @endif
                        </form>
                    </div>
                </div>

                {{-- 📦 Delivery Grid - Ultra Modern Floating UI 📦 --}}
                <div class="d-flex justify-content-between align-items-center mb-3 px-2 mt-4 flex-wrap gap-2">
                    <h5 class="fw-bold text-slate-700 m-0"><i class="fas fa-list-ul me-2 text-primary"></i> قائمة الشحنات
                        @if($search !== '')
                            <span class="small text-muted">({{ $paginatedShipments->total() }} نتيجة)</span>
                        @endif
                    </h5>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <form action="{{ route('delivery-dispatch.clearCache') }}" method="POST" class="d-inline m-0" id="clearCacheForm">
                            @csrf
                            <button type="submit" id="clearCacheBtn"
                                class="btn btn-outline-secondary fw-bold shadow-sm px-4 rounded-pill">
                                <i class="fas fa-broom me-1"></i> تنظيف الكاش
                            </button>
                        </form>
                        <button id="bulkPrintBtn" class="btn btn-info text-white fw-bold shadow-sm px-4 rounded-pill" disabled
                            style="background-color: #0dcaf0; border-color: #0dcaf0;">
                            <i class="fas fa-print me-1"></i> طباعة المحدد (<span id="printCount">0</span>)
                        </button>
                    </div>
                </div>
                <div class="table-responsive" style="min-height: 500px; padding: 5px;">
                    <table class="table custom-ui-table align-middle w-100 mb-0">
                        <thead>
                            <tr>
                                <th width="5%" class="text-center py-3 border-0">
                                    <input class="form-check-input shadow-sm" type="checkbox" id="selectAllDeliveries"
                                        style="transform: scale(1.2); cursor: pointer;" title="تحديد الكل للطباعة">
                                </th>
                                <th class="text-muted fw-bold py-3 border-0 fs-6" width="30%">المجموعة / الطلبات التابعة
                                </th>
                                <th class="text-center text-muted fw-bold py-3 border-0 fs-6">الكمية</th>
                                <th class="text-muted fw-bold py-3 border-0 fs-6">العنوان والتواصل</th>
                                <th class="text-start text-muted fw-bold py-3 border-0 fs-6">الإجمالي</th>
                                <th class="text-center text-muted fw-bold py-3 border-0 fs-6" width="18%">تحديث الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($deliveryGroups as $groupKey => $ordersGroup)
                                @php
                                    $isGroup = str_starts_with($groupKey, 'group_');
                                    $discountCodeName = $isGroup && $ordersGroup->first()->discountCode
                                        ? ($ordersGroup->first()->discountCode->code_name ?? $ordersGroup->first()->discountCode->discount_code)
                                        : current(array_filter([$ordersGroup->first()->username_ar, $ordersGroup->first()->username_en]));

                                    $totalBooks = $ordersGroup->count();
                                    $masterPhoneOne = $ordersGroup->first()->delivery_number_one;
                                    $masterPhoneTwo = $ordersGroup->first()->delivery_number_two;
                                    $firstOrder = $ordersGroup->first();
                                    $isCollege = !empty($firstOrder->diploma_id) || ($firstOrder->user_type ?? null) === 'diploma';

                                    if ($firstOrder->delivery_target === 'university') {
                                        if ($isCollege) {
                                            $deliveryTypeLabel = 'توصيل لكلية:';
                                            $masterAddress = $firstOrder->diploma->name ?? $firstOrder->deliveryUniversity->name ?? 'كلية غير محددة';
                                            $masterIcon = 'fas fa-graduation-cap text-warning';
                                        } else {
                                            $deliveryTypeLabel = 'توصيل لجامعة:';
                                            $masterAddress = $firstOrder->deliveryUniversity->name ?? $firstOrder->university->name ?? 'جامعة غير محددة';
                                            $masterIcon = 'fas fa-university text-primary';
                                        }
                                    } else {
                                        $deliveryTypeLabel = 'توصيل منزلي:';
                                        $addrParts = array_filter([
                                            $firstOrder->governorate->name_ar ?? null,
                                            $firstOrder->city->name_ar ?? null,
                                            $firstOrder->area->name_ar ?? null,
                                            $firstOrder->address ?? null,
                                        ]);
                                        $masterAddress = !empty($addrParts) ? implode(' - ', $addrParts) : 'توصيل منزلي';
                                        $masterIcon = 'fas fa-home text-muted';
                                    }
                                    $aggregatePrice = $ordersGroup->sum('final_price_with_discount');
                                    $hasMultiple = $totalBooks > 1;
                                    $currentStatus = $ordersGroup->first()->status;

                                    $statusOptions = [
                                        \App\Models\Order::STATUS_PREPARING => 'قيد التجهيز',
                                        \App\Models\Order::STATUS_POSTPONED => 'مؤجل',
                                        'out_for_delivery' => 'خرج مع التوصيل',
                                        'Received' => 'تم التسليم',
                                        'returned' => 'مرتجع',
                                        'Canceled' => 'رفض الاستلام',
                                    ];

                                    $hasEnteredShipping = $ordersGroup->contains(fn ($order) => $order->hasEnteredShipping());
                                    $canReturnToPrinted = $currentStatus === \App\Models\Order::STATUS_POSTPONED
                                        && !$hasEnteredShipping;
                                    if ($currentStatus === \App\Models\Order::STATUS_PRINTED || $canReturnToPrinted) {
                                        $statusOptions = ['Printed' => 'تمت الطباعة'] + $statusOptions;
                                    }

                                    // استخراج جميع أرقام الطلبات في هذه المجموعة
                                    $orderIds = $ordersGroup->pluck('id')->toArray();
                                @endphp

                                {{-- 💳 Parent Row 💳 --}}
                                <tr class="ui-row bg-white">
                                    <td class="text-center py-4 position-relative">
                                        <div class="position-absolute top-0 bottom-0 end-0"
                                            style="width: 4px; background: {{ $isGroup ? '#3b82f6' : '#94a3b8' }}; border-radius: 0 12px 12px 0;">
                                        </div>

                                        <div class="d-flex align-items-center justify-content-center gap-2">
                                            {{-- حماية: نظهر مربع التحديد فقط للشحنات المترحلة --}}
                                            @if(in_array($currentStatus, ['out_for_delivery', 'Received', 'returned', 'Canceled']))
                                                <input class="form-check-input delivery-checkbox shadow-sm" type="checkbox"
                                                    value="{{ json_encode($orderIds) }}"
                                                    style="transform: scale(1.2); cursor: pointer;">
                                            @else
                                                <span title="يجب تحويل الحالة لـ 'خرج مع التوصيل' أولاً"><i
                                                        class="fas fa-lock text-muted opacity-25"></i></span>
                                            @endif

                                            @if($hasMultiple)
                                                <button class="btn btn-sm text-secondary expand-btn" data-bs-toggle="collapse"
                                                    data-bs-target="#collapse-{{ $groupKey }}" aria-expanded="false"
                                                    title="عرض التفاصيل">
                                                    <i class="fas fa-chevron-down"></i>
                                                </button>
                                            @else
                                                <div class="d-inline-flex align-items-center justify-content-center text-muted rounded-circle"
                                                    style="width: 32px; height: 32px; background: #f1f5f9;">
                                                    <i class="fas fa-user fs-6"></i>
                                                </div>
                                            @endif
                                    </td>

                                    <td class="py-4">
                                        <div class="d-flex flex-column gap-2">
                                            {{-- Group / User Name --}}
                                            <div class="fw-bold fs-5 text-dark">
                                                @if($isGroup)
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="d-flex align-items-center justify-content-center rounded"
                                                            style="width: 36px; height: 36px; background: #eff6ff; color: #3b82f6;">
                                                            <i class="fas fa-layer-group"></i>
                                                        </div>
                                                        <span>{{ $discountCodeName }}</span>
                                                    </div>
                                                @else
                                                    <div class="d-flex align-items-center gap-2">
                                                        <span>{{ $discountCodeName }}</span>
                                                    </div>
                                                @endif
                                            </div>

                                            {{-- Show Order IDs explicitly --}}
                                            <div class="d-flex flex-wrap gap-1 mt-1">
                                                @foreach($orderIds as $id)
                                                    <span class="badge bg-slate-100 text-slate-500 border"
                                                        style="font-size: 0.75rem; padding: 4px 8px;">
                                                        #{{ $id }}
                                                    </span>
                                                @endforeach
                                            </div>

                                        </div>
                                    </td>

                                    <td class="text-center py-4">
                                        <span
                                            class="badge {{ $hasMultiple ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-600' }} px-3 py-2 fs-6 rounded-pill fw-bold">
                                            {{ $totalBooks }}
                                        </span>
                                    </td>

                                    <td class="py-4">
                                        <div class="d-flex flex-column gap-2">
                                            @if($masterAddress)
                                                <div class="text-slate-700 fw-bold fs-6 d-flex align-items-center gap-2">
                                                    <i class="{{ $masterIcon }} me-1" style="font-size: 0.95rem;"></i>
                                                    <span>
                                                        <span class="text-muted fw-normal small me-1">{{ $deliveryTypeLabel }}</span>
                                                        {{ $masterAddress }}
                                                    </span>
                                                </div>
                                            @endif
                                            <div class="d-flex flex-wrap gap-3 mt-1">
                                                @if($masterPhoneOne)
                                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $masterPhoneOne) }}"
                                                    target="_blank" rel="noopener noreferrer"
                                                    class="contact-link text-decoration-none fw-bold d-flex align-items-center gap-1">
                                                    <i class="fab fa-whatsapp text-success fs-5"></i>
                                                    <span dir="ltr">{{ $masterPhoneOne }}</span>
                                                </a>
                                            @endif
                                            @if($masterPhoneTwo)
                                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $masterPhoneTwo) }}"
                                                    target="_blank" rel="noopener noreferrer"
                                                    class="contact-link text-decoration-none fw-bold d-flex align-items-center gap-1">
                                                    <i class="fab fa-whatsapp text-success fs-5"></i>
                                                    <span dir="ltr">{{ $masterPhoneTwo }}</span>
                                                </a>
                                            @endif
                                            </div>
                                        </div>
                                    </td>

                                    <td class="text-start py-4">
                                        <div class="fw-bolder fs-4 text-dark">
                                            {{ number_format($aggregatePrice, 2) }} <span
                                                class="fs-6 text-muted fw-bold">د.أ</span>
                                        </div>
                                    </td>

                                    <td class="text-center ps-3 py-4">
                                        {{-- 🚀 Auto-updating Status Select (No Button) 🚀 --}}
                                        <div class="d-flex align-items-center justify-content-center">
                                            <select class="form-select shadow-none fw-bold border text-dark status-dropdown"
                                                style="width: 100%; min-width: 140px; border-radius: 8px; cursor: pointer; border-color: #cbd5e1; background-color: #f8fafc;"
                                                data-original-value="{{ $currentStatus }}"
                                                data-missing-design-count="{{ $ordersGroup->whereNull('designer_design_file')->count() }}"
                                                @if($hasEnteredShipping) data-has-shipment="1" @endif
                                                @if($isGroup)
                                                    data-shipment-preview-url="{{ route('delivery-dispatch.previewShipment', $firstOrder) }}"
                                                @endif
                                                onchange="updateGroupStatus(this, {{ json_encode($orderIds) }})">
                                                <option value="" disabled>اختر الحالة...</option>
                                                @foreach($statusOptions as $key => $label)
                                                    <option value="{{ $key }}" {{ $currentStatus == $key ? 'selected' : '' }}>
                                                        {{ $label }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            {{-- زر الطباعة الفردي --}}
                                            @if(in_array($currentStatus, ['out_for_delivery', 'Received', 'returned', 'Canceled']))
                                                <button class="btn btn-info text-white shadow-sm ms-2 print-single-btn"
                                                    data-ids="{{ json_encode($orderIds) }}" title="طباعة بوليصة الشحن"
                                                    style="border-radius: 8px;">
                                                    <i class="fas fa-print"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>

                                {{-- 🔽 Child Row (Expanded Inner Details) 🔽 --}}
                                @if($hasMultiple)
                                    <tr id="collapse-{{ $groupKey }}" class="collapse inner-row">
                                        <td colspan="6" class="p-0 border-0">
                                            <div class="mx-4 mb-4 mt-2 rounded-4 p-4"
                                                style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                                <h6 class="fw-bold text-slate-500 mb-3 fs-6 d-flex align-items-center gap-2">
                                                    <i class="fas fa-bars-staggered"></i> تفاصيل محتويات المجموعة
                                                </h6>
                                                <div class="table-responsive">
                                                    <table class="table table-borderless align-middle mb-0">
                                                        <thead style="border-bottom: 2px solid #e2e8f0;">
                                                            <tr>
                                                                <th class="text-slate-400 fw-bold pb-2" width="8%">رقم الطلب</th>
                                                                <th class="text-slate-400 fw-bold pb-2">اسم الخريج</th>
                                                                <th class="text-slate-400 fw-bold pb-2">نوع الدفتر</th>
                                                                <th class="text-slate-400 fw-bold pb-2">أرقام التواصل</th>
                                                                <th class="text-center text-slate-400 fw-bold pb-2">الحالة</th>
                                                                <th class="text-start text-slate-400 fw-bold ps-2 pb-2" width="12%">
                                                                    السعر</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($ordersGroup as $order)
                                                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                                                    <td class="fw-bold text-slate-400 py-3">#{{ $order->id }}</td>
                                                                    <td class="py-3 fw-bold text-dark fs-6">
                                                                        <div>{{ current(array_filter([$order->username_ar, $order->username_en])) }}</div>
                                                                        @if($order->diploma)
                                                                            <div class="small text-warning fw-normal mt-1" style="font-size:0.78rem;">
                                                                                <i class="fas fa-graduation-cap me-1"></i>كلية: {{ $order->diploma->name }}
                                                                                @if($order->diplomaMajor) - {{ $order->diplomaMajor->name }} @endif
                                                                            </div>
                                                                        @elseif($order->university)
                                                                            <div class="small text-primary fw-normal mt-1" style="font-size:0.78rem;">
                                                                                <i class="fas fa-university me-1"></i>{{ $order->university->name }}
                                                                                @if($order->universityMajor) - {{ $order->universityMajor->name }} @endif
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                    <td class="py-3">
                                                                        <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded bg-white border"
                                                                            style="border-color: #e2e8f0;">
                                                                            <i class="fas fa-book-open text-slate-400 small"></i>
                                                                            <span
                                                                                class="fw-bold text-slate-700 fs-6">{{ $order->bookType->name_ar ?? 'غير محدد' }}</span>
                                                                        </div>
                                                                    </td>

                                                                    {{-- 🌟 داتا العمود الجديد (أرقام الهواتف مع الواتساب) 🌟 --}}
                                                                    <td class="py-3">
                                                                        <div class="d-flex flex-column gap-1">
                                                                          @if($order->delivery_number_one)
                                                                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $order->delivery_number_one) }}"
                                                                                    target="_blank" rel="noopener noreferrer"
                                                                                    class="contact-link text-decoration-none fw-bold d-flex align-items-center gap-1"
                                                                                    style="font-size: 0.85rem;">
                                                                                    <i class="fab fa-whatsapp text-success fs-6"></i>
                                                                                    <span dir="ltr">{{ $order->delivery_number_one }}</span>
                                                                                </a>
                                                                            @endif
                                                                            @if($order->delivery_number_two)
                                                                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $order->delivery_number_two) }}"
                                                                                    target="_blank" rel="noopener noreferrer"
                                                                                    class="contact-link text-decoration-none fw-bold d-flex align-items-center gap-1"
                                                                                    style="font-size: 0.85rem;">
                                                                                    <i class="fab fa-whatsapp text-success fs-6"></i>
                                                                                    <span dir="ltr">{{ $order->delivery_number_two }}</span>
                                                                                </a>
                                                                            @endif
                                                                            @if(!$order->delivery_number_one && !$order->delivery_number_two)
                                                                                <span class="text-muted small fw-bold">لا يوجد رقم</span>
                                                                            @endif
                                                                        </div>
                                                                    </td>

                                                                    <td class="text-center py-3">
                                                                        @php
                                                                            $statusClass = 'bg-slate-100 text-slate-600';
                                                                            $statusLabel = $order->status;
                                                                            $statuses = [
                                                                                'Printed' => ['class' => 'bg-indigo-100 text-indigo-700', 'label' => 'تمت الطباعة'], // 👈 الحالة الجديدة
                                                                                \App\Models\Order::STATUS_POSTPONED => ['class' => 'bg-slate-200 text-slate-700', 'label' => 'مؤجل'],
                                                                                'out_for_delivery' => ['class' => 'bg-amber-100 text-amber-700', 'label' => 'خرج مع التوصيل'],
                                                                                'Received' => ['class' => 'bg-emerald-100 text-emerald-700', 'label' => 'تم التسليم'],
                                                                                'returned' => ['class' => 'bg-slate-200 text-slate-700', 'label' => 'مرتجع'],
                                                                                'Canceled' => ['class' => 'bg-rose-100 text-rose-700', 'label' => 'ملغى'],
                                                                            ];
                                                                            if (isset($statuses[$order->status])) {
                                                                                $statusClass = $statuses[$order->status]['class'];
                                                                                $statusLabel = $statuses[$order->status]['label'];
                                                                            }
                                                                        @endphp
                                                                        <span
                                                                            class="badge {{ $statusClass }} px-3 py-2 rounded-pill fw-bold"
                                                                            style="font-size: 0.85rem;">
                                                                            {{ $statusLabel }}
                                                                        </span>
                                                                        @if($isGroup && $order->status === \App\Models\Order::STATUS_PRINTED)
                                                                            <button type="button" class="btn btn-sm btn-outline-primary me-1 js-group-shipment"
                                                                                data-order-id="{{ $order->id }}"
                                                                                data-shipment-preview-url="{{ route('delivery-dispatch.previewShipment', $order) }}">
                                                                                خرج للتوصيل
                                                                            </button>
                                                                        @endif
                                                                        @if($isGroup)
                                                                            <button type="button" class="btn btn-sm btn-outline-secondary me-1 text-nowrap"
                                                                                aria-label="إرجاع الطلب رقم {{ $order->id }} وحده إلى قيد التجهيز"
                                                                                value="{{ \App\Models\Order::STATUS_PREPARING }}"
                                                                                data-missing-design-count="{{ $order->designer_design_file === null ? 1 : 0 }}"
                                                                                @if($order->hasEnteredShipping()) data-has-shipment="1" @endif
                                                                                onclick="updateGroupStatus(this, [{{ $order->id }}])">
                                                                                <i class="fas fa-undo" aria-hidden="true"></i> إرجاع لقيد التجهيز
                                                                            </button>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-start fw-black text-dark ps-2 py-3 fs-5">
                                                                        {{ number_format($order->final_price_with_discount, 2) }} <span
                                                                            class="fw-bold text-slate-400 fs-6">د.أ</span>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif

                            @empty
                                <tr>
                                    <td colspan="6" class="text-center border-0 p-5">
                                        <div class="bg-white text-center p-5 rounded-4 shadow-sm border"
                                            style="max-width: 500px; margin: 3rem auto;">
                                            <div class="d-inline-flex align-items-center justify-content-center mb-4 shadow-sm"
                                                style="width: 100px; height: 100px; background: #f8fafc; border-radius: 50%;">
                                                <i class="fas fa-box-open fs-1 text-slate-400"></i>
                                            </div>
                                            @if($search !== '')
                                                <h3 class="text-dark fw-bolder mb-2">ما في شحنات مطابقة للبحث</h3>
                                            @else
                                                <h3 class="text-dark fw-bolder mb-2">لا توجد طلبات للتوصيل</h3>
                                                <p class="text-muted fs-6 mb-0">قائمة التوصيل فارغة حالياً.</p>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination Links --}}
                @if($paginatedShipments->hasPages())
                    <div class="d-flex justify-content-center mt-4">
                        {{ $paginatedShipments->links() }}
                    </div>
                @endif

            </div>
        </div>
    </div>

    <script>
        const shipmentStatusLabels = {
            new_order: 'طلب جديد',
            needs_modification: 'يوجد تعديل',
            Pending: 'تم التصميم',
            Completed: 'تم الاعتماد',
            preparing: 'قيد التجهيز',
            Printed: 'تمت الطباعة',
            postponed: 'مؤجل',
            out_for_delivery: 'خرج للتوصيل',
            Received: 'تم التسليم',
            returned: 'مرتجع',
            Canceled: 'ملغى',
        };

        function shipmentPreviewContent(preview, orderId) {
            const content = document.createElement('div');
            content.dir = 'rtl';
            content.className = 'text-end';
            const summary = document.createElement('p');
            summary.className = 'fw-bold mb-2';
            summary.textContent = preview.group_name + ' · ' + preview.orders.length + ' طلب';
            content.appendChild(summary);

            const message = document.createElement('p');
            message.className = preview.confirmation ? 'small text-muted' : 'small text-danger';
            message.textContent = preview.message || 'رح تطلع كل الطلبات على نفس البوليصة باستخدام عنوان الطلب #' + orderId + '.';
            content.appendChild(message);

            const list = document.createElement('ul');
            list.className = 'list-group shipment-preview-list';
            preview.orders.forEach(order => {
                const item = document.createElement('li');
                item.className = 'list-group-item d-flex align-items-center justify-content-between gap-3 py-2';
                const label = document.createElement('span');
                label.textContent = '#' + order.id + ' · ' + (order.name || 'بدون اسم');
                const status = document.createElement('span');
                status.className = 'small flex-shrink-0 ' + (order.ready ? 'text-success' : 'text-danger');
                status.textContent = shipmentStatusLabels[order.status] || order.status || 'حالة غير محددة';
                item.append(label, status);
                list.appendChild(item);
            });
            content.appendChild(list);
            return content;
        }

        async function confirmGroupShipment(trigger, orderId, originalValue = null) {
            if (trigger.disabled) return;
            trigger.disabled = true;

            try {
                const response = await fetch(trigger.dataset.shipmentPreviewUrl, {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store',
                });
                const preview = await response.json();
                if (!response.ok) throw new Error(preview.message || 'تعذّر جلب تفاصيل الدفعة.');
                const ready = Boolean(preview.confirmation);
                const result = await Swal.fire({
                    title: ready ? 'تأكيد إرسال الدفعة' : 'الدفعة غير جاهزة للإرسال',
                    icon: ready ? 'question' : 'warning',
                    html: shipmentPreviewContent(preview, orderId),
                    showCancelButton: ready,
                    confirmButtonText: ready ? 'أكيد، أرسل الدفعة' : 'إغلاق',
                    cancelButtonText: 'إلغاء',
                    confirmButtonColor: '#0f172a',
                    reverseButtons: true,
                });
                if (!ready || !result.isConfirmed) return;

                const shipment = await requestStatusUpdate([Number(orderId)], 'out_for_delivery', false, preview.confirmation);
                if (!shipment.success) throw new Error(shipment.message || 'تعذّر إرسال الدفعة.');
                await Swal.fire({
                    title: shipment.message,
                    text: 'رقم البوليصة ' + shipment.logestechs_order_id,
                    icon: 'success',
                    confirmButtonText: 'إغلاق',
                });
                location.reload();
            } catch (error) {
                await Swal.fire('تعذّر إرسال الدفعة', error.message, 'error');
            } finally {
                if (originalValue !== null) trigger.value = originalValue;
                trigger.disabled = false;
            }
        }

        document.addEventListener('click', function(event) {
            const trigger = event.target.closest('.js-group-shipment');
            if (trigger) confirmGroupShipment(trigger, trigger.dataset.orderId);
        });

        function updateGroupStatus(control, groupIdsArray) {
            const newStatus = control.value;
            const originalValue = control.dataset.originalValue ?? newStatus;
            const singleMember = control.tagName === 'BUTTON';
            const wholeGroup = newStatus === 'preparing' && groupIdsArray.length > 1;

            if (!newStatus || control.disabled) return;
            if (newStatus === 'out_for_delivery' && control.dataset.shipmentPreviewUrl) {
                confirmGroupShipment(control, groupIdsArray[0], originalValue);
                return;
            }

            const selectedText = control.selectedOptions?.[0]?.text ?? shipmentStatusLabels[newStatus];

            // 🔴 تعديل رسالة التحذير بناءً على الحالة
            let alertHtml = `سيتم تغيير حالة <strong>${groupIdsArray.length}</strong> طلب إلى <span class="fw-bold text-primary">"${selectedText}"</span>. هل أنت متأكد؟`;
            let confirmBtnColor = '#0f172a';

            if (newStatus === 'preparing') {
                const target = groupIdsArray.length === 1
                    ? `الطلب رقم ${groupIdsArray[0]}`
                    : `الطلبات المعروضة ضمن هذه الشحنة (عددها ${groupIdsArray.length})`;
                alertHtml = singleMember
                    ? `هل تريد إعادة <strong>${target} فقط</strong> إلى «قيد التجهيز»؟<br>ستبقى باقي طلبات المجموعة في قائمة التوصيل دون تغيير.`
                    : `هل تريد إعادة <strong>${target}</strong> إلى «قيد التجهيز»؟<br>ستختفي الشحنة من قائمة التوصيل.`;
                const missingDesigns = Number(control.dataset.missingDesignCount);
                if (missingDesigns) {
                    alertHtml += singleMember
                        ? '<br><strong class="text-danger">لن يظهر هذا الطلب في التجليد حتى رفع ملف التصميم النهائي.</strong>'
                        : `<br><strong class="text-danger">لن تظهر الطلبات التي ينقصها ملف التصميم النهائي في التجليد حتى رفعه (عددها ${missingDesigns}).</strong>`;
                }
                if (control.dataset.hasShipment) {
                    alertHtml += '<br><strong class="text-danger">هذا التغيير لا يلغي بوليصة الشحن لدى شركة التوصيل.</strong>';
                }
            } else if (newStatus === 'Canceled') {
                alertHtml = `سيتم تغيير الحالة إلى <span class="fw-bold text-danger">"${selectedText}"</span>.<br><br><span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle"></i> تنبيه: سيتم إلغاء بوليصة الشحن من نظام شركة التوصيل نهائياً!</span><br>هل أنت متأكد؟`;
                confirmBtnColor = '#dc2626'; // أحمر للخطورة
            }

            Swal.fire({
                title: 'تأكيد التحديث',
                html: alertHtml,
                icon: newStatus === 'Canceled' ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonText: singleMember ? 'إرجاع هذا الطلب فقط'
                    : wholeGroup ? 'إرجاع كل الطلبات المعروضة' : 'تأكيد التحديث',
                cancelButtonText: 'إلغاء',
                confirmButtonColor: confirmBtnColor,
                cancelButtonColor: '#94a3b8',
                reverseButtons: true,
                customClass: {
                    confirmButton: 'px-4 py-2 rounded-3',
                    cancelButton: 'px-4 py-2 rounded-3'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    control.disabled = true;

                    const loadingIcon = document.createElement('i');
                    loadingIcon.className = 'fas fa-spinner fa-spin ms-2 text-primary';
                    loadingIcon.id = 'status-spinner';
                    control.parentNode.appendChild(loadingIcon);

                    sendStatusUpdate(control, groupIdsArray, newStatus, originalValue, false);
                } else {
                    control.value = originalValue;
                }
            });
        }

        function requestStatusUpdate(orderIds, status, skipLogestechs, confirmation = null) {
            return fetch('{{ route("orders.bulkUpdateStatus") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    order_ids: orderIds,
                    status: status,
                    skip_logestechs: skipLogestechs,
                    shipment_confirmation: confirmation,
                })
            }).then(response => response.json());
        }

        function sendStatusUpdate(selectElement, groupIdsArray, newStatus, originalValue, skipLogestechs) {
            requestStatusUpdate(groupIdsArray, newStatus, skipLogestechs)
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            title: 'تم بنجاح!',
                            text: groupIdsArray.length === 1
                                ? `تم تحديث حالة الطلب رقم ${groupIdsArray[0]} بنجاح.`
                                : 'تم تحديث الحالات بنجاح.',
                            icon: 'success',
                            confirmButtonColor: '#10b981',
                            confirmButtonText: 'إغلاق'
                        }).then(() => location.reload());
                    } else {
                        // إزالة الـ spinner أولاً
                        const spinner = document.getElementById('status-spinner');
                        if (spinner) spinner.remove();
                        selectElement.disabled = false;

                        // 🔑 هل الأدمن يقدر يتجاوز شركة التوصيل؟
                        if (data.can_skip) {
                            Swal.fire({
                                title: 'فشل الاتصال بشركة التوصيل',
                                html: `<div class="text-start" dir="rtl">
                                    <p class="text-danger fw-bold">${data.message}</p>
                                    <hr>
                                    <p class="text-muted small">هل تريد تحديث الحالة في النظام <strong>بدون</strong> إرسال لشركة التوصيل؟<br>يمكنك إضافة بوليصة الشحن يدوياً لاحقاً.</p>
                                </div>`,
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonText: '⚡ نعم، تجاوز شركة التوصيل',
                                cancelButtonText: 'إلغاء',
                                confirmButtonColor: '#f59e0b',
                                cancelButtonColor: '#94a3b8',
                                reverseButtons: true
                            }).then((bypassResult) => {
                                if (bypassResult.isConfirmed) {
                                    // أضف الـ spinner مجدداً
                                    const newSpinner = document.createElement('i');
                                    newSpinner.className = 'fas fa-spinner fa-spin ms-2 text-warning';
                                    newSpinner.id = 'status-spinner';
                                    selectElement.parentNode.appendChild(newSpinner);
                                    selectElement.disabled = true;

                                    sendStatusUpdate(selectElement, groupIdsArray, newStatus, originalValue, true);
                                } else {
                                    selectElement.value = originalValue;
                                }
                            });
                        } else {
                            Swal.fire('خطأ', data.message || 'حدث خطأ أثناء التحديث.', 'error');
                            selectElement.value = originalValue;
                        }
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    const spinner = document.getElementById('status-spinner');
                    if (spinner) spinner.remove();
                    Swal.fire('خطأ اتصال', 'يرجى التحقق من اتصال الإنترنت والمحاولة مجدداً.', 'error');
                    selectElement.value = originalValue;
                    selectElement.disabled = false;
                });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const collapseElements = document.querySelectorAll('.collapse');
            collapseElements.forEach(collapseEl => {
                collapseEl.addEventListener('show.bs.collapse', function () {
                    const btn = document.querySelector(`[data-bs-target="#${this.id}"]`);
                    if (btn) {
                        btn.classList.add('active');
                        btn.innerHTML = '<i class="fas fa-chevron-up"></i>';
                    }
                });
                collapseEl.addEventListener('hide.bs.collapse', function () {
                    const btn = document.querySelector(`[data-bs-target="#${this.id}"]`);
                    if (btn) {
                        btn.classList.remove('active');
                        btn.innerHTML = '<i class="fas fa-chevron-down"></i>';
                    }
                });
            });
        });
        document.addEventListener('DOMContentLoaded', function () {
            // --- Logic 1: Checkboxes & Bulk Print Button UI ---
            const selectAll = document.getElementById('selectAllDeliveries');
            const checkboxes = document.querySelectorAll('.delivery-checkbox');
            const bulkPrintBtn = document.getElementById('bulkPrintBtn');
            const printCountSpan = document.getElementById('printCount');

            function updateBulkButton() {
                const checked = document.querySelectorAll('.delivery-checkbox:checked');
                printCountSpan.textContent = checked.length;
                bulkPrintBtn.disabled = checked.length === 0;

                if (checked.length > 0 && checked.length === checkboxes.length) {
                    selectAll.checked = true;
                } else {
                    selectAll.checked = false;
                }
            }

            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    checkboxes.forEach(cb => cb.checked = this.checked);
                    updateBulkButton();
                });
            }

            checkboxes.forEach(cb => {
                cb.addEventListener('change', updateBulkButton);
            });

            // --- Logic 2: Execute Print (AJAX) ---
            function executePrint(orderIdsArray, btnElement) {
                const originalHtml = btnElement.innerHTML;
                btnElement.disabled = true;
                btnElement.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                fetch('{{ route("orders.printAWBs") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ order_ids: orderIdsArray })
                })
                    .then(res => res.json())
                    .then(data => {
                        btnElement.disabled = false;
                        btnElement.innerHTML = originalHtml;

                        if (data.success && data.url) {
                            window.open(data.url, '_blank'); // فتح الـ PDF بتاب جديد
                            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'تم تجهيز بوليصة الشحن', showConfirmButton: false, timer: 3000 });
                        } else {
                            Swal.fire('تنبيه', data.message || 'حدث خطأ أثناء الطباعة.', 'warning');
                        }
                    })
                    .catch(error => {
                        btnElement.disabled = false;
                        btnElement.innerHTML = originalHtml;
                        Swal.fire('خطأ اتصال', 'تأكد أن الطلبات تم ترحيلها بنجاح لشركة التوصيل.', 'error');
                    });
            }

            // A) Individual Print Click
            document.querySelectorAll('.print-single-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    // Extract the array of IDs stored in data-ids
                    const ids = JSON.parse(this.getAttribute('data-ids'));
                    executePrint(ids, this);
                });
            });

            // B) Bulk Print Click
            if (bulkPrintBtn) {
                bulkPrintBtn.addEventListener('click', function () {
                    const checked = document.querySelectorAll('.delivery-checkbox:checked');
                    let allIds = [];
                    checked.forEach(cb => {
                        const ids = JSON.parse(cb.value);
                        allIds = allIds.concat(ids); // Flatten arrays
                    });

                    // Remove duplicates just in case
                    const uniqueIds = [...new Set(allIds)];

                    if (uniqueIds.length > 0) {
                        executePrint(uniqueIds, this);
                    }
                });
            }

            const clearCacheForm = document.getElementById('clearCacheForm');
            const clearCacheBtn = document.getElementById('clearCacheBtn');
            if (clearCacheForm && clearCacheBtn) {
                clearCacheForm.addEventListener('submit', function () {
                    clearCacheBtn.disabled = true;
                    clearCacheBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> جاري التنظيف...';
                });
            }
        });
    </script>

    <style>
        .shipment-preview-list {
            max-height: min(42vh, 20rem);
            overflow-y: auto;
        }

        /* 🌟 Minimalist Premium UI Styles 🌟 */

        body {
            background-color: #f8fafc;
        }

        /* Clean Table Spacing */
        .custom-ui-table {
            border-collapse: separate;
            border-spacing: 0 12px;
        }

        /* Floating Row Card */
        .ui-row {
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05), 0 1px 2px 0 rgba(0, 0, 0, 0.03);
            border-radius: 12px;
            transition: all 0.2s ease-in-out;
        }

        .ui-row:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.025);
        }

        .ui-row td {
            border-top: 1px solid #f1f5f9;
            border-bottom: 1px solid #f1f5f9;
        }

        .ui-row td:first-child {
            border-right: 1px solid #f1f5f9;
            border-radius: 0 12px 12px 0;
        }

        .ui-row td:last-child {
            border-left: 1px solid #f1f5f9;
            border-radius: 12px 0 0 12px;
        }

        /* Custom Tailwind-like Colors */
        .text-slate-400 {
            color: #94a3b8;
        }

        .text-slate-500 {
            color: #64748b;
        }

        .text-slate-600 {
            color: #475569;
        }

        .text-slate-700 {
            color: #334155;
        }

        .bg-slate-100 {
            background-color: #f1f5f9;
        }

        .bg-slate-200 {
            background-color: #e2e8f0;
        }

        .bg-slate-800 {
            background-color: #1e293b;
        }

        .bg-amber-100 {
            background-color: #fef3c7;
        }

        .text-amber-700 {
            color: #b45309;
        }

        .bg-emerald-100 {
            background-color: #d1fae5;
        }

        .text-emerald-700 {
            color: #047857;
        }

        .bg-rose-100 {
            background-color: #ffe4e6;
        }

        .text-rose-700 {
            color: #be123c;
        }

        /* Clean Contact Links */
        .contact-link {
            color: #475569;
            transition: color 0.2s;
        }

        .contact-link:hover {
            color: #10b981;
        }

        /* Expand Button */
        .expand-btn {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: #f1f5f9;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            border: none;
            /* Removing border for cleaner look */
        }

        .expand-btn:hover {
            background: #e2e8f0;
        }

        .expand-btn.active {
            background: #cbd5e1;
        }

        /* Status Dropdown Styling */
        .status-dropdown {
            transition: all 0.2s ease;
        }

        .status-dropdown:hover {
            border-color: #94a3b8 !important;
            background-color: #fff;
        }

        .status-dropdown:focus {
            box-shadow: 0 0 0 0.25rem rgba(15, 23, 42, 0.1) !important;
            border-color: #0f172a !important;
            background-color: #fff;
        }

        .bg-rose-100 {
            background-color: #ffe4e6;
        }

        .text-rose-700 {
            color: #be123c;
        }

        /* 👇 ضيف هدول الكلاسين الجداد لحالة تمت الطباعة 👇 */
        .bg-indigo-100 {
            background-color: #e0e7ff;
        }

        .text-indigo-700 {
            color: #4338ca;
        }
    </style>
@endsection
