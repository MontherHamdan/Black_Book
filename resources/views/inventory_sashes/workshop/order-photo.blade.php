<a href="{{ $photo['url'] }}" class="od-photo" title="{{ $photo['label'] }}" target="_blank" rel="noopener" aria-label="تكبير صورة {{ $photo['label'] }}">
    <img src="{{ $photo['url'] }}" alt="{{ $photo['label'] }}">
    <i class="mdi mdi-magnify-plus-outline" aria-hidden="true"></i>
</a>
<small hidden>صورة {{ $photo['label'] }} غير متاحة</small>
