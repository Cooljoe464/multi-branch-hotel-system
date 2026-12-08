<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeoSettingsRequest extends FormRequest
{
    /**
     * Robots directives the public site can emit.
     *
     * @var list<string>
     */
    public const ROBOTS_OPTIONS = [
        'index,follow',
        'noindex,follow',
        'index,nofollow',
        'noindex,nofollow',
    ];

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
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'seo_keywords' => ['nullable', 'string', 'max:255'],
            'seo_robots' => ['required', 'string', Rule::in(self::ROBOTS_OPTIONS)],
            'google_site_verification' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'seo_title.max' => 'Keep the site title under 70 characters so search engines do not truncate it.',
            'seo_description.max' => 'Keep the meta description under 320 characters.',
        ];
    }
}
