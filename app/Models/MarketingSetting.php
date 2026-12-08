<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Platform-owner settings for the public marketing site. Marketing assets are
 * stored on the public disk so their URLs never expire, unlike the temporary
 * R2 URLs used for in-app branding.
 *
 * @property int $id
 * @property string|null $tagline
 * @property string|null $wordmark_light_path
 * @property string|null $wordmark_dark_path
 * @property string|null $og_image_path
 * @property string|null $sales_email
 * @property string|null $sales_phone
 * @property string|null $whatsapp_number
 * @property string|null $demo_notification_email
 * @property string|null $support_hours
 * @property string|null $legal_entity_name
 * @property string|null $office_address
 * @property array<string, string>|null $social_links
 * @property string|null $ga4_measurement_id
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $seo_keywords
 * @property string $seo_robots
 * @property string|null $google_site_verification
 * @property int $annual_discount_percent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string|null $wordmark_light_url
 * @property-read string|null $wordmark_dark_url
 * @property-read string|null $og_image_url
 */
class MarketingSetting extends Model
{
    protected $fillable = [
        'tagline',
        'wordmark_light_path',
        'wordmark_dark_path',
        'og_image_path',
        'sales_email',
        'sales_phone',
        'whatsapp_number',
        'demo_notification_email',
        'support_hours',
        'legal_entity_name',
        'office_address',
        'social_links',
        'ga4_measurement_id',
        'seo_title',
        'seo_description',
        'seo_keywords',
        'seo_robots',
        'google_site_verification',
        'annual_discount_percent',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'annual_discount_percent' => 'integer',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeInstance(Builder $query): Builder
    {
        return $query->where('id', 1);
    }

    public static function instance(): static
    {
        return static::query()->firstOrCreate(
            [],
            ['annual_discount_percent' => (int) config('marketing.annual_discount_percent', 15)],
        );
    }

    public function getWordmarkLightUrlAttribute(): ?string
    {
        return $this->publicUrl($this->wordmark_light_path);
    }

    public function getWordmarkDarkUrlAttribute(): ?string
    {
        return $this->publicUrl($this->wordmark_dark_path);
    }

    public function getOgImageUrlAttribute(): ?string
    {
        return $this->publicUrl($this->og_image_path);
    }

    public function setWordmark(mixed $file, string $variant): void
    {
        $field = $variant === 'dark' ? 'wordmark_dark_path' : 'wordmark_light_path';

        if (! $file instanceof UploadedFile) {
            return;
        }

        $this->deleteFile($this->{$field});

        $this->update([$field => $file->store('marketing', 'public')]);
    }

    public function deleteWordmark(string $variant): void
    {
        $field = $variant === 'dark' ? 'wordmark_dark_path' : 'wordmark_light_path';

        $this->deleteFile($this->{$field});

        $this->update([$field => null]);
    }

    public function setOgImage(mixed $file): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        $this->deleteFile($this->og_image_path);

        $this->update(['og_image_path' => $file->store('marketing', 'public')]);
    }

    public function deleteOgImage(): void
    {
        $this->deleteFile($this->og_image_path);

        $this->update(['og_image_path' => null]);
    }

    private function publicUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }
}
