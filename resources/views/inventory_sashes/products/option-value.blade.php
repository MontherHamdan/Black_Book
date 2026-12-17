@php
    $field = 'option_groups['.$g.'][values]['.$v.']';
    $savedOption = $savedValues->get((int) ($value['id'] ?? 0));
@endphp
<div class="mt-3 p-3 bg-light rounded" data-value="{{ $v }}" data-option-ref="{{ $savedOption ? 'id-'.$savedOption->id : 'new-'.$g.'-'.$v }}">
    @if($savedOption)
        <input type="hidden" name="{{ $field }}[id]" value="{{ $savedOption->id }}">
    @endif
    <div class="row g-2 align-items-end">
        <label class="col-sm">
            <span class="form-label">{{ __('inventory_sashes.option_name') }}</span>
            <input class="form-control" data-value-name name="{{ $field }}[name]" required maxlength="100" value="{{ $value['name'] ?? '' }}">
        </label>
        <label class="col-sm">
            <span class="form-label">{{ __('inventory_sashes.option_note') }}</span>
            <input class="form-control" name="{{ $field }}[note]" maxlength="255" value="{{ $value['note'] ?? '' }}">
        </label>
        <label class="col-sm-2">
            <span class="form-label">{{ __('inventory_sashes.price_delta') }}</span>
            <input class="form-control" name="{{ $field }}[price_delta]" type="number" min="0" step="0.01" value="{{ $value['price_delta'] ?? 0 }}">
        </label>
        <label class="col-sm-auto" data-swatch>
            <span class="form-label">{{ __('inventory_sashes.color_swatch') }}</span>
            <input type="color" class="form-control form-control-color" name="{{ $field }}[hex]" value="{{ $value['hex'] ?? '#151517' }}">
        </label>
        <label class="col-sm-auto product-editor-check mb-2">
            <input class="form-check-input" type="checkbox" data-default name="{{ $field }}[is_default]" value="1" @checked(!empty($value['is_default']))>
            {{ __('inventory_sashes.option_default') }}
        </label>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center mt-2" data-image-field>
        <img class="rounded border" width="52" height="52" style="object-fit:contain" alt="{{ __('inventory_sashes.option_image') }}"
            @if($savedOption?->image_path) src="{{ route('inventory-sashes.products.optionImage', [$product, $savedOption]) }}" @else hidden @endif>
        <label class="flex-grow-1">
            <span class="form-label">{{ __('inventory_sashes.option_image') }}</span>
            <input class="form-control" type="file" name="{{ $field }}[image]" accept="image/jpeg,image/png,image/webp">
        </label>
        @if($savedOption?->image_path)
            <label class="product-editor-check">
                <input class="form-check-input" type="checkbox" name="{{ $field }}[remove_image]" value="1" @checked(!empty($value['remove_image']))>
                {{ __('inventory_sashes.remove_color_image') }}
            </label>
        @endif
        <button class="btn btn-outline-danger align-self-end" type="button" data-remove-value>{{ __('inventory_sashes.remove_value') }}</button>
    </div>
</div>
