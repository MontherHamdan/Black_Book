    const productType = document.getElementById('product-type');
    const optionsEditor = document.getElementById('wear-options');
    const groups = document.getElementById('option-groups');
    const nextKey = (parent, key) => Math.max(-1, ...Array.from(parent.children, row => Number(row.dataset[key]))) + 1;
    let nextGroup = nextKey(groups, 'group');

    function updateQuestionOptions() {
        const wear = productType.value === 'graduation_wear';
        optionsEditor.hidden = !wear;
        document.querySelectorAll('[data-wear-fields]').forEach(field => field.hidden = field.disabled = !wear);
        const choices = [];
        for (const group of groups.children) {
            const name = group.querySelector('[data-group-name]').value;
            const colors = group.querySelector('[data-display]').value === 'swatch';
            const values = group.querySelector('[data-values]');
            for (const value of values.children) {
                value.querySelector('[data-swatch]').hidden = !colors;
                value.querySelector('[data-remove-value]').disabled = values.children.length === 1;
                const label = value.querySelector('[data-value-name]').value;
                choices.push([name + ' · ' + label, value.dataset.optionRef]);
            }
        }
        optionsEditor.querySelector('[data-item-count]').textContent = groups.children.length;
        document.querySelectorAll('[data-answer-type]').forEach(type => {
            const row = type.closest('[data-question-row]');
            type.querySelector('[value="number"]').disabled = !wear;
            row.querySelector('[data-suggestions]').hidden = !['text', 'both'].includes(type.value);
            row.querySelector('[data-placement]').hidden = type.value !== 'text';
            const select = row.querySelector('[data-condition]');
            const selected = select.dataset.ref;
            select.replaceChildren(select.options[0], ...choices.map(([label, ref]) => new Option(label, ref)));
            if (selected && !choices.some(([, ref]) => ref === selected)) {
                select.add(new Option(@json(__('inventory_sashes.invalid_condition')), selected));
            }
            select.value = selected;
        });
    }

    function optionRow(template, group, value) {
        const row = document.getElementById(template).content.firstElementChild.cloneNode(true);
        const replace = text => text.replaceAll('__group__', group).replaceAll('__value__', value);
        row.querySelectorAll('[name]').forEach(input => input.name = replace(input.name));
        const choice = row.matches('[data-value]') ? row : row.querySelector('[data-value]');
        choice.dataset.optionRef = replace(choice.dataset.optionRef);
        choice.dataset.value = replace(choice.dataset.value);
        row.querySelectorAll('[data-image-field]').forEach(initImageField);
        return row;
    }

    optionsEditor.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const group = button.closest('[data-group]');
        if (button.hasAttribute('data-add-group')) {
            const row = optionRow('option-group-template', nextGroup, 0);
            row.dataset.group = nextGroup++;
            groups.append(row);
            row.querySelector('[data-group-name]').focus();
        } else if (button.hasAttribute('data-add-value')) {
            const values = group.querySelector('[data-values]');
            const key = Number(values.dataset.next ?? nextKey(values, 'value'));
            values.dataset.next = key + 1;
            const row = optionRow('option-value-template', group.dataset.group, key);
            values.append(row);
            row.querySelector('[data-value-name]').focus();
        } else if (button.hasAttribute('data-remove-group')) {
            group.remove();
        } else if (button.hasAttribute('data-remove-value')) {
            button.closest('[data-value]').remove();
        }
        updateQuestionOptions();
    });
    document.getElementById('product-form').addEventListener('change', ({target}) => {
        if (target.matches('[data-default]') && target.checked) {
            target.closest('[data-group]').querySelectorAll('[data-default]').forEach(box => box.checked = box === target);
        }
        if (target.matches('[data-condition]')) target.dataset.ref = target.value;
        if (target.matches('#product-type, [data-answer-type], [data-display], [data-group-name], [data-value-name]')) {
            updateQuestionOptions();
        }
    });
    updateQuestionOptions();
