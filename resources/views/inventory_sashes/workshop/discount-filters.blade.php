<form id="discount-filters" data-list="{{ $list }}" class="d-flex gap-2 flex-wrap align-items-end mb-3" aria-label="تصفية النتائج">
    @if($list === 'codes')
        <label>نوع الكود
            <select name="kind" class="form-select">
                <option value="">كل الأكواد</option>
                <option value="group">مجموعة</option>
                <option value="individual">فردي</option>
            </select>
        </label>
        <label>حالة الكود
            <select name="status" class="form-select">
                <option value="">كل الحالات</option>
                <option value="active">فعّال</option>
                <option value="inactive">غير فعّال</option>
                <option value="scheduled">لم يبدأ بعد</option>
                <option value="expired">منتهي الصلاحية</option>
            </select>
        </label>
        <label>الخطة المرتبطة بالكود
            <select name="plan" class="form-select">
                <option value="">كل الخطط</option>
                @foreach($plans as $filterPlan)
                    <option value="{{ $filterPlan->id }}">{{ $filterPlan->title }}</option>
                @endforeach
            </select>
        </label>
        <label>نوع الخصم
            <select name="method" class="form-select">
                <option value="">كل الخصومات</option>
                <option value="percentage">نسبة مئوية</option>
                <option value="byJd">مبلغ ثابت</option>
                <option value="plan">حسب الخطة</option>
            </select>
        </label>
        <label>اعتماد الدفعات
            <select name="pending" class="form-select">
                <option value="">الكل</option>
                <option value="1">بانتظار تثبيت السعر</option>
            </select>
        </label>
    @else
        <label>عدد طلبات المجموعة
            <input class="form-control" type="number" min="1" name="count" placeholder="اعرض الخطة المناسبة">
        </label>
    @endif
    <button type="button" class="btn btn-outline-secondary">مسح الفلاتر</button>
</form>

@push('scripts')
    <script src="{{ asset('assets/libs/datatables.net/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-bs5/js/dataTables.bootstrap5.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-responsive/js/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('assets/libs/datatables.net-responsive-bs5/js/responsive.bootstrap5.min.js') }}"></script>
    <script src="{{ asset('js/workshop-discounts.js') }}?v={{ filemtime(public_path('js/workshop-discounts.js')) }}"></script>
@endpush
