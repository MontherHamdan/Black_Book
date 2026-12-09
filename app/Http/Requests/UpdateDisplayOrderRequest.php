<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDisplayOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $order = $this->input('order');
        if (is_string($order)) {
            $this->merge(['order' => json_decode($order, true)]);
        }
    }

    public function rules(): array
    {
        return [
            'order' => ['required', 'array'],
            'order.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
