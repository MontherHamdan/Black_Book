@php($homeUrl = route('inventory-sashes.dashboard'))
<div class="dash-toolbar">
    <nav class="dash-ranges" aria-label="{{ __('sash_dashboard.period') }}">
        @foreach(['today', 'yesterday', 'week', 'month'] as $choice)
            <a href="{{ $homeUrl }}?period={{ $choice }}" @if($period->key === $choice) aria-current="page" @endif>{{ __('sash_dashboard.'.$choice) }}</a>
        @endforeach
        @foreach(['season', 'custom'] as $choice)
            <details class="dash-picker">
                <summary @if($period->key === $choice) aria-current="page" @endif>{{ __('sash_dashboard.'.$choice) }} <i class="mdi mdi-chevron-down"></i></summary>
                <form action="{{ $homeUrl }}" method="get">
                    <input type="hidden" name="period" value="{{ $choice }}">
                    <label>{{ __('sash_dashboard.'.($choice === 'season' ? 'season_start' : 'from')) }}
                        <input type="date" name="from" min="1900-01-01" max="{{ $now->toDateString() }}" required
                            value="{{ $choice === 'season' && $period->key !== 'season' ? $now->startOfYear()->toDateString() : $period->start->toDateString() }}">
                    </label>
                    @if($choice === 'custom')
                        <label>{{ __('sash_dashboard.to') }}
                            <input type="date" name="to" min="{{ $period->start->toDateString() }}" max="{{ $now->toDateString() }}" required value="{{ $period->end->subDay()->toDateString() }}">
                        </label>
                    @endif
                    <button class="home-button" type="submit">{{ __('sash_dashboard.apply') }}</button>
                </form>
            </details>
        @endforeach
    </nav>
    <button type="button" id="dash-refresh" data-date="{{ $now->toDateString() }}" data-stale="{{ __('sash_dashboard.stale') }}"
        data-fresh="{{ __('sash_dashboard.updated') }}" title="{{ __('sash_dashboard.refresh_hint') }}" aria-label="{{ __('sash_dashboard.refresh') }}">
        <i class="mdi mdi-refresh" aria-hidden="true"></i>
        <span aria-live="polite">{{ __('sash_dashboard.updated') }}</span> <bdi>{{ $now->format('H:i') }}</bdi>
    </button>
</div>
@if($errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
