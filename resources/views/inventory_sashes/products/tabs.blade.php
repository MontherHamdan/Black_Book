<nav class="product-tabs nav" role="tablist" aria-label="أقسام المنتج">
    @foreach(['details' => ['تفاصيل المنتج','text-box-outline'], 'gallery' => ['الصور والفيديوهات','image-multiple-outline'], 'reviews' => ['آراء العملاء','star-outline'], 'stages' => ['المراحل','format-list-numbered']] as $key => [$title,$icon])
        <button id="tab-{{ $key }}" class="nav-link {{ $loop->first ? 'active' : '' }}" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#{{ $key }}" aria-controls="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
            <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i> {{ $title }}
        </button>
    @endforeach
</nav>
@push('scripts')
<script>
(() => {
    const tabs = document.querySelector('.product-tabs');
    function open(id) {
        const tab = document.getElementById('tab-' + id);
        if (tab && tabs.contains(tab)) bootstrap.Tab.getOrCreateInstance(tab).show();
    }
    const errorsTab = @js($errors->hasAny(['files','files.*','remove_files.*']) ? 'gallery' : ($errors->hasAny(['rating','customer_id','comment']) ? 'reviews' : ($errors->hasAny(['recipe','steps.*','quantity_per_piece']) ? 'stages' : ($errors->any() ? 'details' : ''))));
    open(errorsTab || location.hash.slice(1) || 'details');
    window.addEventListener('hashchange', () => open(location.hash.slice(1) || 'details'));
    tabs.addEventListener('shown.bs.tab', event => {
        history.replaceState(null, '', event.target.dataset.bsTarget);
        document.querySelectorAll('.tab-pane:not(.active) video').forEach(video => video.pause());
    });
    document.addEventListener('invalid', event => {
        const pane = event.target.closest('.tab-pane');
        if (pane) open(pane.id);
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
})();
</script>
@endpush
