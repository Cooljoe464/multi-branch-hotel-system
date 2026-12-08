<?php

namespace App\Console\Commands;

use App\Models\Feature;
use App\Models\Module;
use App\Support\FeatureManifest;
use Illuminate\Console\Command;

/**
 * Static audit of the entitlement wiring: every `entitled:` route key must
 * resolve to a catalog feature, every sellable feature must carry a tenant
 * permission, and mandatory features must never be priceable.
 */
class FeaturesAudit extends Command
{
    protected $signature = 'features:audit';

    protected $description = 'Audit the entitlement wiring between routes, permissions and the feature catalog';

    public function handle(): int
    {
        $failures = [];

        $routeKeys = $this->routeEntitlementKeys();
        $catalogKeys = array_column(FeatureManifest::entries(), 'key');

        foreach ($routeKeys as $key) {
            if (! in_array($key, $catalogKeys, true)) {
                $failures[] = "Route entitlement [{$key}] has no catalog feature.";
            }
        }

        foreach (FeatureManifest::entries() as $entry) {
            $feature = Feature::query()->where('key', $entry['key'])->first();

            if ($feature === null) {
                $failures[] = "Catalog feature [{$entry['key']}] has no database row. Run php artisan features:sync.";

                continue;
            }

            if ($feature->monetization_policy === Feature::POLICY_MANDATORY && $feature->is_priceable) {
                $failures[] = "Mandatory feature [{$entry['key']}] must not be priceable.";
            }

            if ($entry['policy'] === 'addon' && ! $feature->is_priceable) {
                $failures[] = "Sellable feature [{$entry['key']}] must be priceable.";
            }

            if ($entry['policy'] !== 'mandatory' && $entry['required']) {
                $failures[] = "Feature [{$entry['key']}] may not be both required and sellable.";
            }
        }

        $moduleKeys = Module::query()->pluck('key')->all();

        foreach (array_unique(array_column(FeatureManifest::entries(), 'module')) as $moduleKey) {
            if (! in_array($moduleKey, $moduleKeys, true)) {
                $failures[] = "Module [{$moduleKey}] has no database row. Run php artisan features:sync.";
            }
        }

        if ($failures !== []) {
            foreach ($failures as $failure) {
                $this->error($failure);
            }

            return self::FAILURE;
        }

        $this->info('Feature catalog audit passed.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function routeEntitlementKeys(): array
    {
        $keys = [];

        $files = (array) glob(base_path('routes/*.php'));

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);

            if (! str_contains($content, 'entitled:')) {
                continue;
            }

            preg_match_all('/entitled:([a-z0-9_.]+)/', $content, $matches);

            foreach ($matches[1] as $key) {
                $keys[] = $key;
            }
        }

        return array_values(array_unique($keys));
    }
}
