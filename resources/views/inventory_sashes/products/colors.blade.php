@php
    $savedColors = $product->colors->keyBy('id');
    $rows = old('colors', $product->colors->map->only(['id', 'name', 'hex'])->all());
    $rows = is_array($rows) ? array_values($rows) : [];
@endphp
<section class="border rounded p-3 mb-3" aria-labelledby="color-heading">
    <input type="hidden" name="colors_present" value="1">
    <div class="d-flex align-items-center justify-content-between gap-2">
        <h5 class="m-0" id="color-heading">{{ __('inventory_sashes.optional_product_colors') }}</h5>
        <button type="button" id="add-color" class="btn btn-sm btn-outline-success">
            <i class="mdi mdi-plus" aria-hidden="true"></i> {{ __('inventory_sashes.add_color') }}
        </button>
    </div>
    <div id="color-rows">
        @foreach($rows as $index => $row)
            @include('inventory_sashes.products.color-row', ['row' => (array) $row])
        @endforeach
    </div>
    <template id="color-template">
        @include('inventory_sashes.products.color-row', ['index' => '__index__', 'row' => []])
    </template>
    <div id="color-help" class="form-text" @if(!$rows) hidden @endif>
        {{ __('inventory_sashes.image_help', ['size' => min(5, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]) }}
        @if($errors->any())<div>{{ __('inventory_sashes.reselect_files') }}</div>@endif
    </div>
</section>
