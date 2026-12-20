@php
    $product = $card['product'];
    $hex = fn ($value, $fallback) => preg_match('/^#[0-9a-f]{6}$/iD', $value ?? '') ? $value : $fallback;
    $parts = collect($card['fields'])->groupBy(fn ($field) => $field['placement'] ? 'placements' : 'other');
@endphp
<div class="job-product" style="--cloth:{{ $hex($card['color']?->hex, '#24314e') }};--thread:{{ $hex($card['thread'], '#d6a33e') }}">
    <div class="job-spec">
        @if($card['photos'])
            @include('inventory_sashes.workshop.order-photo', ['photo' => $card['photos'][0]])
        @endif
        <div>
            <h3>{{ $product->name }}</h3>
            <dl>
                @foreach($card['attributes'] as $attribute)
                    <div>
                        <dt>{{ $attribute['label'] }}</dt>
                        <dd>@if($attribute['hex'])<span class="job-color" style="background:{{ $hex($attribute['hex'], 'transparent') }}" aria-hidden="true"></span>@endif{{ $attribute['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
            @if($card['originalLabel'])<p>{{ $card['originalLabel'] }}</p>@endif
        </div>
    </div>
    @if($parts->isNotEmpty() || filled($card['notes']) || $card['uploads'])
        <div class="job-instructions">
            @foreach(['placements' => 'أماكن التطريز', 'other' => 'تفاصيل التنفيذ'] as $section => $title)
                @continue(!$parts->has($section))
                <h3>{{ $title }}</h3>
                <dl>
                    @foreach($parts[$section] as $field)
                        <div>
                            <dt>
                                @if($field['illustration'])
                                    @include('inventory_sashes.workshop.order-photo', ['photo' => ['label' => $field['label'], 'url' => $field['illustration']]])
                                @elseif($field['placement'])
                                    @include('inventory_sashes.workshop.order-placement')
                                @endif
                                {{ $field['label'] }}
                            </dt>
                            <dd>
                                @if(filled($field['value']))<bdi class="copy">{{ $field['value'] }}</bdi>@endif
                                @if($field['upload'])@include('inventory_sashes.workshop.order-photo', ['photo' => $field['upload']])@endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endforeach
            @if(filled($card['notes']))
                <div class="job-notes"><b>ملاحظات التنفيذ</b><div class="copy">{{ $card['notes'] }}</div></div>
            @endif
            @foreach($card['uploads'] as $photo)
                <div class="job-upload">
                    @include('inventory_sashes.workshop.order-photo')
                    <b>{{ $photo['label'] }}</b>
                </div>
            @endforeach
        </div>
    @endif
</div>
