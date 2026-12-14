@php($saved = $savedColors->get((int) ($row['id'] ?? 0)))
<div class="product-color-row" data-image-field>
    @if($saved)
        <input type="hidden" name="colors[{{ $index }}][id]" value="{{ $saved->id }}">
    @endif
    <label>
        <span class="form-label fw-bold d-block">{{ __('inventory_sashes.color_swatch') }}</span>
        <input type="color" class="form-control form-control-color w-100" name="colors[{{ $index }}][hex]" value="{{ $row['hex'] ?? '#000000' }}" required>
    </label>
    <label>
        <span class="form-label fw-bold d-block">{{ __('inventory_sashes.color_name') }}</span>
        <input type="text" class="form-control" name="colors[{{ $index }}][name]" maxlength="80" value="{{ $row['name'] ?? '' }}" required>
    </label>
    <div class="color-photo d-flex align-items-center gap-2">
        <img class="rounded border" width="58" height="58" style="object-fit:cover"
             @if($saved?->image_path) src="{{ route('inventory-sashes.products.colorImage', [$product, $saved->id]) }}" @else hidden @endif
             alt="{{ __('inventory_sashes.color_image') }}">
        <div class="flex-grow-1">
            <label class="d-block">
                <span class="form-label fw-bold d-block">{{ __('inventory_sashes.optional_color_image') }}</span>
                <input type="file" class="form-control" name="colors[{{ $index }}][image]" accept="image/jpeg,image/png,image/webp">
            </label>
            @if($saved?->image_path)
                <label class="mt-1 small">
                    <input class="form-check-input" type="checkbox" name="colors[{{ $index }}][remove_image]" value="1" @checked(!empty($row['remove_image']))>
                    {{ __('inventory_sashes.remove_color_image') }}
                </label>
            @endif
        </div>
    </div>
    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-color title="{{ __('inventory_sashes.remove_color') }}" aria-label="{{ __('inventory_sashes.remove_color') }}">
        <i class="mdi mdi-trash-can-outline" aria-hidden="true"></i>
    </button>
</div>
