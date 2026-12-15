@php
    $saved = $savedColors->get(is_scalar($row['id'] ?? null) ? (int) $row['id'] : 0);
    $images = $saved?->images ?? collect();
    $primary = $row['primary_image'] ?? $images->firstWhere('path', $saved?->image_path)?->id;
    $removed = (array) ($row['remove_images'] ?? []);
@endphp
<div class="product-color-row">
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
    <div class="color-photo">
        <label class="d-block">
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.color_images') }}</span>
            <input type="file" class="form-control" name="colors[{{ $index }}][images][]" accept="image/jpeg,image/png,image/webp" multiple>
        </label>
        @if($images->isNotEmpty())
            <div class="d-flex flex-wrap gap-2 mt-2">
                @foreach($images as $image)
                    <div class="border rounded p-1">
                        <a class="d-block text-center" href="{{ route('inventory-sashes.products.colorGalleryImage', [$product, $saved, $image]) }}" target="_blank" rel="noopener">
                            <img class="rounded" width="60" height="60" style="object-fit:cover"
                                src="{{ route('inventory-sashes.products.colorGalleryImage', [$product, $saved, $image]) }}"
                                alt="{{ __('inventory_sashes.color_image_number', ['number' => $loop->iteration]) }}">
                        </a>
                        <label class="d-block mt-1 small">
                            <input class="form-check-input" type="checkbox" name="colors[{{ $index }}][remove_images][]" value="{{ $image->id }}" data-remove-image @checked(in_array($image->id, $removed))>
                            {{ __('inventory_sashes.remove_color_image') }}
                        </label>
                    </div>
                @endforeach
            </div>
        @endif
        <label class="d-block mt-2">
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.primary_color_image') }}</span>
            <select class="form-select" name="colors[{{ $index }}][primary_image]" data-primary-image>
                <option value="">{{ __('inventory_sashes.automatic_color_image') }}</option>
                @foreach($images as $image)
                    <option value="{{ $image->id }}" @selected($primary == $image->id) @disabled(in_array($image->id, $removed))>{{ __('inventory_sashes.color_image_number', ['number' => $loop->iteration]) }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-color title="{{ __('inventory_sashes.remove_color') }}" aria-label="{{ __('inventory_sashes.remove_color') }}">
        <i class="mdi mdi-trash-can-outline" aria-hidden="true"></i>
    </button>
</div>
