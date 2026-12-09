<style>
  .status-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 10px;
  }
  .status-card .card {
    height: 100%;
    margin-bottom: 0;
  }
  .status-card:focus-visible {
    border-radius: 12px;
    outline: 2px solid var(--bs-primary);
    outline-offset: 3px;
  }
  .status-card .icon-circle {
    flex-shrink: 0;
  }
  .status-card .card-title {
    line-height: 1.25;
  }

  .status-icon-delivery { background-color: #0f766e; }
  .status-icon-returned { background-color: #fd7e14; }
  .status-icon-canceled { background-color: #800000; }

  @media (max-width: 992px) {
    .status-cards {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }

  @media (max-width: 576px) {
    .status-cards {
      grid-template-columns: minmax(0, 1fr);
    }
  }
</style>

@php
    $statusCards = [
        'new_order' => ['طلب جديد', 'mdi-new-box', 'bg-primary'],
        'Pending' => ['تم التصميم', 'mdi-clock-outline', 'bg-warning'],
        'needs_modification' => ['يوجد تعديل', 'mdi-alert-decagram', 'bg-danger'],
        'Completed' => ['تم الاعتماد', 'mdi-check-circle-outline', 'bg-info'],
        'Printed' => ['تمت الطباعة', 'mdi-printer', 'bg-secondary'],
        'preparing' => ['قيد التجهيز', 'mdi-cog-outline', 'bg-purple'],
        'out_for_delivery' => ['خرج للتوصيل', 'mdi-truck-delivery-outline', 'status-icon-delivery'],
        'Received' => ['تم التسليم', 'mdi-package-variant-closed', 'bg-success'],
        'returned' => ['مرتجع', 'mdi-keyboard-return', 'status-icon-returned'],
        'Canceled' => ['رفض الاستلام', 'mdi-cancel', 'status-icon-canceled'],
    ];
@endphp

<div class="status-cards mt-2 mb-3">
    @foreach ($statusCards as $status => [$label, $icon, $color])
        <a class="status-card text-reset text-decoration-none"
            href="{{ route('orders.index', ['status' => $status, 'from' => 'dashboard']) }}">
            <div class="card card-enhanced">
                <div class="card-body d-flex align-items-center p-2">
                    <div class="icon-circle {{ $color }} text-white me-2">
                        <i class="mdi {{ $icon }}" style="font-size:18px;" aria-hidden="true"></i>
                    </div>
                    <div>
                        <div class="card-title mb-0">{{ $label }}</div>
                        <div class="card-count">{{ $orderStatuses[$status] ?? 0 }}</div>
                    </div>
                </div>
            </div>
        </a>
    @endforeach
</div>
