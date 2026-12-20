@php
    $single = $line->quantity === 1;
    $icons = ['done' => 'check-circle-outline', 'work' => 'progress-clock', 'waiting' => 'clock-outline', 'missing' => 'alert-outline'];
@endphp
<div class="od-status" role="group" aria-labelledby="status-{{ $line->id }}">
    <div class="od-status-label" id="status-{{ $line->id }}">
        {{ $single ? 'حالة القطعة' : 'حالة القطع' }}
        @if($single && $items->isNotEmpty())<bdi>#{{ $items->first()->id }}</bdi>@endif
        @if(isset($states[0]['embroidered']) && count(array_unique(array_column($states, 'embroidered'))) === 1)
            <span>· {{ $states[0]['embroidered'] ? 'مع تطريز' : 'بدون تطريز' }}</span>
        @endif
    </div>
    @foreach($states as $state)
        <div class="od-status-row od-status-{{ $state['tone'] }}">
            <i class="mdi mdi-{{ $icons[$state['tone']] }}" aria-hidden="true"></i>
            <div class="od-status-text">
                <strong>@if(!$single && $state['kind'] !== 'missing')<bdi dir="ltr">{{ $state['quantity'] }} ×</bdi> @endif{{ $state['title'] }}</strong>
                @if($state['detail'])<span>{{ $state['detail'] }}</span>@endif
            </div>
            @if($state['kind'] === 'missing')
                @if($p['supervise'])
                    <a class="ws-button push" href="{{ route('workshop.production.new', ['order_line' => $line->id]) }}">
                        <i class="mdi mdi-plus" aria-hidden="true"></i> إنشاء أمر إنتاج
                    </a>
                @else
                    <span>اطلب من مشرف الإنتاج إنشاء أمر لتغطية النقص.</span>
                @endif
            @endif
        </div>
    @endforeach
    @if($items->isNotEmpty())
        @if($single)
            @include('inventory_sashes.workshop.order-units')
        @else
            <details @if($p['collect'] && $items->whereNull('stage_id')->whereNull('picked_at')->isNotEmpty()) open @endif>
                <summary>تفاصيل القطع ومواقعها ({{ $items->count() }})</summary>
                @include('inventory_sashes.workshop.order-units')
            </details>
        @endif
    @endif
</div>
