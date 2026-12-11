<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

export interface SelectorFeature {
    id: number;
    key: string;
    name: string;
    description?: string | null;
    feature_type: string;
}

export interface SelectorModule {
    id: number;
    key: string;
    name: string;
    features: SelectorFeature[];
}

export interface FeatureSelectionState {
    enabled: boolean;
    value_type: string;
    value: string;
}

const props = defineProps<{
    modules: SelectorModule[];
    selections: Record<string, FeatureSelectionState>;
}>();

function isModuleAllSelected(mod: SelectorModule): boolean {
    if (mod.features.length === 0) {
        return false;
    }

    return mod.features.every(
        (feat) => props.selections[feat.key]?.enabled === true,
    );
}

function toggleModule(mod: SelectorModule, checked: boolean): void {
    for (const feat of mod.features) {
        if (props.selections[feat.key]) {
            props.selections[feat.key].enabled = checked;
        }
    }
}
</script>

<template>
    <div v-if="modules.length > 0" class="space-y-2.5">
        <div
            v-for="mod in modules"
            :key="mod.id"
            class="border-border/60 space-y-2 rounded-xl border p-3.5"
        >
            <label
                class="flex cursor-pointer items-center gap-2.5 text-sm font-semibold"
            >
                <Checkbox
                    :model-value="isModuleAllSelected(mod)"
                    @update:model-value="
                        (val) => toggleModule(mod, Boolean(val))
                    "
                />
                <span class="text-foreground">{{ mod.name }}</span>
            </label>
            <div class="space-y-2 pl-6">
                <div
                    v-for="feat in mod.features"
                    :key="feat.id"
                    class="flex items-center justify-between gap-3"
                >
                    <label
                        class="flex cursor-pointer items-start gap-2.5 text-sm"
                    >
                        <Checkbox
                            class="mt-0.5"
                            :model-value="selections[feat.key]?.enabled"
                            @update:model-value="
                                (val) => {
                                    if (selections[feat.key]) {
                                        selections[feat.key].enabled =
                                            Boolean(val);
                                    }
                                }
                            "
                        />
                        <span class="flex flex-col">
                            <span>{{ feat.name }}</span>
                            <span
                                v-if="feat.description"
                                class="text-muted-foreground text-xs"
                            >
                                {{ feat.description }}
                            </span>
                        </span>
                    </label>
                    <Input
                        v-if="
                            feat.feature_type !== 'boolean' &&
                            selections[feat.key]?.enabled
                        "
                        v-model="selections[feat.key].value"
                        class="h-8 w-24 text-right tabular-nums"
                        placeholder="Limit"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
