<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('discount_code').form;
    const fields = form.elements;
    const cities = {{ Illuminate\Support\Js::from($cities->map->only(['id', 'governorate_id', 'name_ar', 'name_en'])) }};
    const areas = {{ Illuminate\Support\Js::from($areas->map->only(['id', 'city_id', 'name_ar', 'name_en'])) }};

    function fill(select, items, placeholder, selected) {
        const prompt = new Option(placeholder, '', true, true);
        prompt.disabled = true;
        select.replaceChildren(prompt);
        for (const item of items) {
            select.add(new Option(item.name_ar || item.name_en, item.id, false, String(item.id) === String(selected)));
        }
    }

    function fillAreas(selected) {
        fill(fields.area_id, areas.filter(area => area.city_id == fields.city_id.value), 'Select Area', selected);
    }

    function fillCities(city, area) {
        fill(fields.city_id, cities.filter(item => item.governorate_id == fields.governorate_id.value), 'Select City', city);
        fillAreas(area);
    }

    function toggleFields() {
        const group = fields.is_group.value === '1';
        const campus = fields.delivery_target.value === 'university';
        for (const [selector, visible] of [
            ['.individual-fields', !group], ['.group-fields', group],
            ['.delivery-uni-fields', group && campus], ['.delivery-home-fields', group && !campus],
        ]) {
            form.querySelectorAll(selector).forEach(section => {
                section.style.display = visible ? '' : 'none';
                section.querySelectorAll('input,select').forEach(field => field.disabled = !visible);
            });
        }
        fields.city_id.disabled = !group || campus || !fields.governorate_id.value;
        fields.area_id.disabled = fields.city_id.disabled || !fields.city_id.value;
        for (const key of ['discount_value', 'discount_type', 'plan_id', 'user_phone_number',
            'university_id', 'governorate_id', 'city_id', 'area_id']) {
            fields[key].required = !fields[key].disabled;
        }
    }

    fillCities({{ Illuminate\Support\Js::from(old('city_id', $discountCode->city_id ?? null)) }},
        {{ Illuminate\Support\Js::from(old('area_id', $discountCode->area_id ?? null)) }});
    toggleFields();
    form.addEventListener('change', event => {
        if (event.target === fields.governorate_id) fillCities();
        if (event.target === fields.city_id) fillAreas();
        if (['governorate_id', 'city_id', 'is_group', 'delivery_target'].includes(event.target.name)) toggleFields();
    });
});
</script>
