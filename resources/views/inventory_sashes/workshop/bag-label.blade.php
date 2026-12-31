@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'تسليم كيس #'.$bag->id)
@section('actions')
    <a href="{{ route('workshop.bags') }}">رجوع للحجز والأكياس</a>
@endsection
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-bags.css') }}?v={{ filemtime(public_path('assets/css/workshop-bags.css')) }}">
@endpush
@section('workshop_content')
@include('inventory_sashes.workshop.bag-locations')
<section class="stack bag-paper">
    <div class="bag-ticket">
        <strong>BLACKBOOK · كيس #{{ $bag->id }}</strong>
        <p>من {{ $names[$bag->from_stage] }}</p>
        <h2>إلى {{ $names[$bag->to_stage] }}</h2>
        @if(!$bag->received_at)
            <div id="bag-qr"></div>
            <bdi dir="ltr" id="bag-code">BB-{{ $bag->token }}</bdi>
        @else
            <p>تم الاستلام في <bdi>{{ $bag->received_at }}</bdi></p>
        @endif
        <p>{{ $lines->unique('order_id')->count() }} طلب · {{ $lines->sum('quantity') }} قطعة</p>
        @foreach($lines as $line)
            <div>#{{ $line->order_id }} · {{ $line->customer }} · {{ $line->name }} × {{ $line->quantity }}</div>
        @endforeach
    </div>
    @if(!$bag->received_at)
        <button type="button" id="print-bag"><i class="mdi mdi-printer-outline" aria-hidden="true"></i> طباعة ملصق الكيس</button>
    @endif
</section>
@endsection
@push('scripts')
    <script src="{{ asset('assets/libs/workshop-qr/qrcode.js') }}"></script>
    <script>
        if (document.getElementById('bag-code')) {
            const qr = qrcode(0, 'M');
            qr.addData(document.getElementById('bag-code').textContent);
            qr.make();
            document.getElementById('bag-qr').innerHTML = qr.createSvgTag(6, 24);
            document.getElementById('print-bag').addEventListener('click', () => window.print());
        }
    </script>
@endpush
