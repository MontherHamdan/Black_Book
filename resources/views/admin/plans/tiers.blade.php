<div class="border rounded p-3 mb-4" dir="rtl">
    <h5>شرائح خصم المجموعة</h5>
    <p class="text-muted">خصم ثابت بالدينار لكل طلب. أقل من أول حد = بدون خصم. آخر شريحة بدون حد أعلى. تعديل الشرائح يعيد حساب المجموعات المفتوحة فقط.</p>
    <div id="plan-tiers">
        @foreach(old('tiers', $plan->tiers ?? [['min_orders' => 1, 'max_orders' => null, 'discount' => $plan->discount_price ?? 0]]) as $i => $tier)
        <div class="row g-2 mb-2 tier-row">
            <label class="col">من عدد طلبات<input aria-label="الحد الأدنى" class="form-control" type="number" min="1" required name="tiers[{{ $i }}][min_orders]" value="{{ $tier['min_orders'] }}"></label>
            <label class="col">إلى عدد طلبات<input aria-label="الحد الأعلى" class="form-control" type="number" min="1" name="tiers[{{ $i }}][max_orders]" value="{{ $tier['max_orders'] ?? '' }}" placeholder="بدون حد"></label>
            <label class="col">الخصم (دينار)<input aria-label="قيمة الخصم" class="form-control" type="number" step="0.01" min="0" required name="tiers[{{ $i }}][discount]" value="{{ $tier['discount'] }}"></label>
            <div class="col-auto align-self-end"><button type="button" class="btn btn-outline-danger remove-tier">حذف</button></div>
        </div>
        @endforeach
    </div>
    <button type="button" id="add-tier" class="btn btn-outline-primary">إضافة شريحة</button>
</div>
<script>
(() => {
    const container = document.getElementById('plan-tiers');
    let next = container.children.length;
    document.getElementById('add-tier').onclick = () => {
        const row = container.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(input => { input.name = input.name.replace(/\[\d+\]/, '[' + next + ']'); input.value = ''; });
        next++;
        container.appendChild(row);
    };
    container.onclick = event => {
        if (event.target.closest('.remove-tier') && container.children.length > 1) event.target.closest('.tier-row').remove();
    };
})();
</script>
