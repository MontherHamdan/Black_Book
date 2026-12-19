@if($discount)
    @once
        @push('scripts')
            @include('admin.order.partials.discount-details', ['workshop' => true])
        @endpush
    @endonce
    @if($compact ?? false)
        <button type="button" class="order-discount-trigger discount-code-button"
                aria-haspopup="dialog" aria-controls="orderDiscountModal"
                data-bs-toggle="modal" data-bs-target="#orderDiscountModal"
                data-order-discount="{{ \Illuminate\Support\Js::encode($discount) }}">
            <bdi>{{ $discount['code'] }}</bdi>
            <i class="fas fa-info-circle" aria-hidden="true"></i>
        </button>
    @else
        <span data-order-discount-cell="{{ \Illuminate\Support\Js::encode($discount) }}" data-show-code>
            <bdi>{{ $discount['code'] }}</bdi>
        </span>
    @endif
@elseif(isset($order->coupon))
    <bdi>{{ $order->coupon }}</bdi>
@endif
