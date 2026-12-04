<div class="border rounded p-3 mb-4" dir="rtl">
    <h5>مدى الخطة وخصمها</h5>
    <p class="text-muted">
        كل خطة تغطي مدى من عدد طلبات كود المجموعة. عندما يصبح عدد طلبات الكود داخل هذا المدى، تأخذ كل طلباته خصم هذه الخطة.
        اترك «إلى» فارغاً لآخر خطة (فأكثر). لا يجوز أن يتداخل مدى خطتين، وأي عدد خارج كل المديات بدون خصم.
        حفظ الخطة يعيد حساب أسعار المجموعات المفتوحة فقط.
    </p>
    <div class="row g-3">
        <div class="col-md-4">
            <label class="form-label fw-bold" for="min_orders">من عدد طلبات</label>
            <input type="number" name="min_orders" id="min_orders" class="form-control" min="1" step="1" required
                value="{{ old('min_orders', $plan->min_orders ?? '') }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold" for="max_orders">إلى عدد طلبات</label>
            <input type="number" name="max_orders" id="max_orders" class="form-control" min="1" step="1"
                placeholder="فارغ = فأكثر" value="{{ old('max_orders', $plan->max_orders ?? '') }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold" for="discount_price">الخصم لكل طلب (دينار)</label>
            <input type="number" name="discount_price" id="discount_price" class="form-control" min="0" step="0.01" required
                value="{{ old('discount_price', $plan->discount_price ?? '') }}">
        </div>
    </div>
    @if (isset($plan) && $plan->exists && $plan->min_orders === null)
        <div class="alert alert-warning mt-3 mb-0">هذه الخطة بدون مدى حالياً، فلا تؤثر على خصم أي مجموعة. حدّد مداها ثم احفظ.</div>
    @endif
</div>
