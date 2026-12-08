<?php

namespace App\Console\Commands;

use App\Models\Feature;
use App\Models\Module;
use App\Support\FeatureManifest;
use Illuminate\Console\Command;

/**
 * Creates or updates the module/feature catalog rows from the code-backed
 * manifest. Never deletes rows without --prune.
 */
class FeaturesSync extends Command
{
    protected $signature = 'features:sync {--prune : Remove catalog rows that are no longer in the manifest}';

    protected $description = 'Sync the platform feature catalog from the code-backed manifest';

    public function handle(): int
    {
        $syncedFeatures = 0;

        foreach (FeatureManifest::entries() as $entry) {
            $module = Module::query()->updateOrCreate(
                ['key' => $entry['module']],
                [
                    'name' => ucfirst($entry['module']),
                    'description' => 'Commercial module group.',
                    'icon' => 'Package',
                    'sort_order' => 0,
                    'is_active' => true,
                ],
            );

            $feature = Feature::query()->updateOrCreate(
                ['key' => $entry['key']],
                [
                    'module_id' => $module->id,
                    'name' => $entry['key'],
                    'description' => $entry['description'],
                    'feature_type' => $entry['type'],
                    'monetization_policy' => $entry['policy'],
                    'is_required' => $entry['required'],
                    'is_priceable' => ! $entry['required'],
                    'unit' => $entry['unit'],
                    'config' => ['description' => $entry['description']],
                    'is_active' => true,
                ],
            );

            if ($feature->wasRecentlyCreated) {
                $syncedFeatures++;
            }
        }

        // A module is core when at least one of its features ships in every
        // plan. Modules made only of add-ons and metered usage are add-ons.
        $coreModuleIds = Feature::query()
            ->where('monetization_policy', Feature::POLICY_INCLUDED)
            ->pluck('module_id')
            ->unique()
            ->all();

        Module::query()->update(['billing_kind' => Module::BILLING_ADDON]);
        Module::query()->whereIn('id', $coreModuleIds)->update(['billing_kind' => Module::BILLING_CORE]);

        if ($this->option('prune')) {
            $known = FeatureManifest::entries();

            Feature::query()
                ->whereNotIn('key', array_column($known, 'key'))
                ->where('monetization_policy', '!=', Feature::POLICY_MANDATORY)
                ->delete();

            Module::query()
                ->whereNotIn('key', array_column($known, 'module'))
                ->whereHas('features', fn ($q) => $q->where('monetization_policy', '!=', Feature::POLICY_MANDATORY))
                ->delete();
        }

        $this->info("Synced {$syncedFeatures} features from the manifest.");

        return self::SUCCESS;
    }
}
