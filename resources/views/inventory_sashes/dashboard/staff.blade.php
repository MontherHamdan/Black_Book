<section class="card dash-panel">
    <div class="home-heading">
        <h2>{{ __('sash_dashboard.staff') }}</h2>
        <select id="dash-stage" aria-label="{{ __('sash_dashboard.pick_stage') }}">
            <option value="">{{ __('sash_dashboard.all_stages') }}</option>
            @foreach($production['stages'] as $id => $stage)
                <option value="{{ $id }}">{{ $stage['name'] }}</option>
            @endforeach
        </select>
    </div>
    <div class="dash-scroll dash-staff">
        <table class="dash-table">
            <thead><tr>
                @foreach(['worker','done','working','review','rejected','pay'] as $key)
                    <th scope="col">{{ __('sash_dashboard.'.$key) }}
                        @if($key === 'pay')<bdi>{{ $production['month']->format('m/Y') }}</bdi>@endif
                    </th>
                @endforeach
            </tr></thead>
            <tbody>
            @foreach($production['staff'] as $person)
                <tr data-stages="{{ json_encode($person->stages) }}">
                    <th scope="row"><a href="{{ route('workshop.staff', ['user'=>$person->id]) }}">{{ $person->name }}</a></th>
                    @foreach(['approved','working','pending','rejected'] as $key)
                        <td data-stat="{{ $key }}" data-total="{{ $person->$key }}">{{ number_format($person->$key) }}</td>
                    @endforeach
                    <td><a href="{{ route('workshop.statement', ['user'=>$person->id, 'month'=>$production['month']->format('Y-m')]) }}">
                        <bdi>{{ \App\Services\InventorySashes\WorkshopPay::money($person->pay) }}</bdi> {{ __('sash_dashboard.currency') }}
                    </a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="dash-empty" @if($production['staff']->isNotEmpty()) hidden @endif>{{ __('sash_dashboard.no_staff') }}</p>
    </div>
    <p class="dash-note">{{ __('sash_dashboard.staff_note') }}</p>
</section>
