@extends('admin.discount-codes.layout')

@section('discountContent')
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm border-0">
                <!-- Header Section -->
                <div class="d-flex justify-content-between align-items-center p-3">
                    <h1 class="mb-0 text-primary">{{ $discountPrefix ? __('workshop.codes') : 'Discount Codes' }}</h1>
                    <a href="{{ route($discountPrefix.'discount-codes.create') }}" class="btn btn-success">
                        <i class="fas fa-plus me-1"></i> {{ $discountPrefix ? 'إضافة كود خصم' : 'Add New Discount Code' }}
                    </a>
                </div>

                <!-- Table Section -->
                <div class="card-body">
                    <!-- DataTable -->
                    @if($discountPrefix)
                        @include('inventory_sashes.workshop.discount-filters', ['list' => 'codes'])
                    @endif
                    <table id="responsive-datatable" class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th class="text-center">ID</th>
                                <th class="text-center discount-name">{{ $discountPrefix ? 'اسم الكود' : 'Code Name' }}</th>
                                <th class="text-center discount-code">{{ $discountPrefix ? 'كود الخصم' : 'Discount Code' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'النوع' : 'Type' }}</th>
                                <th class="text-center">حالة الكود</th>
                                <th class="text-center">فترة الصلاحية</th>
                                <th class="text-center discount-usage">{{ $discountPrefix ? 'الاستخدام' : 'Times Used (الاستخدام)' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'قيمة الخصم' : 'Discount Value' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'نوع الخصم' : 'Discount Type' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'الهاتف' : 'Phone 1' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'الهاتف الاحتياطي' : 'Phone 2' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'الجامعة' : 'University' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'المحافظة' : 'Governorate' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'المدينة' : 'City' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'الحي' : 'Area' }}</th>
                                <th class="text-center">{{ $discountPrefix ? 'الإجراءات' : 'Actions' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($discountCodes as $code)
                                @php
                                    $availability = $code->availabilityStatus();
                                    $availabilityLabel = match ($availability) {
                                        'inactive' => 'غير فعّال',
                                        'scheduled' => 'لم يبدأ بعد',
                                        'expired' => 'منتهي الصلاحية',
                                        default => 'فعّال',
                                    };
                                @endphp
                                <tr @if($discountPrefix)
                                    data-kind="{{ $code->is_group ? 'group' : 'individual' }}"
                                    data-status="{{ $availability }}" data-plan="{{ $code->plan_id }}"
                                    data-method="{{ $code->is_group ? 'plan' : $code->discount_type }}"
                                    data-pending="{{ $code->pending_group_orders_count > 0 ? 1 : 0 }}"
                                    @endif>
                                    <td class="text-center fw-bold text-secondary">{{ $code->id }}</td>
                                    <td class="text-center fw-bold text-dark discount-name">{{ $code->code_name ?? '-' }}</td>
                                    <td class="text-center discount-code" data-search="{{ $code->discount_code }}" data-order="{{ $code->discount_code }}">
                                        @if($discountPrefix)
                                            @include('inventory_sashes.workshop.discount-badge', ['discount' => $details[$code->id], 'compact' => true])
                                        @else
                                            <span class="badge bg-light text-dark border p-2 fs-6">{{ $code->discount_code }}</span>
                                        @endif
                                    </td>

                                    <td class="text-center">
                                        @if($code->is_group)
                                            <span
                                                class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-2">
                                                <i class="fas fa-users me-1"></i> مجموعة
                                            </span>
                                            <div class="small text-muted mt-1 fw-bold">{{ $code->plan->title ?? 'No Plan' }}</div>
                                        @else
                                            <span
                                                class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-3 py-2">
                                                <i class="fas fa-user me-1"></i> فردي
                                            </span>
                                        @endif
                                    </td>

                                    <td class="text-center">
                                        <span class="badge {{ $availability === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $availabilityLabel }}</span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <div>البدء {{ $code->starts_on?->toDateString() ?? '—' }}</div>
                                        <div>الانتهاء {{ $code->ends_on?->toDateString() ?? '—' }}</div>
                                    </td>
                                    <td class="text-center discount-usage" data-order="{{ $code->orders_count }}">
                                        @if($discountPrefix)
                                            <a href="{{ route('workshop.orders', ['discount_code_id' => $code->id]) }}">طلبات الملابس ({{ $code->orders_count }})</a>
                                            @if($code->is_group)
                                                @if($code->expected_order_count)<div>العدد المتوقع {{ $code->expected_order_count }} طلب</div>@endif
                                                @if($code->pending_group_orders_count)<div>{{ $code->pending_group_orders_count }} بانتظار تثبيت السعر</div>@endif
                                                <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('workshop.group', $code) }}">مراجعة الدفعة</a>
                                            @endif
                                        @else
                                            <a href="{{ route('all-orders.index', ['discount_code_id' => $code->id]) }}">{{ $code->orders_count }} طلب فعّال للدفاتر</a>
                                            @if($code->canceled_orders_count)<div>{{ $code->canceled_orders_count }} ملغي</div>@endif
                                            @if($code->is_group)
                                                @if($code->pending_group_orders_count)<div>{{ $code->pending_group_orders_count }} بانتظار تثبيت السعر</div>@endif
                                                <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('discount-codes.group', $code) }}">مراجعة طلبات الدفاتر وتثبيت الأسعار</a>
                                            @endif
                                            @if(isset($workshopUsage))
                                                <div class="mt-2">
                                                    <a class="btn btn-sm btn-outline-success" href="{{ $code->is_group ? route('workshop.group', $code->id) : route('workshop.orders', ['discount_code_id' => $code->id]) }}">
                                                        طلبات الملابس ({{ $workshopUsage->get($code->id, 0) }})
                                                    </a>
                                                </div>
                                            @endif
                                        @endif
                                    </td>

                                    <td class="text-center fw-bold">
                                        @if($code->is_group)
                                            <span class="text-success">{{ $discountPrefix ? $details[$code->id]['group_discount'] : $code->effectiveDiscount($code->orders_count)['value'] }} JOD</span>
                                        @else
                                            {{ $code->discount_value }} {{ $code->discount_type === 'percentage' ? '%' : 'JOD' }}
                                        @endif
                                    </td>
                                    <td class="text-center text-muted">
                                        @if($code->is_group)
                                            {{ $discountPrefix ? 'حسب الخطة' : 'By Plan' }}
                                        @else
                                            {{ $discountPrefix ? ($code->discount_type === 'percentage' ? 'نسبة مئوية' : 'مبلغ ثابت') : ucfirst($code->discount_type) }}
                                        @endif
                                    </td>
                                    <td class="text-center fw-bold">{{ $code->user_phone_number ?: '-' }}</td>
                                    <td class="text-center text-muted">{{ $code->delivery_number_two ?: '-' }}</td>
                                    <td class="text-center">{{ $code->university?->name ?? $code->university?->name_ar ?? '-' }}</td>
                                    <td class="text-center">{{ $code->governorate ? $code->governorate->name_ar : '-' }}</td>
                                    <td class="text-center">{{ $code->city ? $code->city->name_ar : '-' }}</td>
                                    <td class="text-center text-muted">{{ $code->area ? $code->area->name_ar : '-' }}</td>
                                    <td class="text-center">
                                        <!-- Actions Dropdown -->
                                        <div class="dropdown">
                                            <button type="button" class="btn btn-link dropdown-toggle p-1" id="dropdownMenuButton{{ $code->id }}"
                                                data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ $discountPrefix ? 'إجراءات' : 'Actions' }} #{{ $code->id }}">
                                                <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end"
                                                aria-labelledby="dropdownMenuButton{{ $code->id }}">
                                                <!-- Edit Action -->
                                                <li>
                                                    <a href="{{ route($discountPrefix.'discount-codes.edit', $code) }}" class="dropdown-item"
                                                        title="Edit Discount Code">
                                                        <i class="fas fa-edit me-2"></i>{{ $discountPrefix ? 'تعديل' : 'Edit' }}
                                                    </a>
                                                </li>
                                                <!-- Delete Action -->
                                                <li>
                                                    <form action="{{ route($discountPrefix.'discount-codes.destroy', $code) }}" method="POST"
                                                        id="delete-form-{{ $code->id }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="button" class="dropdown-item text-danger sa-warning-btn">
                                                            <i class="fas fa-trash me-2"></i>{{ $discountPrefix ? 'حذف' : 'Delete' }}
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                @unless($discountPrefix)
                                    <tr>
                                        <td colspan="16" class="text-center text-muted">No discount codes found.</td>
                                    </tr>
                                @endunless
                            @endforelse
                        </tbody>
                    </table>


                </div>
            </div>
        </div>
    </div>
@endsection
