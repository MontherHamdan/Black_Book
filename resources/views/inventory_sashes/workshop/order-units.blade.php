        @if($line->quantity>$items->count())<div class="notice warn">{{ $line->quantity-$items->count() }} قطعة بانتظار توفر المخزون.</div>@endif
        @foreach($items as $unit)
            <div class="entry ws-row">
                <b>قطعة #{{ $unit->id }}</b>
                @if($unit->picked_at)<span class="tag">جمعها {{ $unit->picker }} · {{ $unit->picked_at }}</span>
                @else
                    <span class="tag">{{ $unit->name_ar ?: 'جاهزة للتجميع' }}</span>
                    @if($unit->worker && ($p['follow'] || $p['supervise'])){{ $unit->worker }}@endif
                    @if($unit->help_id) بانتظار المتابعة @elseif($unit->report_id) بانتظار الاعتماد @endif
                    @if($unit->stand)<b>{{ $unit->stand }} {{ $unit->shelf }}</b>@endif
                    @if($p['collect'] && !$unit->stage_id && !$order->dispatched_at)
                        <form class="push" method="post" action="{{ route('workshop.pick',[$order->id,$unit->id]) }}">@csrf<button>جمعت القطعة</button></form>
                    @endif
                @endif
            </div>
        @endforeach
