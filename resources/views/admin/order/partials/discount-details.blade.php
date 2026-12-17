@push('styles')
    <style>
        .badge-discount {
            font-size: 0.7rem;
            padding: 0.3rem 0.65rem;
            border-radius: 50rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            max-width: 100%;
            text-align: center;
        }

        .badge-individual {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
            border: 1px solid rgba(16, 185, 129, 0.25);
        }

        .badge-group-ok {
            background: rgba(99, 102, 241, 0.1);
            color: #4f46e5;
            border: 1px solid rgba(99, 102, 241, 0.25);
        }

        .badge-group-warn {
            background: rgba(245, 158, 11, 0.12);
            color: #b45309;
            border: 1px solid rgba(245, 158, 11, 0.3);
            animation: pulse-warn 1.8s ease-in-out infinite;
        }

        .order-discount-trigger:hover {
            filter: brightness(0.9);
        }

        .order-discount-trigger:focus-visible {
            outline: 2px solid currentColor;
            outline-offset: 2px;
        }

        @keyframes pulse-warn {
            0%,
            100% {
                box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.3);
            }

            50% {
                box-shadow: 0 0 0 5px rgba(245, 158, 11, 0);
            }
        }

        .no-discount {
            font-size: 0.72rem;
            color: #94a3b8;
        }

        .order-discount-label,
        #orderDiscountCode,
        #orderDiscountName {
            overflow-wrap: anywhere;
        }

        #orderDiscountModal .modal-content {
            border-radius: 1.5rem;
            border: none;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        #orderDiscountModal .modal-header {
            background-color: #f8fafc;
            border-bottom: 1px solid #f1f5f9;
            padding: 1.25rem 1.5rem;
        }

        #orderDiscountModal .modal-title {
            font-weight: 700;
            color: #1e293b;
        }
    </style>
@endpush

<div class="modal fade" id="orderDiscountModal" tabindex="-1" dir="rtl"
    aria-labelledby="orderDiscountTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header align-items-start gap-3">
                <div>
                    <h5 class="modal-title" id="orderDiscountTitle">
                        <i class="fas fa-tag text-primary ms-1" aria-hidden="true"></i>
                        <span id="orderDiscountTitleText">تفاصيل الخصم</span>
                    </h5>
                </div>
                <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
            </div>

            <div class="modal-body text-end">
                <dl class="rounded-3 bg-light p-3 mb-3">
                    <div>
                        <dt class="small text-muted">كود الخصم المستخدم</dt>
                        <dd class="fw-bold fs-5 text-primary mb-0"><bdi id="orderDiscountCode"></bdi></dd>
                    </div>
                    <div id="orderDiscountNameRow" class="mt-2" hidden>
                        <dt class="small text-muted" id="orderDiscountNameLabel">اسم المجموعة</dt>
                        <dd class="mb-0"><bdi id="orderDiscountName"></bdi></dd>
                    </div>
                </dl>

                <div id="orderDiscountGroupDetails" hidden>
                    <dl class="row g-3 rounded-3 bg-light px-3 pb-3 mt-0 mb-3">
                        <div class="col-5">
                            <dt class="small text-muted">الطلبات الفعّالة</dt>
                            <dd class="fs-3 fw-bold text-primary mb-0" id="groupDiscountCount"></dd>
                        </div>
                        <div class="col-7">
                            <dt class="small text-muted">الخطة الحالية للمجموعة</dt>
                            <dd class="fw-bold mb-0 mt-1" id="groupDiscountCurrentPlan"></dd>
                        </div>
                    </dl>

                    <dl class="mb-3">
                        <div class="border-bottom py-2" id="groupDiscountTargetRow" hidden>
                            <dt>العدد المتوقع للطلبات</dt>
                            <dd class="mb-0 mt-1" id="groupDiscountTarget"></dd>
                            <dd class="small fw-bold text-primary mb-0" id="groupDiscountTargetRemaining"></dd>
                        </div>
                        <div class="border-bottom py-2">
                            <dt>الخطة التالية</dt>
                            <dd class="mb-0 mt-1" id="groupDiscountNextPlan"></dd>
                            <dd class="small fw-bold text-primary mb-0" id="groupDiscountNextRemaining"></dd>
                        </div>
                        <div class="py-2">
                            <dt>الخطة المرتبطة بالكود</dt>
                            <dd class="mb-0 mt-1" id="groupDiscountLinkedPlan"></dd>
                            <dd class="small fw-bold text-primary mb-0" id="groupDiscountLinkedRemaining"></dd>
                        </div>
                    </dl>
                </div>

                @if($workshop ?? false)
                    <dl id="orderDiscountSummary" class="border-top pt-3 mb-0" hidden>
                        <dt>قيمة الخصم لكل طلب</dt>
                        <dd class="fw-bold mb-0" id="orderDiscountValue"></dd>
                        <dd class="small mb-0" id="orderDiscountUsage"></dd>
                    </dl>
                @endif
                <section id="orderDiscountPrice" class="border-top pt-3" aria-labelledby="orderDiscountPriceLabel">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <h6 class="mb-0" id="orderDiscountPriceLabel">سعر هذا الطلب</h6>
                        <span id="orderDiscountLocked" class="badge badge-group-ok d-none">
                            <i class="fas fa-lock ms-1" aria-hidden="true"></i> السعر مثبّت
                        </span>
                    </div>
                    <dl class="row g-2 small mb-0">
                        <div class="col-4">
                            <dt class="text-muted">السعر الأصلي</dt>
                            <dd class="mb-0" id="orderDiscountOriginalPrice"></dd>
                        </div>
                        <div class="col-4">
                            <dt class="text-muted">خصم الطلب</dt>
                            <dd class="mb-0" id="orderDiscountAmount"></dd>
                        </div>
                        <div class="col-4">
                            <dt class="text-muted">السعر بعد الخصم</dt>
                            <dd class="fw-bold mb-0" id="orderDiscountAppliedPrice"></dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('js/order-discount-details.js') }}?v={{ filemtime(public_path('js/order-discount-details.js')) }}" defer></script>
