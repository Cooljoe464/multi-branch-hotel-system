<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\BrandingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $app_name
 * @property string $currency_code
 * @property string $currency_symbol
 * @property string|null $logo_path
 * @property string|null $primary_color
 * @property string|null $secondary_color
 * @property string|null $accent_color
 * @property string|null $favicon_path
 * @property string|null $custom_css
 * @property string|null $welcome_message
 * @property string|null $footer_text
 * @property list<string>|null $enabled_modules
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read string|null $logo_url
 */
class Branding extends Model
{
    /** @use HasFactory<BrandingFactory> */
    use HasFactory;

    /** @var list<string> */
    public const AVAILABLE_MODULES = [
        'spa',
        'ordering',
        'concierge',
        'loyalty',
        'wifi_upsell',
    ];

    protected $fillable = [
        'app_name',
        'currency_code',
        'currency_symbol',
        'logo_path',
        'primary_color',
        'secondary_color',
        'accent_color',
        'favicon_path',
        'custom_css',
        'welcome_message',
        'footer_text',
        'enabled_modules',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled_modules' => 'array',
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
        return static::query()->orderBy('id')->first()
            ?? static::query()->create([
                'app_name' => config('app.name', 'Laravel'),
            ]);
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return Storage::disk('r2')->temporaryUrl(
            $this->logo_path,
            now()->addMinutes(60 * 24 * 7),
        );
    }

    /**
     * @param  UploadedFile|mixed  $file
     */
    public function setLogo(mixed $file): void
    {
        $this->deleteLogo();

        if (! $file instanceof UploadedFile) {
            return;
        }

        $path = $file->store('branding', 'r2');

        $this->update(['logo_path' => $path]);
    }

    public function deleteLogo(): void
    {
        if ($this->logo_path && Storage::disk('r2')->exists($this->logo_path)) {
            Storage::disk('r2')->delete($this->logo_path);
        }

        $this->update(['logo_path' => null]);
    }
}
