<?php

namespace Norea\Announce\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Norea\Announce\Services\AnnouncementSettings;
use Norea\Announce\Services\ComingSoon;

class NotifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'email' => ['required', 'email:rfc', 'max:255'],
        ];

        if (app(AnnouncementSettings::class)->consentRequired()) {
            $rules['consent'] = ['required', 'accepted'];
        }

        return $rules;
    }

    /** Describe the action needed rather than exposing internal field names. */
    public function messages(): array
    {
        return [
            'consent.required' => trans('announce::settings.consent-error'),
            'consent.accepted' => trans('announce::settings.consent-error'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email')]);
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            if (
                ! app(AnnouncementSettings::class)->enabled()
                || ! app(ComingSoon::class)->canSubscribe((int) $this->input('product_id'))
            ) {
                $validator->errors()->add('product_id', trans('announce::app.shop.unavailable'));
            }
        }];
    }
}
