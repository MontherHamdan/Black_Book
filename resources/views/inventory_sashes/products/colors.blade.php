@php
    $savedColors = $product->colors->keyBy('id');
    $rows = old('colors', $product->colors->map->only(['id', 'name', 'hex'])->all());
    $rows = is_array($rows) ? array_values($rows) : [];
@endphp
<x-inventory-sashes.product-accordion heading-id="color-heading" :title="__('inventory_sashes.product_colors')"
    icon="palette-outline" :count="count($rows)" :expanded="$errors->hasAny(['colors', 'colors.*'])">
    <input type="hidden" name="colors_present" value="1">
    <button type="button" id="add-color" class="btn product-editor-add">
        <i class="mdi mdi-plus" aria-hidden="true"></i> {{ __('inventory_sashes.add_color') }}
    </button>
    <div id="color-rows">
        @foreach($rows as $index => $row)
            @include('inventory_sashes.products.color-row', ['row' => (array) $row])
        @endforeach
    </div>
    <template id="color-template">
        @include('inventory_sashes.products.color-row', ['index' => '__index__', 'row' => []])
    </template>
    <div id="color-help" class="form-text mt-3" @if(!$rows) hidden @endif>
        {{ __('inventory_sashes.image_help', ['size' => min(5, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]) }}
        @if($errors->any())<div>{{ __('inventory_sashes.reselect_files') }}</div>@endif
    </div>
</x-inventory-sashes.product-accordion>
