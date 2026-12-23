@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', isset($order) ? 'تعديل الطلب #'.$order->id : 'إدخال طلب جديد')
@section('actions')
    <a class="ws-button ghost" href="{{ isset($order) ? route('workshop.order', $order->id) : route('workshop.orders') }}">{{ isset($order) ? 'رجوع للطلب' : 'رجوع للطلبات' }}</a>
@endsection
@section('workshop_content')
@if($products->isEmpty())
    <div class="notice warn">لا توجد منتجات مفعّلة حاليًا.</div>
@else
    @unless(isset($order))
        <section class="stack ws-intake" id="ws-intake" data-url="{{ route('workshop.order.set') }}">
            <div class="ws-row">
                <h2><i class="mdi mdi-message-text-outline" aria-hidden="true"></i> إدخال الطلب من رسالة</h2>
                <small class="push">تقدر تعدّل كل الخانات قبل الحفظ</small>
            </div>
            <textarea dir="auto" rows="4" id="order-text" aria-label="نص رسالة الطلب" placeholder="الصق رسالة العميل هنا، وللمجموعة رقّم طلب كل طالب…" maxlength="100000"></textarea>
            <div class="ws-row">
                <button type="button" id="parse-text">تعبئة الطلب</button>
                <button type="button" class="ghost" id="clear-text">مسح الرسالة</button>
                <strong id="parse-state" role="status"></strong>
            </div>
            <div id="set-review" class="stack" hidden>
                <div class="ws-row">
                    <h2>طلبات المجموعة</h2>
                    <strong class="push" id="set-progress" role="status"></strong>
                </div>
                <div id="member-tabs" role="tablist" aria-label="طلبات المجموعة"></div>
                <div id="set-overview" role="tabpanel" aria-labelledby="set-overview-tab">
                    <label class="ws-set-name">اسم الطلب الرئيسي
                        <input id="set-name" maxlength="255" required>
                    </label>
                    <div class="ws-set-info">
                        <div><small><i class="mdi mdi-phone-outline" aria-hidden="true"></i> رقم التوصيل</small>
                            <strong id="set-phone"></strong>
                        </div>
                        <div><small><i class="mdi mdi-map-marker-outline" aria-hidden="true"></i> عنوان التوصيل</small>
                            <strong id="set-address"></strong>
                        </div>
                        <label><span><i class="mdi mdi-cash" aria-hidden="true"></i> السعر الإجمالي (د.أ)</span>
                            <input id="set-total" type="number" min="0" max="9999999.99" step="0.01" dir="ltr" aria-describedby="set-difference">
                        </label>
                    </div>
                    <p class="notice warn" id="set-difference" role="alert" hidden></p>
                </div>
                <div id="set-action" hidden>
                    <button type="button" id="save-set"><i class="mdi mdi-check-all" aria-hidden="true"></i> <span>تأكيد الطلبات وإنشاء الطلب الرئيسي</span></button>
                </div>
            </div>
            <div id="parse-warnings" class="notice warn" role="status" hidden></div>
        </section>
    @endunless
    <form class="ws-new-order" id="order-form" method="post" action="{{ isset($order) ? route('workshop.order.update', $order->id) : route('workshop.order.create') }}" enctype="multipart/form-data">
        @csrf
        @isset($order)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
            <div class="notice">تُحسب الأسعار حسب الخيارات والأسعار الحالية عند الحفظ. يبقى رقم الطلب وموظف الإدخال وعمولته كما هي.</div>
        @else
            <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        @endisset
        <section class="stack">
            <div class="ws-row">
                <h2>بيانات العميل</h2>
                <small class="push"><i class="mdi mdi-pound" aria-hidden="true"></i> {{ isset($order) ? 'طلب رقم '.$order->id : 'يتولّد رقم الطلب تلقائيًا عند الحفظ' }}</small>
            </div>
            <div class="fields">
                <label>رقم الهاتف<input name="phone" type="tel" dir="ltr" autocomplete="tel" required maxlength="40" value="{{ old('phone', $order->phone ?? '') }}" placeholder="07XXXXXXXX"></label>
                <label>رقم إضافي<input name="second_phone" type="tel" dir="ltr" maxlength="40" value="{{ old('second_phone', $order->second_phone ?? '') }}" placeholder="اختياري"></label>
                <label>اسم العميل<input name="customer" required maxlength="255" autocomplete="name" value="{{ old('customer', $order->customer ?? '') }}" placeholder="الاسم الكامل"></label>
                <label>كود الخصم أو المجموعة<input name="code" @isset($order) data-order="{{ $order->id }}" @endisset data-url="{{ route('workshop.order.discount') }}" aria-describedby="code-feedback" maxlength="255" autocomplete="off" value="{{ old('code', $order->coupon ?? '') }}" placeholder="اختياري"></label>
            </div>
            @isset($order)
                <div class="fields">
                    <label>البريد الإلكتروني<input type="email" name="email" dir="ltr" maxlength="255" value="{{ old('email', $order->email) }}"></label>
                    <label>بيانات الطالب<input name="student" maxlength="255" value="{{ old('student', $order->student) }}"></label>
                </div>
            @endisset
            <p id="code-feedback" role="status" hidden></p>
        </section>
        <section class="stack">
            <div class="ws-row">
                <h2>المنتجات وتفاصيلها</h2>
                <span class="tag push" id="order-quantity" aria-live="polite"></span>
            </div>
            @if($errors->any())<p class="notice warn">إذا أرفقت صورًا، اخترها مرة ثانية قبل الحفظ.</p>@endif
            <p>إذا اختلف الاسم أو التصميم، أضف المنتج مرة ثانية بتفاصيله الخاصة.</p>
            @include('inventory_sashes.workshop.products', ['sale' => true])
        </section>
        <section class="stack">
            <h2>معلومات التوصيل</h2>
            @include('inventory_sashes.workshop.delivery-fields')
        </section>
        <section class="stack">
            <div class="ws-row"><h2>السعر والعربون</h2><small class="push">السعر المتفق عليه نهائي وشامل للخصم. اتركه فارغاً لاعتماد حساب النظام.</small></div>
            <div class="fields">
                <label>السعر المتفق عليه (د.أ)<input type="number" min="0" max="9999999.99" step="0.01" name="agreed" dir="ltr" value="{{ old('agreed', isset($order->agreed_cents) ? $order->agreed_cents / 100 : '') }}" placeholder="سعر النظام"></label>
                <label>العربون (د.أ)<input type="number" min="0" max="9999999.99" step="0.01" name="deposit" dir="ltr" value="{{ old('deposit', isset($order->deposit_cents) ? $order->deposit_cents / 100 : '') }}" placeholder="0.00"></label>
                <label>حالة العربون<select name="deposit_paid">
                    <option value="0">غير مدفوع</option>
                    <option value="1" @selected(old('deposit_paid', $order->deposit_paid ?? false))>مدفوع</option>
                </select></label>
            </div>
            <small id="price-note" role="status"></small>
        </section>
        <section class="ws-order-summary" aria-label="ملخص السعر" aria-live="polite" aria-atomic="true">
            <div>المجموع قبل الخصم<strong id="order-subtotal">0.00 د.أ</strong></div>
            <div><span id="discount-label">الخصم</span><strong id="order-discount">0.00 د.أ</strong></div>
            <div>المجموع بعد الخصم<strong id="order-total">0.00 د.أ</strong></div>
            <div>المتبقي للتحصيل<strong id="order-due">0.00 د.أ</strong></div>
            <input type="hidden" name="expected_cents">
        </section>
        <div class="ws-row">
            @isset($order)
                <a href="{{ route('workshop.order', $order->id) }}">إلغاء التعديل</a>
            @else
                <small>سيُسجّل الطلب باسم {{ auth()->user()->name }}</small>
            @endisset
            @unless(isset($order))
                <button type="button" class="push" id="confirm-member" hidden>تأكيد طلب الطالب</button>
            @endunless
            <button type="submit" class="push" id="save-order"><i class="mdi mdi-check" aria-hidden="true"></i> {{ isset($order) ? 'حفظ التعديلات' : 'حفظ الطلب' }}</button>
        </div>
    </form>
    <script src="{{ asset('js/workshop-order.js') }}?v={{ filemtime(public_path('js/workshop-order.js')) }}" defer></script>
    @unless(isset($order))
        @foreach(['workshop-message', 'workshop-intake'] as $script)
            <script src="{{ asset('js/'.$script.'.js') }}?v={{ filemtime(public_path('js/'.$script.'.js')) }}" defer></script>
        @endforeach
    @endunless
@endif
@endsection
