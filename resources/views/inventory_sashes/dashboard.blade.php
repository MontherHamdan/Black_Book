@extends('inventory_sashes.layout')

@section('page_title', 'المخزون والأوشحة')

@section('content')
    <style>
        .is-hero-card {
            background: linear-gradient(135deg, #0f766e 0%, #0d9488 55%, #14b8a6 100%);
            border: none;
            border-radius: 18px;
            color: #ffffff;
            box-shadow: 0 14px 30px rgba(13, 148, 136, 0.22);
        }

        .is-stat-card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .is-stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
        }

        .is-icon-box {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
    </style>

    <div dir="rtl" style="font-family: 'Cairo', sans-serif; text-align: right;">
        <div class="card is-hero-card mb-4">
            <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <span class="badge bg-white text-dark bg-opacity-75 rounded-pill px-3 py-1 mb-2 fw-bold">
                        مساحة العمل المستقلة
                    </span>
                    <h2 class="text-white fw-bold mb-1">لوحة تحكم المخزون والأوشحة</h2>
                    <p class="text-white-50 mb-0">
                        نقطة الانطلاق لإدارة المخزون، الأوشحة، منتجات التخرج ومراحل الإنتاج بشكل منفصل عن الدفاتر.
                    </p>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('workspace.select') }}" class="btn btn-light fw-bold rounded-pill px-3">
                        <i class="mdi mdi-arrow-right me-1"></i>
                        رجوع لاختيار اللوحة
                    </a>
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-light fw-bold rounded-pill px-3">
                        <i class="mdi mdi-book-open-page-variant-outline me-1"></i>
                        لوحة تحكم الدفاتر
                    </a>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            @php
                $summaryCards = [
                    ['title' => 'أصناف المخزون', 'icon' => 'mdi-warehouse', 'bg' => 'rgba(13, 148, 136, 0.12)', 'color' => '#0d9488'],
                    ['title' => 'الأوشحة والمنتجات', 'icon' => 'mdi-school-outline', 'bg' => 'rgba(79, 70, 229, 0.12)', 'color' => '#4f46e5'],
                    ['title' => 'طلبات قيد الإنتاج', 'icon' => 'mdi-cog-outline', 'bg' => 'rgba(245, 158, 11, 0.14)', 'color' => '#d97706'],
                    ['title' => 'تنبيهات المخزون', 'icon' => 'mdi-alert-circle-outline', 'bg' => 'rgba(239, 68, 68, 0.12)', 'color' => '#dc2626'],
                ];
            @endphp

            @foreach ($summaryCards as $card)
                <div class="col-md-6 col-xl-3">
                    <div class="card is-stat-card h-100 bg-white mb-0">
                        <div class="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div class="text-muted small fw-semibold mb-1">{{ $card['title'] }}</div>
                                <div class="fs-4 fw-bold text-dark">0</div>
                                <span class="badge bg-light text-muted mt-1">قيد التجهيز</span>
                            </div>
                            <div class="is-icon-box" style="background: {{ $card['bg'] }}; color: {{ $card['color'] }};">
                                <i class="mdi {{ $card['icon'] }}"></i>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="row g-3">
<<<<<<< Updated upstream
            @php
                $modules = [
                    [
                        'title' => 'إدارة المخزون والمستودع',
                        'desc' => 'متابعة الأرصدة المتوفرة، الحجوزات، وحركات الإضافة والصرف.',
                        'icon' => 'mdi-package-variant-closed',
                    ],
                    [
                        'title' => 'الأوشحة ومنتجات التخرج',
                        'desc' => 'تعريف الأوشحة، الأرواب، القبعات، المقاسات، والألوان والنماذج.',
                        'icon' => 'mdi-tshirt-crew-outline',
                    ],
                    [
                        'title' => 'مراحل وخطوط الإنتاج',
                        'desc' => 'تنظيم مراحل القص، التطريز، التجهيز، ومراقبة السعة اليومية.',
                        'icon' => 'mdi-chart-timeline-variant',
                    ],
                ];
            @endphp

            @foreach ($modules as $module)
                <div class="col-lg-4">
                    <div class="card is-stat-card h-100 bg-white mb-0">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <div class="is-icon-box" style="background: rgba(13, 148, 136, 0.1); color: #0d9488;">
                                    <i class="mdi {{ $module['icon'] }}"></i>
                                </div>
                                <span class="badge bg-soft-secondary text-secondary rounded-pill px-3 py-1">قريباً</span>
                            </div>
                            <h5 class="fw-bold text-dark mb-2">{{ $module['title'] }}</h5>
                            <p class="text-muted mb-0" style="line-height: 1.7;">{{ $module['desc'] }}</p>
                        </div>
                    </div>
=======
            @foreach ([
                ['stock.index', 'المخزون', 'mdi-warehouse'],
                ['products.index', 'الأوشحة ومنتجات التخرج', 'mdi-school-outline'],
                ['bundles.index', 'البكجات', 'mdi-package-variant'],
                ['stages.index', 'مراحل الإنتاج وموظفوها', 'mdi-format-list-numbered'],
            ] as [$route, $label, $icon])
                <div class="col-sm-6 col-lg-3">
                    <a class="card is-stat-card card-body h-100 d-flex flex-row align-items-center gap-3" href="{{ route('inventory-sashes.'.$route) }}">
                        <i class="mdi {{ $icon }} fs-2 text-success"></i>
                        <span class="h5 mb-0">{{ $label }}</span>
                    </a>
>>>>>>> Stashed changes
                </div>
            @endforeach
        </div>
    </div>
@endsection
