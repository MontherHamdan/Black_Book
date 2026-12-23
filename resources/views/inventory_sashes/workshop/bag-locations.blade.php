@if(session('locations'))
    <section class="stack">
        <h2>مواقع القطع المنجزة</h2>
        @foreach(session('locations') as $label => $id)
            @if(isset($places[$id]))
                <div class="ws-row">
                    <b>{{ $label }}</b>
                    <span class="tag"><i class="mdi mdi-map-marker-outline" aria-hidden="true"></i> ستاند {{ $places[$id]->stand }} @if($places[$id]->shelf) · رف {{ $places[$id]->shelf }} @endif</span>
                </div>
            @endif
        @endforeach
    </section>
@endif
