<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Platform-owner configuration for the public sitemap. Entries are keyed by
 * route name so a stale URL can never be emitted after a route is removed.
 *
 * @property int $id
 * @property bool $is_enabled
 * @property array<string, array{enabled: bool, priority: string, changefreq: string}>|null $entries
 * @property array<int, array{url: string, priority: string, changefreq: string}>|null $extra_urls
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SitemapSetting extends Model
{
    /**
     * Pages that may be published, with their defaults.
     *
     * @var array<string, array{label: string, priority: string, changefreq: string}>
     */
    public const DEFAULT_ENTRIES = [
        'home' => ['label' => 'Home', 'priority' => '1.0', 'changefreq' => 'weekly'],
        'marketing.pricing' => ['label' => 'Pricing', 'priority' => '0.9', 'changefreq' => 'monthly'],
        'marketing.security' => ['label' => 'Security & trust', 'priority' => '0.7', 'changefreq' => 'monthly'],
        'marketing.contact' => ['label' => 'Contact / demo', 'priority' => '0.8', 'changefreq' => 'monthly'],
        'booking.index' => ['label' => 'Book a stay', 'priority' => '0.9', 'changefreq' => 'daily'],
        'marketing.legal.privacy' => ['label' => 'Privacy policy', 'priority' => '0.3', 'changefreq' => 'yearly'],
        'marketing.legal.terms' => ['label' => 'Terms of service', 'priority' => '0.3', 'changefreq' => 'yearly'],
        'marketing.legal.dpa' => ['label' => 'Data processing addendum', 'priority' => '0.3', 'changefreq' => 'yearly'],
    ];

    /** @var list<string> */
    public const CHANGEFREQS = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    protected $fillable = ['is_enabled', 'entries', 'extra_urls'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'entries' => 'array',
            'extra_urls' => 'array',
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
        return static::query()->firstOrCreate([], [
            'is_enabled' => true,
            'entries' => static::defaultEntries(),
            'extra_urls' => [],
        ]);
    }

    /**
     * @return array<string, array{enabled: bool, priority: string, changefreq: string}>
     */
    public static function defaultEntries(): array
    {
        $entries = [];

        foreach (self::DEFAULT_ENTRIES as $routeName => $defaults) {
            $entries[$routeName] = [
                'enabled' => true,
                'priority' => $defaults['priority'],
                'changefreq' => $defaults['changefreq'],
            ];
        }

        return $entries;
    }

    /**
     * Merge stored entries over the defaults so newly added pages appear
     * without a migration.
     *
     * @return array<string, array{label: string, enabled: bool, priority: string, changefreq: string}>
     */
    public function resolvedEntries(): array
    {
        $stored = $this->entries ?? [];

        $resolved = [];

        foreach (self::DEFAULT_ENTRIES as $routeName => $defaults) {
            $entry = $stored[$routeName] ?? [];

            $resolved[$routeName] = [
                'label' => $defaults['label'],
                'enabled' => (bool) ($entry['enabled'] ?? true),
                'priority' => (string) ($entry['priority'] ?? $defaults['priority']),
                'changefreq' => (string) ($entry['changefreq'] ?? $defaults['changefreq']),
            ];
        }

        return $resolved;
    }

    /**
     * @return list<array{loc: string, lastmod: string, changefreq: string, priority: string}>
     */
    public function urls(): array
    {
        $urls = [];

        foreach ($this->resolvedEntries() as $routeName => $entry) {
            if (! $entry['enabled'] || ! Route::has($routeName)) {
                continue;
            }

            $urls[] = [
                'loc' => route($routeName),
                'lastmod' => now()->toAtomString(),
                'changefreq' => $entry['changefreq'],
                'priority' => $entry['priority'],
            ];
        }

        foreach ($this->extra_urls ?? [] as $extra) {
            $url = is_string($extra['url'] ?? null) ? $extra['url'] : null;

            if ($url === null || $url === '') {
                continue;
            }

            $urls[] = [
                'loc' => $url,
                'lastmod' => now()->toAtomString(),
                'changefreq' => (string) ($extra['changefreq'] ?? 'monthly'),
                'priority' => (string) ($extra['priority'] ?? '0.5'),
            ];
        }

        // Public room type pages for every active branch.
        $branchIds = Branch::query()->where('is_active', true)->pluck('id');

        foreach (RoomType::query()
            ->whereIn('branch_id', $branchIds)
            ->where('is_active', true)
            ->where('is_public', true)
            ->whereNotNull('slug')
            ->orderBy('id')
            ->get() as $roomType) {
            $branch = Branch::query()->find($roomType->branch_id);

            if ($branch === null) {
                continue;
            }

            $url = route('booking.room-type', [
                'branch' => $branch->slug,
                'room_type' => $roomType->slug,
            ]);

            $urls[] = [
                'loc' => $url,
                'lastmod' => $roomType->updated_at?->toAtomString() ?? now()->toAtomString(),
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ];
        }

        return $urls;
    }
}
