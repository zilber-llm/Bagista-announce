<?php

namespace Norea\Announce\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Norea\Announce\Services\ComingSoon;

class NotifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'email' => ['required', 'email:rfc', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email')]);
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $validator->errors()->any() && ! app(ComingSoon::class)->canSubscribe((int) $this->input('product_id'))) {
                $validator->errors()->add('product_id', trans('announce::app.shop.unavailable'));
            }
        }];
    }
}
