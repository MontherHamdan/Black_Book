@if($discount)
    @once
        @push('scripts')
            @include('admin.order.partials.discount-details', ['workshop' => true])
        @endpush
    @endonce
    <span data-order-discount-cell="{{ \Illuminate\Support\Js::encode($discount) }}" data-show-code>
        <bdi>{{ $discount['code'] }}</bdi>
    </span>
@elseif(isset($order->coupon))
    <bdi>{{ $order->coupon }}</bdi>
@endif
