@push('styles')
<style>
    /* The admin theme pins open menus below their parent. Popper positions these against the viewport. */
    #catalog-table .dropdown-menu.show {
        inset: 0 auto auto 0 !important;
        animation: none;
    }
</style>
@endpush
<div dir="rtl" class="card shadow-sm border-0 mt-3 text-end">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center p-3 border-bottom">
        <h4 class="mb-0 text-primary fw-bold"><i class="mdi {{ $icon }}" aria-hidden="true"></i> {{ $title }}</h4>
        <a class="btn btn-success shadow-sm rounded-pill px-3" href="{{ $createUrl }}"><i class="mdi mdi-plus-circle"></i> {{ $createLabel }}</a>
    </div>
    <div class="card-body">
        @include('inventory_sashes.validation')
        <div class="table-responsive">
            <table id="catalog-table" class="table table-hover table-bordered align-middle text-center w-100">
                <thead class="table-light"><tr>
                    @foreach($columns as $column)<th scope="col">{{ $column }}</th>@endforeach
                    <th scope="col">الإجراءات</th>
                </tr></thead>
                <tbody>{{ $slot }}</tbody>
            </table>
        </div>
    </div>
</div>
@push('scripts')
<script src="{{ asset('assets/libs/datatables.net/js/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('assets/libs/datatables.net-bs5/js/dataTables.bootstrap5.min.js') }}"></script>
<script>
    document.querySelectorAll('#catalog-table [data-bs-toggle="dropdown"]').forEach(button => {
        new bootstrap.Dropdown(button, {
            popperConfig: config => ({
                ...config, strategy: 'fixed',
                modifiers: [...config.modifiers, { name: 'computeStyles', options: { adaptive: false } }]
            })
        });
    });
    $('#catalog-table').DataTable({
        order: [],
        columnDefs: [{ targets: -1, searchable: false, orderable: false }],
        language: {
            emptyTable: 'لا توجد سجلات بعد', zeroRecords: 'لا توجد نتائج مطابقة',
            search: 'بحث', lengthMenu: 'عرض _MENU_', info: 'عرض _START_ إلى _END_ من _TOTAL_',
            infoEmpty: '0 سجلات', infoFiltered: '(من أصل _MAX_)',
            paginate: { previous: 'السابق', next: 'التالي' }
        }
    });
</script>
@endpush
