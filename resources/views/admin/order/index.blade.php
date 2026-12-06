@extends('admin.layout')

@section('content')
    <style>
        /* Typography & General */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f8f9fc;
        }

        /* Premium Card styling for the Table Container */
        .premium-card {
            border-radius: .4rem;
            border: none;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.03);
            background: #ffffff;
            overflow: hidden;
        }

        /* Header Style */
        .header-icon-box {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            color: #fff;
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.2);
            transform: rotate(-5deg);
            transition: transform 0.3s ease;
        }

        .header-icon-box:hover {
            transform: rotate(0deg);
        }

        /* Smooth Pill Buttons */
        .btn-pill-action {
            border-radius: 50rem;
            padding: 0.5rem 1.25rem;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: none;
        }

        #orders-table .dropdown-menu {
            white-space: normal;
            min-width: 140px;
        }

        .btn-pill-action:hover {
            transform: translateY(-2px);
        }

        .btn-pill-primary {
            background-color: #eef2ff;
            color: #4f46e5;
        }

        .btn-pill-primary:hover {
            background-color: #4f46e5;
            color: #fff;
            box-shadow: 0 8px 15px rgba(79, 70, 229, 0.2);
        }

        .btn-pill-success {
            background-color: #ecfdf5;
            color: #10b981;
        }

        .btn-pill-success:hover {
            background-color: #10b981;
            color: #fff;
            box-shadow: 0 8px 15px rgba(16, 185, 129, 0.2);
        }

        .btn-pill-danger {
            background-color: #fef2f2;
            color: #ef4444;
        }

        .btn-pill-danger:hover {
            background-color: #ef4444;
            color: #fff;
            box-shadow: 0 8px 15px rgba(239, 68, 68, 0.2);
        }

        /* Table Styling */
        #orders-table {
            border-collapse: separate;
            border-spacing: 0 12px;
            margin-bottom: 0;
            border: none;
            width: 100% !important;
        }

        /* صف الـ child الخاص بالـ Responsive */
        #orders-table tbody tr.child {
            box-shadow: none;
        }

        #orders-table tbody tr.child td {
            background-color: #f8fafc !important;
            border-radius: 0 !important;
            border: none !important;
            padding: 0.75rem 1.5rem !important;
            white-space: normal !important;
        }

        #orders-table tbody tr.child ul.dtr-details {
            width: 100%;
        }

        #orders-table tbody tr.child ul.dtr-details li {
            border-bottom: 1px solid #f1f5f9;
            padding: 0.5rem 0;
            font-size: 0.82rem;
        }

        /* زر الـ "+" */
        table.dataTable.dtr-column>tbody>tr>td.dtr-control::before {
            background-color: #6366f1;
            border-color: #6366f1;
            box-shadow: 0 2px 6px rgba(99, 102, 241, 0.35);
            top: 50%;
            transform: translateY(-50%);
        }

        table.dataTable.dtr-column>tbody>tr.parent>td.dtr-control::before {
            background-color: #10b981;
            border-color: #10b981;
        }

        #orders-table thead th {
            background-color: transparent;
            color: #64748b;
            text-transform: uppercase;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            padding: 0.4rem 0.65rem;
            border: none;
            white-space: nowrap;
        }

        /* تنسيق الصف كأنه بطاقة (Card) */
        #orders-table tbody tr {
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.03);
            transition: box-shadow 0.2s ease;
        }

        /* حركة خفيفة لما تمرر الماوس فوق الصف */
        #orders-table tbody tr:hover {
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.06);
        }

        #orders-table tbody td {
            padding: 0.5rem 0.65rem;
            vertical-align: middle;
            background-color: #ffffff;
            color: #334155;
            font-weight: 500;
            font-size: 0.82rem;
            border-top: 1px solid #000000ff;
            border-bottom: 1px solid #f1f5f9;
            white-space: nowrap;
        }

        /* تدوير الزاوية اليمنى (لأننا باللغة العربية RTL) */
        #orders-table tbody td:first-child {
            border-right: 1px solid #f1f5f9;
            border-top-right-radius: 12px;
            border-bottom-right-radius: 12px;
        }

        /* تدوير الزاوية اليسرى */
        #orders-table tbody td:last-child {
            border-left: 1px solid #f1f5f9;
            border-top-left-radius: 12px;
            border-bottom-left-radius: 12px;
        }

        /* Row Highlighting (تلوين الخلايا الداخلية وتطبيق الحد على أول خلية يمين) */
        .order-has-notes td {
            background-color: #fffbeb !important;
        }

        .order-has-notes td:first-child {
            border-right: 4px solid #f59e0b !important;
        }

        .order-duplicate td {
            background-color: #fef2f2 !important;
        }

        .order-duplicate td:first-child {
            border-right: 4px solid #ef4444 !important;
        }

        .order-duplicate.order-has-notes td:first-child {
            box-shadow: inset -4px 0 0 #f59e0b !important;
        }

        .order-with-additives td {
            background-color: #eef2ff !important;
        }

        .order-with-additives td:first-child {
            border-right: 4px solid #6366f1 !important;
        }

        /* Soft Status Badges */
        .status-badge-soft {
            font-size: 0.75rem;
            padding: 0.4rem 1rem;
            border-radius: 50rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            display: inline-block;
            border: 1px solid transparent;
        }

        .status-soft-primary {
            background-color: rgba(99, 102, 241, 0.1);
            color: #4f46e5;
            border-color: rgba(99, 102, 241, 0.2);
        }

        .status-soft-danger {
            background-color: rgba(239, 68, 68, 0.1);
            color: #dc2626;
            border-color: rgba(239, 68, 68, 0.2);
        }

        .status-soft-warning {
            background-color: rgba(245, 158, 11, 0.1);
            color: #d97706;
            border-color: rgba(245, 158, 11, 0.2);
        }

        .status-soft-info {
            background-color: rgba(14, 165, 233, 0.1);
            color: #0284c7;
            border-color: rgba(14, 165, 233, 0.2);
        }

        .status-soft-purple {
            background-color: rgba(168, 85, 247, 0.1);
            color: #9333ea;
            border-color: rgba(168, 85, 247, 0.2);
        }

        .status-soft-success {
            background-color: rgba(16, 185, 129, 0.1);
            color: #059669;
            border-color: rgba(16, 185, 129, 0.2);
        }

        .status-soft-orange {
            background-color: rgba(249, 115, 22, 0.1);
            color: #ea580c;
            border-color: rgba(249, 115, 22, 0.2);
        }

        .status-soft-maroon {
            background-color: rgba(159, 18, 57, 0.1);
            color: #e11d48;
            border-color: rgba(159, 18, 57, 0.2);
        }

        .order-status-trigger {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .order-status-trigger:focus-visible,
        .order-status-option:focus-visible {
            outline: 2px solid #4f46e5;
            outline-offset: 2px;
        }

        .order-status-options {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
        }

        .order-status-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            min-height: 48px;
            padding: 0.55rem 0.7rem;
            border: 1px solid var(--bs-border-color, #e2e8f0);
            border-radius: 0.75rem;
            text-align: right;
        }

        .order-status-option .status-badge-soft {
            font-size: 0.82rem;
            padding: 0.25rem 0.55rem;
            letter-spacing: normal;
        }

        .order-status-option:hover:not(:disabled),
        .order-status-option[aria-current="true"] {
            border-color: #818cf8;
            background: #eef2ff;
        }

        .order-status-option[aria-current="true"] {
            opacity: 1;
        }

        #orderStatusError {
            white-space: pre-line;
        }

        @media (max-width: 400px) {
            .order-status-options {
                grid-template-columns: 1fr;
            }
        }

        /* Premium Modals */
        .premium-modal .modal-content {
            border-radius: 1.5rem;
            border: none;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .premium-modal .modal-header {
            background-color: #f8fafc;
            border-bottom: 1px solid #f1f5f9;
            padding: 1.25rem 1.5rem;
        }

        .premium-modal .modal-title {
            font-weight: 700;
            color: #1e293b;
        }

        /* Chat-like Notes Feed */
        .chat-feed {
            list-style: none;
            padding: 0;
            margin: 0;
            max-height: 400px;
            overflow-y: auto;
        }

        .chat-message {
            background: #f8fafc;
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1rem;
            border: 1px solid #e2e8f0;
            position: relative;
        }

        .chat-message::before {
            content: '';
            position: absolute;
            top: 15px;
            right: -8px;
            border-style: solid;
            border-width: 8px 0 8px 8px;
            border-color: transparent transparent transparent #e2e8f0;
        }

        .chat-message::after {
            content: '';
            position: absolute;
            top: 15px;
            right: -6px;
            border-style: solid;
            border-width: 8px 0 8px 8px;
            border-color: transparent transparent transparent #f8fafc;
        }

        .chat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }

        .chat-author {
            font-weight: 700;
            color: #3b82f6;
            font-size: 0.9rem;
        }

        .chat-time {
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .chat-content {
            color: #334155;
            font-size: 0.95rem;
            line-height: 1.5;
            margin: 0;
        }

        /* Filters input styling */
        .dataTables_filter select {
            border-radius: 50rem;
            border: 1px solid #e2e8f0;
            padding: 0.4rem 1rem;
            font-size: 0.85rem;
            color: #475569;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            background-color: #fff;
        }

        .dataTables_filter select:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        /* Discount badges */
        .badge-discount {
            font-size: 0.7rem;
            padding: 0.3rem 0.65rem;
            border-radius: 50rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            white-space: nowrap;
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

        .js-group-discount-details:hover {
            filter: brightness(0.9);
        }

        .js-group-discount-details:focus-visible {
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
    </style>


    <div class="row align-items-center mb-4">
        <div class="col-md-8">
            <div class="d-flex align-items-center gap-3">
                <div class="header-icon-box">
                    <i class="fas fa-boxes fa-2x"></i>
                </div>
                <div>
                    <h2 class="fw-bolder text-dark mb-1" style="letter-spacing: -0.5px;">Orders</h2>
                </div>
            </div>
        </div>
        <div class="col-md-4 text-start mt-3 mt-md-0 d-flex gap-2 justify-content-md-end">
            @if (auth()->user()->canDeleteOrders())
                <button id="bulkDeleteBtn" class="btn btn-pill-action btn-pill-danger" disabled style="display: none;">
                    <i class="fas fa-trash"></i> حذف المحدد (<span id="selectedCount">0</span>)
                </button>
            @endif
            <button id="openAdvancedSearch" class="btn btn-pill-action btn-pill-primary" data-bs-toggle="modal"
                data-bs-target="#advancedSearchModal">
                <i class="fas fa-search"></i> بحث متقدم
            </button>

            <button id="exportExcelBtn" class="btn btn-pill-action btn-pill-success">
                <i class="fas fa-file-excel"></i> تصدير CSV
            </button>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card premium-card">
                <div class="card-body p-0">
                    <table id="orders-table" class="table table-hover table-borderless align-middle w-100 mb-0">
                        <thead>
                            <tr>
                                @if (auth()->user()->canDeleteOrders())
                                    <th width="40" class="text-center">
                                        <input type="checkbox" id="selectAllOrders" title="تحديد الكل"
                                            class="form-check-input shadow-sm">
                                    </th>
                                @endif
                                <th>رقم الطلب</th>
                                <th>التاريخ</th>
                                <th>الحالة</th>
                                <th>المصمم</th>
                                <th>اسم المستخدم</th>
                                <th>نوع الطلب</th>
                                <th>المنطقة</th>
                                <th>الجامعة او الديبلوم</th>
                                <th>الهاتف</th>
                                <th>السعر</th>
                                <th class="text-center">حالة الخصم</th>
                                <th class="text-center">الإجراءات</th>
                                <th width="30"></th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Add Notes Modal --}}
    {{-- Add Notes Modal --}}
    <div class="modal fade premium-modal" id="addNoteModal" tabindex="-1" aria-labelledby="addNoteModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header d-flex align-items-center justify-content-between">
                    <h5 class="modal-title fs-4" id="addNoteModalLabel"><i
                            class="fas fa-comment-dots text-primary me-2"></i>تعليقات الطلب</h5>
                    <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 bg-light">
                    {{-- Add Note Card --}}
                    <div class="card border-0 shadow-sm rounded-4 mb-4">
                        <div class="card-body p-4">
                            <form id="addNoteForm">
                                <input type="hidden" id="noteOrderId">
                                <div class="mb-3">
                                    <label for="noteContent" class="form-label fw-bold text-dark">أضف تعليقاً جديداً</label>
                                    <textarea class="form-control bg-light border-0" id="noteContent" rows="3" placeholder="اكتب ملاحظاتك هنا..."
                                        style="border-radius: 1rem; box-shadow: inset 0 2px 4px rgba(0,0,0,0.02); padding: 1rem; resize: none;"></textarea>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <button type="submit" class="btn btn-pill-action btn-pill-primary">
                                        <i class="fas fa-paper-plane me-2"></i> إرسال التعليق
                                    </button>
                                    <button type="button"
                                        class="btn btn-pill-action btn-light text-muted border border-light-subtle"
                                        id="clearNoteBtn">
                                        <i class="fas fa-eraser me-2"></i> مسح الحقل
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- Existing Notes Card --}}
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-4 text-dark"><i class="fas fa-history text-secondary me-2"></i>سجل
                                التعليقات</h6>
                            <ul id="notesList" class="chat-feed">
                                <li class="text-muted text-center py-4"><i
                                        class="fas fa-inbox fa-2x mb-3 opacity-25"></i><br>لا يوجد تعليقات بعد</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Advanced Search Modal --}}
    {{-- Advanced Search Modal --}}
    <div class="modal fade premium-modal" id="advancedSearchModal" tabindex="-1" aria-labelledby="advancedSearchModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header d-flex align-items-center justify-content-between">
                    <h5 class="modal-title fs-5" id="advancedSearchModalLabel"><i
                            class="fas fa-filter text-primary me-2"></i>البحث المتقدم</h5>
                    <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 bg-light">
                    <form id="advancedSearchForm">
                        <div class="mb-4">
                            <label for="dateFrom" class="form-label fw-bold text-dark">من تاريخ</label>
                            <input type="date" id="dateFrom" name="date_from"
                                class="form-control border-0 shadow-sm rounded-3 px-3 py-2 bg-white">
                        </div>
                        <div class="mb-2">
                            <label for="dateTo" class="form-label fw-bold text-dark">إلى تاريخ</label>
                            <input type="date" id="dateTo" name="date_to"
                                class="form-control border-0 shadow-sm rounded-3 px-3 py-2 bg-white">
                        </div>
                    </form>
                </div>
                <div class="modal-footer border-0 p-4 bg-light d-flex justify-content-between">
                    <button type="button" id="clearFiltersBtn" class="btn btn-pill-action btn-light border shadow-sm">
                        <i class="fas fa-times me-1"></i> مسح الفلاتر
                    </button>
                    <button type="button" id="applyFiltersBtn" class="btn btn-pill-action btn-pill-primary">
                        <i class="fas fa-check me-1"></i> تطبيق الفلاتر
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade premium-modal" id="orderStatusModal" tabindex="-1" dir="rtl"
        aria-labelledby="orderStatusTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header align-items-start gap-3">
                    <div>
                        <h5 class="modal-title" id="orderStatusTitle">تغيير حالة الطلب</h5>
                        <p class="text-muted small mb-0 mt-1" id="orderStatusReference"></p>
                    </div>
                    <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body text-end">
                    <div class="alert alert-danger d-none" id="orderStatusError" role="alert"></div>
                    <div class="order-status-options">
                        @foreach ($allowedStatuses as $status => $config)
                            <button type="button" class="btn order-status-option js-order-status-option"
                                data-new-status="{{ $status }}">
                                <span class="status-badge-soft">{{ $config['label'] }}</span>
                                <span class="order-status-current small text-muted d-none">الحالية</span>
                            </button>
                        @endforeach
                    </div>
                    <p class="text-muted small mt-3 mb-0" id="orderStatusProgress" role="status"></p>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade premium-modal" id="groupDiscountModal" tabindex="-1" dir="rtl"
        aria-labelledby="groupDiscountTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header align-items-start gap-3">
                    <div>
                        <h5 class="modal-title" id="groupDiscountTitle">
                            <i class="fas fa-users text-primary ms-1" aria-hidden="true"></i> تفاصيل خصم المجموعة
                        </h5>
                        <p id="groupDiscountName" class="text-muted small mb-0 mt-1"></p>
                    </div>
                    <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>

                <div class="modal-body text-end">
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

                    <section class="border-top pt-3" aria-labelledby="groupDiscountOrderPriceLabel">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <h6 class="mb-0" id="groupDiscountOrderPriceLabel">سعر هذا الطلب</h6>
                            <span id="groupDiscountLocked" class="badge badge-group-ok d-none">
                                <i class="fas fa-lock ms-1" aria-hidden="true"></i> السعر مثبّت
                            </span>
                        </div>
                        <dl class="row g-2 small mb-0">
                            <div class="col-4">
                                <dt class="text-muted">السعر الأصلي</dt>
                                <dd class="mb-0" id="groupDiscountOriginalPrice"></dd>
                            </div>
                            <div class="col-4">
                                <dt class="text-muted">خصم الطلب</dt>
                                <dd class="mb-0" id="groupDiscountAmount"></dd>
                            </div>
                            <div class="col-4">
                                <dt class="text-muted">السعر بعد الخصم</dt>
                                <dd class="fw-bold mb-0" id="groupDiscountAppliedPrice"></dd>
                            </div>
                        </dl>
                    </section>
                </div>
            </div>
        </div>
    </div>
    <link href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
    <link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>

    <style>
        /* === Group Search Autocomplete Widget === */
        .group-search-wrapper {
            position: relative;
            margin-left: 12px;
        }

        .group-search-input-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
            background: #fff;
            border: 1.5px solid #d1d5db;
            border-radius: 8px;
            padding: 0 10px;
            height: 34px;
            transition: border-color .2s, box-shadow .2s;
            min-width: 190px;
        }

        .group-search-input-wrap:focus-within {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, .15);
        }

        .group-search-input-wrap i {
            color: #9ca3af;
            font-size: 12px;
            flex-shrink: 0;
        }

        .order-designer-select {
            min-width: 120px;
            max-width: 150px;
            font-size: 0.78rem;
            padding: 0.25rem 0.5rem;
            height: auto;
        }

        table.dataTable.dtr-inline.collapsed>tbody>tr>td.dtr-control::before,
        table.dataTable.dtr-inline.collapsed>tbody>tr>th.dtr-control::before {
            background-color: #6366f1;
            border-color: #6366f1;
            box-shadow: 0 2px 6px rgba(99, 102, 241, 0.4);
        }

        #groupSearchInput {
            border: none;
            outline: none;
            background: transparent;
            font-size: 13px;
            color: #374151;
            width: 100%;
            font-family: 'Cairo', sans-serif;
        }

        #groupSearchInput::placeholder {
            color: #9ca3af;
        }

        .group-clear-btn {
            background: none;
            border: none;
            padding: 0;
            cursor: pointer;
            color: #9ca3af;
            font-size: 12px;
            display: none;
            flex-shrink: 0;
        }

        .group-clear-btn:hover {
            color: #ef4444;
        }

        .group-dropdown-list {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            background: #fff;
            border: 1.5px solid #e5e7eb;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .1);
            z-index: 9999;
            max-height: 240px;
            overflow-y: auto;
            display: none;
        }

        .group-dropdown-list li {
            list-style: none;
            padding: 9px 14px;
            font-size: 13px;
            color: #374151;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: background .15s;
            font-family: 'Cairo', sans-serif;
        }

        .group-dropdown-list li:hover,
        .group-dropdown-list li.active-highlight {
            background: #eef2ff;
            color: #4f46e5;
        }

        .group-dropdown-list li i {
            color: #a5b4fc;
            font-size: 11px;
        }

        .group-badge-active {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #eef2ff;
            color: #4f46e5;
            border: 1px solid #c7d2fe;
            border-radius: 50px;
            padding: 1px 10px 1px 8px;
            font-size: 12px;
            font-weight: 700;
            font-family: 'Cairo', sans-serif;
        }

        .group-badge-active button {
            background: none;
            border: none;
            padding: 0;
            color: #6366f1;
            cursor: pointer;
            font-size: 11px;
            line-height: 1;
        }

        .group-badge-active button:hover {
            color: #ef4444;
        }

        .group-no-results {
            color: #9ca3af;
            text-align: center;
            padding: 12px;
            font-size: 13px;
        }
    </style>

    <script>
        $(document).ready(function() {

            // مصفوفة المصممين + صلاحيات المستخدم الحالي
            const DESIGNERS = @json($designers);
            const DISCOUNT_CODES = @json($discountCodes);
            const CAN_MANAGE_ORDERS = @json(auth()->user()->canManageOrders());
            const IS_PRINTER = @json(method_exists(auth()->user(), 'isPrinter') ? auth()->user()->isPrinter() : false);
            const CURRENT_USER_ID = @json(auth()->id());
            const STATUS_FILTERS = @json($statusFilters);
            const STATUS_COLORS = {
                new_order: 'status-soft-primary',
                postponed: 'status-postponed',
                needs_modification: 'status-soft-danger',
                Pending: 'status-soft-warning',
                Completed: 'status-soft-info',
                preparing: 'status-soft-purple',
                Printed: 'status-soft-primary',
                Received: 'status-soft-success',
                out_for_delivery: 'status-soft-warning',
                returned: 'status-soft-orange',
                Canceled: 'status-soft-maroon',
            };

            function loadNotes(orderId) {
                $('#notesList').html('<li class="list-group-item text-muted">Loading...</li>');

                $.ajax({
                    url: '/orders/' + orderId + '/notes',
                    method: 'GET',
                    success: function(response) {
                        const notes = response.notes || [];
                        const $list = $('#notesList');
                        $list.empty();

                        if (notes.length === 0) {
                            $list.append(
                                '<li class="text-muted text-center py-4"><i class="fas fa-inbox fa-2x mb-3 opacity-25"></i><br>لا يوجد تعليقات بعد</li>'
                                );
                            return;
                        }

                        notes.forEach(function(note) {
                            const itemHtml =
                                `
                                                                                                                                                                                                                                                                                                                    <li class="chat-message">
                                                                                                                                                                                                                                                                                                                        <div class="chat-header">
                                                                                                                                                                                                                                                                                                                            <span class="chat-author"><i class="fas fa-user-circle me-1"></i>${note.user_name}</span>
                                                                                                                                                                                                                                                                                                                            <span class="chat-time"><i class="far fa-clock me-1"></i>${note.created_at}</span>
                                                                                                                                                                                                                                                                                                                        </div>
                                                                                                                                                                                                                                                                                                                        <p class="chat-content">${note.content}</p>
                                                                                                                                                                                                                                                                                                                    </li>
                                                                                                                                                                                                                                                                                                                `;
                            $list.append(itemHtml);
                        });
                    },
                    error: function() {
                        $('#notesList').html(
                            '<li class="text-danger text-center py-4"><i class="fas fa-exclamation-triangle fa-2x mb-3 opacity-50"></i><br>فشل في تحميل التعليقات.</li>'
                            );
                    }
                });
            }

            // متغير اسم المجموعة المختارة (خارج DataTable حتى تقدر الـ ajax data function تقرأها)
            let selectedGroupName = '';
            const initialStatus = @json($initialStatus);
            const fromDashboard = @json($fromDashboard);

            const table = $('#orders-table').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                responsive: {
                    details: {
                        type: 'column',
                        target: -1
                    }
                },
                order: [
                    [0, 'desc']
                ],
                ajax: {
                    url: '{{ route('orders.fetch') }}',
                    data: function(d) {
                        d.status = $('#statusFilter').val() ?? initialStatus;
                        if (fromDashboard) d.from = 'dashboard';
                        d.additives = $('#additivesFilter').val();
                        d.date_from = $('#dateFrom').val();
                        d.date_to = $('#dateTo').val();
                        d.designer_id = $('#designerFilter').val();
                        d.code_name = selectedGroupName;
                    },
                    error: function(xhr) {
                        console.error('DataTables AJAX error:', xhr);
                        console.error('Response text:', xhr.responseText);

                        Swal.fire({
                            title: 'خطأ في جلب البيانات',
                            text: 'الكود: ' + xhr.status +
                                ' — افتحي Console / Network عشان تشوفي التفاصيل.',
                            icon: 'error',
                            confirmButtonColor: '#dc2626'
                        });
                    }
                },
                lengthMenu: [10, 25, 50, 100],
                pageLength: 100,
                columns: [
                    @if (auth()->user()->canDeleteOrders())
                        {
                            data: null,
                            name: 'checkbox',
                            orderable: false,
                            searchable: false,
                            responsivePriority: 1,
                            width: '40px',
                            render: function(data, type, row) {
                                return `<input type="checkbox" class="order-checkbox" value="${row.id}" data-order-id="${row.id}">`;
                            }
                        },
                    @endif {
                        data: 'id',
                        name: 'id',
                        responsivePriority: 1,
                        width: '70px',
                        render: function(data, type, row) {
                            return `<a href="/orders/${data}" class="btn btn-primary btn-sm px-2 py-1" style="font-size:0.78rem;">${data}</a>`;
                        },
                        orderable: true,
                        searchable: false
                    },
                    {
                        data: 'data',
                        name: 'data',
                        orderable: false,
                        responsivePriority: 8,
                        className: 'text-nowrap',
                        width: '130px'
                    },
                    {
                        data: 'status',
                        name: 'status',
                        orderable: false,
                        responsivePriority: 2,
                        render: function(data, type, row) {
                            if (type !== 'display') return data;
                            const label = $('<span>').text(STATUS_FILTERS[data]?.label || data || '—').html();
                            const color = STATUS_COLORS[data] || 'status-soft-info';
                            return `
                                <button type="button" class="status-badge-soft order-status-trigger shadow-sm ${color}"
                                    data-bs-toggle="modal" data-bs-target="#orderStatusModal" data-order-id="${Number(row.id)}"
                                    aria-haspopup="dialog" aria-controls="orderStatusModal" title="تغيير حالة الطلب">
                                    ${label}
                                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                                </button>`;
                        }
                    },

                    {
                        data: 'designer',
                        name: 'designer',
                        orderable: false,
                        responsivePriority: 3,
                        className: 'text-nowrap',
                        width: '150px',
                        searchable: false,
                        render: function(data, type, row) {
                            const currentDesignerId = (data && data.id) ? data.id : null;

                            let optionsHtml = '';

                            DESIGNERS.forEach(function(designer) {
                                const selected = (currentDesignerId === designer.id) ?
                                    'selected' : '';
                                const roleLabel = designer.role === 'supervisor' ? ' (مشرف)' : '';
                                optionsHtml +=
                                    `<option value="${designer.id}" ${selected}>${designer.name}${roleLabel}</option>`;
                            });

                            const notAssignedOption = '<option value="">غير معيّن</option>';

                            const disabledAttr = !CAN_MANAGE_ORDERS && currentDesignerId && currentDesignerId !== CURRENT_USER_ID
                                ? 'disabled' : '';

                            return `
                                                                                                                                                            <select class="form-select form-select-sm order-designer-select"
                                                                                                                                                                data-order-id="${row.id}"
                                                                                                                                                                data-current-designer-id="${currentDesignerId || ''}"
                                                                                                                                                                ${disabledAttr}>
                                                                                                                                                                ${notAssignedOption}
                                                                                                                                                                ${optionsHtml}
                                                                                                                                                            </select>
                                                                                                                                                        `;
                        }
                    },
                    {
                        data: 'username',
                        name: 'username',
                        orderable: false,
                        responsivePriority: 4,
                        render: function(data, type, row) {
                            if (type !== 'display') return data;
                            const name = $('<span>').text(data || '').html();
                            return name + (row.customer_edited_at ? '<div class="badge badge-warning mt-1">عدّله العميل — راجع سجل التعديلات</div>' : '');
                        }
                    },
                    {
                        data: 'order',
                        name: 'order',
                        orderable: false,
                        responsivePriority: 9,
                        className: 'text-nowrap'
                    },
                    {
                        // عمود موحد: المحافظة + العنوان
                        data: 'governorate',
                        name: 'governorate',
                        title: 'المنطقة',
                        orderable: false,
                        responsivePriority: 6,
                        render: function(data, type, row) {
                            const gov = (data && data.name_ar) ? data.name_ar :
                                (typeof data === 'string' ? data :
                                    '<span class="text-muted small">غير محدد</span>');
                            const city = row.city ?
                                `<div class="text-muted" style="font-size:0.75rem;">${row.city}</div>` :
                                '';
                            return `<div class="text-nowrap">${gov}${city}</div>`;
                        }
                    },
                    {
                        data: 'institution',
                        name: 'school_name',
                        title: 'الجامعة او الديبلوم',
                        orderable: false,
                        responsivePriority: 10,
                        render: function(data, type, row) {
                            if (data && data.name) {
                                if (data.type === 'diploma') {
                                    return `<span class="d-inline-flex align-items-center gap-1 text-nowrap" title="${data.label || 'كلية'}">
                                        <i class="fas fa-graduation-cap text-warning" style="font-size:0.85rem;"></i>
                                        <span>${data.name}</span>
                                    </span>`;
                                } else if (data.type === 'university') {
                                    return `<span class="d-inline-flex align-items-center gap-1 text-nowrap" title="${data.label || 'جامعة'}">
                                        <i class="fas fa-university text-primary" style="font-size:0.85rem;"></i>
                                        <span>${data.name}</span>
                                    </span>`;
                                } else if (data.type === 'delivery_university') {
                                    return `<span class="d-inline-flex align-items-center gap-1 text-nowrap text-muted" title="${data.label || 'جامعة التوصيل'}">
                                        <i class="fas fa-truck text-muted" style="font-size:0.8rem;"></i>
                                        <span>${data.name}</span>
                                    </span>`;
                                }
                            }
                            if (row.school_name) {
                                return `<span class="d-inline-flex align-items-center gap-1 text-nowrap">
                                    <i class="fas fa-university text-muted" style="font-size:0.85rem;"></i>
                                    <span>${row.school_name}</span>
                                </span>`;
                            }
                            return '<span class="text-muted small">—</span>';
                        }
                    },
                    {
                        // عمود موحد: رقم الهاتف + رقم الهاتف 2
                        data: 'phone',
                        name: 'phone',
                        title: 'الهاتف',
                        orderable: false,
                        responsivePriority: 5,
                        render: function(data, type, row) {
                            let phone1Html = '';
                            if (data) {
                                let cleaned = String(data).replace(/\D/g, '');
                                let waNumber = cleaned;
                                if (waNumber.startsWith('00')) waNumber = waNumber.substring(2);
                                else if (waNumber.startsWith('0')) waNumber = '962' + waNumber
                                    .replace(/^0+/, '');
                                phone1Html =
                                    `<div class="text-nowrap">${data} <a href="https://wa.me/${waNumber}" target="_blank" class="ms-1 text-success" title="WhatsApp"><i class="fab fa-whatsapp"></i></a></div>`;
                            }
                            const phone2Html = row.phone2 ?
                                `<div class="text-nowrap text-muted" style="font-size:0.78rem;">${row.phone2}</div>` :
                                '';
                            return phone1Html + phone2Html;
                        }
                    },

                    {
                        data: 'price',
                        name: 'price',
                        orderable: false,
                        responsivePriority: 7,
                        render: function(data, type, row) {
                            // لو طلب مجموعة وعنده سعر مطبق محسوب → اعرضه
                            if (row.discount_info && row.discount_info.is_group && row.discount_info
                                .applied_price !== null) {
                                const applied = parseFloat(row.discount_info.applied_price).toFixed(
                                    2);
                                return `<span class="fw-bold text-success">${applied} <small class="text-muted">JOD</small></span>`;
                            }
                            if (data) {
                                return `<span>${parseFloat(data).toFixed(2)} JOD</span>`;
                            }
                            return '<span class="text-muted">—</span>';
                        }
                    },
                    {
                        data: 'discount_info',
                        name: 'discount_info',
                        className: 'text-center',
                        orderable: false,
                        searchable: false,
                        responsivePriority: 7,
                        render: function(data, type, row) {
                            if (!data) {
                                return '<span class="no-discount">—</span>';
                            }
                            if (!data.is_group) {
                                return $('<span>', {
                                    class: 'badge-discount badge-individual',
                                    title: data.name || data.code,
                                }).html('<i class="fas fa-user" aria-hidden="true"></i> فردي')[0].outerHTML;
                            }

                            const count = Number(data.group_count ?? 0);
                            const groupDiscount = Number(data.group_discount ?? 0);
                            const amount = groupDiscount % 1 ? groupDiscount.toFixed(2) : groupDiscount;
                            const summary = data.incomplete
                                ? `${count}/${Number(data.required_count)}`
                                : `${count} طلب · خصم ${amount} د`;
                            const stateClass = data.incomplete ? 'badge-group-warn' : 'badge-group-ok';
                            const icon = data.incomplete ? 'fa-exclamation-triangle' : 'fa-info-circle';
                            return `<button type="button" class="badge-discount ${stateClass} js-group-discount-details"
                                data-order-id="${Number(row.id)}" aria-haspopup="dialog" aria-controls="groupDiscountModal"
                                title="عرض تفاصيل خصم المجموعة">
                                <i class="fas fa-users" aria-hidden="true"></i> مجموعة
                                <span>(${summary})</span>
                                ${data.locked ? '<i class="fas fa-lock" aria-hidden="true"></i>' : ''}
                                <i class="fas ${icon}" aria-hidden="true"></i>
                            </button>`;
                        }
                    },
                    {
                        data: 'actions',
                        name: 'actions',
                        className: 'text-center',
                        orderable: false,
                        searchable: false,
                        responsivePriority: 1
                    },
                    {
                        // عمود التحكم الخاص بالـ Responsive - يُضاف تلقائياً
                        data: null,
                        defaultContent: '',
                        className: 'dtr-control text-center',
                        orderable: false,
                        searchable: false,
                        responsivePriority: 1,
                        width: '30px'
                    }
                ],
                language: {
                    search: "Search Orders:"
                },
                rowCallback: function(row, data) {
                    $(row).removeClass('order-has-notes order-duplicate order-with-additives');

                    // 🟡 تلوين السطر بالأصفر إذا كان يحتوي على ملاحظة داخلية
                    if (data.has_internal_notes || data.has_notes) {
                        $(row).addClass('order-has-notes');
                    }

                    // 🔴 تلوين السطر بالأحمر إذا كان الاسم أو الرقم مكرر
                    if (data.is_duplicate) {
                        $(row).addClass('order-duplicate');
                    }
                },

                initComplete: function() {
                    // 1. فلتر الحالة
                    const statusDropdown = $(`
                        <select id="statusFilter" class="form-select" aria-label="تصفية حسب الحالة"
                            style="width: 230px; height: 34px; margin-left: 15px;">
                            <option value="">تصفية حسب الحالة</option>
                            @foreach ($statusFilters as $status => $filter)
                                <option value="{{ $status }}">{{ $filter['label'] }}</option>
                            @endforeach
                        </select>
                    `).val(initialStatus);

                    // 2. فلتر الإضافات
                    const additivesDropdown = $(
                        `
                                                                                                                                                                                                                                                                                                    <select id="additivesFilter" class="form-select" style="width: 175px;height:34px; margin-left: 15px;">
                                                                                                                                                                                                                                                                                                        <option value="">تصفية حسب الإضافات</option>
                                                                                                                                                                                                                                                                                                        <option value="with_additives">مع إضافات</option>
                                                                                                                                                                                                                                                                                                        <option value="with_out_additives">بدون إضافات</option>
                                                                                                                                                                                                                                                                                                    </select>
                                                                                                                                                                                                                                                                                                `
                        );

                    // 3. فلتر المصمم والمشرف
                    let designerOptions = '<option value="">تصفية حسب المصمم / المشرف</option>';
                    designerOptions += '<option value="unassigned">غير معيّن</option>';

                    // جلب المصممين والمشرفين من المصفوفة اللي تم تمريرها من الكونترولر
                    if (typeof DESIGNERS !== 'undefined') {
                        DESIGNERS.forEach(function(designer) {
                            const roleLabel = designer.role === 'supervisor' ? ' (مشرف)' : '';
                            designerOptions +=
                                `<option value="${designer.id}">${designer.name}${roleLabel}</option>`;
                        });
                    }

                    const designerDropdown = $(
                        `
                                                                                                                                                                                                                                                                                                    <select id="designerFilter" class="form-select" style="width: 175px;height:34px; margin-left: 15px;">
                                                                                                                                                                                                                                                                                                        ${designerOptions}
                                                                                                                                                                                                                                                                                                    </select>
                                                                                                                                                                                                                                                                                                `
                        );
                    // --- Group Autocomplete Widget ---
                    let allGroupNames = [];

                    if (typeof DISCOUNT_CODES !== 'undefined') {
                        DISCOUNT_CODES.forEach(function(code) {
                            let name = code.code_name ? code.code_name : code.discount_code;
                            if (name) allGroupNames.push(name);
                        });
                    }

                    const groupSearchWidget = $(`
                                                                                                                <div class="group-search-wrapper" id="groupSearchWrapper">
                                                                                                                    <div class="group-search-input-wrap">
                                                                                                                        <i class="fas fa-users"></i>
                                                                                                                        <input type="text" id="groupSearchInput" placeholder="بحث عن مجموعة..." autocomplete="off" />
                                                                                                                        <button class="group-clear-btn" id="groupClearBtn" title="مسح"><i class="fas fa-times"></i></button>
                                                                                                                    </div>
                                                                                                                    <ul class="group-dropdown-list" id="groupDropdownList"></ul>
                                                                                                                </div>
                                                                                                            `);

                    // 4. تنسيق الحاوية وإضافة الفلاتر
                    $('.dataTables_filter').css({
                        display: 'flex',
                        justifyContent: 'flex-end',
                        alignItems: 'center'
                    });

                    $('.dataTables_filter').append(designerDropdown);
                    $('.dataTables_filter').append(statusDropdown);
                    $('.dataTables_filter').append(additivesDropdown);
                    $('.dataTables_filter').append(groupSearchWidget);

                    // ---- Logic: Group Autocomplete ----
                    function renderGroupList(filter) {
                        const $list = $('#groupDropdownList');
                        $list.empty();
                        const matches = allGroupNames.filter(n => n.toLowerCase().includes(filter
                            .toLowerCase()));
                        if (matches.length === 0) {
                            $list.append(
                                '<li class="group-no-results"><i class="fas fa-search me-1"></i>لا توجد نتائج</li>'
                                );
                        } else {
                            matches.slice(0, 30).forEach(function(name) {
                                const $li = $('<li>').html(`<i class="fas fa-tag"></i>${name}`)
                                    .attr('data-value', name);
                                $li.on('mousedown', function(e) {
                                    e.preventDefault();
                                    selectGroup(name);
                                });
                                $list.append($li);
                            });
                        }
                        $list.show();
                    }

                    function selectGroup(name) {
                        selectedGroupName = name;
                        $('#groupSearchInput').val('').attr('placeholder', '').hide();
                        const $wrap = $('#groupSearchWrapper .group-search-input-wrap');
                        $wrap.find('.group-badge-active').remove();
                        const $badge = $(
                            `
                                                                                                                    <span class="group-badge-active">
                                                                                                                        <i class="fas fa-tag" style="font-size:10px;"></i>
                                                                                                                        ${name}
                                                                                                                        <button type="button" id="removeBadgeBtn"><i class="fas fa-times"></i></button>
                                                                                                                    </span>`);
                        $wrap.prepend($badge);
                        $('#groupDropdownList').hide();
                        table.ajax.reload();
                    }

                    function clearGroup() {
                        selectedGroupName = '';
                        const $wrap = $('#groupSearchWrapper .group-search-input-wrap');
                        $wrap.find('.group-badge-active').remove();
                        $('#groupSearchInput').val('').attr('placeholder', 'بحث عن مجموعة...').show();
                        $('#groupDropdownList').hide();
                        table.ajax.reload();
                    }

                    $(document).on('click', '#removeBadgeBtn', clearGroup);

                    $('#groupSearchInput').on('focus', function() {
                        renderGroupList($(this).val());
                    }).on('input', function() {
                        renderGroupList($(this).val());
                    }).on('blur', function() {
                        setTimeout(function() {
                            $('#groupDropdownList').hide();
                        }, 150);
                    });

                    // Override ajax data to use selectedGroupName
                    // (already wired via d.code_name below — update the DataTable data fn)

                    // 5. تفعيل التحديث التلقائي عند تغيير أي فلتر
                    $('#statusFilter, #additivesFilter, #designerFilter').on('change', function() {
                        if (this.id === 'statusFilter') {
                            const url = new URL(window.location.href);
                            if (this.value) {
                                url.searchParams.set('status', this.value);
                            } else {
                                url.searchParams.delete('status');
                            }
                            window.history.replaceState(window.history.state, '', url);
                        }
                        table.ajax.reload();
                    });

                }
            }); // ← نهاية DataTable config
            // Fix: dropdown clipped by overflow:auto in .table-responsive on mobile
            $(document).on('show.bs.dropdown', '#orders-table .dropdown', function() {
                $(this).find('.dropdown-menu').css({
                    position: 'fixed',
                    zIndex: 1060,
                    transform: 'none'
                });
            }).on('shown.bs.dropdown', '#orders-table .dropdown', function() {
                const $toggle = $(this).find('[data-bs-toggle="dropdown"]');
                const $menu = $(this).find('.dropdown-menu');
                const rect = $toggle[0].getBoundingClientRect();
                const menuW = $menu.outerWidth();
                const menuH = $menu.outerHeight();
                const winH = window.innerHeight;
                const winW = window.innerWidth;

                const top = (rect.bottom + menuH > winH) ? rect.top - menuH : rect.bottom;
                let left = rect.left;
                if (left + menuW > winW) left = winW - menuW - 8;
                if (left < 8) left = 8;

                $menu.css({
                    top: top + 'px',
                    left: left + 'px'
                });
            }).on('hidden.bs.dropdown', '#orders-table .dropdown', function() {
                $(this).find('.dropdown-menu').css({
                    position: '',
                    top: '',
                    left: '',
                    zIndex: '',
                    transform: ''
                });
            });
            // Export CSV
            $('#exportExcelBtn').on('click', function() {
                const status = $('#statusFilter').val() || '';
                const additives = $('#additivesFilter').val() || '';
                const search = $('.dataTables_filter input[type="search"]').val() || '';
                const dateFrom = $('#dateFrom').val() || '';
                const dateTo = $('#dateTo').val() || '';

                const params = new URLSearchParams({
                    status: status,
                    additives: additives,
                    search: search,
                    date_from: dateFrom,
                    date_to: dateTo
                });

                window.location.href = '{{ route('orders.exportExcel') }}' + '?' + params.toString();
            });

            const statusModal = $('#orderStatusModal');
            const statusOptions = statusModal.find('.js-order-status-option');
            const statusError = $('#orderStatusError');
            let statusOrder = null;
            let statusSaving = false;

            statusOptions.each(function() {
                $(this).find('.status-badge-soft').addClass(STATUS_COLORS[this.dataset.newStatus]);
            });

            function setStatusSaving(saving) {
                statusSaving = saving;
                statusOptions.each(function() {
                    this.disabled = saving || this.dataset.newStatus === statusOrder.status;
                });
                statusModal.find('.btn-close').prop('disabled', saving);
                $('#orderStatusProgress').text(saving ? 'جاري حفظ الحالة…' : '');
            }

            statusModal.on('show.bs.modal', function(event) {
                const orderId = event.relatedTarget?.dataset.orderId;
                statusOrder = table.rows({ page: 'current' }).data().toArray()
                    .find(row => String(row.id) === orderId);
                if (!statusOrder) {
                    event.preventDefault();
                    return;
                }

                const currentLabel = STATUS_FILTERS[statusOrder.status]?.label || statusOrder.status;
                $('#orderStatusReference').text(`الطلب رقم ${statusOrder.id} · ${currentLabel}`);
                statusError.addClass('d-none').text('');
                statusOptions.each(function() {
                    const current = this.dataset.newStatus === statusOrder.status;
                    this.setAttribute('aria-current', current ? 'true' : 'false');
                    $(this).find('.order-status-current').toggleClass('d-none', !current);
                });
                setStatusSaving(false);
            }).on('hide.bs.modal', function(event) {
                if (statusSaving) event.preventDefault();
            }).on('click', '.js-order-status-option', async function() {
                if (!statusOrder || statusSaving || this.disabled) return;

                statusError.addClass('d-none').text('');
                setStatusSaving(true);
                let saved = false;

                try {
                    const response = await $.ajax({
                        url: '{{ route('orders.updateStatus') }}',
                        method: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            id: statusOrder.id,
                            status: this.dataset.newStatus,
                        },
                    });
                    saved = response.success;
                    if (!saved) {
                        statusError.text(response.message || 'فشل تحديث حالة الطلب.').removeClass('d-none');
                    }
                } catch (xhr) {
                    statusError.text(xhr.responseJSON?.message || 'حدث خطأ أثناء تحديث الحالة.')
                        .removeClass('d-none');
                } finally {
                    setStatusSaving(false);
                }

                if (saved) {
                    statusModal.modal('hide');
                    table.ajax.reload(null, false);
                }
            });

            // تغيير المصمم
            $(document).on('change', '.order-designer-select', function() {
                const select = $(this);
                const orderId = select.data('order-id');
                const previousDesignerId = select.data('current-designer-id') || '';
                const newDesignerId = select.val();

                $.ajax({
                    url: '{{ route('orders.updateDesigner') }}',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        order_id: orderId,
                        designer_id: newDesignerId || null
                    },
                    success: function(response) {
                        if (!response.success) {
                            Swal.fire({
                                title: 'خطأ',
                                text: response.message || 'فشل تحديث المصمم.',
                                icon: 'error',
                                confirmButtonColor: '#dc2626'
                            });
                            select.val(previousDesignerId || '');
                            return;
                        }

                        select.data('current-designer-id', newDesignerId || '');
                        table.ajax.reload(null, false);
                    },
                    error: function(xhr) {
                        let msg = 'حدث خطأ أثناء تحديث المصمم.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        }
                        Swal.fire({
                            title: 'خطأ',
                            text: msg,
                            icon: 'error',
                            confirmButtonColor: '#dc2626'
                        });
                        select.val(previousDesignerId || '');
                    }
                });
            });

            // فتح مودال النوتس
            $(document).on('click', '.btn-add-note', function(e) {
                e.preventDefault();
                const orderId = $(this).data('order-id');

                $('#noteOrderId').val(orderId);
                $('#noteContent').val('');
                loadNotes(orderId);
                $('#addNoteModal').modal('show');
            });

            // حفظ النوت
            $('#addNoteForm').on('submit', function(e) {
                e.preventDefault();

                const orderId = $('#noteOrderId').val();
                const content = $('#noteContent').val().trim();

                if (!content) {
                    Swal.fire({
                        title: 'تنبيه',
                        text: 'يرجى إدخال ملاحظة.',
                        icon: 'warning',
                        confirmButtonColor: '#f59e0b'
                    });
                    return;
                }

                $.ajax({
                    url: '{{ route('orders.addNote') }}',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        order_id: orderId,
                        note: content
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#noteContent').val('');
                            const note = response.note;
                            const newItem =
                                `
                                                                                                                                                                                                                                                                                                            <li class="chat-message">
                                                                                                                                                                                                                                                                                                                <div class="chat-header">
                                                                                                                                                                                                                                                                                                                    <span class="chat-author"><i class="fas fa-user-circle me-1"></i>${note.user_name}</span>
                                                                                                                                                                                                                                                                                                                    <span class="chat-time"><i class="far fa-clock me-1"></i>${note.created_at}</span>
                                                                                                                                                                                                                                                                                                                </div>
                                                                                                                                                                                                                                                                                                                <p class="chat-content">${note.content}</p>
                                                                                                                                                                                                                                                                                                            </li>
                                                                                                                                                                                                                                                                                                        `;
                            $('#notesList').prepend(newItem);
                            // Remove empty indicator if exists
                            $('#notesList').find('.text-muted.text-center').remove();
                            table.ajax.reload(null, false);
                        } else {
                            Swal.fire({
                                title: 'خطأ',
                                text: 'فشل حفظ الملاحظة.',
                                icon: 'error',
                                confirmButtonColor: '#dc2626'
                            });
                        }
                    },
                    error: function() {
                        Swal.fire({
                            title: 'خطأ',
                            text: 'حدث خطأ أثناء حفظ الملاحظة.',
                            icon: 'error',
                            confirmButtonColor: '#dc2626'
                        });
                    }
                });
            });

            // زر مسح محتوى النوت
            $('#clearNoteBtn').on('click', function() {
                $('#noteContent').val('');
            });

            // البحث المتقدم - تطبيق الفلاتر
            $('#applyFiltersBtn').on('click', function() {
                table.ajax.reload();
                $('#advancedSearchModal').modal('hide');
            });

            // البحث المتقدم - مسح الفلاتر
            $('#clearFiltersBtn').on('click', function() {
                $('#dateFrom').val('');
                $('#dateTo').val('');
                table.ajax.reload();
            });

            @if (auth()->user()->canDeleteOrders())
                // ============================================
                // Delete Functionality (Admins and Supervisors)
                // ============================================

                // Update selected count and toggle bulk delete button
                function updateBulkDeleteButton() {
                    const checkedBoxes = $('.order-checkbox:checked');
                    const count = checkedBoxes.length;
                    $('#selectedCount').text(count);

                    const $btn = $('#bulkDeleteBtn');
                    if (count > 0) {
                        $btn.html('<i class="fas fa-trash me-1"></i> حذف المحدد (<span id="selectedCount">' +
                            count + '</span>)');
                        $btn.prop('disabled', false).show();
                    } else {
                        $btn.prop('disabled', true).hide();
                    }
                }

                // Select/Deselect all orders
                $('#selectAllOrders').on('change', function() {
                    const isChecked = $(this).prop('checked');
                    $('.order-checkbox').prop('checked', isChecked);
                    updateBulkDeleteButton();
                });

                // Handle individual checkbox changes
                $(document).on('change', '.order-checkbox', function() {
                    updateBulkDeleteButton();

                    // Update "select all" checkbox state
                    const totalCheckboxes = $('.order-checkbox').length;
                    const checkedCheckboxes = $('.order-checkbox:checked').length;
                    $('#selectAllOrders').prop('checked', totalCheckboxes === checkedCheckboxes);
                });

                // Bulk delete handler
                $('#bulkDeleteBtn').on('click', function() {
                    const checkedBoxes = $('.order-checkbox:checked');
                    const orderIds = checkedBoxes.map(function() {
                        return $(this).val();
                    }).get();

                    if (orderIds.length === 0) {
                        Swal.fire({
                            title: 'تنبيه',
                            text: 'لم يتم تحديد أي طلبات للحذف.',
                            icon: 'warning',
                            confirmButtonColor: '#f59e0b'
                        });
                        return;
                    }

                    Swal.fire({
                        title: 'تأكيد الحذف الجماعي',
                        html: `هل أنت متأكد من حذف <strong>${orderIds.length}</strong> طلب؟<br><br>سيتم نقل الطلبات إلى سلة المحذوفات، ويمكن للأدمن استعادتها.`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'نعم، احذف',
                        cancelButtonText: 'إلغاء',
                        confirmButtonColor: '#dc2626',
                        cancelButtonColor: '#94a3b8',
                        reverseButtons: true
                    }).then((result) => {
                        if (!result.isConfirmed) return;

                        const $btn = $('#bulkDeleteBtn');
                        $btn.prop('disabled', true).html(
                            '<i class="fas fa-spinner fa-spin me-1"></i> جاري الحذف...');

                        $.ajax({
                            url: '{{ route('orders.bulkDelete') }}',
                            method: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}',
                                order_ids: orderIds
                            },
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        toast: true,
                                        position: 'top-end',
                                        icon: 'success',
                                        title: response.message,
                                        showConfirmButton: false,
                                        timer: 3000,
                                        timerProgressBar: true
                                    });
                                    $('#selectAllOrders').prop('checked', false);
                                    $('.order-checkbox').prop('checked', false);
                                    updateBulkDeleteButton();
                                    table.ajax.reload(null, false);
                                } else {
                                    Swal.fire({
                                        title: 'خطأ',
                                        text: response.message ||
                                            'حدث خطأ أثناء حذف الطلبات.',
                                        icon: 'error',
                                        confirmButtonColor: '#dc2626'
                                    });
                                    const remainingCount = $('.order-checkbox:checked')
                                        .length;
                                    if (remainingCount > 0) {
                                        $btn.prop('disabled', false).html(
                                            '<i class="fas fa-trash me-1"></i> حذف المحدد (<span id="selectedCount">' +
                                            remainingCount + '</span>)');
                                    } else {
                                        updateBulkDeleteButton();
                                    }
                                }
                            },
                            error: function(xhr) {
                                let message = 'حدث خطأ أثناء حذف الطلبات.';
                                if (xhr.responseJSON && xhr.responseJSON.message) {
                                    message = xhr.responseJSON.message;
                                }
                                Swal.fire({
                                    title: 'خطأ',
                                    text: message,
                                    icon: 'error',
                                    confirmButtonColor: '#dc2626'
                                });
                                const remainingCount = $('.order-checkbox:checked')
                                    .length;
                                if (remainingCount > 0) {
                                    $btn.prop('disabled', false).html(
                                        '<i class="fas fa-trash me-1"></i> حذف المحدد (<span id="selectedCount">' +
                                        remainingCount + '</span>)');
                                } else {
                                    updateBulkDeleteButton();
                                }
                            }
                        });
                    });
                });

                // Handle single order delete
                $(document).on('click', '.delete-order', function(e) {
                    e.preventDefault();
                    const orderId = $(this).data('id');

                    Swal.fire({
                        title: 'تأكيد حذف الطلب',
                        html: `هل أنت متأكد من حذف الطلب <strong>#${orderId}</strong>؟<br><br>سيتم نقل الطلب إلى سلة المحذوفات، ويمكن للأدمن استعادته.`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'نعم، احذف',
                        cancelButtonText: 'إلغاء',
                        confirmButtonColor: '#dc2626',
                        cancelButtonColor: '#94a3b8',
                        reverseButtons: true
                    }).then((result) => {
                        if (!result.isConfirmed) return;

                        $.ajax({
                            url: '/orders/' + orderId,
                            method: 'DELETE',
                            data: {
                                _token: '{{ csrf_token() }}'
                            },
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        toast: true,
                                        position: 'top-end',
                                        icon: 'success',
                                        title: response.message,
                                        showConfirmButton: false,
                                        timer: 2500,
                                        timerProgressBar: true
                                    });
                                    table.ajax.reload(null, false);
                                } else {
                                    Swal.fire({
                                        title: 'خطأ',
                                        text: response.message ||
                                            'فشل حذف الطلب.',
                                        icon: 'error',
                                        confirmButtonColor: '#dc2626'
                                    });
                                }
                            },
                            error: function(xhr) {
                                let message = 'حدث خطأ أثناء حذف الطلب.';
                                if (xhr.responseJSON && xhr.responseJSON.message) {
                                    message = xhr.responseJSON.message;
                                }
                                Swal.fire({
                                    title: 'خطأ',
                                    text: message,
                                    icon: 'error',
                                    confirmButtonColor: '#dc2626'
                                });
                            }
                        });
                    });
                });

                // Update bulk delete button on table draw
                table.on('draw', function() {
                    updateBulkDeleteButton();
                    $('#selectAllOrders').prop('checked', false);
                });
            @endif
            $(document).on('click', '.js-group-discount-details', function() {
                const trigger = this;
                const order = table.rows({ page: 'current' }).data().toArray()
                    .find(row => String(row.id) === trigger.dataset.orderId);
                const info = order?.discount_info;
                if (!info?.is_group) return;

                const { current, next, linked } = info.group_plans ?? {};
                const planLabel = (plan, fallback) => plan
                    ? [plan.title, plan.range].filter(Boolean).join(' · ')
                    : fallback;
                const remainingLabel = count => `متبقي ${count} طلب`;
                const linkedProgress = {
                    applied: 'الخطة مطبّقة حاليًا',
                    passed: 'المجموعة تجاوزت مدى الخطة',
                    no_range: 'الخطة بدون مدى طلبات',
                };
                const money = value => `${Number(value ?? 0).toFixed(2)} د.أ`;

                $('#groupDiscountName').text([...new Set([info.name, info.code].filter(Boolean))].join(' · '));
                $('#groupDiscountCount').text(info.group_count);
                $('#groupDiscountCurrentPlan').text(planLabel(current, 'لا توجد خطة مطبّقة عند العدد الحالي'));
                $('#groupDiscountNextPlan').text(planLabel(next, 'لا توجد خطة تالية'));
                $('#groupDiscountNextRemaining').text(next ? remainingLabel(next.remaining) : '');
                $('#groupDiscountLinkedPlan').text(planLabel(linked, 'لا توجد خطة مرتبطة بهذا الكود'));
                $('#groupDiscountLinkedRemaining').text(linked?.status === 'pending'
                    ? remainingLabel(linked.remaining)
                    : (linkedProgress[linked?.status] ?? ''));
                $('#groupDiscountLocked').toggleClass('d-none', !info.locked);
                $('#groupDiscountOriginalPrice').text(money(info.original_price));
                $('#groupDiscountAmount').text(money(info.discount_amount));
                $('#groupDiscountAppliedPrice').text(money(info.applied_price));

                const modal = $('#groupDiscountModal');
                modal.one('hidden.bs.modal', () => {
                    if (trigger.isConnected) trigger.focus();
                });
                modal.modal('show');
            });
        }); // ← نهاية $(document).ready()
    </script>
@endsection
