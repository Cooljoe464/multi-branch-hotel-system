<?php

namespace App\Http\Requests;

use App\Models\SitemapSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSitemapSettingsRequest extends FormRequest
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
            'is_enabled' => ['required', 'boolean'],
            'entries' => ['required', 'array'],
            'entries.*.enabled' => ['required', 'boolean'],
            'entries.*.priority' => ['required', 'numeric', 'between:0,1'],
            'entries.*.changefreq' => ['required', 'string', Rule::in(SitemapSetting::CHANGEFREQS)],
            'extra_urls' => ['nullable', 'array', 'max:50'],
            'extra_urls.*.url' => ['required', 'url', 'max:2048'],
            'extra_urls.*.priority' => ['required', 'numeric', 'between:0,1'],
            'extra_urls.*.changefreq' => ['required', 'string', Rule::in(SitemapSetting::CHANGEFREQS)],
        ];
    }
}
