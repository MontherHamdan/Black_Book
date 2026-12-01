@extends('admin.layout')

@push('styles')
    <link href="{{ asset('css/custome.css') }}?v={{ file_exists(public_path('css/custome.css')) ? filemtime(public_path('css/custome.css')) : '1' }}" rel="stylesheet" type="text/css" />
    <style>
        /* Force uniformity using ID + Class selectors for maximum priority */
        #orderTabsContent .carousel-item img.unified-image,
        #orderTabsContent img.unified-image,
        #tab-graduate-info img.unified-image,
        #tab-internal-book img.unified-image {
            width: 100% !important;
            max-width: 350px !important;
            height: 350px !important;
            object-fit: cover !important;
            object-position: center !important;
            border-radius: 12px !important;
            display: block !important;
            margin: 0 auto !important;
            aspect-ratio: auto !important;
            /* Overriding any aspect-ratio from external CSS */
        }

        /* Standardizing default carousels container */
        #orderTabsContent .carousel {
            max-width: 380px !important;
            margin: 0 auto !important;
            background: #f8f9fa;
            border-radius: 12px;
            padding: 10px;
        }

        /* Allow final back images carousel & custom design carousel to show full images without cropping */
        #orderTabsContent #finalBackImagesCarousel,
        #orderTabsContent #anotherDesignCarousel,
        #finalBackImagesCarousel,
        #anotherDesignCarousel {
            max-width: 550px !important;
            width: 100% !important;
            margin: 0 auto !important;
            background: #f8f9fa;
            border-radius: 12px;
            padding: 10px;
        }

        #finalBackImagesCarousel .carousel-inner,
        #anotherDesignCarousel .carousel-inner {
            max-width: 100% !important;
            border-radius: 12px;
        }

        #finalBackImagesCarousel .carousel-item,
        #anotherDesignCarousel .carousel-item {
            text-align: center;
        }

        #finalBackImagesCarousel .image-wrapper-relative,
        #anotherDesignCarousel .image-wrapper-relative {
            max-width: 550px !important;
            width: 100% !important;
            display: block !important;
            margin: 0 auto !important;
        }

        #finalBackImagesCarousel img,
        #anotherDesignCarousel img {
            width: 100% !important;
            max-width: 100% !important;
            height: auto !important;
            max-height: none !important;
            object-fit: contain !important;
            object-position: center !important;
            border-radius: 12px !important;
            display: block !important;
            margin: 0 auto !important;
        }

        /* 🔹 Order Page Header & Top Bar */
        .order-page-header {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%) !important;
            border-radius: 20px !important;
            padding: 18px 22px !important;
            margin-bottom: 20px !important;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05), 0 1px 3px rgba(15, 23, 42, 0.04) !important;
            border: 1px solid rgba(226, 232, 240, 0.9) !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 16px !important;
        }

        .order-page-header-top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            padding-bottom: 14px;
            border-bottom: 1px solid rgba(226, 232, 240, 0.85);
        }

        .order-page-title-group {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .order-page-title-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(79, 70, 229, 0.1) 0%, rgba(99, 102, 241, 0.18) 100%);
            color: #4f46e5;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.12);
        }

        .order-page-title {
            font-size: 1.3rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0;
            line-height: 1.2;
        }

        .order-page-id-badge {
            background: #eef2ff;
            color: #4338ca;
            font-size: 0.85rem;
            font-weight: 800;
            padding: 3px 10px;
            border-radius: 20px;
            border: 1px solid rgba(199, 210, 254, 0.8);
            display: inline-flex;
            align-items: center;
        }

        .order-page-meta-sub {
            font-size: 0.8rem;
            color: #64748b;
            font-weight: 600;
            margin-top: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* 🔹 Header Actions & Invoice Print Buttons */
        .order-page-header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-order-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none !important;
            border-radius: 12px;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            font-family: inherit;
            cursor: pointer;
            position: relative;
            user-select: none;
            white-space: nowrap;
        }

        /* Quick Direct Print Button */
        .btn-quick-print {
            padding: 9px 16px;
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            color: #334155;
            font-size: 0.88rem;
            font-weight: 700;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
        }

        .btn-quick-print i {
            color: #4f46e5;
            font-size: 0.95rem;
            transition: transform 0.2s ease;
        }

        .btn-quick-print:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a;
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
        }

        .btn-quick-print:hover i {
            transform: scale(1.12);
        }

        /* Luxury PDF Invoice Button */
        .btn-invoice-pdf {
            padding: 6px 14px 6px 10px;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 55%, #312e81 100%);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #ffffff !important;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.2);
        }

        .btn-invoice-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: rgba(239, 68, 68, 0.18);
            color: #f87171;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            transition: all 0.25s ease;
            border: 1px solid rgba(239, 68, 68, 0.25);
        }

        .btn-invoice-content {
            display: flex;
            flex-direction: column;
            text-align: right;
            line-height: 1.2;
        }

        .btn-invoice-title {
            font-size: 0.88rem;
            font-weight: 800;
            color: #ffffff;
            letter-spacing: -0.2px;
        }

        .btn-invoice-subtitle {
            font-size: 0.72rem;
            color: #94a3b8;
            font-weight: 600;
        }

        .btn-invoice-arrow {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-right: 4px;
            transition: transform 0.25s ease, color 0.25s ease;
        }

        .btn-invoice-pdf:hover {
            background: linear-gradient(135deg, #1e1b4b 0%, #312e81 50%, #4338ca 100%);
            border-color: rgba(99, 102, 241, 0.5);
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(79, 70, 229, 0.35);
        }

        .btn-invoice-pdf:hover .btn-invoice-icon {
            background: #ef4444;
            color: #ffffff;
            transform: scale(1.08);
            box-shadow: 0 2px 8px rgba(239, 68, 68, 0.4);
        }

        .btn-invoice-pdf:hover .btn-invoice-subtitle {
            color: #c7d2fe;
        }

        .btn-invoice-pdf:hover .btn-invoice-arrow {
            color: #ffffff;
            transform: translate(-2px, -2px);
        }

        /* Ensure meta rows look great inside the new container */
        .order-page-header .order-page-header-meta {
            margin-top: 0 !important;
        }

        @media (max-width: 768px) {
            .order-page-header {
                padding: 16px !important;
            }
            .order-page-header-top-bar {
                flex-direction: column;
                align-items: stretch;
            }
            .order-page-header-actions {
                width: 100%;
                justify-content: stretch;
            }
            .order-page-header-actions .btn-order-action {
                flex: 1 1 auto;
                justify-content: center;
            }
        }

        /* Fix arrows visibility and position */
        .custom-carousel-control {
            background-color: #0b5ed7 !important;
            width: 35px !important;
            height: 35px !important;
            border-radius: 50% !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            opacity: 0.9 !important;
        }

        .carousel-control-prev.custom-carousel-control {
            left: -15px !important;
        }

        .carousel-control-next.custom-carousel-control {
            right: -15px !important;
        }

        .image-wrapper-relative {
            position: relative;
            display: inline-block;
            width: 100%;
            max-width: 350px;
        }

        .delete-image-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 10;
            background-color: rgba(220, 53, 69, 0.9);
            color: white;
            border: none;
            border-radius: 50%;
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
        }

        .delete-image-btn:hover {
            background-color: #c82333;
            transform: scale(1.1);
        }

        @media (max-width: 768px) {
            #orderTabsContent .carousel-item img.unified-image {
                height: 250px !important;
                max-width: 100% !important;
            }
        }

        .svg-phrase-wrapper {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            width: 100%;
            max-width: 400px;
        }

        .svg-phrase-actions {
            display: flex;
            gap: 8px;
            justify-content: center;
            flex-wrap: wrap;
            width: 100%;
        }

        .svg-phrase-actions .btn {
            flex: 1;
            max-width: 180px;
            font-size: 0.82rem;
            padding: 6px 10px;
        }

        .svg-phrase-preview {
            width: 100%;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 12px;
            padding: 16px;
            text-align: center;
        }

        .svg-phrase-preview svg {
            max-width: 100%;
            height: auto;
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
                opacity: 1;
            }

            50% {
                transform: scale(1.2);
                opacity: 0.7;
            }

            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        /* Binding Pre-Files FAQ Accordion */
        .binding-faq-accordion {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .binding-faq-item {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #ffffff;
            overflow: hidden;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .binding-faq-item:hover {
            border-color: #cbd5e1;
        }

        .binding-faq-trigger {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 16px;
            background: #f8fafc;
            border: none;
            text-align: right;
            cursor: pointer;
            transition: background-color 0.2s ease;
        }

        .binding-faq-trigger:hover,
        .binding-faq-trigger[aria-expanded="true"] {
            background: #f1f5f9;
        }

        .binding-faq-title-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 0.95rem;
            color: #0f172a;
        }

        .binding-card .card-body .binding-faq-icon {
            width: 32px;
            height: 32px;
            border-radius: 9px;
            background: rgba(79, 70, 229, 0.1);
            color: #4f46e5 !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            flex-shrink: 0;
        }

        .binding-faq-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .binding-card .card-body .binding-faq-pill {
            font-size: 0.78rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 999px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            color: #475569 !important;
        }

        .binding-card .card-body .binding-faq-chevron {
            color: #64748b !important;
            font-size: 0.85rem;
            transition: transform 0.22s ease;
        }

        .binding-faq-trigger[aria-expanded="true"] .binding-faq-chevron {
            transform: rotate(180deg);
        }

        .binding-faq-body {
            padding: 16px;
            border-top: 1px solid #e2e8f0;
            background: #ffffff;
        }
    </style>
@endpush

@section('content')
    <div class="container order-show-page">

        @php
            use Illuminate\Support\Str;

            // 🔹 كشف لغة النص (عربي / إنجليزي) لاختيار dir/lang صح
            if (!function_exists('detectLang')) {
                function detectLang($text)
                {
                    return preg_match('/\p{Arabic}/u', $text) ? 'ar' : 'en';
                }
            }

            // 🔹 دالة مساعدة لتهيئة مسار الصور (نفس منطق الكونترولر)
            if (!function_exists('resolveOrderImageUrl')) {
                function resolveOrderImageUrl(?string $path): ?string
                {
                    if (!$path) {
                        return null;
                    }

                    if (Str::startsWith($path, ['http://', 'https://'])) {
                        return $path;
                    }

                    if (Str::startsWith($path, ['user_images/'])) {
                        return asset('storage/' . ltrim($path, '/'));
                    }

                    if (Str::startsWith($path, ['/storage/'])) {
                        return asset(ltrim($path, '/'));
                    }

                    return asset('storage/user_images/' . ltrim($path, '/'));
                }
            }

            // 🔹 عدد الصور الداخلية (تبويب الدفتر من الداخل)
            $internalImagesCount = $internalImages ? $internalImages->count() : 0;

            /** @var \App\Models\User|null $authUser */
            $authUser = auth()->user();
        @endphp

        {{-- 🔹 Header --}}
        <div class="order-page-header" style="direction: rtl; text-align: right;">
            {{-- 🌟 الشريط العلوي للهيدر: العنوان + إجراءات الفاتورة والطباعة --}}
            <div class="order-page-header-top-bar">
                <div class="order-page-title-group">
                    <div class="order-page-title-icon">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h2 class="order-page-title mb-0">تفاصيل الطلب</h2>
                            <span class="order-page-id-badge">#{{ $order->id }}</span>
                        </div>
                        <div class="order-page-meta-sub">
                            @if ($order->created_at)
                                <span class="order-page-date">
                                    <i class="far fa-calendar-alt text-primary me-1"></i>
                                    تاريخ الطلب: {{ $order->created_at->format('Y/m/d') }}
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- 🧾 إجراءات رأس الصفحة: تنزيل الفاتورة PDF والطباعة المباشرة --}}
                <div class="order-page-header-actions">
                    {{-- 🖨️ زر الطباعة الفورية المباشرة --}}
                    <a href="{{ route('orders.invoice', $order->id) }}?auto_print=1" target="_blank"
                        class="btn-order-action btn-quick-print"
                        title="طباعة الفاتورة فورياً بصيغة PDF">
                        <i class="fas fa-print"></i>
                        <span>طباعة سريعة</span>
                    </a>

                    {{-- 📄 زر معاينة وتحميل الفاتورة PDF الفخم --}}
                    <a href="{{ route('orders.invoice', $order->id) }}" target="_blank"
                        class="btn-order-action btn-invoice-pdf"
                        title="عرض وتحميل فاتورة الطلب بصيغة PDF">
                        <span class="btn-invoice-icon">
                            <i class="fas fa-file-pdf"></i>
                        </span>
                        <div class="btn-invoice-content">
                            <span class="btn-invoice-title">فاتورة الطلب</span>
                            <span class="btn-invoice-subtitle">معاينة وتحميل (PDF)</span>
                        </div>
                        <i class="fas fa-external-link-alt btn-invoice-arrow"></i>
                    </a>
                </div>
            </div>

            {{-- 🟣 السطر الأول: رقم الطلب + المجموعة + الخريج + حالة التصميم --}}
            <div class="order-page-header-meta order-page-header-meta-top">
                {{-- 🧾 رقم الطلب --}}
                <div class="order-header-chip">
                    <div class="order-header-main">
                        <div class="order-header-icon">
                            <i class="fas fa-hashtag"></i>
                        </div>
                        <div class="order-header-body">
                            <span class="order-header-label">رقم الطلب</span>
                            <span class="order-header-value">#{{ $order->id }}</span>
                        </div>
                    </div>
                </div>

                {{-- 👥 اسم المجموعة --}}
                <div class="order-header-chip order-header-chip-muted position-relative">
                    <div class="order-header-main">
                        <div class="order-header-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="order-header-body">
                            <span class="order-header-label">المجموعة</span>
                            <span class="order-header-value d-flex align-items-center gap-2">
                                @if ($groupNameHeader)
                                    {{ $groupNameHeader }}
                                    {{-- 🚨 أيقونة التحذير (تفتح المودال) --}}
                                    @if (isset($groupWarning))
                                        <button type="button" class="btn btn-link p-0 border-0 text-danger"
                                            data-bs-toggle="modal" data-bs-target="#groupWarningModal"
                                            title="تفاصيل التنبيه"
                                            style="animation: pulse 1.5s infinite; line-height:1;">
                                            <i class="fas fa-exclamation-triangle fa-lg"></i>
                                        </button>
                                    @endif
                                @else
                                    <span class="text-muted">غير متوفر</span>
                                @endif
                            </span>
                        </div>
                    </div>
                </div>

                {{-- 🎓 اسم الخريج --}}
                <div class="order-header-chip order-header-chip-muted">
                    <div class="order-header-main">
                        <div class="order-header-icon">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <div class="order-header-body">
                            <span class="order-header-label">الخريج</span>
                            <span class="order-header-value">{{ $graduateNameHeader }}</span>
                        </div>
                    </div>
                </div>

                {{-- 🎨 حالة التصميم --}}
                <div class="order-header-chip order-header-chip-status order-header-chip--2lines">
                    {{-- عنوان --}}
                    <div class="order-chip-title-row">
                        <span class="order-chip-title">حالة التصميم</span>
                        <div class="order-chip-icon">
                            <i class="fas fa-layer-group"></i>
                        </div>
                    </div>

                    {{-- الكنترول + البادج --}}
                    <div class="order-chip-body-row">
                        @if ($canChangeStatusHeader)
                            <div class="order-status-control">
                                <select class="order-status-select js-order-status-select"
                                    data-order-id="{{ $order->id }}">
                                    @foreach ($statusConfigHeader as $value => $cfg)
                                        <option value="{{ $value }}"
                                            {{ $order->status === $value ? 'selected' : '' }}>
                                            {{ $cfg['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <span
                            class="order-status-pill badge-status {{ $currentStatusHeader['class'] }} js-order-status-badge-header">
                            <span class="badge-status-dot"></span>
                            <span class="badge-status-text">{{ $currentStatusHeader['label'] }}</span>
                        </span>
                    </div>
                </div>
            </div>

            {{-- 🔵 السطر الثاني: المصمم المسؤول --}}
            <div class="order-page-header-meta order-page-header-meta-bottom">
                <div class="order-header-chip order-header-chip-status order-header-chip--2lines">
                    <div class="order-chip-title-row">
                        <span class="order-chip-title">المصمم المسؤول</span>
                        <div class="order-chip-icon">
                            <i class="fas fa-user-tie"></i>
                        </div>
                    </div>

                    <div class="order-chip-body-row">
                        @if ($canChangeDesignerHeader && $authUser)
                            <div class="order-status-control">
                                @if ($authUser->isAdmin() || (method_exists($authUser, 'isSupervisor') && $authUser->isSupervisor()))
                                    {{-- الأدمن أو المشرف: يختار أي مصمم أو مشرف --}}
                                    <select class="order-status-select js-designer-select"
                                        data-order-id="{{ $order->id }}">
                                        <option value="">غير معيّن</option>
                                        @foreach ($designers as $designer)
                                            <option value="{{ $designer->id }}"
                                                {{ (int) $order->designer_id === (int) $designer->id ? 'selected' : '' }}>
                                                {{ $designer->name }}{{ $designer->role === 'supervisor' ? ' (مشرف)' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                @elseif ($authUser->isDesigner())
                                    @if (!$order->designer_id)
                                        <button type="button" class="btn btn-outline-primary btn-xs js-assign-me-btn"
                                            data-order-id="{{ $order->id }}"
                                            data-designer-id="{{ $authUser->id }}">
                                            <i class="fas fa-user-check me-1"></i>
                                            تعيين نفسي كمصمم للطلب
                                        </button>
                                    @elseif ((int) $order->designer_id === (int) $authUser->id)
                                        <span class="badge bg-success">
                                            أنت المصمم المسؤول عن هذا الطلب
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">
                                            الطلب معيّن لمصمم آخر
                                        </span>
                                    @endif
                                @endif
                            </div>
                        @endif

                        <span class="order-status-pill badge-status js-designer-pill">
                            <span class="badge-status-dot"></span>
                            <span class="badge-status-text js-designer-name">
                                {{ $designerNameHeader ?? 'غير معيّن' }}
                            </span>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ✅ Tabs --}}
        <div class="order-tabs">
            <ul class="nav nav-tabs justify-content-center" id="orderTabs" role="tablist" style="direction: rtl;">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-order-details-tab" data-bs-toggle="tab"
                        data-bs-target="#tab-order-details" type="button" role="tab">
                        تفاصيل الطلب
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-graduate-info-tab" data-bs-toggle="tab"
                        data-bs-target="#tab-graduate-info" type="button" role="tab">
                        معلومات الخريج
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-internal-book-tab" data-bs-toggle="tab"
                        data-bs-target="#tab-internal-book" type="button" role="tab">
                        الدفتر من الداخل
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-binding-tab" data-bs-toggle="tab" data-bs-target="#tab-binding"
                        type="button" role="tab">
                        تجليد الدفتر
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-delivery-info-tab" data-bs-toggle="tab"
                        data-bs-target="#tab-delivery-info" type="button" role="tab">
                        معلومات التوصيل
                    </button>
                </li>
            </ul>

            <div class="tab-content mt-4" id="orderTabsContent">
                {{-- ====================== تبويب: تفاصيل الطلب ====================== --}}
                <div class="tab-pane fade show active" id="tab-order-details" role="tabpanel"
                    aria-labelledby="tab-order-details-tab">
                    <div class="card order-card mb-4" style="direction: rtl; text-align: right;">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div class="order-card-header-title">
                                <div class="order-card-header-icon">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <span>تفاصيل الطلب</span>
                            </div>
                            @if ($isAdmin || $isDesigner)
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editOrderDetailsModal">
                                    <i class="fas fa-pencil-alt"></i> تعديل
                                </button>
                            @endif
                        </div>

                        <div class="card-body">
                            <div class="info-row">
                                <strong>اسم المنتج:</strong>
                                <span>{{ $order->bookType->name_ar ?? 'غير متوفر' }}</span>
                            </div>

                            @include('admin.order.product-question')

                            @if ($order->bookColor || ($order->bookType && $order->bookType->colors && $order->bookType->colors->isNotEmpty()))
                                <div class="info-row">
                                    <strong>لون المنتج:</strong>
                                    <span>
                                        @if ($order->bookColor)
                                            <span class="d-inline-flex align-items-center gap-2">
                                                @if ($order->bookColor->color_code)
                                                    <span class="rounded-circle d-inline-block border shadow-sm"
                                                        style="width: 18px; height: 18px; background-color: {{ $order->bookColor->color_code }}; vertical-align: middle;"></span>
                                                @endif
                                                <span class="fw-bold">{{ $order->bookColor->name_ar }}</span>
                                                @if ($order->bookColor->name_en)
                                                    <small class="text-muted">({{ $order->bookColor->name_en }})</small>
                                                @endif
                                            </span>
                                        @else
                                            <span class="text-muted">اللون الافتراضي (بدون تحديد)</span>
                                        @endif
                                    </span>
                                </div>
                            @endif

                            <div class="section-separator"></div>

                            <div class="mb-3">
                                <div class="section-label">
                                    {{ $order->bookColor ? 'صورة المنتج (باللون المختار):' : 'صورة المنتج:' }}
                                </div>
                                <div class="d-flex justify-content-start">
                                    @php
                                        $displayProductImage = $order->bookColor && $order->bookColor->image
                                            ? $order->bookColor->image
                                            : ($order->bookType ? $order->bookType->image : null);
                                    @endphp
                                    @if ($displayProductImage)
                                        <div class="text-center mx-auto">
                                            <img class="unified-image mb-2"
                                                style="width:100%;max-width:350px;height:350px;object-fit:cover;object-position:center;border-radius:12px;display:block;margin:0 auto;"
                                                src="{{ $displayProductImage }}" alt="صورة المنتج">
                                            @if ($order->bookColor)
                                                <span class="badge bg-secondary mt-1">اللون المختار: {{ $order->bookColor->name_ar }}</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-muted">لا يوجد تصميم متوفر</span>
                                    @endif
                                </div>
                            </div>

                            <div class="info-row">
                                <strong>الجندر:</strong>
                                <span>
                                    @if ($order->user_gender === 'male')
                                        ذكر
                                    @elseif ($order->user_gender === 'female')
                                        أنثى
                                    @elseif ($order->user_gender)
                                        {{ $order->user_gender }}
                                    @else
                                        غير متوفر
                                    @endif
                                </span>
                            </div>

                            <div class="info-row">
                                <strong>سعر الطلب شامل كود الخصم:</strong>
                                <span>
                                    @if(!is_null($order->final_price_with_discount))
                                        {{ $order->final_price_with_discount }} دينار
                                    @else
                                        غير متوفر
                                    @endif
                                </span>
                            </div>

                            <div class="info-row">
                                <strong>اسم كود الخصم:</strong>
                                <span>{{ $order->discountCode->discount_code ?? 'غير متوفر' }}</span>
                            </div>

                            <div class="info-row">
                                <strong>قيمة الخصم:</strong>
                                <span>
                                    @if ($order->discountCode)
                                        {{ $order->pricingSummary()['discount_display'] }}
                                    @else
                                        غير متوفر
                                    @endif
                                </span>
                            </div>

                            <div class="info-row">
                                <strong>مع إضافات:</strong>
                                <span>{{ $order->is_with_additives ? 'نعم' : 'لا' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ====================== تبويب: الدفتر من الداخل ====================== --}}
                <div class="tab-pane fade" id="tab-internal-book" role="tabpanel"
                    aria-labelledby="tab-internal-book-tab">

                    <div class="card order-card mb-4" style="direction: rtl; text-align: right;">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div class="order-card-header-title">
                                <div class="order-card-header-icon">
                                    <i class="fas fa-book-open"></i>
                                </div>
                                <span>الدفتر من الداخل</span>
                            </div>
                            @if ($isAdmin || $isDesigner)
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editInternalBookModal">
                                    <i class="fas fa-pencil-alt"></i> تعديل
                                </button>
                            @endif
                        </div>

                        <div class="card-body">
                            {{-- 🔹 الصور الداخلية --}}
                            <div class="mb-4 text-center">
                                <strong class="d-block mb-2">
                                    الصور الداخلية
                                    @if ($internalImagesCount > 0)
                                        (عدد: {{ $internalImagesCount }})
                                    @endif
                                </strong>

                                @include('admin.order.partials.additional-images-placement', [
                                    'order' => $order,
                                    'imagesCount' => $internalImagesCount,
                                    'align' => 'center',
                                ])

                                @if ($internalImagesCount > 0)
                                    <div id="internalImagesCarousel" class="carousel slide mb-3" data-bs-ride="false">
                                        <div class="carousel-inner text-center">
                                            @foreach ($internalImages as $index => $img)
                                                @php
                                                    $src = resolveOrderImageUrl($img->image_path ?? null);
                                                @endphp

                                                @if ($src)
                                                    <div class="carousel-item {{ $index === 0 ? 'active' : '' }}">
                                                        <div class="image-wrapper-relative mx-auto">
                                                            @if ($isAdmin || $isDesigner)
                                                                <button type="button" class="delete-image-btn"
                                                                    onclick="deleteOrderImage('additional_image_id', {{ $img->id }})"
                                                                    title="حذف الصورة">
                                                                    <i class="fas fa-trash-alt"></i>
                                                                </button>
                                                            @endif
                                                            <img src="{{ $src }}" class="unified-image mb-2"
                                                                style="width:100%;max-width:350px;height:350px;object-fit:cover;object-position:center;border-radius:12px;display:block;margin:0 auto;"
                                                                alt="الصورة الداخلية {{ $index + 1 }}">
                                                        </div>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>

                                        <button class="carousel-control-prev custom-carousel-control" type="button"
                                            data-bs-target="#internalImagesCarousel" data-bs-slide="prev">
                                            <span class="carousel-control-prev-icon"></span>
                                            <span class="visually-hidden">السابق</span>
                                        </button>

                                        <button class="carousel-control-next custom-carousel-control" type="button"
                                            data-bs-target="#internalImagesCarousel" data-bs-slide="next">
                                            <span class="carousel-control-next-icon"></span>
                                            <span class="visually-hidden">التالي</span>
                                        </button>
                                    </div>

                                    {{-- أزرار التحميل --}}
                                    <div class="download-buttons-wrapper">
                                        <button type="button" class="btn-download btn-download-all"
                                            id="downloadAllInternalImages">
                                            <i class="fas fa-cloud-download-alt"></i>
                                            تحميل جميع الصور
                                        </button>

                                        <button type="button" class="btn-download btn-download-current"
                                            id="downloadCurrentInternalImage">
                                            <i class="fas fa-download"></i>
                                            تحميل الصورة الحالية
                                        </button>
                                    </div>
                                @else
                                    <p class="text-muted">لا توجد صور داخلية.</p>
                                @endif
                            </div>



                            {{-- 🔸 صورة الزخرفة --}}
                            <div class="mb-4 text-center" id="decorationImageBlock">
                                <strong class="d-block mb-2">صورة الزخرفة</strong>

                                @if ($order->customDecorationUpload)
                                    @include('admin.order.customer-design', ['upload' => $order->customDecorationUpload, 'label' => 'الزخرفة'])
                                @elseif ($order->bookDecoration)
                                    <p class="mb-1" style="font-weight: bold;">
                                        {{ $order->bookDecoration->name }}
                                    </p>

                                    @if ($decorationImage)
                                        <div class="image-wrapper-relative mx-auto" style="max-width: 550px; width: fit-content; display: block;">
                                            @if ($isAdmin || $isDesigner)
                                                <button type="button" class="delete-image-btn"
                                                    onclick="deleteOrderImage('book_decorations_id')" title="حذف الصورة">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            @endif
                                            <img src="{{ $decorationImage ?? $order->bookDecoration->image }}"
                                                class="mb-2"
                                                style="max-width: 100%; width: auto; height: auto; object-fit: contain; border-radius: 12px; display: block; margin: 0 auto;"
                                                alt="صورة الزخرفة">
                                        </div>

                                        <div class="download-buttons-wrapper">
                                            <!-- <button type="button"
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            class="btn-download btn-download-all"
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            id="downloadAllDecorationImages">
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            <i class="fas fa-cloud-download-alt"></i>
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            تحميل جميع الصور
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        </button> -->

                                            <button type="button" class="btn-download btn-download-current"
                                                id="downloadCurrentDecorationImage">
                                                <i class="fas fa-download"></i>
                                                تحميل الصورة الحالية
                                            </button>
                                        </div>
                                    @else
                                        <p class="text-muted">لا توجد صورة للزخرفة.</p>
                                    @endif
                                @else
                                    <p class="text-muted">لا توجد زخرفة محددة.</p>
                                @endif

                                @if (filled($order->decoration_note))
                                    <div class="mt-3" style="text-align: right;">
                                        <strong class="d-block mb-1">ملاحظة الزخرفة:</strong>
                                        <div class="note-box auto-dir" dir="auto"
                                            @if (function_exists('detectLang')) lang="{{ detectLang($order->decoration_note) }}" @endif>
                                            {!! nl2br(e($order->decoration_note)) !!}
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- الإهداء --}}
                            <div class="mb-3">
                                <strong>الإهداء:</strong>
                                @include('admin.order.customer-design', ['upload' => $order->customGiftUpload, 'label' => 'الإهداء'])

                                <div class="mt-2">
                                    @if ($giftTypeInternal === 'none')
                                        <span class="badge bg-secondary">بدون إهداء</span>
                                    @elseif ($giftTypeInternal === 'default')
                                        <span class="badge bg-info text-dark">إهداء موحّد</span>
                                    @elseif ($giftTypeInternal === 'custom')
                                        <span class="badge bg-primary">إهداء مخصّص</span>

                                        @if (!empty($giftTitleInternal))
                                            <div class="note-box auto-dir mt-2"
                                                lang="{{ detectLang($giftTitleInternal) }}">
                                                {!! nl2br(e($giftTitleInternal)) !!}
                                            </div>
                                        @else
                                            <div class="note-box-light text-muted mt-2">
                                                {{ $order->customGiftUpload ? 'الإهداء موجود في ملف العميل المرفق.' : 'لا توجد عبارة مضافة للإهداء المخصّص.' }}
                                            </div>
                                        @endif
                                    @else
                                        <span class="badge bg-secondary">لا يوجد إهداء.</span>
                                    @endif
                                </div>
                            </div>

                            <div class="section-separator"></div>

                            {{-- 🔹 ملاحظات الدفتر --}}
                            <div class="mb-3">
                                <div class="section-label">ملاحظات الدفتر</div>

                                <div class="note-box auto-dir mt-2" dir="auto" style="cursor: default;">
                                    <div id="notebook-followup-box">
                                        @if ($order->notebook_followup_note)
                                            <div>{!! nl2br(e($order->notebook_followup_note)) !!}</div>
                                        @else
                                            <span class="text-muted">لا توجد ملاحظات حتى الآن.</span>
                                        @endif
                                    </div>
                                </div>

                                @if ($canAddNote)
                                    <form id="notebookUpdateForm" class="js-notebook-followup-form" {{-- 🔴 غيرنا اسم الراوت
                                        ليتطابق مع الكونترولر --}}
                                        action="{{ route('orders.updateNotebookFollowup', $order->id) }}" method="POST">
                                        @csrf
                                        @method('PUT')
                                        <textarea name="notebook_followup_note" class="form-control mt-2 auto-dir" dir="auto" rows="2"
                                            placeholder="اكتب ملاحظات الدفتر هنا...">{{ old('notebook_followup_note') }}</textarea>

                                        <div class="mt-3 text-end">
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                <i class="fas fa-save me-1"></i> حفظ الملاحظات
                                            </button>
                                        </div>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ====================== تبويب: تجليد الدفتر ====================== --}}
                <div class="tab-pane fade" id="tab-binding" role="tabpanel" aria-labelledby="tab-binding-tab">
                    <div class="card order-card mb-4 binding-card" style="direction: rtl; text-align: right;">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div class="order-card-header-title">
                                <div class="order-card-header-icon">
                                    <i class="fas fa-layer-group"></i>
                                </div>
                                <span>تجليد الدفتر</span>
                            </div>
                            @if ($canEditBinding)
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editBindingModal">
                                    <i class="fas fa-pencil-alt"></i> تعديل
                                </button>
                            @endif
                        </div>

                        <div class="card-body">
                            <form id="bindingUpdateForm" class="js-binding-followup-form"
                                action="{{ route('orders.updateBinding', $order->id) }}" method="POST"
                                enctype="multipart/form-data">

                                @csrf
                                @method('PUT')

                                @php
                                    $placementPill = match ($order->additional_images_placement) {
                                        'distributed' => 'موزعة',
                                        'beginning' => 'في البداية',
                                        default => null,
                                    };
                                    $decorationPill = $order->customDecorationUpload
                                        ? 'تصميم رفعه العميل'
                                        : ($order->bookDecoration
                                            ? ($order->bookDecoration->name ?: 'زخرفة محددة')
                                            : 'لا توجد زخرفة');
                                @endphp

                                <div class="binding-faq-accordion mb-4" id="bindingPreFilesFaq">
                                    {{-- 1) ملخص سريع للتجليد --}}
                                    <div class="binding-faq-item">
                                        <button type="button" class="binding-faq-trigger" data-bs-toggle="collapse"
                                            data-bs-target="#bindingFaqSummary" aria-expanded="false"
                                            aria-controls="bindingFaqSummary">
                                            <div class="binding-faq-title-wrap">
                                                <span class="binding-faq-icon"><i class="fas fa-layer-group"></i></span>
                                                <span>ملخص سريع للتجليد</span>
                                            </div>
                                            <div class="binding-faq-meta">
                                                <span class="binding-faq-pill">{{ $order->is_with_additives ? 'يوجد إضافات' : 'بدون إضافات' }}</span>
                                                <span class="binding-faq-pill">{{ $pagesCount > 0 ? $pagesCount . ' ورقة' : 'الورق غير محدد' }}</span>
                                                <span class="binding-faq-pill">{{ $order->is_sponge ? 'مع إسفنج' : 'بدون إسفنج' }}</span>
                                                <i class="fas fa-chevron-down binding-faq-chevron"></i>
                                            </div>
                                        </button>
                                        <div id="bindingFaqSummary" class="collapse">
                                            <div class="binding-faq-body">
                                                <div class="graduate-meta-row">
                                                    <div class="graduate-meta-item">
                                                        <div class="graduate-meta-label">حالة الإضافات</div>
                                                        <div class="graduate-meta-value">
                                                            <div class="graduate-meta-icon">
                                                                <i class="fas fa-plus-square"></i>
                                                            </div>
                                                            @if ($order->is_with_additives)
                                                                <span>يوجد إضافات</span>
                                                            @else
                                                                <span class="text-muted">لا يوجد إضافات</span>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    <div class="graduate-meta-item">
                                                        <div class="graduate-meta-label">عدد الورق</div>
                                                        <div class="graduate-meta-value">
                                                            <div class="graduate-meta-icon">
                                                                <i class="fas fa-book"></i>
                                                            </div>
                                                            <span>
                                                                @if ($pagesCount > 0)
                                                                    {{ $pagesCount }} ورقة
                                                                @else
                                                                    غير محدد
                                                                @endif
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <div class="graduate-meta-item">
                                                        <div class="graduate-meta-label">الإسفنج</div>
                                                        <div class="graduate-meta-value">
                                                            <div class="graduate-meta-icon">
                                                                <i class="fas fa-border-all"></i>
                                                            </div>
                                                            <span>{{ $order->is_sponge ? 'مع إسفنج' : 'بدون إسفنج' }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 2) تفاصيل الإضافات --}}
                                    <div class="binding-faq-item">
                                        <button type="button" class="binding-faq-trigger" data-bs-toggle="collapse"
                                            data-bs-target="#bindingFaqAdditives" aria-expanded="false"
                                            aria-controls="bindingFaqAdditives">
                                            <div class="binding-faq-title-wrap">
                                                <span class="binding-faq-icon"><i class="fas fa-list-check"></i></span>
                                                <span>تفاصيل الإضافات</span>
                                            </div>
                                            <div class="binding-faq-meta">
                                                <span class="binding-faq-pill">صور داخلية: {{ $internalImagesCountBinding }}</span>
                                                <span class="binding-faq-pill">{{ $order->hasDecoration() ? 'مع زخرفة' : 'بدون زخرفة' }}</span>
                                                <i class="fas fa-chevron-down binding-faq-chevron"></i>
                                            </div>
                                        </button>
                                        <div id="bindingFaqAdditives" class="collapse">
                                            <div class="binding-faq-body">
                                                <div class="note-box-light">
                                                    <div class="form-check mb-2">
                                                        <input class="form-check-input" type="checkbox" disabled
                                                            {{ $internalImagesCountBinding > 0 ? 'checked' : '' }}>
                                                        <label class="form-check-label">
                                                            صور داخلية
                                                            @if ($internalImagesCountBinding > 0)
                                                                (عدد: {{ $internalImagesCountBinding }})
                                                            @endif
                                                        </label>
                                                    </div>

                                                    <div class="form-check mb-0">
                                                        <input class="form-check-input" type="checkbox" disabled
                                                            {{ $order->hasDecoration() ? 'checked' : '' }}>
                                                        <label class="form-check-label">
                                                            زخرفة
                                                            @if ($order->customDecorationUpload)
                                                                (تصميم رفعه العميل)
                                                            @elseif ($order->bookDecoration)
                                                                @if (!empty($order->bookDecoration->name))
                                                                    ({{ $order->bookDecoration->name }})
                                                                @else
                                                                    (صورة زخرفة مرفوعة)
                                                                @endif
                                                            @else
                                                                <span class="ms-1 text-muted">(لا توجد زخرفة محددة)</span>
                                                            @endif
                                                        </label>

                                                        @if ($order->bookDecoration && $order->bookDecoration->image)
                                                            <div class="mt-2">
                                                                <img src="{{ $order->bookDecoration->image }}" alt="صورة الزخرفة"
                                                                    style="max-height: 60px; border-radius: 4px; border: 1px solid #ddd;">
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 3) الصور الداخلية داخل تجليد الدفتر --}}
                                    <div class="binding-faq-item">
                                        <button type="button" class="binding-faq-trigger" data-bs-toggle="collapse"
                                            data-bs-target="#bindingFaqInternalImages" aria-expanded="false"
                                            aria-controls="bindingFaqInternalImages">
                                            <div class="binding-faq-title-wrap">
                                                <span class="binding-faq-icon"><i class="fas fa-images"></i></span>
                                                <span>الصور الداخلية داخل تجليد الدفتر</span>
                                            </div>
                                            <div class="binding-faq-meta">
                                                <span class="binding-faq-pill">عدد: {{ $internalImagesCountBinding }}</span>
                                                @if ($placementPill)
                                                    <span class="binding-faq-pill">{{ $placementPill }}</span>
                                                @endif
                                                <i class="fas fa-chevron-down binding-faq-chevron"></i>
                                            </div>
                                        </button>
                                        <div id="bindingFaqInternalImages" class="collapse">
                                            <div class="binding-faq-body">
                                                @include('admin.order.partials.additional-images-placement', [
                                                    'order' => $order,
                                                    'imagesCount' => $internalImagesCountBinding,
                                                    'align' => 'start',
                                                ])

                                                @if ($internalImagesCountBinding > 0)
                                                    <div class="d-flex flex-wrap" style="gap: 8px;">
                                                        @foreach ($bindingInternalImages as $index => $img)
                                                            @php
                                                                $srcBinding = resolveOrderImageUrl($img->image_path ?? null);
                                                            @endphp

                                                            @if ($srcBinding)
                                                                <div>
                                                                    <img src="{{ $srcBinding }}" class="unified-image mb-2"
                                                                        style="width:100%;max-width:350px;height:350px;object-fit:cover;object-position:center;border-radius:12px;display:block;margin:0 auto;"
                                                                        alt="صورة داخلية {{ $index + 1 }}">
                                                                </div>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <p class="text-muted mb-0">لا توجد صور داخلية لهذا التجليد.</p>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 4) صورة الزخرفة في تجليد الدفتر --}}
                                    <div class="binding-faq-item">
                                        <button type="button" class="binding-faq-trigger" data-bs-toggle="collapse"
                                            data-bs-target="#bindingFaqDecoration" aria-expanded="false"
                                            aria-controls="bindingFaqDecoration">
                                            <div class="binding-faq-title-wrap">
                                                <span class="binding-faq-icon"><i class="fas fa-feather-alt"></i></span>
                                                <span>صورة الزخرفة في تجليد الدفتر</span>
                                            </div>
                                            <div class="binding-faq-meta">
                                                <span class="binding-faq-pill">{{ $decorationPill }}</span>
                                                <i class="fas fa-chevron-down binding-faq-chevron"></i>
                                            </div>
                                        </button>
                                        <div id="bindingFaqDecoration" class="collapse">
                                            <div class="binding-faq-body">
                                                @if ($order->customDecorationUpload)
                                                    @include('admin.order.customer-design', ['upload' => $order->customDecorationUpload, 'label' => 'الزخرفة'])
                                                @elseif ($order->bookDecoration)
                                                    @if ($order->bookDecoration->name)
                                                        <p class="mb-2 text-center fw-bold">
                                                            {{ $order->bookDecoration->name }}
                                                        </p>
                                                    @endif

                                                    @if ($order->bookDecoration->image)
                                                        <img src="{{ $order->bookDecoration->image }}" class="mb-2"
                                                            style="max-width: 100%; width: auto; height: auto; object-fit: contain; border-radius: 12px; display: block; margin: 0 auto;"
                                                            alt="صورة الزخرفة">
                                                    @else
                                                        <p class="text-muted mb-0">لا توجد صورة للزخرفة.</p>
                                                    @endif
                                                @else
                                                    <p class="text-muted mb-0">لا توجد زخرفة محددة.</p>
                                                @endif

                                                @if (filled($order->decoration_note))
                                                    <div class="mt-3" style="text-align: right;">
                                                        <strong class="d-block mb-1">ملاحظة الزخرفة:</strong>
                                                        <div class="note-box auto-dir" dir="auto"
                                                            @if (function_exists('detectLang')) lang="{{ detectLang($order->decoration_note) }}" @endif>
                                                            {!! nl2br(e($order->decoration_note)) !!}
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 5) ملف الإهداء المرفق من العميل (إن وجد) --}}
                                    @if ($order->customGiftUpload)
                                        <div class="binding-faq-item">
                                            <button type="button" class="binding-faq-trigger" data-bs-toggle="collapse"
                                                data-bs-target="#bindingFaqCustomGift" aria-expanded="false"
                                                aria-controls="bindingFaqCustomGift">
                                                <div class="binding-faq-title-wrap">
                                                    <span class="binding-faq-icon"><i class="fas fa-gift"></i></span>
                                                    <span>الإهداء — تصميم رفعه العميل</span>
                                                </div>
                                                <div class="binding-faq-meta">
                                                    <span class="binding-faq-pill">{{ $order->customGiftUpload->original_name }}</span>
                                                    <i class="fas fa-chevron-down binding-faq-chevron"></i>
                                                </div>
                                            </button>
                                            <div id="bindingFaqCustomGift" class="collapse">
                                                <div class="binding-faq-body">
                                                    @include('admin.order.customer-design', ['upload' => $order->customGiftUpload, 'label' => 'الإهداء'])
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>

                                {{-- ✅ ملفات التجليد النهائية — تصميم مبهر --}}
                                @php
                                    $isDesignUploaded = !empty($order->designer_design_file);

                                    $isDecorationRequired = $order->hasDecoration();
                                    $isDecorationUploaded = !empty($order->designer_decoration_file);

                                    $isGiftRequired = ($order->gift_type === 'custom');
                                    $isGiftUploaded = !empty($order->designer_gift_file);

                                    $userInternalCount = $order->additionalImagesFromIds()->count();
                                    $designerInternalCount = is_array($order->designer_internal_files)
                                        ? count($order->designer_internal_files)
                                        : 0;
                                    $internalRemaining = max(0, $userInternalCount - $designerInternalCount);

                                    $missingBindingFiles = [];
                                    if (!$isDesignUploaded) {
                                        $missingBindingFiles[] = 'التصميم النهائي';
                                    }
                                    if ($isDecorationRequired && !$isDecorationUploaded) {
                                        $missingBindingFiles[] = 'الزخرفة';
                                    }
                                    if ($isGiftRequired && !$isGiftUploaded) {
                                        $missingBindingFiles[] = 'الإهداء المخصص';
                                    }
                                    if ($userInternalCount > 0 && $designerInternalCount !== $userInternalCount) {
                                        $missingBindingFiles[] = "الصور الداخلية ({$designerInternalCount}/{$userInternalCount})";
                                    }
                                    $isBindingReady = empty($missingBindingFiles);

                                    $isSupervisorAssigned = $authUser && method_exists($authUser, 'isSupervisor') && $authUser->isSupervisor() && (int) $order->designer_id === (int) $authUser->id;
                                    $canManageBindingFiles = $canManageBindingFiles ?? ($isAdmin || $isDesigner || $isSupervisorAssigned);
                                @endphp

                                <div class="final-files-section"> {{-- العنوان --}}
                                    <div class="final-files-header">
                                        <div class="final-files-header-icon">
                                            <i class="fas fa-gem"></i>
                                        </div>
                                        <div>
                                            <div class="final-files-title">ملفات التجليد النهائية</div>
                                            <div class="final-files-subtitle">الملفات المعتمدة من المصمم</div>
                                        </div>
                                        @if ($isBindingReady)
                                            <div class="final-files-badge" style="background: #d1fae5; color: #065f46;">
                                                <i class="fas fa-check-circle"></i> جاهز
                                            </div>
                                        @else
                                            <div class="final-files-badge position-relative"
                                                style="background: #fee2e2; color: #991b1b; cursor: help;"
                                                data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="bottom"
                                                title="<div style='text-align:right; font-size:13px;'><strong>⚠️ ملفات ناقصة:</strong><br>{{ implode('<br>', array_map(fn($f) => '• ' . $f, $missingBindingFiles)) }}</div>">
                                                <i class="fas fa-times-circle"></i> غير جاهز
                                            </div>
                                        @endif
                                    </div>

                                    {{-- شبكة البطاقات الموحّدة (2×2 بأبعاد موحدة) --}}
                                    @php
                                        $singleFinalCards = [
                                            [
                                                'title' => 'التصميم النهائي',
                                                'icon' => 'fas fa-paint-brush',
                                                'iconClass' => 'design-icon',
                                                'statusClass' => $isDesignUploaded ? 'final-file-status-pill--ready' : 'final-file-status-pill--pending',
                                                'statusIcon' => $isDesignUploaded ? 'fas fa-check-circle' : 'fas fa-exclamation-circle',
                                                'statusText' => $isDesignUploaded ? '1 / 1 (جاهز)' : '0 / 1 (متبقي 1)',
                                                'file' => $order->designer_design_file,
                                                'fieldName' => 'designer_design_file',
                                                'fileInputId' => 'direct_upload_design_file',
                                                'folderInputId' => 'direct_upload_design_folder',
                                                'emptyIcon' => 'fas fa-file',
                                                'emptyText' => 'لم يتم الرفع بعد (مطلوب 1)',
                                                'isMutedEmpty' => false,
                                                'infoTag' => 'ملف التصميم الرئيسي',
                                                'metaBadge' => [
                                                    'text' => $order->is_sponge ? 'مع إسفنج' : 'بدون إسفنج',
                                                    'icon' => $order->is_sponge ? 'fas fa-check-circle' : 'fas fa-times-circle',
                                                    'class' => $order->is_sponge ? 'final-file-status-pill--ready' : 'final-file-status-pill--muted',
                                                    'style' => $order->is_sponge ? 'border: 1px solid #a7f3d0;' : 'background: #ffffff; border: 1px solid #cbd5e1;',
                                                ],
                                                'svgButtons' => !empty($finalDesignSvg) ? [
                                                    ['class' => 'btn-dark js-copy-final-svg-btn', 'icon' => 'fas fa-copy', 'label' => 'نسخ SVG'],
                                                    ['class' => 'btn-outline-dark js-download-final-svg-file-btn', 'icon' => 'fas fa-file-code', 'label' => 'تنزيل SVG', 'filename' => 'FinalDesign_Order_' . $order->id],
                                                ] : [],
                                            ],
                                            [
                                                'title' => 'الزخرفة',
                                                'icon' => 'fas fa-feather-alt',
                                                'iconClass' => 'decoration-icon',
                                                'statusClass' => !$isDecorationRequired ? 'final-file-status-pill--muted' : ($isDecorationUploaded ? 'final-file-status-pill--ready' : 'final-file-status-pill--pending'),
                                                'statusIcon' => !$isDecorationRequired ? 'fas fa-minus-circle' : ($isDecorationUploaded ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'),
                                                'statusText' => !$isDecorationRequired ? 'غير مطلوبة (0/0)' : ($isDecorationUploaded ? '1 / 1 (جاهز)' : '0 / 1 (متبقي 1)'),
                                                'file' => $order->designer_decoration_file,
                                                'fieldName' => 'designer_decoration_file',
                                                'fileInputId' => 'direct_upload_decoration_file',
                                                'folderInputId' => 'direct_upload_decoration_folder',
                                                'emptyIcon' => 'fas fa-feather-alt',
                                                'emptyText' => $isDecorationRequired ? 'لم يتم الرفع بعد (مطلوب 1)' : 'لا توجد زخرفة مطلوبة لهذا الطلب',
                                                'isMutedEmpty' => !$isDecorationRequired,
                                                'infoTag' => $isDecorationRequired ? 'الزخرفة مطلوبة' : 'بدون زخرفة',
                                                'svgButtons' => !empty($decorationDesignSvg) ? [
                                                    ['class' => 'btn-dark js-copy-decoration-svg-btn', 'icon' => 'fas fa-copy', 'label' => 'نسخ SVG'],
                                                ] : [],
                                            ],
                                            [
                                                'title' => 'الإهداء المخصص',
                                                'icon' => 'fas fa-gift',
                                                'iconClass' => 'gift-icon',
                                                'statusClass' => !$isGiftRequired ? 'final-file-status-pill--muted' : ($isGiftUploaded ? 'final-file-status-pill--ready' : 'final-file-status-pill--pending'),
                                                'statusIcon' => !$isGiftRequired ? 'fas fa-minus-circle' : ($isGiftUploaded ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'),
                                                'statusText' => !$isGiftRequired ? ($order->gift_type === 'default' ? 'موحّد (غير مطلوب)' : 'بدون إهداء (غير مطلوب)') : ($isGiftUploaded ? '1 / 1 (جاهز)' : '0 / 1 (متبقي 1)'),
                                                'file' => $order->designer_gift_file,
                                                'fieldName' => 'designer_gift_file',
                                                'fileInputId' => 'direct_upload_gift_file',
                                                'folderInputId' => 'direct_upload_gift_folder',
                                                'emptyIcon' => 'fas fa-gift',
                                                'emptyText' => $isGiftRequired ? 'لم يتم الرفع بعد (مطلوب 1 إهداء مخصص)' : ($order->gift_type === 'default' ? 'إهداء موحّد (لا يتطلب ملف مخصص)' : 'الطلب بدون إهداء'),
                                                'isMutedEmpty' => !$isGiftRequired,
                                                'infoTag' => $isGiftRequired ? ($order->customGiftUpload ? 'مرفق تصميم من العميل' : 'عبارة مخصّصة') : ($order->gift_type === 'default' ? 'إهداء موحّد' : 'بدون إهداء'),
                                                'svgButtons' => [],
                                            ],
                                        ];
                                    @endphp

                                    <div class="final-files-grid">
                                        @foreach ($singleFinalCards as $card)
                                            @php
                                                $cardFileUrl = $card['file'] ? asset('storage/' . $card['file']) : null;
                                                $cardFileExt = $card['file'] ? strtolower(pathinfo($card['file'], PATHINFO_EXTENSION)) : '';
                                                $cardImgExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp'];
                                                $cardIsImg = $card['file'] && in_array($cardFileExt, $cardImgExts);
                                                $cardFileName = $card['file'] ? basename($card['file']) : '';
                                                $cardPreviewItems = $card['file'] ? [[
                                                    'url' => $cardFileUrl,
                                                    'name' => $cardFileName,
                                                    'title' => $card['title'],
                                                    'ext' => $cardFileExt,
                                                    'isImage' => $cardIsImg,
                                                ]] : [];
                                            @endphp
                                            <div class="final-file-card" @if (!empty($cardPreviewItems)) data-preview-items="{{ json_encode($cardPreviewItems, JSON_UNESCAPED_UNICODE) }}" @endif>
                                                {{-- Zone 1: Header --}}
                                                <div class="final-file-card-head">
                                                    <div class="final-file-card-title-group">
                                                        <div class="final-file-card-icon {{ $card['iconClass'] }}">
                                                            <i class="{{ $card['icon'] }}"></i>
                                                        </div>
                                                        <span class="final-file-card-label">{{ $card['title'] }}</span>
                                                    </div>
                                                    <span class="final-file-status-pill {{ $card['statusClass'] }}">
                                                        <i class="{{ $card['statusIcon'] }}"></i>
                                                        {{ $card['statusText'] }}
                                                    </span>
                                                </div>

                                                {{-- Zone 2: Tools / SVG / Info Strip --}}
                                                <div class="final-file-card-tools @if (!empty($card['metaBadge']) && !empty($card['svgButtons'])) justify-content-between @endif">
                                                    @if (!empty($card['metaBadge']))
                                                        <span class="final-file-status-pill {{ $card['metaBadge']['class'] }}"
                                                            @if (!empty($card['metaBadge']['style'])) style="{{ $card['metaBadge']['style'] }}" @endif>
                                                            <i class="{{ $card['metaBadge']['icon'] }}"></i>
                                                            {{ $card['metaBadge']['text'] }}
                                                        </span>
                                                    @endif
                                                    @if (!empty($card['svgButtons']))
                                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                                            @foreach ($card['svgButtons'] as $svgBtn)
                                                                <button type="button"
                                                                    class="btn btn-sm py-1 px-2 {{ $svgBtn['class'] }}"
                                                                    @if (!empty($svgBtn['filename'])) data-filename="{{ $svgBtn['filename'] }}" @endif>
                                                                    <i class="{{ $svgBtn['icon'] }} me-1"></i> {{ $svgBtn['label'] }}
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @elseif (empty($card['metaBadge']))
                                                        <span class="text-muted">{{ $card['infoTag'] }}</span>
                                                    @endif
                                                </div>

                                                {{-- Zone 3: Unified 220px Media Frame --}}
                                                <div class="final-file-media-frame">
                                                    @if ($card['file'])
                                                        @if ($cardIsImg)
                                                            <div class="final-file-img-wrap" onclick="openFinalCardPreview(this, 0)">
                                                                <img src="{{ $cardFileUrl }}" alt="{{ $card['title'] }}">
                                                                <div class="final-file-img-overlay">
                                                                    <button type="button" class="final-file-dl-btn"
                                                                        style="border:none; cursor:pointer;"
                                                                        onclick="event.stopPropagation(); openFinalCardPreview(this, 0);"
                                                                        title="معاينة">
                                                                        <i class="fas fa-eye"></i> معاينة
                                                                    </button>
                                                                    <a href="{{ $cardFileUrl }}" download
                                                                        class="final-file-dl-btn"
                                                                        onclick="event.stopPropagation();"
                                                                        title="تحميل">
                                                                        <i class="fas fa-cloud-download-alt"></i> تحميل
                                                                    </a>
                                                                    @if ($canManageBindingFiles)
                                                                        <button type="button" class="final-file-dl-btn"
                                                                            style="border:none; cursor:pointer;"
                                                                            onclick="event.stopPropagation(); document.getElementById('{{ $card['fileInputId'] }}').click();"
                                                                            title="تعديل">
                                                                            <i class="fas fa-upload"></i>
                                                                        </button>
                                                                        <button type="button" class="final-file-dl-btn"
                                                                            style="border:none; cursor:pointer; background:rgba(220,53,69,0.9); color:#fff !important;"
                                                                            onclick="event.stopPropagation(); deleteOrderImage('{{ $card['fieldName'] }}');"
                                                                            title="حذف">
                                                                            <i class="fas fa-trash-alt"></i>
                                                                        </button>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        @else
                                                            <div class="final-file-empty" style="border-style: solid;">
                                                                <i class="fas {{ $cardFileExt === 'pdf' ? 'fa-file-pdf text-danger' : 'fa-file text-warning' }}"></i>
                                                                <span>{{ Str::limit($cardFileName, 28) }}</span>
                                                                <div class="d-flex align-items-center gap-2 mt-1 flex-wrap justify-content-center">
                                                                    <button type="button" class="btn btn-sm final-file-preview-btn"
                                                                        onclick="openFinalCardPreview(this, 0)">
                                                                        <i class="fas fa-eye me-1"></i> معاينة
                                                                    </button>
                                                                    <a href="{{ $cardFileUrl }}" download="{{ $cardFileName }}" class="btn btn-sm btn-outline-primary">
                                                                        <i class="fas fa-download me-1"></i> تحميل
                                                                    </a>
                                                                    @if ($canManageBindingFiles)
                                                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                                                            onclick="deleteOrderImage('{{ $card['fieldName'] }}')"
                                                                            title="حذف">
                                                                            <i class="fas fa-trash-alt"></i>
                                                                        </button>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        @endif
                                                    @else
                                                        <div class="final-file-empty">
                                                            <i class="{{ $card['emptyIcon'] }}" style="{{ $card['isMutedEmpty'] ? 'opacity: 0.4;' : '' }}"></i>
                                                            <span>{{ $card['emptyText'] }}</span>
                                                        </div>
                                                    @endif
                                                </div>

                                                {{-- Zone 4: Unified Footer Actions --}}
                                                @if ($card['file'] || $canManageBindingFiles)
                                                    <div class="final-file-card-actions">
                                                        @if ($card['file'])
                                                            <button type="button" class="btn btn-sm final-file-preview-btn"
                                                                onclick="openFinalCardPreview(this, 0)">
                                                                <i class="fas fa-eye"></i> معاينة
                                                            </button>
                                                        @endif
                                                        @if ($canManageBindingFiles)
                                                            <button type="button" class="btn btn-sm btn-outline-primary"
                                                                onclick="document.getElementById('{{ $card['fileInputId'] }}').click();">
                                                                <i class="fas fa-file-upload"></i> رفع ملف
                                                            </button>
                                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                                onclick="document.getElementById('{{ $card['folderInputId'] }}').click();">
                                                                <i class="fas fa-folder-open"></i> رفع مجلد
                                                            </button>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach

                                        {{-- 4) الصور الداخلية (نفس الأبعاد والترتيب تماماً) --}}
                                        @php
                                            $internalFilesList = is_array($order->designer_internal_files) ? array_values($order->designer_internal_files) : [];
                                            $internalFilesCount = count($internalFilesList);
                                            $imgExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp'];
                                            $internalPreviewItems = [];
                                            foreach ($internalFilesList as $idx => $path) {
                                                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                                                $internalPreviewItems[] = [
                                                    'url' => asset('storage/' . $path),
                                                    'name' => basename($path),
                                                    'title' => 'الصور الداخلية (' . ($idx + 1) . ' / ' . $internalFilesCount . ')',
                                                    'ext' => $ext,
                                                    'isImage' => in_array($ext, $imgExts),
                                                ];
                                            }
                                        @endphp
                                        <div class="final-file-card" @if ($internalFilesCount > 0) data-preview-items="{{ json_encode($internalPreviewItems, JSON_UNESCAPED_UNICODE) }}" @endif>
                                            {{-- Zone 1: Header --}}
                                            <div class="final-file-card-head">
                                                <div class="final-file-card-title-group">
                                                    <div class="final-file-card-icon internal-icon">
                                                        <i class="fas fa-images"></i>
                                                    </div>
                                                    <span class="final-file-card-label">الصور الداخلية</span>
                                                </div>
                                                @if ($userInternalCount > 0)
                                                    @if ($designerInternalCount >= $userInternalCount)
                                                        <span class="final-file-status-pill final-file-status-pill--ready">
                                                            <i class="fas fa-check-circle"></i> {{ $designerInternalCount }} / {{ $userInternalCount }} (مكتمل)
                                                        </span>
                                                    @else
                                                        <span class="final-file-status-pill final-file-status-pill--pending">
                                                            <i class="fas fa-exclamation-circle"></i> {{ $designerInternalCount }} / {{ $userInternalCount }} (متبقي {{ $internalRemaining }})
                                                        </span>
                                                    @endif
                                                @elseif ($designerInternalCount > 0)
                                                    <span class="final-file-status-pill final-file-status-pill--info">
                                                        {{ $designerInternalCount }} مرفوع (غير مطلوبة)
                                                    </span>
                                                @else
                                                    <span class="final-file-status-pill final-file-status-pill--muted">
                                                        <i class="fas fa-minus-circle"></i> 0 / 0 (غير مطلوبة)
                                                    </span>
                                                @endif
                                            </div>

                                            {{-- Zone 2: Summary Strip --}}
                                            <div class="final-file-card-tools justify-content-between">
                                                <span><i class="fas fa-user text-primary me-1"></i> طلب الزبون: <strong>{{ $userInternalCount }}</strong></span>
                                                <span><i class="fas fa-cloud-upload-alt text-success me-1"></i> المرفوع: <strong>{{ $designerInternalCount }}</strong></span>
                                                @if ($userInternalCount > 0)
                                                    @if ($internalRemaining > 0)
                                                        <span class="fw-bold" style="color: #991b1b !important;">متبقي: {{ $internalRemaining }}</span>
                                                    @else
                                                        <span class="fw-bold" style="color: #065f46 !important;">مكتمل</span>
                                                    @endif
                                                @else
                                                    <span class="text-muted">غير مطلوب</span>
                                                @endif
                                            </div>

                                            {{-- Zone 3: Unified 220px Media Frame --}}
                                            <div class="final-file-media-frame">
                                                @if ($internalFilesCount === 1)
                                                    @php
                                                        $singleInternal = $internalFilesList[0];
                                                        $singleExt = strtolower(pathinfo($singleInternal, PATHINFO_EXTENSION));
                                                        $singleIsImg = in_array($singleExt, $imgExts);
                                                        $singleName = basename($singleInternal);
                                                        $singleUrl = asset('storage/' . $singleInternal);
                                                    @endphp
                                                    @if ($singleIsImg)
                                                        <div class="final-file-img-wrap" onclick="openFinalCardPreview(this, 0)">
                                                            <img src="{{ $singleUrl }}" alt="ملف داخلي 1">
                                                            <div class="final-file-img-overlay">
                                                                <button type="button" class="final-file-dl-btn"
                                                                    style="border:none; cursor:pointer;"
                                                                    onclick="event.stopPropagation(); openFinalCardPreview(this, 0);"
                                                                    title="معاينة">
                                                                    <i class="fas fa-eye"></i> معاينة
                                                                </button>
                                                                <a href="{{ $singleUrl }}" download="{{ $singleName }}"
                                                                    class="final-file-dl-btn"
                                                                    onclick="event.stopPropagation();"
                                                                    title="تحميل">
                                                                    <i class="fas fa-cloud-download-alt"></i> تحميل
                                                                </a>
                                                                @if ($canManageBindingFiles)
                                                                    <button type="button" class="final-file-dl-btn"
                                                                        style="border:none; cursor:pointer;"
                                                                        onclick="event.stopPropagation(); document.getElementById('direct_upload_internal_file').click();"
                                                                        title="إضافة / تعديل">
                                                                        <i class="fas fa-upload"></i>
                                                                    </button>
                                                                    <button type="button" class="final-file-dl-btn"
                                                                        style="border:none; cursor:pointer; background:rgba(220,53,69,0.9); color:#fff !important;"
                                                                        onclick="event.stopPropagation(); deleteOrderImage('designer_internal_files', null, '{{ $singleInternal }}');"
                                                                        title="حذف">
                                                                        <i class="fas fa-trash-alt"></i>
                                                                    </button>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @else
                                                        <div class="final-file-empty" style="border-style: solid;">
                                                            <i class="fas {{ $singleExt === 'pdf' ? 'fa-file-pdf text-danger' : 'fa-file text-warning' }}"></i>
                                                            <span>{{ Str::limit($singleName, 28) }}</span>
                                                            <div class="d-flex align-items-center gap-2 mt-1 flex-wrap justify-content-center">
                                                                <button type="button" class="btn btn-sm final-file-preview-btn"
                                                                    onclick="openFinalCardPreview(this, 0)">
                                                                    <i class="fas fa-eye me-1"></i> معاينة
                                                                </button>
                                                                <a href="{{ $singleUrl }}" download="{{ $singleName }}" class="btn btn-sm btn-outline-primary">
                                                                    <i class="fas fa-download me-1"></i> تحميل
                                                                </a>
                                                                @if ($canManageBindingFiles)
                                                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                                                        onclick="deleteOrderImage('designer_internal_files', null, '{{ $singleInternal }}')"
                                                                        title="حذف">
                                                                        <i class="fas fa-trash-alt"></i>
                                                                    </button>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @endif
                                                @elseif ($internalFilesCount > 1)
                                                    <div class="final-file-internal-grid">
                                                        @foreach ($internalFilesList as $idx => $internalFile)
                                                            @php
                                                                $fileExt = strtolower(pathinfo($internalFile, PATHINFO_EXTENSION));
                                                                $isImgFile = in_array($fileExt, $imgExts);
                                                                $fileName = basename($internalFile);
                                                                $fileUrl = asset('storage/' . $internalFile);
                                                            @endphp
                                                            <div class="final-file-thumb-wrap" onclick="openFinalCardPreview(this, {{ $idx }})">
                                                                @if ($isImgFile)
                                                                    <img src="{{ $fileUrl }}"
                                                                        alt="ملف داخلي {{ $idx + 1 }}"
                                                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                                                    <div style="display:none; flex-direction:column; align-items:center; justify-content:center; height:100%; padding:8px; background:#fefce8;">
                                                                        <i class="fas fa-file-image" style="font-size:1.6rem; color:#f59e0b;"></i>
                                                                        <small style="font-size:9px; color:#6b7280; margin-top:4px; word-break:break-all; text-align:center;">{{ $fileName }}</small>
                                                                    </div>
                                                                @else
                                                                    <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; height:100%; padding:8px; background:#fefce8;">
                                                                        @php
                                                                            $iconMap = [
                                                                                'pdf' => 'fa-file-pdf text-danger',
                                                                                'psd' => 'fa-file-image text-primary',
                                                                                'ai' => 'fa-file-code text-warning',
                                                                                'zip' => 'fa-file-archive text-secondary',
                                                                                'rar' => 'fa-file-archive text-secondary',
                                                                            ];
                                                                            $iconClass = $iconMap[$fileExt] ?? 'fa-file text-warning';
                                                                        @endphp
                                                                        <i class="fas {{ $iconClass }}" style="font-size:1.6rem;"></i>
                                                                        <small style="font-size:9px; color:#374151; margin-top:4px; font-weight:600;">{{ strtoupper($fileExt) }}</small>
                                                                        <small style="font-size:8px; color:#9ca3af; word-break:break-all; text-align:center;">{{ Str::limit($fileName, 16) }}</small>
                                                                    </div>
                                                                @endif

                                                                <div class="final-file-thumb-overlay">
                                                                    <button type="button" class="final-file-thumb-btn"
                                                                        onclick="event.stopPropagation(); openFinalCardPreview(this, {{ $idx }});"
                                                                        title="معاينة {{ $fileName }}">
                                                                        <i class="fas fa-eye"></i>
                                                                    </button>
                                                                    <a href="{{ $fileUrl }}" download="{{ $fileName }}"
                                                                        onclick="event.stopPropagation();"
                                                                        title="تحميل {{ $fileName }}">
                                                                        <i class="fas fa-download"></i>
                                                                    </a>
                                                                    @if ($canManageBindingFiles)
                                                                        <button type="button" class="final-file-thumb-btn final-file-thumb-btn--danger"
                                                                            onclick="event.stopPropagation(); deleteOrderImage('designer_internal_files', null, '{{ $internalFile }}');"
                                                                            title="حذف الملف">
                                                                            <i class="fas fa-trash-alt"></i>
                                                                        </button>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <div class="final-file-empty">
                                                        <i class="fas fa-images" style="{{ $userInternalCount === 0 ? 'opacity: 0.4;' : '' }}"></i>
                                                        @if ($userInternalCount > 0)
                                                            <span>لم يتم الرفع بعد (مطلوب {{ $userInternalCount }} صور)</span>
                                                        @else
                                                            <span>لا توجد صور داخلية مطلوبة لهذا الطلب</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>

                                            {{-- Zone 4: Unified Footer Actions --}}
                                            @if ($internalFilesCount > 0 || $canManageBindingFiles)
                                                <div class="final-file-card-actions">
                                                    @if ($internalFilesCount > 0)
                                                        <button type="button" class="btn btn-sm final-file-preview-btn"
                                                            onclick="openFinalCardPreview(this, 0)">
                                                            <i class="fas fa-eye"></i> معاينة @if ($internalFilesCount > 1) ({{ $internalFilesCount }}) @endif
                                                        </button>
                                                    @endif
                                                    @if ($canManageBindingFiles)
                                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                            onclick="document.getElementById('direct_upload_internal_file').click();">
                                                            <i class="fas fa-file-upload"></i> رفع ملف
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                            onclick="document.getElementById('direct_upload_internal_folder').click();">
                                                            <i class="fas fa-folder-open"></i> رفع مجلد
                                                        </button>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>



                                </div>
                                <div class="section-separator"></div>

                                {{-- 🔹 الإهداء --}}
                                <div class="mb-3">
                                    <div class="section-label">الإهداء</div>

                                    @include('admin.order.customer-design', ['upload' => $order->customGiftUpload, 'label' => 'الإهداء'])

                                    <div class="mt-2">
                                        @if ($giftTypeBinding === 'none' && !$order->customGiftUpload)
                                            <span class="text-muted">لا يوجد أي إهداء.</span>
                                        @elseif ($giftTypeBinding === 'default' && !$order->customGiftUpload)
                                            <span class="badge bg-info text-dark">إهداء موحّد</span>

                                            <div class="note-box auto-dir mt-2" dir="auto">
                                                {{ $defaultGiftText }}
                                            </div>
                                        @elseif ($giftTypeBinding === 'custom' || $order->customGiftUpload)
                                            <span class="badge px-3 py-1" style="background: #e0e7ff; border: 1px solid #a5b4fc; color: #1e1b4b;">إهداء مخصّص</span>

                                            @if (!empty($giftTitleBinding))
                                                @php
                                                    $isGiftImage = Str::startsWith($giftTitleBinding, [
                                                        'http://',
                                                        'https://',
                                                        '/storage',
                                                    ]);

                                                    if ($isGiftImage) {
                                                        $giftSrc = Str::startsWith($giftTitleBinding, [
                                                            'http://',
                                                            'https://',
                                                        ])
                                                            ? $giftTitleBinding
                                                            : asset(ltrim($giftTitleBinding, '/'));
                                                    }
                                                @endphp

                                                @if ($isGiftImage ?? false)
                                                    <img src="{{ $giftSrc }}" alt="العبارة المخصصة"
                                                        class="unified-image mb-2 mt-2"
                                                        style="width:100%;max-width:350px;height:350px;object-fit:cover;object-position:center;border-radius:12px;display:block;margin:0 auto;">
                                                @else
                                                    <div class="note-box auto-dir mt-2" dir="auto">
                                                        {!! nl2br(e($giftTitleBinding)) !!}
                                                    </div>
                                                @endif
                                            @else
                                                <div class="note-box-light text-muted mt-2">
                                                    {{ $order->customGiftUpload ? 'الإهداء موجود في ملف العميل المرفق أعلاه.' : 'لا توجد عبارة مضافة للإهداء المخصّص.' }}
                                                </div>
                                            @endif
                                        @else
                                            <span class="text-muted">لا يوجد إهداء.</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="section-separator"></div>

                                {{-- 🔹 ملاحظات المتابعة على التجليد --}}
                                <div class="mb-3">
                                    <div class="section-label">ملاحظات المتابعة على التجليد</div>

                                    <div class="note-box auto-dir mt-2" dir="auto" style="cursor: default;">
                                        <div id="binding-followup-box">
                                            @if ($bindingFollowupText)
                                                <div>{!! nl2br(e($bindingFollowupText)) !!}</div>
                                            @else
                                                <span class="text-muted">لا توجد ملاحظات حتى الآن.</span>
                                            @endif
                                        </div>
                                    </div>

                                    @if ($canAddNote)
                                        <textarea name="binding_followup_note" class="form-control mt-2 auto-dir" dir="auto" rows="2"
                                            placeholder="اكتب ملاحظة جديدة على التجليد هنا..."></textarea>
                                    @endif
                                </div>

                                @if ($canEditBinding)
                                    <div class="mt-3 text-end">
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <i class="fas fa-save me-1"></i> حفظ تعديلات التجليد
                                        </button>
                                    </div>
                                @endif
                            </form>

                            {{-- Hidden forms for direct upload (Moved outside of the main form to prevent nested form HTML
                            issue) --}}
                            <form id="directUploadForm_design"
                                action="{{ route('orders.updateBindingTab', $order->id) }}" method="POST"
                                enctype="multipart/form-data" style="display: none !important;">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="book_decorations_id"
                                    value="{{ $order->book_decorations_id }}">
                                <input type="hidden" name="pages_number" value="{{ $order->pages_number }}">
                                <input type="hidden" name="is_sponge" value="{{ $order->is_sponge ? '1' : '0' }}">
                                <input type="file" id="direct_upload_design_file" name="designer_design_file[]"
                                    style="display:none;" onchange="this.form.submit();">
                                <input type="file" id="direct_upload_design_folder" name="designer_design_file[]"
                                    multiple webkitdirectory style="display:none;" onchange="this.form.submit();">
                            </form>
                            <form id="directUploadForm_decoration"
                                action="{{ route('orders.updateBindingTab', $order->id) }}" method="POST"
                                enctype="multipart/form-data" style="display: none !important;">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="book_decorations_id"
                                    value="{{ $order->book_decorations_id }}">
                                <input type="hidden" name="pages_number" value="{{ $order->pages_number }}">
                                <input type="hidden" name="is_sponge" value="{{ $order->is_sponge ? '1' : '0' }}">
                                <input type="file" id="direct_upload_decoration_file"
                                    name="designer_decoration_file[]" style="display:none;"
                                    onchange="this.form.submit();">
                                <input type="file" id="direct_upload_decoration_folder"
                                    name="designer_decoration_file[]" multiple webkitdirectory style="display:none;"
                                    onchange="this.form.submit();">
                            </form>
                            <form id="directUploadForm_gift" action="{{ route('orders.updateBindingTab', $order->id) }}"
                                method="POST" enctype="multipart/form-data" style="display: none !important;">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="book_decorations_id"
                                    value="{{ $order->book_decorations_id }}">
                                <input type="hidden" name="pages_number" value="{{ $order->pages_number }}">
                                <input type="hidden" name="is_sponge" value="{{ $order->is_sponge ? '1' : '0' }}">
                                <input type="file" id="direct_upload_gift_file" name="designer_gift_file[]"
                                    style="display:none;" onchange="this.form.submit();">
                                <input type="file" id="direct_upload_gift_folder" name="designer_gift_file[]" multiple
                                    webkitdirectory style="display:none;" onchange="this.form.submit();">
                            </form>
                            <form id="directUploadForm_internal"
                                action="{{ route('orders.updateBindingTab', $order->id) }}" method="POST"
                                enctype="multipart/form-data" style="display: none !important;">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="book_decorations_id"
                                    value="{{ $order->book_decorations_id }}">
                                <input type="hidden" name="pages_number" value="{{ $order->pages_number }}">
                                <input type="hidden" name="is_sponge" value="{{ $order->is_sponge ? '1' : '0' }}">
                                <input type="file" id="direct_upload_internal_file" name="designer_internal_files[]"
                                    multiple style="display:none;" onchange="this.form.submit();">
                                <input type="file" id="direct_upload_internal_folder" name="designer_internal_files[]"
                                    multiple webkitdirectory style="display:none;" onchange="this.form.submit();">
                            </form>

                        </div>
                    </div>
                </div>

                {{-- ====================== تبويب: معلومات التوصيل ====================== --}}
                <div class="tab-pane fade" id="tab-delivery-info" role="tabpanel"
                    aria-labelledby="tab-delivery-info-tab">
                    <div class="card order-card mb-4" style="direction: rtl; text-align: right;">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div class="order-card-header-title">
                                <div class="order-card-header-icon">
                                    <i class="fas fa-truck"></i>
                                </div>
                                <span>معلومات التوصيل</span>
                            </div>
                            @if ($isAdmin || $isDesigner)
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editDeliveryModal">
                                    <i class="fas fa-pencil-alt"></i> تعديل
                                </button>
                            @endif
                        </div>

                        <div class="card-body">
                            <div class="info-row">
                                <strong>رقم 1:</strong>
                                <span>{{ $order->delivery_number_one ?? 'غير متوفر' }}</span>
                            </div>

                            <div class="info-row">
                                <strong>رقم 2:</strong>
                                <span>{{ $order->delivery_number_two ?? 'غير متوفر' }}</span>
                            </div>

                            {{-- وجهة التوصيل --}}
                            <div class="info-row">
                                <strong>وجهة التوصيل:</strong>
                                @if ($order->delivery_target === 'home')
                                    <span class="badge bg-info text-dark">
                                        <i class="fas fa-home me-1"></i> بيت
                                    </span>
                                @elseif($order->delivery_target === 'university')
                                    <span class="badge bg-primary">
                                        <i class="fas fa-university me-1"></i> جامعة
                                    </span>
                                @else
                                    <span class="text-muted">غير محدد</span>
                                @endif
                            </div>

                            @if ($order->delivery_target === 'university')
                                {{-- عرض جامعة التوصيل --}}
                                <div class="info-row">
                                    <strong>جامعة التوصيل:</strong>
                                    <span>{{ optional($order->deliveryUniversity)->name ?? 'غير متوفر' }}</span>
                                </div>
                            @else
                                {{-- عرض العنوان المنزلي (home أو غير محدد) --}}
                                <div class="info-row">
                                    <strong>المحافظة:</strong>
                                    <span>{{ optional($order->governorate)->name_ar ?? 'غير متوفر' }}</span>
                                </div>

                                <div class="info-row">
                                    <strong>المدينة:</strong>
                                    <span>{{ optional($order->city)->name_ar ?? 'غير متوفر' }}</span>
                                </div>

                                <div class="info-row">
                                    <strong>المنطقة (القرية):</strong>
                                    <span>{{ optional($order->area)->name_ar ?? 'غير متوفر' }}</span>
                                </div>
                            @endif

                            <div class="info-row">
                                <strong>تفاصيل العنوان:</strong>
                                <span>{{ $order->address ?? 'غير متوفر' }}</span>
                            </div>

                            <div class="info-row">
                                <strong>السعر:</strong>
                                <span>
                                    @if (!is_null($order->final_price_with_discount))
                                        {{ $order->final_price_with_discount }}
                                    @elseif (!is_null($order->final_price))
                                        {{ $order->final_price }}
                                    @else
                                        غير متوفر
                                    @endif
                                </span>
                            </div>

                            <div class="mb-2 mt-3">
                                <strong>ملاحظات المتابعة على التوصيل:</strong>

                                <div class="note-box auto-dir mt-2" dir="auto">
                                    <div id="delivery-followup-box">
                                        @if ($deliveryFollowupText)
                                            <div>{!! nl2br(e($deliveryFollowupText)) !!}</div>
                                        @else
                                            <span class="text-muted">لا توجد ملاحظات حتى الآن.</span>
                                        @endif
                                    </div>
                                </div>

                                @if ($canEditDeliveryFollowup)
                                    <form action="{{ route('orders.updateDeliveryFollowup', $order->id) }}"
                                        method="POST" class="mt-2 js-delivery-followup-form">
                                        @csrf
                                        @method('PUT')

                                        <textarea name="delivery_followup_note" class="form-control auto-dir" dir="auto" rows="3"
                                            placeholder="اكتب ملاحظات المتابعة على التوصيل هنا...">{{ $deliveryFollowupText }}</textarea>

                                        <div class="text-end mt-2">
                                            <button type="submit" class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-save me-1"></i> حفظ ملاحظات التوصيل
                                            </button>
                                        </div>
                                    </form>
                                @endif
                            </div>

                        </div>
                    </div>
                </div>

                {{-- ====================== تبويب: معلومات الخريج ====================== --}}
                <div class="tab-pane fade" id="tab-graduate-info" role="tabpanel"
                    aria-labelledby="tab-graduate-info-tab">

                    <div class="card order-card mb-4" style="direction: rtl; text-align: right;">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div class="order-card-header-title">
                                <div class="order-card-header-icon">
                                    <i class="fas fa-user-graduate"></i>
                                </div>
                                <span>معلومات الخريج</span>
                            </div>
                            @if ($isAdmin || $isDesigner)
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editGraduateInfoModal">
                                    <i class="fas fa-pencil-alt"></i> تعديل
                                </button>
                            @endif
                        </div>

                        <div class="card-body">
                            {{-- ✅ أولاً: معلومات الخريج "الأصليات" --}}
                            <div class="graduate-meta-row">
                                {{-- 🔹 اسم المجموعة --}}
                                <div class="graduate-meta-item">
                                    <div class="graduate-meta-label">اسم المجموعة</div>
                                    <div class="graduate-meta-value">
                                        <div class="graduate-meta-icon">
                                            <i class="fas fa-users"></i>
                                        </div>

                                        @if ($order->discountCode && $order->discountCode->code_name)
                                            <span>{{ $order->discountCode->code_name }}</span>
                                        @elseif ($order->discountCode)
                                            <span>{{ $order->discountCode->discount_code }}</span>
                                        @else
                                            <span class="text-muted">غير متوفر</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- رقم اعتماد التصميم + واتساب --}}
                            <div class="row mb-3">
                                <div class="col-md-6 mb-1">
                                    <strong> رقم اعتماد التصميم:</strong>

                                    <div class="mt-1 d-flex align-items-center">
                                        <span>
                                            {{ $order->user_phone_number ?? 'غير متوفر' }}
                                        </span>
                                        @if (!empty($order->user_phone_number))
                                            <button type="button"
                                                class="btn btn-sm btn-light border ms-2 p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                                style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                                data-clipboard-text="{{ $order->user_phone_number }}"
                                                data-copy-message="تم نسخ الرقم بنجاح"
                                                title="نسخ الرقم">
                                                <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- الاسم عربي + زر نسخ SVG للاسم --}}
                            <div class="mb-3">
                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <strong>الاسم (عربي):</strong>
                                    <span>{{ $order->username_ar ?: 'غير متوفر' }}</span>
                                    @if (!empty($order->username_ar))
                                        <button type="button"
                                            class="btn btn-sm btn-light border p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                            style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                            data-clipboard-text="{{ $order->username_ar }}"
                                            title="نسخ الاسم بالعربي">
                                            <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                        </button>
                                    @endif
                                </div>

                                {{-- عرض SVG الخاص باسم الخريج --}}
                                @if (!empty($svgCodeForName) && is_array($svgCodeForName))
                                    <div class="d-flex align-items-start mb-2 mt-2">
                                        <div class="svg-preview-box me-3 border p-2 rounded bg-white shadow-sm"
                                            style="width: 160px; text-align: center;">
                                            <img src="{{ $svgCodeForName['url'] }}" alt="SVG Name" class="drag-to-ps"
                                                draggable="true"
                                                title="امسك الصورة واسحبها للـ Word، أو استخدم الأزرار للفوتوشوب"
                                                style="max-width: 100%; height: auto; cursor: grab;">
                                        </div>

                                        <div class="d-flex flex-column gap-2">
                                            <button type="button"
                                                class="btn btn-dark rounded-pill px-3 py-2 fw-bold shadow-sm d-flex align-items-center copy-name-svg-btn"
                                                data-url="{{ $svgCodeForName['url'] }}">
                                                <i class="fas fa-copy me-2"></i> نسخ SVG
                                            </button>

                                            <a href="{{ $svgCodeForName['url'] }}"
                                                download="Name_{{ $order->username_ar }}_Order_{{ $order->id }}.svg"
                                                class="btn btn-outline-dark rounded-pill px-3 py-2 fw-bold shadow-sm d-flex align-items-center">
                                                <i class="fas fa-file-code me-2"></i> تنزيل SVG
                                            </a>
                                        </div>
                                    </div>
                                @else
                                    <span class="badge bg-warning mt-2 d-inline-block">SVG للاسم غير مضاف بعد</span>
                                @endif
                            </div>

                            {{-- الاسم إنجليزي --}}
                            <div class="mb-3 d-flex align-items-center flex-wrap gap-2">
                                <strong>الاسم (إنجليزي):</strong>
                                @if (!empty($order->username_en))
                                    <span dir="ltr">{{ $order->username_en }}</span>
                                    <button type="button"
                                        class="btn btn-sm btn-light border p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                        style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                        data-clipboard-text="{{ $order->username_en }}"
                                        title="نسخ الاسم بالإنجليزي">
                                        <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                    </button>
                                @else
                                    <span class="text-muted">غير متوفر</span>
                                @endif
                            </div>

                            @php
                                $institutionTitle = $order->university
                                    ? 'الجامعة'
                                    : ($order->diploma ? 'الدبلوم' : 'الجامعة / الدبلوم');
                                $institutionRaw = $order->university->name ?? ($order->diploma->name ?? null);
                                $institutionSplit = splitBilingualText($institutionRaw);

                                $majorRaw = $order->universityMajor->name ?? ($order->diplomaMajor->name ?? null);
                                $majorSplit = splitBilingualText($majorRaw);
                            @endphp

                            {{-- الجامعة / الدبلوم (مفصول عربي وتحته إنجليزي + زر نسخ) --}}
                            <div class="mb-3 p-2 rounded-3 border bg-light bg-opacity-50">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                                    <strong>{{ $institutionTitle }} (عربي):</strong>
                                    @if (!empty($institutionSplit['ar']))
                                        <span>{{ $institutionSplit['ar'] }}</span>
                                        <button type="button"
                                            class="btn btn-sm btn-white bg-white border p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                            style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                            data-clipboard-text="{{ $institutionSplit['ar'] }}"
                                            title="نسخ {{ $institutionTitle }} بالعربي">
                                            <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                        </button>
                                    @else
                                        <span class="text-muted">غير متوفر</span>
                                    @endif
                                </div>

                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <strong>{{ $institutionTitle }} (إنجليزي):</strong>
                                    @if (!empty($institutionSplit['en']))
                                        <span dir="ltr" class="d-inline-block">{{ $institutionSplit['en'] }}</span>
                                        <button type="button"
                                            class="btn btn-sm btn-white bg-white border p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                            style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                            data-clipboard-text="{{ $institutionSplit['en'] }}"
                                            title="نسخ {{ $institutionTitle }} بالإنجليزي">
                                            <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                        </button>
                                    @else
                                        <span class="text-muted">غير متوفر</span>
                                    @endif
                                </div>
                            </div>

                            {{-- التخصص (مفصول عربي وتحته إنجليزي + زر نسخ) --}}
                            <div class="mb-3 p-2 rounded-3 border bg-light bg-opacity-50">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                                    <strong>التخصص (عربي):</strong>
                                    @if (!empty($majorSplit['ar']))
                                        <span>{{ $majorSplit['ar'] }}</span>
                                        <button type="button"
                                            class="btn btn-sm btn-white bg-white border p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                            style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                            data-clipboard-text="{{ $majorSplit['ar'] }}"
                                            title="نسخ التخصص بالعربي">
                                            <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                        </button>
                                    @else
                                        <span class="text-muted">غير متوفر</span>
                                    @endif
                                </div>

                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <strong>التخصص (إنجليزي):</strong>
                                    @if (!empty($majorSplit['en']))
                                        <span dir="ltr" class="d-inline-block">{{ $majorSplit['en'] }}</span>
                                        <button type="button"
                                            class="btn btn-sm btn-white bg-white border p-0 d-inline-flex align-items-center justify-content-center shadow-sm copy-text-btn"
                                            style="width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s;"
                                            data-clipboard-text="{{ $majorSplit['en'] }}"
                                            title="نسخ التخصص بالإنجليزي">
                                            <i class="far fa-copy text-secondary" style="font-size: 13px;"></i>
                                        </button>
                                    @else
                                        <span class="text-muted">غير متوفر</span>
                                    @endif
                                </div>
                            </div>

                            <div class="section-separator"></div>

                            {{-- 1️⃣ ملاحظات المتابعة على التصميم --}}
                            <div class="mb-3">
                                <div class="section-label">ملاحظات المتابعة على التصميم</div>

                                <div class="note-box auto-dir mb-2" dir="auto"
                                    style="min-height: 80px; cursor: default;">
                                    <div id="design-followup-box">
                                        @if ($designFollowupText)
                                            <div>{!! nl2br(e($designFollowupText)) !!}</div>
                                        @else
                                            <span class="text-muted">لا توجد ملاحظات متابعة حتى الآن.</span>
                                        @endif
                                    </div>
                                </div>

                                @if ($canEditDesignFollowup)
                                    <form action="{{ route('orders.updateDesignFollowup', $order->id) }}" method="POST"
                                        class="mt-2 js-design-followup-form">
                                        @csrf
                                        @method('PUT')

                                        <textarea name="design_followup_note" class="form-control auto-dir" dir="auto" rows="3"
                                            placeholder="اكتب ملاحظة جديدة لتضاف إلى الملاحظات السابقة...">{{ old('design_followup_note') }}</textarea>

                                        <div class="text-end mt-2">
                                            <button type="submit" class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-save me-1"></i> حفظ ملاحظات المتابعة
                                            </button>
                                        </div>
                                    </form>
                                @endif
                            </div>

                            <div class="section-separator"></div>

                            {{-- 2️⃣ صورة التصميم المختار --}}
                            <div class="mb-4 image-block" id="designImageBlock">
                                <div class="section-label">صورة التصميم المختارة</div>

                                @if ($designImagePath)
                                    @if ($designTitle)
                                        <p class="mb-2">
                                            <span class="badge bg-info text-dark">
                                                {{ $designTitle }}
                                            </span>
                                        </p>
                                    @endif

                                    <div class="design-image-wrapper position-relative text-center mx-auto"
                                        style="max-width: 550px; width: 100%; display: block;">
                                        <img src="{{ $designImagePath }}" class="mb-2"
                                            style="width: 100%; max-width: 100%; height: auto; border-radius: 12px; display: block; margin: 0 auto;"
                                            alt="صورة التصميم المختارة">

                                        @if ($isAdmin || $isDesigner)
                                            <button type="button"
                                                class="btn btn-sm btn-light position-absolute shadow-sm"
                                                style="top: 10px; right: 10px; border-radius: 50%; width: 35px; height: 35px; padding: 0; z-index: 10;"
                                                title="تعديل"
                                                onclick="document.getElementById('direct_upload_book_design').click();">
                                                <i class="fas fa-pencil-alt text-primary"></i>
                                            </button>
                                        @endif
                                    </div>


                                    <!-- <div class="download-buttons-wrapper">
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    <button type="button"
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        class="btn-download btn-download-all"
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        id="downloadAllDesignImages">
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        <i class="fas fa-cloud-download-alt"></i>
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        تحميل جميع الصور
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    </button>

                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    <button type="button"
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        class="btn-download btn-download-current"
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        id="downloadCurrentDesignImage">
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        <i class="fas fa-download"></i>
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        تحميل الصورة الحالية
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    </button>
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                </div> -->
                                @else
                                    <p class="text-muted mb-0">لا يوجد تصميم محدّد لهذا الطلب.</p>
                                    @if ($isAdmin || $isDesigner)
                                        <div class="mt-2">
                                            <button type="button" class="btn btn-sm btn-outline-primary"
                                                onclick="document.getElementById('direct_upload_book_design').click();">
                                                <i class="fas fa-plus"></i> إضافة تصميم
                                            </button>
                                        </div>
                                    @endif
                                @endif

                                <form id="directUploadForm_bookDesign"
                                    action="{{ route('orders.updateDesignImage', $order->id) }}" method="POST"
                                    enctype="multipart/form-data" style="display: none !important;">
                                    @csrf
                                    @method('PUT')
                                    <input type="file" id="direct_upload_book_design" name="design_image"
                                        accept="image/*" style="display: none !important;"
                                        onchange="document.getElementById('directUploadForm_bookDesign').submit();">
                                </form>
                            </div>

                            <div class="section-separator"></div>

                            {{-- 3️⃣ تصميم آخر --}}
                            <div class="mb-4 text-center image-block" id="anotherDesignBlock">
                                <strong class="d-block mb-2">
                                    تصميم آخر
                                    @if ($customDesignImages && $customDesignImages->isNotEmpty())
                                        (عدد: {{ $customDesignImages->count() }})
                                    @endif
                                </strong>

                                @if ($customDesignImages && $customDesignImages->isNotEmpty())
                                    {{-- ✅ تم حذف ה- div الزائد (another-carousel-wrap) ليتطابق مع الصور الخلفية --}}
                                    <div id="anotherDesignCarousel" class="carousel slide mb-3" data-bs-ride="false"
                                        style="max-width: 550px !important;">

                                        <div class="carousel-inner text-center">
                                            @foreach ($customDesignImages as $index => $img)
                                                <div class="carousel-item {{ $index === 0 ? 'active' : '' }}">
                                                    <div class="image-wrapper-relative mx-auto" style="max-width: 550px; width: 100%; display: block;">
                                                        @if ($isAdmin || $isDesigner)
                                                            <button type="button" class="delete-image-btn"
                                                                onclick="deleteOrderImage('custom_design_image_id', {{ $img->id }})"
                                                                title="حذف الصورة">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                            <div
                                                                class="text-center mt-2 d-flex gap-2 justify-content-center flex-wrap">
                                                                <button type="button"
                                                                    class="btn btn-sm btn-outline-secondary"
                                                                    onclick="document.getElementById('direct_upload_custom_design').click();">
                                                                    <i class="fas fa-file-upload me-1"></i> رفع ملف
                                                                </button>
                                                            </div>
                                                        @endif
                                                        <img src="{{ $img->resolved_url }}" class="mb-2"
                                                            style="width: 100%; max-width: 100%; height: auto; border-radius: 12px; display: block; margin: 0 auto;"
                                                            alt="تصميم آخر {{ $index + 1 }}">
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>

                                        @if ($customDesignImages->count() > 1)
                                            <button class="carousel-control-prev custom-carousel-control" type="button"
                                                data-bs-target="#anotherDesignCarousel" data-bs-slide="prev">
                                                <span class="carousel-control-prev-icon"></span>
                                                <span class="visually-hidden">السابق</span>
                                            </button>

                                            <button class="carousel-control-next custom-carousel-control" type="button"
                                                data-bs-target="#anotherDesignCarousel" data-bs-slide="next">
                                                <span class="carousel-control-next-icon"></span>
                                                <span class="visually-hidden">التالي</span>
                                            </button>
                                        @endif

                                    </div>

                                    <div class="download-buttons-wrapper">
                                        <button type="button" class="btn-download btn-download-all"
                                            id="downloadAllAnotherImages">
                                            <i class="fas fa-cloud-download-alt"></i>
                                            تحميل جميع الصور
                                        </button>

                                        <button type="button" class="btn-download btn-download-current"
                                            id="downloadCurrentAnotherImage">
                                            <i class="fas fa-download"></i>
                                            تحميل الصورة الحالية
                                        </button>
                                    </div>
                                @else
                                    <p class="text-muted">لا يوجد تصميم آخر.</p>
                                    @if ($isAdmin || $isDesigner)
                                        <div class="mt-2">
                                            <button type="button" class="btn btn-sm btn-outline-primary"
                                                onclick="document.getElementById('direct_upload_custom_design').click();">
                                                <i class="fas fa-file-upload me-1"></i> رفع ملف
                                            </button>
                                        </div>
                                    @endif
                                @endif

                                <form id="directUploadForm_customDesign"
                                    action="{{ route('orders.updateCustomDesignImage', $order->id) }}" method="POST"
                                    enctype="multipart/form-data" style="display: none !important;">
                                    @csrf
                                    @method('PUT')
                                    <input type="file" id="direct_upload_custom_design" name="custom_design_file"
                                        accept="image/*" style="display: none !important;"
                                        onchange="document.getElementById('directUploadForm_customDesign').submit();">
                                </form>
                            </div>

                            {{-- 4️⃣ الصورة الأمامية --}}
                            <div class="mb-4 image-block" id="frontImageBlock">
                                <strong class="d-block mb-2">الصورة الأمامية</strong>

                                @if ($frontSrc)
                                    <div class="image-wrapper-relative mx-auto" style="max-width: 550px; width: 100%; display: block;">
                                        @if ($isAdmin || $isDesigner)
                                            <button type="button" class="delete-image-btn"
                                                onclick="deleteOrderImage('front_image_id')" title="حذف الصورة">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        @endif
                                        <img src="{{ $frontSrc }}" class="mb-2"
                                            style="width: 100%; max-width: 100%; height: auto; border-radius: 12px; display: block; margin: 0 auto;"
                                            alt="الصورة الأمامية">
                                    </div>

                                    <div class="download-buttons-wrapper">


                                        <button type="button" class="btn-download btn-download-current"
                                            id="downloadCurrentFrontImage">
                                            <i class="fas fa-download"></i>
                                            تحميل الصورة الحالية
                                        </button>
                                    </div>
                                @else
                                    <p class="text-muted">لا توجد صورة أمامية.</p>
                                @endif
                            </div>

                            {{-- 5️⃣ الصور من الخلف --}}
                            <div class="mb-4 text-center">
                                <strong class="d-block mb-2">
                                    الصور من الخلف
                                    @if ($backImages && $backImages->isNotEmpty())
                                        (عدد: {{ $backImages->count() }})
                                    @endif
                                </strong>

                                @if ($backImages && $backImages->isNotEmpty())
                                    <div id="finalBackImagesCarousel" class="carousel slide mb-3" data-bs-ride="false"
                                        style="max-width: 550px !important;">
                                        <div class="carousel-inner text-center">
                                            @foreach ($backImages as $index => $backImage)
                                                @php
                                                    $backSrc = resolveOrderImageUrl($backImage->image_path ?? null);
                                                @endphp

                                                @if ($backSrc)
                                                    <div class="carousel-item {{ $index === 0 ? 'active' : '' }}">
                                                        <div class="image-wrapper-relative mx-auto" style="max-width: 550px; width: 100%; display: block;">
                                                            @if ($isAdmin || $isDesigner)
                                                                <button type="button" class="delete-image-btn"
                                                                    onclick="deleteOrderImage('back_image_ids', {{ $backImage->id }})"
                                                                    title="حذف الصورة">
                                                                    <i class="fas fa-trash-alt"></i>
                                                                </button>
                                                            @endif
                                                            <img src="{{ $backSrc }}" class="mb-2"
                                                                style="width: 100% !important; max-width: 100% !important; height: auto !important; object-fit: contain !important; border-radius: 12px; display: block; margin: 0 auto;"
                                                                alt="الصورة الخلفية {{ $index + 1 }}">
                                                        </div>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>

                                        @if ($backImages->count() > 1)
                                            <button class="carousel-control-prev custom-carousel-control" type="button"
                                                data-bs-target="#finalBackImagesCarousel" data-bs-slide="prev">
                                                <span class="carousel-control-prev-icon"></span>
                                                <span class="visually-hidden">السابق</span>
                                            </button>

                                            <button class="carousel-control-next custom-carousel-control" type="button"
                                                data-bs-target="#finalBackImagesCarousel" data-bs-slide="next">
                                                <span class="carousel-control-next-icon"></span>
                                                <span class="visually-hidden">التالي</span>
                                            </button>
                                        @endif
                                    </div>

                                    <div class="download-buttons-wrapper">
                                        <button type="button" class="btn-download btn-download-all"
                                            id="downloadAllFinalBackImages">
                                            <i class="fas fa-cloud-download-alt"></i> تحميل جميع الصور
                                        </button>
                                        <button type="button" class="btn-download btn-download-current"
                                            id="downloadCurrentFinalBackImage">
                                            <i class="fas fa-download"></i>
                                            تحميل الصورة الحالية
                                        </button>
                                    </div>
                                @else
                                    <p class="text-muted">لا توجد صور خلفية لهذا الطلب.</p>
                                @endif
                            </div>

                            <div class="section-separator"></div>

                            {{-- 6️⃣ عبارة الدفتر (SVG) --}}
                            <div class="mb-4">
                                <div class="section-label">عبارة الدفتر (ملف SVG)</div>

                                @if ($svgTitle)
                                    <p class="mb-2">
                                        <span class="badge bg-info text-dark">
                                            {{ $svgTitle }}
                                        </span>
                                    </p>
                                @endif

                                @if ($hasSvg)
                                    <script>
                                        window._orderSvgPhrase = @json($svgRecord->svg_code);
                                    </script>

                                    <div class="svg-phrase-wrapper">
                                        {{-- أزرار فوق الصورة --}}
                                        <div class="svg-phrase-actions">
                                            <button type="button" class="btn btn-primary btn-sm copy-svg-button">
                                                <i class="fas fa-copy me-1"></i> نسخ للـ Illustrator
                                            </button>
                                            <button type="button"
                                                class="btn btn-outline-secondary btn-sm download-svg-phrase-btn">
                                                <i class="fas fa-download me-1"></i> تحميل .svg
                                            </button>
                                        </div>
                                        {{-- معاينة SVG --}}
                                        <div class="svg-phrase-preview">
                                            {!! $svgRecord->svg_code !!}
                                        </div>
                                    </div>
                                @elseif (!$svgTitle)
                                    <p class="text-muted mb-0">لا يوجد ملف SVG مرفق لهذا الطلب.</p>
                                @endif
                            </div>

                            <div class="section-separator"></div>

                            {{-- 7️⃣ ملاحظات المستخدم على التصميم --}}
                            <div class="mb-3">
                                <div class="section-label">ملاحظات المستخدم على التصميم</div>

                                @if ($order->note)
                                    <div class="note-box auto-dir" dir="auto" style="min-height: 80px;"
                                        @if (function_exists('detectLang')) lang="{{ detectLang($order->note) }}" @endif>
                                        {!! nl2br(e($order->note)) !!}
                                    </div>
                                @else
                                    <div class="note-box-light text-muted" style="min-height: 80px;">
                                        لا توجد ملاحظات مضافة من المستخدم.
                                    </div>
                                @endif
                            </div>

                        </div>
                    </div>
                </div>

                {{-- ====================== نهاية التبويبات ====================== --}}
            </div>
        </div>
    </div>

    {{--
    ══════════════════════════════════════════════════════════════
    Zero-Flash Tab Restore — يشتغل synchronously قبل أول paint
    ══════════════════════════════════════════════════════════════
    السبب: DOMContentLoaded يجي بعد ما المتصفح يرسم الصفحة،
    فيظهر التاب الأول لجزء من الثانية ثم يتغير (flash).
    الحل: سكريبت inline يقرأ sessionStorage ويعدّل الـ classes
    مباشرة على DOM قبل أي رسم — صفر وميض مضمون.
    --}}
    <script>
        (function() {
            var orderId = '{{ $order->id }}';
            var KEY = 'order_active_tab_' + orderId;
            var SCROLL_KEY = 'order_scroll_y_' + orderId;
            var FAQ_KEY = 'order_open_faqs_' + orderId;
            var saved = sessionStorage.getItem(KEY);

            // لو ما في شيء محفوظ، أو الرابط فيه hash (hash له أولوية) — توقف عن تبديل التاب
            if (saved && !window.location.hash) {
                // --- أزل active من التاب الافتراضي ---
                var oldBtn = document.querySelector('#orderTabs .nav-link.active');
                var oldPane = document.querySelector('#orderTabsContent .tab-pane.active');
                if (oldBtn) {
                    oldBtn.classList.remove('active');
                    oldBtn.setAttribute('aria-selected', 'false');
                }
                if (oldPane) {
                    oldPane.classList.remove('show', 'active');
                }

                // --- فعّل التاب المحفوظ ---
                var newBtn = document.querySelector('#orderTabs button[data-bs-target="' + saved + '"]');
                var newPane = document.querySelector(saved);
                if (newBtn) {
                    newBtn.classList.add('active');
                    newBtn.setAttribute('aria-selected', 'true');
                }
                if (newPane) {
                    newPane.classList.add('show', 'active');
                }
            }

            // استعادة أقسام الـ FAQ المفتوحة قبل الرسم
            var savedFaqs = sessionStorage.getItem(FAQ_KEY);
            if (savedFaqs) {
                try {
                    JSON.parse(savedFaqs).forEach(function(id) {
                        var el = document.getElementById(id);
                        if (el) el.classList.add('show');
                        var trigger = document.querySelector('[data-bs-target="#' + id + '"]');
                        if (trigger) trigger.setAttribute('aria-expanded', 'true');
                    });
                } catch (e) {}
                sessionStorage.removeItem(FAQ_KEY);
            }

            // قراءة موضع التمرير المحفوظ قبل تحميل الصفحة الكامل
            var savedScroll = sessionStorage.getItem(SCROLL_KEY);
            if (savedScroll !== null && !window.location.hash) {
                var parsedScroll = parseInt(savedScroll, 10);
                if (!isNaN(parsedScroll) && parsedScroll >= 0) {
                    window.__orderPendingScrollY = parsedScroll;
                    if ('scrollRestoration' in history) {
                        history.scrollRestoration = 'manual';
                    }
                }
                sessionStorage.removeItem(SCROLL_KEY);
            }
        })();
    </script>

    @if ($isAdmin || $isDesigner)
        {{-- Modal 1: تفاصيل الطلب --}}
        <div class="modal fade" id="editOrderDetailsModal" tabindex="-1" aria-hidden="true"
            style="direction: rtl; text-align: right;">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('orders.updateCoreData', $order->id) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">تعديل تفاصيل الطلب</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"
                                style="margin: 0 auto 0 0;"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">نوع المنتج (Book Type)</label>
                                <select name="book_type_id" id="modal_book_type_select" class="form-select">
                                    <option value="">اختر المنتج</option>
                                    @foreach ($bookTypes as $bt)
                                        <option value="{{ $bt->id }}"
                                            {{ $order->book_type_id == $bt->id ? 'selected' : '' }}>
                                            {{ $bt->name_ar }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">لون المنتج (Book Color)</label>
                                <select name="book_color_id" id="modal_book_color_select" class="form-select">
                                    <option value="">بدون لون / افتراضي</option>
                                    @if ($order->bookType && $order->bookType->colors && $order->bookType->colors->isNotEmpty())
                                        @foreach ($order->bookType->colors as $col)
                                            <option value="{{ $col->id }}"
                                                {{ $order->book_color_id == $col->id ? 'selected' : '' }}>
                                                {{ $col->name_ar }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">الجندر</label>
                                <select name="user_gender" class="form-select">
                                    <option value="">اختر الجندر</option>
                                    <option value="male" {{ $order->user_gender == 'male' ? 'selected' : '' }}>ذكر
                                    </option>
                                    <option value="female" {{ $order->user_gender == 'female' ? 'selected' : '' }}>أنثى
                                    </option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">السعر الشامل</label>
                                <input type="number" step="0.01" name="final_price" class="form-control"
                                    value="{{ $order->final_price ?? '' }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">السعر شامل كود الخصم</label>
                                <input type="number" step="0.01" name="final_price_with_discount"
                                    class="form-control" value="{{ $order->final_price_with_discount ?? '' }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">كود الخصم</label>
                                <select name="discount_code_id" class="form-select">
                                    <option value="">بدون كود خصم</option>
                                    @foreach ($discountCodes as $dc)
                                        <option value="{{ $dc->id }}"
                                            {{ $order->discount_code_id == $dc->id ? 'selected' : '' }}>
                                            {{ $dc->discount_code }} @if ($dc->code_name)
                                                ({{ $dc->code_name }})
                                            @endif
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" name="is_with_additives"
                                    id="modal_is_with_additives" value="1"
                                    {{ $order->is_with_additives ? 'checked' : '' }}>
                                <label class="form-check-label" for="modal_is_with_additives">مع إضافات</label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                            <button type="submit" class="btn btn-primary">حفظ التعديلات</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal 2: معلومات الخريج --}}
        <div class="modal fade" id="editGraduateInfoModal" tabindex="-1" aria-hidden="true"
            style="direction: rtl; text-align: right;">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('orders.updateGraduateInfo', $order->id) }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">تعديل معلومات الخريج</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"
                                style="margin: 0 auto 0 0;"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">الاسم (عربي)</label>
                                <input type="text" name="username_ar" class="form-control"
                                    value="{{ $order->username_ar }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">الاسم (إنجليزي)</label>
                                <input type="text" name="username_en" class="form-control"
                                    value="{{ $order->username_en }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">رقم اعتماد التصميم</label>
                                <input type="text" name="user_phone_number" class="form-control"
                                    value="{{ $order->user_phone_number }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">الجامعة</label>
                                <select name="university_id" class="form-select mb-2" id="modalUniversitySelect">
                                    <option value="">اختر الجامعة</option>
                                    @foreach ($universities as $uni)
                                        <option value="{{ $uni->id }}"
                                            {{ $order->university_id == $uni->id ? 'selected' : '' }}
                                            data-majors='@json($uni->majors->map(fn($m) => ['id' => $m->id, 'name' => $m->name]))'>
                                            {{ $uni->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">تخصص الجامعة</label>
                                <select name="university_major_id" class="form-select"
                                    id="modalUniversityMajorSelect">
                                    <option value="">اختر التخصص</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">الدبلوم</label>
                                <select name="diploma_id" class="form-select mb-2" id="modalDiplomaSelect">
                                    <option value="">اختر الدبلوم</option>
                                    @foreach ($diplomas as $dip)
                                        <option value="{{ $dip->id }}"
                                            {{ $order->diploma_id == $dip->id ? 'selected' : '' }}
                                            data-majors='@json($dip->majors->map(fn($m) => ['id' => $m->id, 'name' => $m->name]))'>
                                            {{ $dip->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">تخصص الدبلوم</label>
                                <select name="diploma_major_id" class="form-select" id="modalDiplomaMajorSelect">
                                    <option value="">اختر التخصص</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">ملاحظات المستخدم على التصميم</label>
                                <textarea name="note" class="form-control" rows="3">{{ $order->note }}</textarea>
                            </div>

                            <hr>
                            <h6 class="fw-bold mb-3">صور الخريج</h6>

                            <div class="mb-3">
                                <label class="form-label">استبدال الصورة الأمامية</label>
                                <input type="file" name="front_image" class="form-control" accept="image/*">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">إضافة صور خلفية جديدة</label>
                                <input type="file" name="back_images[]" class="form-control" accept="image/*"
                                    multiple>
                                <small class="text-muted">يمكنك اختيار أكثر من صورة. الصور الحالية لن تُحذف.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">إضافة تصميم آخر (صور مخصصة)</label>
                                <input type="file" name="custom_design_images[]" class="form-control"
                                    accept="image/*" multiple>
                                <small class="text-muted">يمكنك اختيار أكثر من صورة. الصور الحالية لن تُحذف.</small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                            <button type="submit" class="btn btn-primary">حفظ التعديلات</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal 3: الدفتر من الداخل --}}
        <div class="modal fade" id="editInternalBookModal" tabindex="-1" aria-hidden="true"
            style="direction: rtl; text-align: right;">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('orders.updateInternalBook', $order->id) }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">تعديل الدفتر من الداخل</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"
                                style="margin: 0 auto 0 0;"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">نوع الإهداء</label>
                                <select name="gift_type" class="form-select">
                                    <option value="none" {{ $order->gift_type == 'none' ? 'selected' : '' }}>بدون
                                        إهداء</option>
                                    <option value="default" {{ $order->gift_type == 'default' ? 'selected' : '' }}>إهداء
                                        موحّد
                                    </option>
                                    <option value="custom" {{ $order->gift_type == 'custom' ? 'selected' : '' }}>إهداء
                                        مخصّص
                                    </option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">نص العبارة / الإهداء المخصص</label>
                                <textarea name="gift_title" class="form-control" rows="3">{{ $order->gift_title }}</textarea>
                            </div>
                            <hr>
                            <div class="mb-3">
                                <label class="form-label">الصور الداخلية</label>
                                <input type="file" name="internal_images[]" class="form-control" accept="image/*"
                                    multiple>
                                <small class="text-muted">يمكنك اختيار أكثر من صورة. الصور الجديدة ستضاف للصور
                                    الحالية.</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">صورة الزخرفة</label>
                                <input type="file" name="decoration_image" class="form-control" accept="image/*">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                            <button type="submit" class="btn btn-primary">حفظ التعديلات</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal 4: تجليد الدفتر --}}
        <div class="modal fade" id="editBindingModal" tabindex="-1" aria-hidden="true"
            style="direction: rtl; text-align: right;">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('orders.updateBindingTab', $order->id) }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">تعديل التجليد</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"
                                style="margin: 0 auto 0 0;"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">زخرفة الكتاب</label>
                                <select name="book_decorations_id" class="form-select">
                                    <option value="">بدون زخرفة</option>
                                    @foreach ($decorations as $dec)
                                        <option value="{{ $dec->id }}"
                                            {{ $order->book_decorations_id == $dec->id ? 'selected' : '' }}>
                                            {{ $dec->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">عدد الورق</label>
                                <input type="number" name="pages_number" class="form-control"
                                    value="{{ $order->pages_number }}">
                            </div>
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" name="is_sponge"
                                    id="modal_is_sponge" value="1" {{ $order->is_sponge ? 'checked' : '' }}>
                                <label class="form-check-label" for="modal_is_sponge">إسفنج</label>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">تحميل ملف SVG للطالب</label>
                                <input type="file" name="new_svg" class="form-control" accept=".svg,.txt">
                                <small class="text-muted">لرفع كود SVG للاسم.</small>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                            <button type="submit" class="btn btn-primary">حفظ التعديلات</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal 5: معلومات التوصيل --}}
        <div class="modal fade" id="editDeliveryModal" tabindex="-1" aria-hidden="true"
            style="direction: rtl; text-align: right;">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('orders.updateDeliveryInfo', $order->id) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">تعديل معلومات التوصيل</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"
                                style="margin: 0 auto 0 0;"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">رقم 1</label>
                                <input type="text" name="delivery_number_one" class="form-control"
                                    value="{{ $order->delivery_number_one }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">رقم 2</label>
                                <input type="text" name="delivery_number_two" class="form-control"
                                    value="{{ $order->delivery_number_two }}">
                            </div>

                            {{-- وجهة التوصيل --}}
                            <div class="mb-3">
                                <label class="form-label fw-bold">وجهة التوصيل <span
                                        class="text-danger">*</span></label>
                                <div class="d-flex gap-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="delivery_target"
                                            id="modal_target_home" value="home"
                                            {{ ($order->delivery_target ?? 'home') === 'home' ? 'checked' : '' }}
                                            onchange="toggleDeliveryTargetModal(this.value)">
                                        <label class="form-check-label" for="modal_target_home">
                                            <i class="fas fa-home me-1"></i> بيت
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="delivery_target"
                                            id="modal_target_university" value="university"
                                            {{ $order->delivery_target === 'university' ? 'checked' : '' }}
                                            onchange="toggleDeliveryTargetModal(this.value)">
                                        <label class="form-check-label" for="modal_target_university">
                                            <i class="fas fa-university me-1"></i> جامعة
                                        </label>
                                    </div>
                                </div>
                            </div>

                            {{-- قسم البيت --}}
                            <div id="modal_home_fields"
                                style="{{ $order->delivery_target === 'university' ? 'display:none;' : '' }}">
                                <div class="mb-3">
                                    <label class="form-label">المحافظة <span class="text-danger">*</span></label>
                                    <select name="governorate_id" id="admin_gov_select" class="form-select">
                                        <option value="">اختر المحافظة...</option>
                                        @foreach ($governorates as $gov)
                                            <option value="{{ $gov->id }}"
                                                {{ $order->governorate_id == $gov->id ? 'selected' : '' }}>
                                                {{ $gov->name_ar ?: $gov->name_en }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">المدينة <span class="text-danger">*</span></label>
                                    <select name="city_id" id="admin_city_select" class="form-select">
                                        <option value="">اختر المدينة...</option>
                                        @foreach ($cities as $city)
                                            <option value="{{ $city->id }}"
                                                {{ $order->city_id == $city->id ? 'selected' : '' }}>
                                                {{ $city->name_ar ?: $city->name_en }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">المنطقة (القرية) <span
                                            class="text-danger">*</span></label>
                                    <select name="area_id" id="admin_area_select" class="form-select">
                                        <option value="">اختر المنطقة...</option>
                                        @foreach ($areas as $area)
                                            <option value="{{ $area->id }}"
                                                {{ $order->area_id == $area->id ? 'selected' : '' }}>
                                                {{ $area->name_ar ?: $area->name_en }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">تفاصيل العنوان (الشارع، البناية، إلخ)</label>
                                    <input type="text" name="address" class="form-control"
                                        value="{{ $order->address }}">
                                </div>
                            </div>

                            {{-- قسم الجامعة --}}
                            <div id="modal_university_fields"
                                style="{{ $order->delivery_target !== 'university' ? 'display:none;' : '' }}">
                                <div class="mb-3">
                                    <label class="form-label">جامعة التوصيل <span class="text-danger">*</span></label>
                                    <select name="delivery_university_id" id="admin_delivery_university_select"
                                        class="form-select">
                                        <option value="">اختر الجامعة...</option>
                                        @foreach ($universities as $uni)
                                            <option value="{{ $uni->id }}"
                                                {{ $order->delivery_university_id == $uni->id ? 'selected' : '' }}>
                                                {{ $uni->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                            <button type="submit" class="btn btn-primary">حفظ التعديلات</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            function toggleDeliveryTargetModal(target) {
                document.getElementById('modal_home_fields').style.display = target === 'home' ? '' : 'none';
                document.getElementById('modal_university_fields').style.display = target === 'university' ? '' : 'none';
            }
        </script>
    @endif
    {{-- Modal التنبيه الخاص بخصم المجموعة --}}
    {{-- Modal التنبيه الإبداعي لخصم المجموعة --}}
    @if (isset($groupWarning))
        <div class="modal fade" id="groupWarningModal" tabindex="-1" aria-hidden="true"
            style="direction: rtl; text-align: right;">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">

                    {{-- هيدر المودال بلون خفيف --}}
                    {{-- هيدر المودال بلون خفيف --}}
                    <div
                        class="modal-header border-0 pb-0 pt-4 px-4 position-relative d-flex justify-content-between align-items-start">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle d-flex align-items-center justify-content-center me-3"
                                style="width: 50px; height: 50px; background-color: rgba(220, 53, 69, 0.1);">
                                <i class="fas fa-exclamation-triangle fa-lg text-danger"></i>
                            </div>
                            <div>
                                <h5 class="modal-title fw-bold text-dark mb-1">المجموعة لم تكتمل!</h5>
                                <p class="text-muted small mb-0">يرجى الانتباه لعدد الطلبات في هذه الخطة</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="Close"
                            style="opacity: 0.5;"></button>
                    </div>

                    <div class="modal-body px-4 py-4">

                        {{-- معلومات الخطة --}}
                        <div class="p-3 mb-4 rounded-3" style="background: #f8f9fa; border: 1px solid #e9ecef;">
                            <div class="d-flex align-items-center mb-1">
                                <i class="fas fa-gem text-primary me-2"></i>
                                <span class="text-secondary fw-semibold">الخطة المُطبَّقة:</span>
                            </div>
                            <div class="fs-5 fw-bold text-dark ms-4 pl-2">{{ $groupWarning['applied_plan'] }}</div>
                        </div>

                        {{-- شريط التقدم والأرقام --}}
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-end mb-2">
                                <div>
                                    <span class="text-muted fw-bold d-block" style="font-size: 0.85rem;">التقدم
                                        الحالي</span>
                                    <strong class="fs-4 text-danger">{{ $groupWarning['current_count'] }}</strong>
                                    <span class="text-muted mx-1">من</span>
                                    <strong class="fs-5 text-dark">{{ $groupWarning['required_count'] }}</strong>
                                    <span class="text-muted small">شخص</span>
                                </div>
                                <div class="text-end">
                                    <span class="badge rounded-pill bg-danger-subtle text-danger fw-bold px-3 py-2">
                                        ناقص {{ $groupWarning['required_count'] - $groupWarning['current_count'] }} أشخاص
                                    </span>
                                </div>
                            </div>

                            {{-- شريط التقدم الديناميكي (بحسب النسبة مئوية لحاله!) --}}
                            <div class="progress" style="height: 10px; border-radius: 10px; background-color: #ffe6e6;">
                                <div class="progress-bar bg-danger progress-bar-striped progress-bar-animated"
                                    role="progressbar"
                                    style="width: {{ ($groupWarning['current_count'] / $groupWarning['required_count']) * 100 }}%;"
                                    aria-valuenow="{{ $groupWarning['current_count'] }}" aria-valuemin="0"
                                    aria-valuemax="{{ $groupWarning['required_count'] }}">
                                </div>
                            </div>
                        </div>

                        {{-- قسم السعر --}}
                        {{-- قسم الأسعار — تفصيلي --}}
                        <div class="p-3 rounded-4"
                            style="background: linear-gradient(135deg, #fff3cd 0%, #ffecb3 100%); border: 1px solid rgba(255, 193, 7, 0.3);">

                            {{-- السعر الأصلي --}}
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2"
                                style="border-bottom: 1px dashed rgba(0,0,0,0.15);">
                                <span class="text-muted fw-semibold">
                                    <i class="fas fa-tag me-1"></i> السعر الأصلي للمنتج
                                </span>
                                <span class="fw-bold">{{ number_format($groupWarning['original_price'], 2) }} JOD</span>
                            </div>

                            {{-- قيمة الخصم --}}
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 text-danger"
                                style="border-bottom: 1px dashed rgba(0,0,0,0.15);">
                                <span class="fw-semibold">
                                    <i class="fas fa-minus-circle me-1"></i>
                                    قيمة الخصم ({{ $groupWarning['discount_display'] }})
                                </span>
                                <span class="fw-bold">- {{ number_format($groupWarning['discount_amount'], 2) }}
                                    JOD</span>
                            </div>

                            {{-- السعر المُطبَّق = نفسه "سعر الطلب شامل كود الخصم" --}}
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-money-bill-wave text-warning me-2"
                                        style="filter: drop-shadow(0px 2px 2px rgba(0,0,0,0.1));"></i>
                                    <span class="fw-bold text-dark">السعر المُطبَّق</span>
                                </div>
                                <h4 class="mb-0 fw-black text-dark" style="letter-spacing: -0.5px;">
                                    {{ number_format($groupWarning['applied_price'], 2) }}
                                    <span class="fs-6 text-muted">JOD</span>
                                </h4>
                            </div>
                        </div>

                    </div>

                    {{-- الفوتر --}}
                    <div class="modal-footer border-0 px-4 pb-4 pt-0 text-start w-100 d-block">
                        <button type="button" class="btn btn-light w-100 fw-bold py-2 rounded-3 text-secondary"
                            data-bs-dismiss="modal" style="background-color: #f1f3f5;">إغلاق التنبيه</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal معاينة ملفات التجليد النهائية بالحجم الكامل --}}
    <div class="modal fade" id="finalFilePreviewModal" tabindex="-1" aria-hidden="true" dir="rtl">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header d-flex align-items-center justify-content-between gap-2 border-bottom">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h5 class="modal-title fw-bold mb-0" id="finalPreviewTitle">معاينة الملف</h5>
                        <span class="badge bg-primary bg-opacity-10 text-primary d-none" id="finalPreviewCounter"></span>
                        <small class="text-muted" id="finalPreviewFilename"></small>
                    </div>
                    <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="final-preview-stage">
                        <button type="button" class="final-preview-nav-btn final-preview-nav-btn--prev d-none"
                            id="finalPreviewPrevBtn" title="السابق">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                        <button type="button" class="final-preview-nav-btn final-preview-nav-btn--next d-none"
                            id="finalPreviewNextBtn" title="التالي">
                            <i class="fas fa-chevron-left"></i>
                        </button>

                        <img id="finalPreviewImg" src="" alt="" class="d-none">
                        <iframe id="finalPreviewPdf" src="" title="معاينة الملف" class="d-none"></iframe>

                        <div id="finalPreviewNonImage" class="d-none text-center p-4">
                            <i class="fas fa-file-alt text-secondary mb-3" style="font-size: 3rem;"></i>
                            <div class="fw-bold mb-1" id="finalPreviewNonImageName"></div>
                            <span class="badge bg-light text-dark border mb-2" id="finalPreviewNonImageExt"></span>
                            <p class="text-muted small mb-0">لا يمكن عرض هذا النوع مباشرة داخل المعاينة؛ يمكنك تحميله أو فتحه في تبويب جديد.</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer d-flex align-items-center justify-content-between flex-wrap gap-2 border-top">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <a id="finalPreviewOpenTabBtn" href="#" target="_blank" rel="noopener"
                            class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-external-link-alt me-1"></i> فتح بالحجم الأصلي
                        </a>
                        <a id="finalPreviewDownloadBtn" href="#" download class="btn btn-primary btn-sm">
                            <i class="fas fa-cloud-download-alt me-1"></i> تحميل الملف
                        </a>
                    </div>
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">إغلاق</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function() {
            var previewState = {
                items: [],
                index: 0
            };

            function renderFinalPreview() {
                var items = previewState.items;
                if (!items.length) return;

                var idx = ((previewState.index % items.length) + items.length) % items.length;
                previewState.index = idx;
                var item = items[idx];

                var titleEl = document.getElementById('finalPreviewTitle');
                var counterEl = document.getElementById('finalPreviewCounter');
                var nameEl = document.getElementById('finalPreviewFilename');
                var prevBtn = document.getElementById('finalPreviewPrevBtn');
                var nextBtn = document.getElementById('finalPreviewNextBtn');
                var imgEl = document.getElementById('finalPreviewImg');
                var pdfEl = document.getElementById('finalPreviewPdf');
                var nonImgEl = document.getElementById('finalPreviewNonImage');
                var nonImgNameEl = document.getElementById('finalPreviewNonImageName');
                var nonImgExtEl = document.getElementById('finalPreviewNonImageExt');
                var openTabBtn = document.getElementById('finalPreviewOpenTabBtn');
                var downloadBtn = document.getElementById('finalPreviewDownloadBtn');

                titleEl.textContent = item.title || 'معاينة الملف';
                nameEl.textContent = item.name || '';

                if (items.length > 1) {
                    counterEl.textContent = (idx + 1) + ' / ' + items.length;
                    counterEl.classList.remove('d-none');
                    prevBtn.classList.remove('d-none');
                    nextBtn.classList.remove('d-none');
                } else {
                    counterEl.classList.add('d-none');
                    prevBtn.classList.add('d-none');
                    nextBtn.classList.add('d-none');
                }

                openTabBtn.href = item.url || '#';
                downloadBtn.href = item.url || '#';
                if (item.name) {
                    downloadBtn.setAttribute('download', item.name);
                } else {
                    downloadBtn.removeAttribute('download');
                }

                imgEl.classList.add('d-none');
                pdfEl.classList.add('d-none');
                nonImgEl.classList.add('d-none');
                pdfEl.src = '';

                var ext = (item.ext || '').toLowerCase();
                if (item.isImage) {
                    imgEl.alt = item.title || item.name || 'معاينة الصورة';
                    imgEl.onerror = function() {
                        imgEl.classList.add('d-none');
                        nonImgNameEl.textContent = item.name || '';
                        nonImgExtEl.textContent = ext ? ext.toUpperCase() : 'FILE';
                        nonImgEl.classList.remove('d-none');
                    };
                    imgEl.src = item.url;
                    imgEl.classList.remove('d-none');
                } else if (ext === 'pdf') {
                    imgEl.src = '';
                    pdfEl.src = item.url;
                    pdfEl.classList.remove('d-none');
                } else {
                    imgEl.src = '';
                    nonImgNameEl.textContent = item.name || '';
                    nonImgExtEl.textContent = ext ? ext.toUpperCase() : 'FILE';
                    nonImgEl.classList.remove('d-none');
                }
            }

            window.openFinalFilePreview = function(items, startIndex) {
                var list = Array.isArray(items) ? items : (items ? [items] : []);
                if (!list.length) return;

                previewState.items = list;
                previewState.index = typeof startIndex === 'number' ? startIndex : 0;
                renderFinalPreview();

                var modalEl = document.getElementById('finalFilePreviewModal');
                if (!modalEl) return;
                if (window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                } else if (window.jQuery) {
                    window.jQuery(modalEl).modal('show');
                }
            };

            window.openFinalCardPreview = function(triggerEl, startIndex) {
                var container = triggerEl ? triggerEl.closest('[data-preview-items]') : null;
                if (!container) return;
                try {
                    var raw = container.getAttribute('data-preview-items');
                    var items = raw ? JSON.parse(raw) : [];
                    window.openFinalFilePreview(items, startIndex || 0);
                } catch (e) {
                    // Fallback ignored if JSON parsing fails
                }
            };

            document.addEventListener('DOMContentLoaded', function() {
                var modalEl = document.getElementById('finalFilePreviewModal');
                var prevBtn = document.getElementById('finalPreviewPrevBtn');
                var nextBtn = document.getElementById('finalPreviewNextBtn');

                if (prevBtn) {
                    prevBtn.addEventListener('click', function() {
                        previewState.index -= 1;
                        renderFinalPreview();
                    });
                }
                if (nextBtn) {
                    nextBtn.addEventListener('click', function() {
                        previewState.index += 1;
                        renderFinalPreview();
                    });
                }
                if (modalEl) {
                    modalEl.addEventListener('hidden.bs.modal', function() {
                        var imgEl = document.getElementById('finalPreviewImg');
                        var pdfEl = document.getElementById('finalPreviewPdf');
                        if (imgEl) imgEl.src = '';
                        if (pdfEl) pdfEl.src = '';
                    });
                }
                document.addEventListener('keydown', function(e) {
                    if (!modalEl || !modalEl.classList.contains('show') || previewState.items.length <= 1) return;
                    if (e.key === 'ArrowRight') {
                        previewState.index -= 1;
                        renderFinalPreview();
                    } else if (e.key === 'ArrowLeft') {
                        previewState.index += 1;
                        renderFinalPreview();
                    }
                });
            });
        })();
    </script>

    <script>
        window.orderShowConfig = {
            csrfToken: '{{ csrf_token() }}',
            updateStatusUrl: '{{ route('orders.updateStatus') }}',
            updateDesignerUrl: '{{ route('orders.updateDesigner') }}',
            currentUniversityMajorId: {{ json_encode($order->university_major_id) }},
            currentDiplomaMajorId: {{ json_encode($order->diploma_major_id) }},
        };
        window.finalDesignSvg = @json($finalDesignSvg ?? '');
        window.decorationDesignSvg = @json($decorationDesignSvg ?? '');
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            async function finalSvgStringToPngBlob(svgString, width = 2000, withWhiteBg = false) {
                const parser = new DOMParser();
                const svgDoc = parser.parseFromString(svgString, 'image/svg+xml');
                const svgEl = svgDoc.documentElement;

                let vbW = 518.19,
                    vbH = 593.78;
                const vb = svgEl.getAttribute('viewBox');
                if (vb) {
                    const parts = vb.split(/[\s,]+/);
                    if (parts.length === 4) {
                        vbW = parseFloat(parts[2]);
                        vbH = parseFloat(parts[3]);
                    }
                }

                const ratio = vbH / vbW;
                const height = Math.round(width * ratio);

                const blob = new Blob([svgString], {
                    type: 'image/svg+xml;charset=utf-8'
                });

                try {
                    const bitmap = await createImageBitmap(blob, {
                        premultiplyAlpha: 'none',
                        colorSpaceConversion: 'none',
                        resizeWidth: width,
                        resizeHeight: height,
                        resizeQuality: 'high',
                    });

                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');

                    if (withWhiteBg) {
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, width, height);
                    } else {
                        ctx.clearRect(0, 0, width, height);
                    }

                    ctx.drawImage(bitmap, 0, 0, width, height);
                    bitmap.close();

                    return await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
                } catch (e) {
                    const objUrl = URL.createObjectURL(blob);
                    return new Promise((resolve, reject) => {
                        const img = new Image();
                        img.onload = () => {
                            const canvas = document.createElement('canvas');
                            canvas.width = width;
                            canvas.height = height;
                            const ctx = canvas.getContext('2d');

                            if (withWhiteBg) {
                                ctx.fillStyle = '#ffffff';
                                ctx.fillRect(0, 0, width, height);
                            } else {
                                ctx.clearRect(0, 0, width, height);
                            }

                            ctx.drawImage(img, 0, 0, width, height);

                            URL.revokeObjectURL(objUrl);
                            canvas.toBlob(resolve, 'image/png');
                        };
                        img.onerror = reject;
                        img.src = objUrl;
                    });
                }
            }

            document.querySelectorAll('.js-copy-final-svg-btn').forEach(function(btn) {
                btn.addEventListener('click', async function() {
                    if (!window.finalDesignSvg) return;
                    const original = this.innerHTML;
                    this.innerHTML =
                        '<i class="fas fa-spinner fa-spin me-1"></i> جاري النسخ...';
                    this.disabled = true;

                    try {
                        await navigator.clipboard.writeText(window.finalDesignSvg);
                        this.innerHTML = '<i class="fas fa-check me-1"></i> تم نسخ SVG!';
                        this.classList.replace('btn-dark', 'btn-success');
                    } catch (err) {
                        this.innerHTML = '<i class="fas fa-times me-1"></i> فشل النسخ';
                        this.classList.replace('btn-dark', 'btn-danger');
                    }

                    this.disabled = false;
                    setTimeout(() => {
                        this.innerHTML = original;
                        this.classList.remove('btn-success', 'btn-danger');
                        this.classList.add('btn-dark');
                    }, 3500);
                });
            });
            document.querySelectorAll('.js-copy-decoration-svg-btn').forEach(function(btn) {
                btn.addEventListener('click', async function() {
                    if (!window.decorationDesignSvg) return;
                    const original = this.innerHTML;
                    this.innerHTML =
                        '<i class="fas fa-spinner fa-spin me-1"></i> جاري النسخ...';
                    this.disabled = true;

                    try {
                        await navigator.clipboard.writeText(window.decorationDesignSvg);
                        this.innerHTML = '<i class="fas fa-check me-1"></i> تم نسخ SVG!';
                        this.classList.replace('btn-dark', 'btn-success');
                    } catch (err) {
                        this.innerHTML = '<i class="fas fa-times me-1"></i> فشل النسخ';
                        this.classList.replace('btn-dark', 'btn-danger');
                    }

                    this.disabled = false;
                    setTimeout(() => {
                        this.innerHTML = original;
                        this.classList.remove('btn-success', 'btn-danger');
                        this.classList.add('btn-dark');
                    }, 3500);
                });
            });
            document.querySelectorAll('.js-download-final-svg-file-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    if (!window.finalDesignSvg) return;
                    const original = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-check me-1"></i> تم التنزيل!';
                    this.classList.replace('btn-outline-dark', 'btn-success');
                    this.disabled = true;

                    const blob = new Blob([window.finalDesignSvg], {
                        type: 'image/svg+xml;charset=utf-8'
                    });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = (this.dataset.filename || 'final_design') + '.svg';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    setTimeout(() => URL.revokeObjectURL(url), 5000);

                    this.disabled = false;
                    setTimeout(() => {
                        this.innerHTML = original;
                        this.classList.remove('btn-success');
                        this.classList.add('btn-outline-dark');
                    }, 2500);
                });
            });
        });
    </script>
    <script src="{{ asset('js/order-show.js') }}?v={{ file_exists(public_path('js/order-show.js')) ? filemtime(public_path('js/order-show.js')) : '1' }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {

            var orderId = '{{ $order->id }}';
            var TAB_KEY = 'order_active_tab_' + orderId;
            var SCROLL_KEY = 'order_scroll_y_' + orderId;
            var FAQ_KEY = 'order_open_faqs_' + orderId;

            window.saveOrderViewState = function() {
                var activeTab = document.querySelector('#orderTabs .nav-link.active');
                if (activeTab) {
                    var target = activeTab.getAttribute('data-bs-target');
                    if (target) {
                        sessionStorage.setItem(TAB_KEY, target);
                    }
                }

                sessionStorage.setItem(SCROLL_KEY, String(Math.max(0, Math.round(window.scrollY || window.pageYOffset || 0))));

                var openFaqs = Array.from(document.querySelectorAll('#bindingPreFilesFaq .collapse.show'))
                    .map(function(el) { return el.id; })
                    .filter(Boolean);
                sessionStorage.setItem(FAQ_KEY, JSON.stringify(openFaqs));
            };

            function isOrderPageForm(form) {
                return form && !form.closest('.left-side-menu, .navbar-custom');
            }

            document.addEventListener('submit', function(event) {
                if (isOrderPageForm(event.target)) {
                    window.saveOrderViewState();
                }
            });

            if (!HTMLFormElement.prototype.__orderStateWrapped) {
                var nativeFormSubmit = HTMLFormElement.prototype.submit;
                HTMLFormElement.prototype.submit = function() {
                    if (isOrderPageForm(this)) {
                        window.saveOrderViewState();
                    }
                    return nativeFormSubmit.apply(this, arguments);
                };
                HTMLFormElement.prototype.__orderStateWrapped = true;
            }

            if (typeof window.__orderPendingScrollY === 'number') {
                var pendingY = window.__orderPendingScrollY;
                var userInteracted = false;
                var markUserInteraction = function() {
                    userInteracted = true;
                };

                ['wheel', 'touchstart', 'keydown'].forEach(function(evt) {
                    window.addEventListener(evt, markUserInteraction, { once: true, passive: true });
                });

                var restoreScroll = function() {
                    try {
                        window.scrollTo({ top: pendingY, behavior: 'instant' });
                    } catch (e) {
                        window.scrollTo(0, pendingY);
                    }
                };

                restoreScroll();

                window.addEventListener('load', function() {
                    if (!userInteracted) {
                        restoreScroll();
                    }
                    if ('scrollRestoration' in history) {
                        history.scrollRestoration = 'auto';
                    }
                }, { once: true });
            }

            // ── حفظ التاب عند كل تغيير (يكفي هذا لأن الاستعادة تتم قبل الـ paint) ──
            document.querySelectorAll('#orderTabs button[data-bs-toggle="tab"]').forEach(function(btn) {
                btn.addEventListener('shown.bs.tab', function() {
                    sessionStorage.setItem(TAB_KEY, this.getAttribute('data-bs-target'));
                });
            });

            // ── URL Hash: أولوية قصوى، يحفظه أيضاً ──
            var hash = window.location.hash;
            if (hash) {
                var hashBtn = document.querySelector('#orderTabs button[data-bs-target="' + hash + '"]');
                if (hashBtn) {
                    new bootstrap.Tab(hashBtn).show();
                    sessionStorage.setItem(TAB_KEY, hash);
                    setTimeout(function() {
                        document.querySelector('.order-tabs').scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }, 300);
                }
            }

            async function svgToPngBlob(svgUrl, size = 2000, withWhiteBg = false) {
                const res = await fetch(svgUrl);
                const svgText = await res.text();
                const blob = new Blob([svgText], {
                    type: 'image/svg+xml;charset=utf-8'
                });
                const objUrl = URL.createObjectURL(blob);

                return new Promise((resolve, reject) => {
                    const img = new Image();
                    img.onload = () => {
                        const canvas = document.createElement('canvas');
                        canvas.width = size;
                        canvas.height = size;
                        const ctx = canvas.getContext('2d');

                        if (withWhiteBg) {
                            ctx.fillStyle = '#ffffff';
                            ctx.fillRect(0, 0, size, size);
                        } else {
                            ctx.clearRect(0, 0, size, size);
                        }

                        // حساب نسبة الـ SVG مع padding وبدون قطع
                        const svgEl = new DOMParser().parseFromString(svgText, 'image/svg+xml')
                            .documentElement;
                        const vbAttr = svgEl.getAttribute('viewBox');
                        const PADDING = size * 0.05; // هامش 5%
                        const drawArea = size - PADDING * 2;
                        let svgW = drawArea,
                            svgH = drawArea;

                        if (vbAttr) {
                            const parts = vbAttr.split(/[\s,]+/);
                            if (parts.length === 4) {
                                const vbW = parseFloat(parts[2]);
                                const vbH = parseFloat(parts[3]);
                                // scale to fit مع الحفاظ على النسبة — بدون قطع
                                const scale = Math.min(drawArea / vbW, drawArea / vbH);
                                svgW = vbW * scale;
                                svgH = vbH * scale;
                            }
                        }
                        const offsetX = (size - svgW) / 2;
                        const offsetY = (size - svgH) / 2;

                        ctx.drawImage(img, offsetX, offsetY, svgW, svgH);

                        URL.revokeObjectURL(objUrl);
                        canvas.toBlob(resolve, 'image/png');
                    };
                    img.onerror = reject;
                    img.src = objUrl;
                });
            }

            // ── نسخ SVG الاسم للكليبورد ──
            document.querySelectorAll('.copy-name-svg-btn').forEach(btn => {
                btn.addEventListener('click', async function() {
                    const originalHtml = this.innerHTML;
                    this.innerHTML =
                        '<i class="fas fa-spinner fa-spin me-2"></i> جاري النسخ...';
                    this.disabled = true;

                    try {
                        const response = await fetch(this.dataset.url);
                        const svgText = await response.text();
                        await navigator.clipboard.writeText(svgText);
                        this.innerHTML = '<i class="fas fa-check me-2"></i> تم النسخ!';
                        this.classList.replace('btn-dark', 'btn-success');
                    } catch (err) {
                        console.error(err);
                        this.innerHTML = '<i class="fas fa-times me-2"></i> فشل النسخ';
                        this.classList.replace('btn-dark', 'btn-danger');
                    } finally {
                        this.disabled = false;
                        setTimeout(() => {
                            this.innerHTML = originalHtml;
                            this.classList.remove('btn-success', 'btn-danger');
                            this.classList.add('btn-dark');
                        }, 3000);
                    }
                });
            });

        });
    </script>
    <script>
        function deleteOrderImage(fieldName, imageId = null, filePath = null) {
            Swal.fire({
                title: 'هل أنت متأكد؟',
                text: "سيتم حذف هذه الصورة نهائياً ولن تتمكن من التراجع!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'نعم، احذفها!',
                cancelButtonText: 'إلغاء',
                heightAuto: false,
                returnFocus: false
            }).then((result) => {
                if (result.isConfirmed) {

                    Swal.fire({
                        title: 'جاري الحذف...',
                        allowOutsideClick: false,
                        heightAuto: false,
                        returnFocus: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    fetch(`/orders/{{ $order->id }}/delete-image`, {
                            method: 'DELETE',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                field_name: fieldName,
                                image_id: imageId,
                                file_path: filePath
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'تم الحذف!',
                                    text: data.message,
                                    timer: 1500,
                                    showConfirmButton: false,
                                    heightAuto: false,
                                    returnFocus: false
                                }).then(() => {
                                    if (typeof window.saveOrderViewState === 'function') {
                                        window.saveOrderViewState();
                                    }
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire('خطأ!', data.message, 'error');
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            Swal.fire('خطأ!', 'حدث مشكلة في الاتصال بالسيرفر.', 'error');
                        });
                }
            });
        }
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const govSelect = document.getElementById('admin_gov_select');
            const citySelect = document.getElementById('admin_city_select');
            const areaSelect = document.getElementById('admin_area_select');

            // 🔴 الحل هون: عرفنا الرابط الأساسي بشكل آمن جداً
            const baseUrl = "{{ url('/') }}";

            if (govSelect && citySelect && areaSelect) {
                const currentCityId = '{{ $order->city_id }}';
                const currentAreaId = '{{ $order->area_id }}';


                function fetchCities(govId, selectedCityId = null) {
                    if (!govId) {
                        citySelect.innerHTML = '<option value="">اختر المدينة...</option>';
                        areaSelect.innerHTML = '<option value="">اختر المنطقة...</option>';
                        return;
                    }

                    fetch(`${baseUrl}/admin/cities/${govId}`)
                        .then(res => res.json())
                        .then(cities => {
                            let options = '<option value="">اختر المدينة...</option>';
                            cities.forEach(city => {
                                let selected = (selectedCityId == city.id) ? 'selected' : '';
                                options +=
                                    `<option value="${city.id}" ${selected}>${city.name_ar || city.name_en}</option>`;
                            });
                            citySelect.innerHTML = options;

                            if (selectedCityId) {
                                fetchAreas(selectedCityId, currentAreaId);
                            } else {
                                areaSelect.innerHTML = '<option value="">اختر المنطقة...</option>';
                            }
                        })
                        .catch(error => console.error('Error fetching cities:', error));
                }

                function fetchAreas(cityId, selectedAreaId = null) {
                    if (!cityId) {
                        areaSelect.innerHTML = '<option value="">اختر المنطقة...</option>';
                        return;
                    }

                    fetch(`${baseUrl}/admin/areas/${cityId}`)
                        .then(res => res.json())
                        .then(areas => {
                            let options = '<option value="">اختر المنطقة...</option>';
                            areas.forEach(area => {
                                let selected = (selectedAreaId == area.id) ? 'selected' : '';
                                options +=
                                    `<option value="${area.id}" ${selected}>${area.name_ar || area.name_en}</option>`;
                            });
                            areaSelect.innerHTML = options;
                        })
                        .catch(error => console.error('Error fetching areas:', error));
                }

                govSelect.addEventListener('change', function() {
                    fetchCities(this.value);
                });

                citySelect.addEventListener('change', function() {
                    fetchAreas(this.value);
                });

                if (govSelect.value) {
                    fetchCities(govSelect.value, currentCityId);
                }
            }
        });
        document.querySelectorAll('.copy-svg-button').forEach(btn => {
            btn.addEventListener('click', async function() {
                const svgCode = window._orderSvgPhrase;
                if (!svgCode) return;

                const original = this.innerHTML;
                this.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> جاري النسخ...';
                this.disabled = true;

                try {
                    await navigator.clipboard.writeText(svgCode);
                    this.innerHTML = '<i class="fas fa-check me-1"></i> تم! افتح Illustrator ثم Ctrl+V';
                    this.classList.replace('btn-primary', 'btn-success');
                } catch (err) {
                    console.error(err);
                    this.innerHTML = '<i class="fas fa-times me-1"></i> فشل — جرب زر التحميل';
                    this.classList.replace('btn-primary', 'btn-danger');
                } finally {
                    this.disabled = false;
                    setTimeout(() => {
                        this.innerHTML = original;
                        this.classList.remove('btn-success', 'btn-danger');
                        this.classList.add('btn-primary');
                    }, 3000);
                }
            });
        });

        document.querySelectorAll('.download-svg-phrase-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const svgCode = window._orderSvgPhrase;
                if (!svgCode) return;
                const blob = new Blob([svgCode], {
                    type: 'image/svg+xml;charset=utf-8'
                });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'book_phrase_order_{{ $order->id }}.svg';
                a.click();
                setTimeout(() => URL.revokeObjectURL(url), 3000);
            });
        });
        if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
                new bootstrap.Tooltip(el, {
                    trigger: 'hover'
                });
            });
        }

        window.copyPhoneNumber = function(btn, text, customMessage) {
            if (!text && btn) {
                text = btn.getAttribute('data-clipboard-text');
            }
            if (!text) return;

            const icon = btn ? btn.querySelector('i') : null;
            const successMsg = customMessage || (btn && btn.getAttribute('data-copy-message')) || 'تم النسخ إلى الحافظة';

            function onDone() {
                if (icon) {
                    icon.className = 'fas fa-check text-success';
                    setTimeout(() => {
                        icon.className = 'far fa-copy text-secondary';
                    }, 2000);
                }
                if (typeof toastr !== 'undefined') {
                    toastr.success(successMsg);
                } else if (typeof Swal !== 'undefined') {
                    const Toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true,
                        heightAuto: false,
                        returnFocus: false,
                    });
                    Toast.fire({
                        icon: 'success',
                        title: successMsg
                    });
                }
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(onDone).catch(() => fallback(text, onDone));
            } else {
                fallback(text, onDone);
            }

            function fallback(val, cb) {
                const ta = document.createElement('textarea');
                ta.value = val;
                ta.setAttribute('readonly', '');
                ta.style.position = 'fixed';
                ta.style.top = '0';
                ta.style.left = '-9999px';
                document.body.appendChild(ta);
                ta.focus();
                ta.select();
                try {
                    const ok = document.execCommand('copy');
                    if (ok) cb();
                } catch (e) {
                    console.error('Fallback copy failed', e);
                }
                document.body.removeChild(ta);
            }
        };

        document.querySelectorAll('.copy-text-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const text = this.getAttribute('data-clipboard-text');
                window.copyPhoneNumber(this, text);
            });
        });

        const bookTypesColorsMap = @json($bookTypes->mapWithKeys(function($bt) {
            return [$bt->id => $bt->colors->map(function($c) {
                return ['id' => $c->id, 'name_ar' => $c->name_ar];
            })];
        }));

        const typeSelectEl = document.getElementById('modal_book_type_select');
        if (typeSelectEl) {
            typeSelectEl.addEventListener('change', function() {
                const typeId = this.value;
                const colorSelect = document.getElementById('modal_book_color_select');
                if (!colorSelect) return;

                colorSelect.innerHTML = '<option value="">بدون لون / افتراضي</option>';
                const colors = bookTypesColorsMap[typeId] || [];
                colors.forEach(function(c) {
                    const opt = document.createElement('option');
                    opt.value = c.id;
                    opt.textContent = c.name_ar;
                    colorSelect.appendChild(opt);
                });
            });
        }
    </script>
    @if (session('success'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({ icon: 'success', title: 'تم!', text: '{{ session('success') }}', timer: 2000, showConfirmButton: false, heightAuto: false, returnFocus: false });
        });
    </script>
@endif

@if ($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                icon: 'error',
                title: 'خطأ في الحفظ',
                html: `{!! implode('<br>', $errors->all()) !!}`,
                heightAuto: false,
                returnFocus: false,
            });
        });
    </script>
@endif
@endsection
