$(function () {
    const form = document.getElementById('discount-filters');
    const codes = form.dataset.list === 'codes';
    const table = document.getElementById('responsive-datatable');
    let filters = new FormData(form);

    $.fn.dataTable.ext.search.push(function (settings, data, index) {
        if (settings.nTable !== table) return true;
        const row = settings.aoData[index].nTr.dataset;
        if (!codes) {
            const count = filters.get('count');
            return !count || (row.min !== '' && +count >= +row.min && (!row.max || +count <= +row.max));
        }
        for (const [name, value] of filters) {
            if (value && row[name] !== value) return false;
        }
        return true;
    });

    const grid = $(table).DataTable({
        order: [],
        autoWidth: false,
        responsive: {details: {renderer: $.fn.dataTable.Responsive.renderer.listHiddenNodes()}},
        columnDefs: [
            {targets: -1, orderable: false, searchable: false, responsivePriority: 1},
            {targets: codes ? 2 : 1, responsivePriority: 2},
            {targets: codes ? 6 : 3, responsivePriority: 3},
            {targets: 4, responsivePriority: 4},
            {targets: codes ? 7 : 2, responsivePriority: 5},
        ],
        language: {
            search: 'بحث',
            searchPlaceholder: codes ? 'الكود أو الاسم أو الهاتف' : 'اسم الخطة أو الميزة',
            lengthMenu: 'عرض _MENU_',
            info: 'عرض _START_ إلى _END_ من _TOTAL_',
            infoFiltered: 'من أصل _MAX_',
            infoEmpty: 'لا توجد نتائج',
            zeroRecords: 'لا توجد نتائج مطابقة. جرّب مسح الفلاتر.',
            emptyTable: codes ? 'لا توجد أكواد خصم حاليًا.' : 'لا توجد خطط خصم حاليًا.',
            paginate: {next: 'التالي', previous: 'السابق'},
        },
    });

    function applyFilters() {
        filters = new FormData(form);
        grid.draw();
    }

    form.addEventListener('submit', event => event.preventDefault());
    form.addEventListener(codes ? 'change' : 'input', applyFilters);
    form.querySelector('button').addEventListener('click', () => {
        form.reset();
        grid.search('');
        applyFilters();
    });
});
