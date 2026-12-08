<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMarketingSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Global Admin') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tagline' => ['nullable', 'string', 'max:160'],
            'sales_email' => ['nullable', 'email:rfc', 'max:190'],
            'sales_phone' => ['nullable', 'string', 'max:40'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
            'demo_notification_email' => ['nullable', 'email:rfc', 'max:190'],
            'support_hours' => ['nullable', 'string', 'max:160'],
            'legal_entity_name' => ['nullable', 'string', 'max:190'],
            'office_address' => ['nullable', 'string', 'max:500'],
            'social_links' => ['nullable', 'array'],
            'social_links.*' => ['nullable', 'url', 'max:255'],
            'ga4_measurement_id' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,20}$/'],
            'annual_discount_percent' => ['required', 'integer', 'min:0', 'max:50'],
            'wordmark_light' => ['nullable', 'file', 'mimes:svg,png,webp', 'max:2048'],
            'wordmark_dark' => ['nullable', 'file', 'mimes:svg,png,webp', 'max:2048'],
            'og_image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ga4_measurement_id.regex' => 'Use a GA4 measurement ID in the format G-XXXXXXXXXX.',
        ];
    }
}
