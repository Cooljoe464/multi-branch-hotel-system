<?php

namespace App\Services\Feature;

use App\Models\Addon;
use App\Models\Feature;
use App\Models\Module;
use Illuminate\Support\Collection;

/**
 * Lookup layer over the platform feature catalog. The manifest is the
 * source of truth for which code-backed features exist; the database rows
 * are the source of truth for what is currently sellable and priced.
 */
class FeatureCatalogService
{
    /**
     * @return array<string, mixed>|null
     */
    public function module(string $key): ?array
    {
        $module = Module::query()->where('key', $key)->first();

        if ($module === null) {
            return null;
        }

        return [
            'id' => $module->id,
            'key' => $module->key,
            'name' => $module->name,
            'is_active' => $module->is_active,
        ];
    }

    public function feature(string $key): ?Feature
    {
        return Feature::query()->where('key', $key)->where('is_active', true)->first();
    }

    /**
     * @return Collection<int, Feature>
     */
    public function features(?string $moduleKey = null): Collection
    {
        $query = Feature::query()->with('module')->orderBy('id');

        if ($moduleKey !== null) {
            $query->whereHas('module', fn ($q) => $q->where('key', $moduleKey));
        }

        /** @var Collection<int, Feature> $features */
        $features = $query->get();

        return $features;
    }

    /**
     * The entitlement keys currently granted by an add-on, or an empty
     * list when the add-on does not exist.
     *
     * @return array<int, array{entitlement_key: string, value: string, value_type: string}>
     */
    public function addonFeatures(?int $addonId = null, ?string $addonKey = null): array
    {
        $query = Addon::query();

        if ($addonId !== null) {
            $query->whereKey($addonId);
        }

        if ($addonKey !== null) {
            $query->where('key', $addonKey);
        }

        /** @var Addon $addon */
        $addon = $query->first();

        if ($addon === null) {
            return [];
        }

        return $addon->features()
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($feature): array => [
                'entitlement_key' => $feature->entitlement_key,
                'value' => $feature->value,
                'value_type' => $feature->value_type,
            ])
            ->all();
    }
}
