<div class="modal fade ws-shipment" id="wsShipmentModal" tabindex="-1" dir="rtl"
     aria-labelledby="wsShipmentTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="wsShipmentTitle" class="modal-title">
                    <i class="mdi mdi-package-variant-closed" aria-hidden="true"></i>
                    تفاصيل دفعة <bdi dir="ltr" data-shipment-number></bdi>
                </h2>
                <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
            </div>
            <div class="modal-body">
                <div data-shipment-status role="status"></div>
                <div data-shipment-content hidden>
                    <div class="ws-shipment-meta">
                        <span>مجموعة <bdi data-shipment-code></bdi></span>
                        <span data-shipment-count></span>
                    </div>
                    <div class="ws-shipment-address">
                        <strong><i class="mdi mdi-map-marker-outline" aria-hidden="true"></i> عنوان التوصيل</strong>
                        <div data-shipment-address></div>
                    </div>
                    <table aria-label="طلبات الدفعة">
                        <thead>
                            <tr><th scope="col">الطلب</th><th scope="col">اسم الطالب</th><th scope="col">المطلوب</th></tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="ws-shipment-total" hidden>
                <span>إجمالي التحصيل</span>
                <strong></strong>
            </div>
        </div>
    </div>
    <template>
        <tr>
            <td><a dir="ltr"></a></td>
            <td><bdi></bdi></td>
            <td></td>
        </tr>
    </template>
</div>
<script src="{{ asset('js/workshop-shipment.js') }}?v={{ filemtime(public_path('js/workshop-shipment.js')) }}" defer></script>
