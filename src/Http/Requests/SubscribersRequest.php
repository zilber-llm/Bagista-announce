<?php

namespace Norea\Announce\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubscribersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
            'sent' => ['sometimes', 'array', 'max:500'],
            'sent.*' => ['integer', 'distinct'],
        ];
    }
}
