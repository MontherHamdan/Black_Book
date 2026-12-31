<style>
  .status-overview,
  .status-card {
    container-type: inline-size;
  }
  .status-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(130px, 100%), 1fr));
    grid-auto-rows: 1fr;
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
  .status-card .card-body {
    padding: 10px;
    gap: 8px;
  }
  .status-card .icon-circle {
    flex-shrink: 0;
    width: clamp(36px, 28cqi, 50px);
    height: auto;
    aspect-ratio: 1;
  }
  .status-card .card-title {
    line-height: 1.25;
    direction: rtl;
    text-align: end;
    text-wrap: balance;
  }
  .status-card .card-count {
    font-size: clamp(19px, 15cqi, 24px);
  }

  @container (min-width: 550px) {
    .status-cards { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  }
  @container (min-width: 920px) {
    .status-cards { grid-template-columns: repeat(6, minmax(0, 1fr)); }
  }
  @container (min-width: 1574px) {
    .status-cards { grid-template-columns: repeat(12, minmax(0, 1fr)); }
  }
</style>

<div class="status-overview mt-2 mb-3">
  <div class="status-cards">
    @foreach ($statusCards as $status => $card)
        <a class="status-card text-reset text-decoration-none"
            href="{{ route('orders.index', ['status' => $status, 'from' => 'dashboard']) }}">
            <div class="card card-enhanced">
                <div class="card-body d-flex align-items-center">
                    <div class="icon-circle text-white" style="background-color: {{ $card['color'] }}">
                        <i class="mdi {{ $card['icon'] }}" style="font-size:18px;" aria-hidden="true"></i>
                    </div>
                    <div>
                        <div class="card-title mb-0">{{ $card['label'] }}</div>
                        <div class="card-count">{{ $orderStatuses[$status] ?? 0 }}</div>
                    </div>
                </div>
            </div>
        </a>
    @endforeach
  </div>
</div>
