@php
    $placement = $order->additional_images_placement;
    $hasImages = ($imagesCount ?? 0) > 0;
@endphp

@if (filled($placement) || $hasImages)
    @php
        $placementConfig = match ($placement) {
            'distributed' => [
                'label' => 'موزعة داخل الدفتر',
                'icon' => 'fas fa-th-large',
                'style' => 'background: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;',
            ],
            'beginning' => [
                'label' => 'في بداية الدفتر (غير موزعة)',
                'icon' => 'fas fa-images',
                'style' => 'background: #e0e7ff; border: 1px solid #a5b4fc; color: #1e1b4b;',
            ],
            default => [
                'label' => filled($placement) ? $placement : 'غير محدد',
                'icon' => 'fas fa-question-circle',
                'style' => 'background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155;',
            ],
        };
    @endphp
    <div class="mb-3 d-flex {{ ($align ?? 'center') === 'center' ? 'justify-content-center' : 'justify-content-start' }}">
        <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill fw-bold"
            style="{{ $placementConfig['style'] }} font-size: 0.9rem;">
            <i class="{{ $placementConfig['icon'] }}"></i>
            <span>توزيع الصور الداخلية:</span>
            <span>{{ $placementConfig['label'] }}</span>
        </div>
    </div>
@endif
