<section class="card mb-3" dir="rtl">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:12px">
            <div>
                <strong>تعديل الطلب من العميل:</strong>
                <span class="badge {{ $order->customer_edit_enabled ? 'badge-success' : 'badge-secondary' }}">
                    {{ $order->customer_edit_enabled ? 'مفتوح' : 'مقفل' }}
                </span>
                @if($order->customer_edited_at)
                    <div class="text-danger mt-2"><strong>عدّل العميل هذا الطلب</strong> — {{ $order->customer_edited_at->format('Y-m-d H:i') }}. راجع التغييرات قبل متابعة التجهيز.</div>
                @endif
            </div>
            @if(auth()->user()->isAdmin() || auth()->user()->isSupervisor())
                <form method="POST" action="{{ route('orders.customerEditing', $order->id) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="version" value="{{ app(\App\Services\CustomerOrderEditing::class)->version($order) }}">
                    <input type="hidden" name="enabled" value="{{ $order->customer_edit_enabled ? '0' : '1' }}">
                    <button type="submit" class="btn {{ $order->customer_edit_enabled ? 'btn-danger' : 'btn-success' }}">
                        {{ $order->customer_edit_enabled ? 'إيقاف تعديل العميل' : 'السماح للعميل بالتعديل' }}
                    </button>
                </form>
            @endif
        </div>
        @php
            $editLabels = [
                'username_ar'=>'الاسم بالعربية', 'username_en'=>'الاسم بالإنجليزية', 'user_phone_number'=>'هاتف العميل',
                'delivery_number_one'=>'هاتف التوصيل', 'delivery_number_two'=>'هاتف إضافي', 'delivery_target'=>'وجهة التوصيل',
                'governorate_id'=>'المحافظة', 'city_id'=>'المدينة', 'area_id'=>'المنطقة', 'delivery_university_id'=>'جامعة التوصيل',
                'book_type_id'=>'نوع الدفتر', 'book_color_id'=>'لون الدفتر', 'book_design_id'=>'التصميم',
                'pages_number'=>'عدد الصفحات', 'is_sponge'=>'الإسفنج', 'gift_type'=>'نوع الإهداء', 'gift_title'=>'نص الإهداء',
                'book_decorations_id'=>'الزخرفة', 'decoration_note'=>'ملاحظات الزخرفة', 'svg_title'=>'عبارة الدفتر', 'svg_id'=>'العبارة المختارة',
                'note'=>'ملاحظات العميل', 'product_question'=>'سؤال المنتج', 'product_answer'=>'إجابة المنتج',
                'front_image_id'=>'الصورة الأمامية', 'back_image_ids'=>'الصور الخلفية', 'custom_design_image_id'=>'صور التصميم الخاص',
                'additional_image_id'=>'الصور الداخلية', 'additional_images_placement'=>'مكان الصور الداخلية', 'transparent_printing_id'=>'الطباعة الشفافة',
                'custom_decoration_upload_id'=>'ملف الزخرفة الخاصة', 'custom_gift_upload_id'=>'ملف الإهداء الخاص',
                'university_id'=>'الجامعة', 'university_major_id'=>'التخصص', 'diploma_id'=>'الدبلوم', 'diploma_major_id'=>'تخصص الدبلوم',
                'user_type'=>'نوع الدراسة', 'user_gender'=>'الفئة', 'final_price'=>'السعر قبل الخصم', 'final_price_with_discount'=>'المجموع النهائي',
            ];
            $editEvents = $order->editEvents()->paginate(15, ['*'], 'edit_history');
            $displayEditValue = fn ($value) => is_array($value) ? implode('، ', $value) : (is_bool($value) ? ($value ? 'نعم' : 'لا') : ($value ?? '—'));
        @endphp
        @if($editEvents->isNotEmpty())
            <details class="mt-3" @if(request()->has('edit_history')) open @endif>
                <summary style="cursor:pointer">سجل تعديل العميل وفتح وإغلاق التعديل</summary>
                @foreach($editEvents as $event)
                    <div class="border rounded p-3 my-2">
                        <strong>{{ ['customer_updated'=>'تعديل من العميل', 'editing_opened'=>'تم فتح التعديل', 'editing_closed'=>'تم إغلاق التعديل'][$event->action] ?? $event->action }}</strong>
                        — {{ $event->actor_name }} — {{ $event->created_at->format('Y-m-d H:i') }}
                        @if($event->changes)
                            <div class="table-responsive mt-2"><table class="table table-sm">
                                <thead><tr><th>البيان</th><th>قبل</th><th>بعد</th></tr></thead>
                                <tbody>@foreach($event->changes as $field => $change)
                                    <tr><td>{{ $editLabels[$field] ?? $field }}</td><td style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $displayEditValue($change['before']) }}</td><td style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $displayEditValue($change['after']) }}</td></tr>
                                @endforeach</tbody>
                            </table></div>
                        @endif
                    </div>
                @endforeach
                {{ $editEvents->withQueryString()->links() }}
            </details>
        @endif
    </div>
</section>
