const SashSelect = {
    init(root) {
        root.querySelectorAll('select[data-search-select]').forEach(select => {
            const field = $(select);
            if (field.hasClass('select2-hidden-accessible')) return;
            field.select2({
                dir: 'rtl',
                width: '100%',
                placeholder: select.dataset.searchSelect,
                minimumResultsForSearch: 0,
                closeOnSelect: !select.multiple,
                language: { noResults: () => 'لا توجد نتائج مطابقة' }
            });
            field.on('select2:open.sash', () => {
                // Select2 attaches the dropdown to the document after emitting its open event.
                setTimeout(() => {
                    if (!field.next().hasClass('select2-container--open')) return;
                    const search = document.querySelector('.select2-container--open .select2-search__field');
                    if (search) {
                        search.placeholder = select.dataset.searchSelect;
                        search.setAttribute('aria-label', select.dataset.searchSelect);
                        search.focus();
                    }
                }, 0);
            });
        });
    },

    destroy(root) {
        $(root).find('select.select2-hidden-accessible').off('.sash').select2('destroy');
    }
};

SashSelect.init(document);
