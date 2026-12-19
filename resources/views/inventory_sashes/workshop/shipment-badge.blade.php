@if($p['follow'] || $p['dispatch'])
    @once
        @push('scripts')
            @include('inventory_sashes.workshop.shipment-modal')
        @endpush
    @endonce
    <button class="tag ws-shipment-trigger" type="button" aria-haspopup="dialog" aria-controls="wsShipmentModal"
            data-bs-toggle="modal" data-bs-target="#wsShipmentModal" data-shipment-id="{{ $shipmentId }}"
            data-shipment-url="{{ route('workshop.shipment', $shipmentId) }}">
        دفعة <bdi dir="ltr">#{{ $shipmentId }}</bdi>
        <i class="mdi mdi-information-outline" aria-hidden="true"></i>
    </button>
@else
    <span class="tag">دفعة <bdi dir="ltr">#{{ $shipmentId }}</bdi></span>
@endif
