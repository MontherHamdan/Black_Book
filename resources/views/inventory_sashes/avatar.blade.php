@if(auth()->user()->image)
    <img src="{{ asset('storage/' . auth()->user()->image) }}" alt="" class="sash-avatar rounded-circle">
@else
    @php
        $initials = collect(explode(' ', auth()->user()->name))
            ->filter(fn ($part) => strlen($part) > 0)
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    @endphp
    <span class="sash-avatar rounded-circle bg-secondary text-white d-inline-flex align-items-center justify-content-center" aria-hidden="true">
        {{ $initials ?: 'A' }}
    </span>
@endif
