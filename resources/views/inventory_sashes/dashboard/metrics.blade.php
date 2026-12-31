@php
    $detail = fn ($name) => route('inventory-sashes.dashboard', request()->only(['period','from','to']) + ['detail' => $name]);
    $money = fn ($value) => number_format($value / 100, 2);
    $shortages = $stock->where('toProduce', '>', 0)->sortByDesc('toProduce');
    $toProduce = $shortages->sum('toProduce');
@endphp
<div class="dash-caption">
    <span><i class="mdi mdi-calendar-range"></i> <bdi dir="ltr">{{ $period->start->format('d/m/Y') }} – {{ $period->end->subDay()->format('d/m/Y') }}</bdi></span>
    <span>{{ __('sash_dashboard.previous') }} <bdi dir="ltr">{{ $period->previous->format('d/m/Y') }} – {{ $period->start->subDay()->format('d/m/Y') }}</bdi></span>
    <details id="dash-basis"><summary>{{ __('sash_dashboard.definitions') }}</summary><p>{{ __('sash_dashboard.basis') }}</p></details>
</div>
<div class="dash-kpis">
    @foreach([
        'value' => ['cash-multiple','blue'], 'paid' => ['wallet-outline','green'],
        'balance' => ['credit-card-outline','amber'], 'orders' => ['clipboard-text-outline','purple'],
        'pieces' => ['package-variant-closed','purple'], 'sent' => ['truck-delivery-outline','blue'],
        'inProduction' => ['factory','amber'], 'dispatch' => ['check-circle-outline','green'],
    ] as $key => [$icon, $tone])
        @php
            $live = in_array($key, ['inProduction','dispatch']);
            $isMoney = in_array($key, ['value','paid','balance']);
            $value = $live ? ($key === 'dispatch' ? $counts['dispatch'] : $production['inProduction']) : $sales['totals'][$key];
            $prev = $sales['previous'][$key] ?? null;
            $delta = $prev ? round(($value - $prev) * 100 / $prev, 1) : null;
            $unknown = $isMoney && $key !== 'paid' && $sales['totals']['unpriced'] && $sales['totals']['unpriced'] === $sales['totals']['orders'];
            $partial = $isMoney && $key !== 'paid' && ($sales['totals']['unpriced'] || $sales['previous']['unpriced']);
        @endphp
        <a class="card dash-kpi {{ $tone }}" href="{{ $key === 'inProduction' ? '#dash-stages' : $detail($key) }}">
            <span class="dash-symbol"><i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i></span>
            <span>{{ __('sash_dashboard.'.$key) }}</span>
            <strong><bdi>{{ $unknown ? '—' : ($isMoney ? $money($value) : number_format($value)) }}</bdi>
                @if($isMoney)<small>{{ __('sash_dashboard.currency') }}</small>@endif
            </strong>
            @if($live)
                <span class="dash-live">{{ __('sash_dashboard.live') }}</span>
            @elseif($unknown)
                <small>{{ __('sash_dashboard.no_price') }}</small>
            @else
                <small>
                    @if($delta !== null && !$partial)
                        <bdi class="dash-change {{ $delta > 0 ? 'up' : ($delta < 0 ? 'down' : '') }}">{{ $delta > 0 ? '+' : '' }}{{ $delta }}%</bdi>
                    @endif
                    {{ __('sash_dashboard.previous_value') }}
                    <bdi>{{ $isMoney ? ($key !== 'paid' && $sales['previous']['unpriced'] && $sales['previous']['unpriced'] === $sales['previous']['orders'] ? '—' : $money($prev)) : number_format($prev) }}</bdi>
                </small>
            @endif
        </a>
    @endforeach
</div>
@if($sales['totals']['unpriced'])
    <a class="dash-notice" href="{{ $detail('unpriced') }}"><i class="mdi mdi-information-outline"></i>{{ __('sash_dashboard.unpriced') }} ({{ $sales['totals']['unpriced'] }})</a>
@endif

