@php
    $label = $field['label'];
    $position = match (true) {
        str_contains($label, 'يمين') && str_contains($label, 'بالعرض') => 'right-cross',
        preg_match('/شمال|يسار/u', $label) && str_contains($label, 'بالعرض') => 'left-cross',
        str_contains($label, 'يمين') => 'right',
        (bool) preg_match('/شمال|يسار/u', $label) => 'left',
        str_contains($label, 'خلف') => 'back',
        str_contains($label, 'بالعرض') => 'cross',
        str_contains($label, 'الأعلى') => 'top',
        str_contains($label, 'الداخل') => 'inside',
        str_contains($label, 'الجنب') => 'side',
        default => null,
    };
@endphp
@if(in_array($product->wear_kind, ['sash', 'american_sash']) && in_array($position, ['right','left','back','cross','right-cross','left-cross']))
    <svg class="od-position" viewBox="0 0 52 52" aria-hidden="true">
        @if($position === 'back')
            <path fill="var(--cloth)" d="M5 15 19 6q7 5 14 0l14 9-5 29-16-6-16 6z"/>
            <path d="M15 22h22m-19 6h16" stroke="var(--thread)" stroke-width="3"/>
        @else
            <path fill="var(--cloth)" d="M15 5h22l7 39-12 4-5-35h-2l-5 35-12-4z"/>
            @if(str_ends_with($position, 'cross'))
                @if($position !== 'right-cross')<path d="m11 35 10 2" stroke="var(--thread)" stroke-width="4"/>@endif
                @if($position !== 'left-cross')<path d="m31 37 10-2" stroke="var(--thread)" stroke-width="4"/>@endif
            @else
                <path d="{{ $position === 'right' ? 'M33 14l4 22' : 'M19 14l-4 22' }}" stroke="var(--thread)" stroke-width="4" stroke-linecap="round"/>
            @endif
        @endif
    </svg>
@elseif($product->wear_kind === 'cap' && in_array($position, ['top','inside','side']))
    <svg class="od-position" viewBox="0 0 52 52" aria-hidden="true">
        <path fill="var(--cloth)" d="M10 21h32v15q-16 12-32 0z"/>
        <path fill="var(--cloth)" stroke="var(--sash-paper)" stroke-width="2" d="M1 17 26 5l25 12-25 12z"/>
        @if($position === 'inside')
            <ellipse cx="26" cy="39" rx="15" ry="6" stroke="var(--cloth)" stroke-width="3" fill="var(--thread)"/>
        @else
            <path d="{{ $position === 'top' ? 'M18 17h16' : 'M28 35l10-4' }}" stroke="var(--thread)" stroke-width="4" stroke-linecap="round"/>
        @endif
    </svg>
@else
    <i class="mdi mdi-map-marker-outline" aria-hidden="true"></i>
@endif
