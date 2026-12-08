<?php

namespace App\Http\Requests;

use App\Models\Branding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBrandingRequest extends FormRequest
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
            'app_name' => 'required|string|max:255',
            'logo' => 'nullable|image|mimes:jpeg,png,svg,webp|max:2048',
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'welcome_message' => 'nullable|string|max:1000',
            'footer_text' => 'nullable|string|max:255',
            'custom_css' => 'nullable|string|max:5000',
            'enabled_modules' => 'nullable|array',
            'enabled_modules.*' => ['string', Rule::in(Branding::AVAILABLE_MODULES)],
        ];
    }
}
