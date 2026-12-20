@foreach($items as $unit)
    <div class="od-unit ws-row">
        @unless($single)<b>قطعة <bdi>#{{ $unit->id }}</bdi></b>@endunless
        @if($unit->picked_at)
            <span>جمعها {{ $unit->picker }} · <bdi>{{ $unit->picked_at }}</bdi></span>
        @else
            @unless($single)
                <b>{{ $unit->name_ar ?: 'جاهزة للتجميع' }}</b>
                @if($unit->help_id) بانتظار رد المتابعة
                @elseif($unit->report_id) بانتظار الاعتماد
                @elseif($unit->stage_id && !$unit->worker_id) بانتظار التوزيع
                @endif
            @endunless
            @if($unit->worker && ($p['follow'] || $p['supervise']))
                <span><i class="mdi mdi-account-outline" aria-hidden="true"></i> {{ $unit->worker }}</span>
            @endif
            @if($unit->stand)
                <span><i class="mdi mdi-map-marker-outline" aria-hidden="true"></i> ستاند {{ $unit->stand }}@if(filled($unit->shelf)) · رف {{ $unit->shelf }}@endif</span>
            @endif
            @if($p['collect'] && !$unit->stage_id && !$order->dispatched_at)
                <form class="push" method="post" action="{{ route('workshop.pick',[$order->id,$unit->id]) }}">@csrf<button>جمعت القطعة</button></form>
            @endif
        @endif
    </div>
@endforeach
