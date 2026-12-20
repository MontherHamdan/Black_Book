@php
    $product = $card['product'];
    $hex = fn ($value, $default) => preg_match('/^#[0-9a-f]{6}$/iD', $value ?? '') ? $value : $default;
    $parts = collect($card['fields'])->groupBy(fn ($field) => $field['placement'] ? 'embroidery' : 'other');
@endphp
<section class="od-product" style="--cloth:{{ $hex($card['color']?->hex, '#24314e') }};--thread:{{ $hex($card['thread'], '#ffcb67') }}">
    <div class="od-bar">
        <h2><i class="mdi mdi-school-outline" aria-hidden="true"></i> {{ $product->name }}</h2>
        <span class="ghost tag">الكمية {{ $line->quantity }}</span>
        @if($line->unit_cents !== null)<b class="push">{{ $money($line->unit_cents * $line->quantity) }}</b>@endif
    </div>
    @include('inventory_sashes.workshop.order-status', ['states' => $statuses[$line->id]])
    <div class="od-overview">
        <div class="od-gallery">
            @forelse($card['photos'] as $photo)
                @include('inventory_sashes.workshop.order-photo')
            @empty
                <span class="od-no-photo"><i class="mdi mdi-image-outline" aria-hidden="true"></i> لا توجد صورة للمنتج</span>
            @endforelse
        </div>
        <div>
            <div class="od-specs">
                @foreach($card['attributes'] as $attr)
                    <div>
                        <small>{{ $attr['label'] }}</small>
                        <b>@if($attr['hex'])<i class="od-swatch" style="background:{{ $hex($attr['hex'], 'transparent') }}" aria-hidden="true"></i>@endif{{ $attr['value'] }}</b>
                    </div>
                @endforeach
            </div>
            @if($card['originalLabel'])
                <p>المواصفات عند الطلب · {{ $card['originalLabel'] }}</p>
            @endif
            @if($line->unit_cents !== null)
                <div class="od-prices">
                    @if($card['base'] !== null)
                        <div><small>سعر القطعة</small><b>{{ $money($card['base']) }}</b></div>
                        <div><small>الإضافات</small><b>{{ $money($line->unit_cents - $card['base']) }}</b></div>
                    @endif
                    <div><small>القطعة مع الإضافات</small><b>{{ $money($line->unit_cents) }}</b></div>
                </div>
            @endif
        </div>
    </div>
    @foreach(['embroidery' => 'أماكن التطريز', 'other' => 'تفاصيل التنفيذ'] as $section => $title)
        @continue(!$parts->has($section))
        <h3>{{ $title }}</h3>
        <div class="od-fields">
            @foreach($parts[$section] as $field)
                <div class="od-field">
                    @if($field['illustration'])
                        @include('inventory_sashes.workshop.order-photo', ['photo' => ['label' => $field['label'], 'url' => $field['illustration']]])
                    @elseif($field['placement'])
                        @include('inventory_sashes.workshop.order-placement')
                    @endif
                    <div>
                        <small>{{ $field['label'] }}</small>
                        @if(filled($field['value']))<strong class="copy">{{ $field['value'] }}</strong>@endif
                        @if($field['upload'])@include('inventory_sashes.workshop.order-photo', ['photo' => $field['upload']])@endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
    @if($card['uploads'])
        <div class="ws-row od-uploads">
            @foreach($card['uploads'] as $photo)
                @include('inventory_sashes.workshop.order-photo')
                <b>{{ $photo['label'] }}</b>
            @endforeach
        </div>
    @endif
    @if(filled($card['notes']))<div class="od-notes"><b>ملاحظات التنفيذ</b><div class="copy">{{ $card['notes'] }}</div></div>@endif
</section>
