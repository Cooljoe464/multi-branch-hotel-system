<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDemoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'company' => ['required', 'string', 'max:190'],
            'properties_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'rooms_count' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'billing_interval' => ['required', 'in:monthly,annual'],
            'message' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
            'website' => ['nullable', 'string', 'max:0'],
            'started_at' => ['required', 'integer'],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.accepted' => 'Please agree to be contacted about your demo request.',
            'website.max' => 'This request could not be submitted.',
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                $startedAt = (int) $this->input('started_at');
                $elapsed = (int) round(microtime(true) * 1000) - $startedAt;

                if ($startedAt > 0 && $elapsed < 3000) {
                    $validator->errors()->add('name', 'Please take a moment to complete the form.');
                }
            },
        ];
    }
}
