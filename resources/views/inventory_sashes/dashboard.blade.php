@extends('inventory_sashes.layout')

@section('page_title', __('inventory_sashes.workspace'))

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

    <div class="sash-text-start">
        <div class="card is-hero-card mb-4">
            <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <span class="badge bg-white text-dark bg-opacity-75 rounded-pill px-3 py-1 mb-2 fw-bold">
                        {{ __('inventory_sashes.workspace_badge') }}
                    </span>
                    <h2 class="text-white fw-bold mb-1">{{ __('inventory_sashes.dashboard') }}</h2>
                    <p class="text-white-50 mb-0">
                        {{ __('inventory_sashes.dashboard_description') }}
                    </p>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('workspace.select') }}" class="btn btn-light fw-bold rounded-pill px-3">
                        <i class="mdi {{ app()->isLocale('ar') ? 'mdi-arrow-right' : 'mdi-arrow-left' }} me-1"></i>
                        {{ __('inventory_sashes.back_to_workspace') }}
                    </a>
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-light fw-bold rounded-pill px-3">
                        <i class="mdi mdi-book-open-page-variant-outline me-1"></i>
                        {{ __('inventory_sashes.notebooks_dashboard') }}
                    </a>
                </div>
            </div>
        </div>

        <div class="row g-3">
            @foreach ([
                ['stock.index', __('inventory_sashes.stock'), 'mdi-warehouse'],
                ['products.index', __('inventory_sashes.products'), 'mdi-school-outline'],
                ['bundles.index', __('inventory_sashes.bundles'), 'mdi-package-variant'],
                ['stages.index', __('inventory_sashes.stages_and_staff'), 'mdi-format-list-numbered'],
            ] as [$route, $label, $icon])
                <div class="col-sm-6 col-lg-3">
                    <a class="card is-stat-card card-body h-100 d-flex flex-row align-items-center gap-3" href="{{ route('inventory-sashes.'.$route) }}">
                        <i class="mdi {{ $icon }} fs-2 text-success"></i>
                        <span class="h5 mb-0">{{ $label }}</span>
                    </a>
                </div>
            @endforeach
        </div>
    </div>
@endsection
