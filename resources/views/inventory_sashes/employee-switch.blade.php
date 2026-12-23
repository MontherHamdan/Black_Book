<dialog id="employee-switch" aria-labelledby="employee-switch-title" aria-describedby="employee-switch-notice"
    data-current="{{ $actingAsEmployee ? auth()->id() : '' }}"
    data-loading="{{ __('inventory_sashes.employee_loading') }}"
    data-empty="{{ __('inventory_sashes.employee_empty') }}"
    data-error="{{ __('inventory_sashes.employee_error') }}">
    <header>
        <h2 id="employee-switch-title">{{ $switchLabel }}</h2>
        <button class="btn-close" type="button" aria-label="{{ __('inventory_sashes.employee_close') }}"></button>
    </header>
    <p id="employee-switch-notice">{{ __('inventory_sashes.employee_notice') }}</p>
    <input type="search" autofocus autocomplete="off" placeholder="{{ __('inventory_sashes.employee_search') }}"
        aria-label="{{ __('inventory_sashes.employee_search') }}">
    <div role="status"></div>
    <form method="POST" action="{{ route('workshop.switch.store') }}">
        @csrf
        <div class="employee-list"></div>
    </form>
    <template>
        <button type="submit" name="employee_id">
            <span>
                <strong></strong>
                <bdi dir="ltr"></bdi>
                <small></small>
            </span>
            <i class="mdi mdi-login" aria-hidden="true"></i>
            <b>{{ __('inventory_sashes.employee_current') }}</b>
        </button>
    </template>
</dialog>

@push('scripts')
    <script src="{{ asset('assets/js/employee-switch.js') }}?v={{ filemtime(public_path('assets/js/employee-switch.js')) }}"></script>
@endpush
