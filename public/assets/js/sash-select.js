const SashSelect = {
    init(root) {
        root.querySelectorAll('select[data-search-select]').forEach(select => {
            const field = $(select);
            if (field.hasClass('select2-hidden-accessible')) return;
            const options = {
                dir: document.documentElement.dir,
                width: '100%',
                placeholder: select.dataset.searchSelect,
                minimumResultsForSearch: 0,
                closeOnSelect: !select.multiple,
                language: { noResults: () => document.body.dataset.sashNoResults }
            };
            if (select.id === 'stage-users') {
                options.matcher = (params, entry) => {
                    const term = (params.term || '').trim().toLocaleLowerCase();
                    const searchable = entry.text + ' ' + (entry.element?.dataset.email || '');
                    return searchable.toLocaleLowerCase().includes(term) ? entry : null;
                };
                options.templateResult = entry => {
                    if (!entry.element) return entry.text;
                    const result = $('<span>', { class: 'stage-member-option' });
                    $('<strong>').text(entry.text).appendTo(result);
                    $('<small>').text(entry.element.dataset.email).appendTo(result);
                    return result;
                };
            }
            field.select2(options);
            if (select.id === 'stage-users') {
                const count = document.getElementById('team-count');
                const updateTeam = () => {
                    count.textContent = count.dataset.label.replace(':count', select.selectedOptions.length);
                    const input = field.next().find('.select2-search__field');
                    input.attr({ placeholder: select.dataset.searchSelect, 'aria-label': select.dataset.searchSelect, 'aria-describedby': 'team-hint' });
                };
                field.on('change.sash', updateTeam);
                updateTeam();
            }
            field.on('select2:open.sash', () => {
                // Select2 attaches the dropdown to the document after emitting its open event.
                setTimeout(() => {
                    if (!field.next().hasClass('select2-container--open')) return;
                    const search = document.querySelector('.select2-container--open .select2-search__field');
                    if (search) {
                        search.placeholder = select.dataset.searchSelect;
                        search.setAttribute('aria-label', select.dataset.searchSelect);
                        search.focus();
                        // After Escape, Select2 can ignore the next paste until it sees a keystroke.
                        if (select.dataset.field === 'product_id' && !search.value) {
                            search.dispatchEvent(new Event('input'));
                        }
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
