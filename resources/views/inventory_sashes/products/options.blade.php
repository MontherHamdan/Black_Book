@php
    $groups = old('option_groups', $product->optionGroups->toArray());
    $groups = is_array($groups) ? $groups : [];
    $savedValues = $product->optionGroups->flatMap->values->keyBy('id');
@endphp
<div id="wear-options">
    <x-inventory-sashes.product-accordion heading-id="option-groups-heading" :title="__('inventory_sashes.customization')"
        icon="tune-variant" :count="count($groups)" :expanded="$errors->hasAny(['option_groups', 'option_groups.*', 'wear_kind', 'extra_placement_price'])">
        <fieldset data-wear-fields>
            <input type="hidden" name="option_groups_present" value="1">
            <div class="row g-3">
                <label class="col-sm-6">
                    <span class="form-label fw-bold">{{ __('inventory_sashes.wear_kind') }}</span>
                    <select class="form-select" name="wear_kind">
                        @foreach(\App\Models\InventorySashes\Product::WEAR_KINDS as $kind)
                            <option value="{{ $kind }}" @selected(old('wear_kind', $product->wear_kind ?? 'other') === $kind)>{{ __('inventory_sashes.wear_'.$kind) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="col-sm-6">
                    <span class="form-label fw-bold">{{ __('inventory_sashes.extra_placement_price') }}</span>
                    <input type="number" class="form-control" min="0" step="0.01" name="extra_placement_price"
                        placeholder="0.00" value="{{ old('extra_placement_price', $product->extra_placement_price) }}">
                </label>
            </div>
            <div class="product-editor-accordion-toolbar mt-3">
                <p class="form-text m-0">{{ __('inventory_sashes.option_help') }}</p>
                <button type="button" class="btn product-editor-add" data-add-group>+ {{ __('inventory_sashes.add_group') }}</button>
            </div>
            <div id="option-groups" class="d-grid gap-3">
                @foreach($groups as $g => $group)
                    @include('inventory_sashes.products.option-group', ['group' => (array) $group])
                @endforeach
            </div>
            <template id="option-group-template">
                @include('inventory_sashes.products.option-group', ['g' => '__group__', 'group' => ['values' => [[]]]])
            </template>
            <template id="option-value-template">
                @include('inventory_sashes.products.option-value', ['g' => '__group__', 'v' => '__value__', 'value' => []])
            </template>
        </fieldset>
    </x-inventory-sashes.product-accordion>
</div>