<div class="dash-pair wide">
    <section class="card dash-panel dash-trend">
        <div class="home-heading">
            <h2>{{ __('sash_dashboard.trend') }}</h2>
            <div class="dash-tabs">
                @foreach(['value' => 'amount', 'orders' => 'count', 'pieces' => 'units'] as $metric => $label)
                    <button type="button" data-metric="{{ $metric }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __('sash_dashboard.'.$label) }}</button>
                @endforeach
            </div>
        </div>
        <div class="dash-legend">
            <span>{{ __('sash_dashboard.current') }}</span>
            <span>{{ __('sash_dashboard.previous') }}</span>
        </div>
        <div class="dash-plot" data-points="{{ json_encode($sales['points']) }}" data-money="{{ __('sash_dashboard.currency') }}" dir="ltr">
            @unless($sales['totals']['orders'] || $sales['previous']['orders'])<p class="dash-empty">{{ __('sash_dashboard.no_data') }}</p>@endunless
        </div>
        <div class="dash-chart-info" aria-live="polite"></div>
        @foreach($sales['peaks'] as $metric => $peak)
            <template data-peak="{{ $metric }}">
                <i class="mdi mdi-trending-up"></i>
                {{ __('sash_dashboard.'.($sales['hourly'] ? 'peak_hour' : 'peak')) }}
                <bdi>{{ $peak['label'] }}</bdi>
                <strong>{{ $metric === 'value' ? $money($peak['value']).' '.__('sash_dashboard.currency') : number_format($peak['value']).' '.__('sash_dashboard.'.$metric) }}</strong>
            </template>
        @endforeach
    </section>
    <section class="card dash-panel">
        <div class="home-heading">
            <h2>{{ __('sash_dashboard.open') }}</h2><span class="dash-live">{{ __('sash_dashboard.live') }}</span>
        </div>
        @php
            $palette = ['preparing'=>'#529ff1','collect'=>'#8978db','dispatch'=>'#13b982','group'=>'#f1b248','postponed'=>'#93a1b0'];
            $segments = [];
            $offset = 0;
            foreach ($palette as $key => $color) {
                $percent = $states->sum() ? 100 * $states->get($key, 0) / $states->sum() : 0;
                $segments[] = $color.' '.$offset.'% '.($offset + $percent).'%';
                $offset += $percent;
            }
        @endphp
        <div class="dash-ring" @if($states->sum()) style="background:conic-gradient({{ implode(', ', $segments) }})" @endif>
            <strong>{{ number_format($states->sum()) }}</strong>
        </div>
        <div class="dash-states">
            @foreach($palette as $key => $color)
                <a href="{{ $detail($key) }}" style="--dot:{{ $color }}">
                    {{ $key === 'postponed' ? __('sash_dashboard.postponed') : __('workshop.progress.'.$key) }}
                    <b>{{ number_format($states->get($key, 0)) }}</b>
                </a>
            @endforeach
        </div>
    </section>
</div>

@include('inventory_sashes.dashboard.operations')
<div class="dash-pair">
    @foreach(['products' => 'best_products', 'colors' => 'best_colors'] as $key => $label)
        <section class="card dash-panel">
            <div class="home-heading"><h2>{{ __('sash_dashboard.'.$label) }}</h2><small>{{ __('sash_dashboard.units') }}</small></div>
            @forelse($sales[$key] as $item)
                <div class="dash-rank">
                    @if($key === 'products')
                        <a href="{{ route('workshop.orders', $period->dates() + ['product_id'=>$item->id]) }}">{{ $item->name }}</a>
                    @else
                        <span><i style="--swatch:{{ preg_match('/^#[0-9a-f]{6}$/iD', $item->hex) ? $item->hex : 'transparent' }}"></i>{{ $item->name }}</span>
                    @endif
                    <progress max="{{ $sales[$key]->first()->qty }}" value="{{ $item->qty }}" aria-label="{{ $item->name }}"></progress>
                    <b>{{ number_format($item->qty) }}</b>
                </div>
            @empty
                <p class="dash-empty">{{ __('sash_dashboard.no_data') }}</p>
            @endforelse
        </section>
    @endforeach
</div>
@include('inventory_sashes.dashboard.staff')
