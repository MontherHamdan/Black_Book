@php($groupField = 'option_groups['.$g.']')
<section class="border rounded p-3" data-group="{{ $g }}">
    @isset($group['id'])
        <input type="hidden" name="{{ $groupField }}[id]" value="{{ $group['id'] }}">
    @endisset
    <div class="row g-2 align-items-end">
        <label class="col-md-5">
            <span class="form-label fw-bold">{{ __('inventory_sashes.group_name') }}</span>
            <input class="form-control" data-group-name name="{{ $groupField }}[name]" value="{{ $group['name'] ?? '' }}" required maxlength="120">
        </label>
        <label class="col-md-3">
            <span class="form-label fw-bold">{{ __('inventory_sashes.option_display') }}</span>
            <select class="form-select" data-display name="{{ $groupField }}[display]">
                @foreach(['choice', 'swatch'] as $display)
                    <option value="{{ $display }}" @selected(($group['display'] ?? 'choice') === $display)>{{ __('inventory_sashes.'.$display) }}</option>
                @endforeach
            </select>
        </label>
        <label class="col-md-3">
            <span class="form-label fw-bold">{{ __('inventory_sashes.answer_requirement') }}</span>
            <select class="form-select" name="{{ $groupField }}[is_required]">
                <option value="1">{{ __('inventory_sashes.answer_required') }}</option>
                <option value="0" @selected(!($group['is_required'] ?? true))>{{ __('inventory_sashes.answer_optional') }}</option>
            </select>
        </label>
        <div class="col-md-1">
            <button type="button" class="btn btn-outline-danger" data-remove-group aria-label="{{ __('inventory_sashes.remove_group') }}">
                <i class="mdi mdi-trash-can-outline" aria-hidden="true"></i>
            </button>
        </div>
    </div>
    <div data-values>
        @foreach((array) ($group['values'] ?? []) as $v => $value)
            @include('inventory_sashes.products.option-value', ['value' => (array) $value])
        @endforeach
    </div>
    <button type="button" class="btn product-editor-add mt-3" data-add-value>+ {{ __('inventory_sashes.add_value') }}</button>
</section>
