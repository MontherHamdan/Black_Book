<section class="card dash-panel" id="dash-stages">
    <div class="home-heading">
        <h2>{{ __('sash_dashboard.load') }}</h2>
        <a href="{{ route('workshop.production') }}">{{ __('workshop.production') }}<i class="mdi mdi-chevron-left home-arrow"></i></a>
    </div>
    <div class="dash-scroll">
        <table class="dash-table">
            <thead><tr>
                @foreach(['stage','waiting','working','help','review','today_done','done'] as $key)
                    <th scope="col">{{ __('sash_dashboard.'.$key) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
            @foreach($production['stages'] as $id => $stage)
                <tr>
                    <th scope="row">
                        <a href="{{ route('workshop.staff', ['department' => 'stage-'.$id]) }}">{{ $stage['name'] }}
                            @if($stage['load'] && $stage['load'] === $production['maxLoad'])
                                <span class="dash-badge">{{ __('sash_dashboard.busiest') }}</span>
                            @endif
                        </a>
                        <progress value="{{ $stage['load'] }}" max="{{ max(1, $production['maxLoad']) }}" aria-label="{{ $stage['name'] }}"></progress>
                    </th>
                    @foreach(['waiting','working','help','review','today','approved'] as $key)
                        <td>{{ number_format($stage[$key]) }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="dash-note">{{ __('sash_dashboard.'.($production['stages'] ? 'load_hint' : 'empty_stage')) }}</p>
</section>
<div class="dash-pair">
    <section class="card dash-panel">
        <div class="home-heading">
            <h2>{{ __('sash_dashboard.stock') }}</h2>
            <a href="{{ route('workshop.inventory') }}">{{ __('sash_dashboard.all') }} <i class="mdi mdi-chevron-left home-arrow"></i></a>
        </div>
        <div class="dash-stock">
            @foreach(['free'=>$stock->sum('free'), 'held'=>$stock->sum('held'), 'producing'=>$production['inProduction'],
                'gross'=>$counts['missing'], 'stock_work'=>$counts['missing']-$toProduce, 'need'=>$toProduce] as $key => $qty)
                <div><strong>{{ number_format($qty) }}</strong>{{ __('sash_dashboard.'.$key) }}</div>
            @endforeach
        </div>
        @if($toProduce)
            <h3>{{ __('sash_dashboard.short_list') }}</h3>
            <div class="dash-shortages">
                @foreach($shortages as $shortage)
                    <a href="{{ route('workshop.production') }}#needs"><span>{{ $shortage['label'] }}</span><b>{{ $shortage['toProduce'] }}</b></a>
                @endforeach
            </div>
        @else
            <p class="dash-note">{{ __('sash_dashboard.covered') }}</p>
        @endif
    </section>
    <section class="card dash-panel">
        <div class="home-heading"><h2>{{ __('sash_dashboard.alerts') }}</h2><span class="dash-live">{{ __('sash_dashboard.live') }}</span></div>
        <div class="dash-alerts">
            @foreach([
                ['clock-alert-outline', 'red', __('sash_dashboard.late'), $late, $detail('late')],
                ['package-variant', 'red', __('sash_dashboard.net'), $toProduce, route('workshop.production').'#needs'],
                ['help-circle-outline', 'amber', __('workshop.help'), $counts['help'], route('workshop.index', ['view'=>'help'])],
                ['clipboard-check-outline', 'amber', __('workshop.approvals'), $counts['approvals'], route('workshop.index', ['view'=>'approvals'])],
                ['account-group-outline', 'purple', __('sash_dashboard.unassigned'), $counts['unassigned'], route('workshop.index', ['view'=>'unassigned'])],
                ['layers-outline', 'blue', __('sash_dashboard.collect'), $states->get('collect', 0), $detail('collect')],
                ['truck-delivery-outline', 'green', __('workshop.dispatch'), $counts['dispatch'], route('workshop.orders', ['status'=>'dispatch'])],
            ] as [$icon, $tone, $heading, $qty, $url])
                <a href="{{ $url }}" class="{{ $tone }}"><i class="mdi mdi-{{ $icon }}"></i>{{ $heading }}<b>{{ number_format($qty) }}</b><i class="mdi mdi-chevron-left home-arrow"></i></a>
            @endforeach
        </div>
    </section>
</div>
