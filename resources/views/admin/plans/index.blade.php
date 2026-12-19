@extends('admin.discount-codes.layout')

@section('discountContent')
<div class="row">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <!-- Header Section -->
            <div class="d-flex justify-content-between align-items-center p-3">
                <h1 class="mb-0 text-primary">{{ $discountPrefix ? __('workshop.plans') : 'Plans' }}</h1>
                <a href="{{ route($discountPrefix.'plans.create') }}" class="btn btn-success">
                    <i class="fas fa-plus me-1"></i> {{ $discountPrefix ? 'إضافة خطة' : 'Add New Plan' }}
                </a>
            </div>

            <!-- Table Section -->
            <div class="card-body">
                @if($discountPrefix)
                    @include('inventory_sashes.workshop.discount-filters', ['list' => 'plans'])
                @endif
                <table id="responsive-datatable" class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th class="text-center">ID</th>
                            <th class="text-center">{{ $discountPrefix ? 'اسم الخطة' : 'Title' }}</th>
                            <th class="text-center">{{ $discountPrefix ? 'سعر الدفتر' : 'Book Price' }}</th>
                            <th class="text-center">مدى الطلبات</th>
                            <th class="text-center">الخصم لكل طلب</th>
                            <th class="text-center">{{ $discountPrefix ? 'المزايا' : 'Features' }}</th>
                            <th class="text-center">{{ $discountPrefix ? 'الإجراءات' : 'Actions' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($plans as $plan)
                        <tr data-min="{{ $plan->min_orders }}" data-max="{{ $plan->max_orders }}">
                            <td class="text-center">{{ $plan->id }}</td>
                            <td class="text-center">{{ $plan->title }}</td>
                            <td class="text-center">{{ $plan->book_price }} JOD</td>
                            <td class="text-center">
                                @if ($plan->min_orders === null)
                                    <span class="badge bg-warning text-dark">بدون مدى — لا يؤثر على الخصم</span>
                                @else
                                    {{ $plan->rangeLabel() }}
                                @endif
                            </td>
                            <td class="text-center">{{ $plan->discount_price }} د.أ</td>
                            <td class="text-center">
                                @if($plan->features && count($plan->features) > 0)
                                    <ul class="list-unstyled mb-0">
                                        @foreach($plan->features as $feature)
                                            <li><i class="mdi mdi-check-circle text-success me-1"></i>{{ $feature }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="dropdown">
                                    <button type="button" class="btn btn-link dropdown-toggle p-1" id="dropdownMenuButton{{ $plan->id }}"
                                        data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ $discountPrefix ? 'إجراءات' : 'Actions' }} #{{ $plan->id }}">
                                        <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end"
                                        aria-labelledby="dropdownMenuButton{{ $plan->id }}">
                                        <li>
                                            <a href="{{ route($discountPrefix.'plans.edit', $plan) }}"
                                                class="dropdown-item" title="Edit Plan">
                                                <i class="fas fa-edit me-2"></i>{{ $discountPrefix ? 'تعديل' : 'Edit' }}
                                            </a>
                                        </li>
                                        <li>
                                            <form action="{{ route($discountPrefix.'plans.destroy', $plan) }}"
                                                method="POST" id="delete-form-{{ $plan->id }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button"
                                                    class="dropdown-item text-danger sa-warning-btn">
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
                                    <td colspan="7" class="text-center text-muted">No plans found.</td>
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
