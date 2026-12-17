<div class="fields">
    <label>مكان التسليم
        <select name="delivery_target" id="delivery-target">
            <option value="home">عنوان الزبون</option>
            <option value="group" @selected(old('delivery_target')==='group')>عنوان المجموعة من الكود</option>
        </select>
    </label>
    <label data-destination>المحافظة<select name="governorate_id" required></select></label>
    <label data-destination>المدينة<select name="city_id" required></select></label>
    <label data-destination>الحي<select name="area_id" required></select></label>
    <label data-destination>تفاصيل العنوان<input name="address" maxlength="250" value="{{ old('address') }}"></label>
</div>
<script>
(() => {
    const target = document.getElementById('delivery-target');
    const fields = [...target.form.querySelectorAll('[data-destination] select')];
    const paths = ['governorates','cities','areas'];
    const original = @json([old('governorate_id'),old('city_id'),old('area_id')]);
    let version = 0;
    async function load(level, restore = false) {
        const current = ++version;
        for (const field of fields.slice(level)) field.replaceChildren(new Option('اختر',''));
        if (level && !fields[level-1].value) return;
        const field = fields[level];
        try {
            const response = await fetch('/api/v1/locations/' + paths[level] + (level ? '/' + fields[level-1].value : ''));
            const { data } = await response.json();
            if (current !== version) return;
            for (const item of data) field.add(new Option(item.name_ar || item.name_en, item.id));
            if (restore && original[level]) {
                field.value = original[level];
                if (level < 2) load(level+1,true);
            }
        } catch {
            if (current === version) field.replaceChildren(new Option('تعذّر التحميل، حدّث الصفحة',''));
        }
    }
    function toggle() {
        const grouped = target.value === 'group';
        for (const label of target.form.querySelectorAll('[data-destination]')) {
            label.hidden = grouped;
            label.querySelector('select,input').disabled = grouped;
        }
        if (!grouped && !fields[0].length) load(0,true);
    }
    fields[0].onchange = () => load(1);
    fields[1].onchange = () => load(2);
    target.onchange = toggle;
    toggle();
})();
</script>
