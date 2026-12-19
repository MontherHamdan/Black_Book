@if($place)
    {{ $place->stand }} · {{ $place->shelf !== '' ? 'رف '.$place->shelf : 'الستاند كامل' }}
@else
    لم يصل إلى رف بعد
@endif
