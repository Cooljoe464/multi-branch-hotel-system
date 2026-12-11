<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import {
    CheckCircle2,
    Plus,
    Settings2,
    ShieldCheck,
    XCircle,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ChartCard from '@/components/analytics/ChartCard.vue';
import MfaRequiredBanner from '@/components/MfaRequiredBanner.vue';
import ModuleFeatureSelector, {
    type FeatureSelectionState,
} from '@/components/platform/ModuleFeatureSelector.vue';

interface FeatureRow {
    id: number;
    key: string;
    name: string;
    description: string | null;
    feature_type: string;
    monetization_policy: string;
    is_priceable: boolean;
    is_required: boolean;
}

interface ModuleRow {
    id: number;
    key: string;
    name: string;
    billing_kind: string;
    features: FeatureRow[];
}

interface PriceRow {
    id: number;
    amount_minor: number;
    currency: string;
    interval: string;
    status: string;
    effective_from: string;
    effective_until: string | null;
    subscribers_count?: number;
}

interface VersionFeatureRow {
    entitlement_key: string;
    value_type: string;
    value: string;
}

interface VersionRow {
    id: number;
    version: number;
    status: string;
    published_at: string | null;
    subscribers_count?: number;
    features: VersionFeatureRow[];
    prices: PriceRow[];
}

interface PlanRow {
    id: number;
    key: string;
    name: string;
    description: string | null;
    highlights: string[];
    currency: string;
    sort_order: number;
    is_active: boolean;
    is_enterprise: boolean;
    versions: VersionRow[];
}

interface AddonRow {
    id: number;
    key: string;
    name: string;
    module: string | null;
    features: { entitlement_key: string; value: string }[];
    prices: PriceRow[];
}

interface ApprovalRow {
    id: number;
    action: string;
    created_at: string | null;
}

interface PendingApprovalRow {
    id: number;
    action: string;
    payload: Record<string, unknown> | null;
    requested_by: number | null;
    requester_email: string | null;
    created_at: string | null;
}

const props = defineProps<{
    modules: ModuleRow[];
    plans: PlanRow[];
    addons: AddonRow[];
    approvals: ApprovalRow[];
    pendingApprovals?: PendingApprovalRow[];
    isGlobalAdmin?: boolean;
    annualDiscountPercent?: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Catalog & Pricing', href: '#' },
        ],
    },
});

const page = usePage();
const currentUserId = computed<number | null>(
    () => (page.props.auth?.user?.id as number | undefined) ?? null,
);
const pendingList = computed(() => props.pendingApprovals ?? []);

function formatMinor(amountMinor: number, currency: string): string {
    return `${currency} ${(amountMinor / 100).toLocaleString(undefined, {
        minimumFractionDigits: 2,
    })}`;
}

function slugify(value: string): string {
    return value
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

// ── Create Plan Modal ───────────────────────────────────────────────────────
const showCreatePlan = ref(false);
const createPlanForm = useForm({
    name: '',
    key: '',
    currency: 'NGN',
    reason: '',
});
const createPlanFeatures = reactive<Record<string, FeatureSelectionState>>({});
const editPlanFeatures = reactive<Record<string, FeatureSelectionState>>({});

function initFeatureSelections(
    target: Record<string, FeatureSelectionState>,
    existing: VersionFeatureRow[] = [],
): void {
    const existingMap = new Map(
        existing.map((item) => [item.entitlement_key, item]),
    );

    for (const mod of props.modules) {
        for (const feat of mod.features) {
            if (!planFeatureKeys.value.has(feat.key)) {
                continue;
            }

            const current = existingMap.get(feat.key);
            target[feat.key] = {
                enabled: current !== undefined,
                value_type:
                    feat.feature_type === 'boolean' ? 'boolean' : 'integer',
                value:
                    current?.value ??
                    (feat.feature_type === 'boolean' ? 'true' : '1'),
            };
        }
    }
}

function serializeFeatureSelections(
    target: Record<string, FeatureSelectionState>,
): Array<{ entitlement_key: string; value_type: string; value: string }> {
    return Object.entries(target)
        .filter(
            ([key, state]) => state.enabled && planFeatureKeys.value.has(key),
        )
        .map(([entitlement_key, state]) => ({
            entitlement_key,
            value_type: state.value_type,
            value:
                state.value_type === 'boolean'
                    ? 'true'
                    : String(state.value || '1'),
        }));
}

const featureNameByKey = computed(() => {
    const map = new Map<string, string>();
    for (const mod of props.modules) {
        for (const feat of mod.features) {
            map.set(feat.key, feat.name);
        }
    }
    return map;
});

function featureLabel(key: string): string {
    return featureNameByKey.value.get(key) ?? key;
}

// ── Core / Paid module grouping ─────────────────────────────────────────────
// Plans carry only the core modules; paid features are sold as add-ons.
const coreModules = computed(() =>
    props.modules.filter((mod) => mod.billing_kind === 'core'),
);
const addonModules = computed(() =>
    props.modules.filter((mod) => mod.billing_kind !== 'core'),
);

// Feature keys a plan may carry: core (included) features plus numeric limits.
const planFeatureKeys = computed(() => {
    const keys = new Set<string>();
    for (const mod of props.modules) {
        for (const feat of mod.features) {
            if (
                feat.monetization_policy === 'included' ||
                feat.feature_type === 'limit'
            ) {
                keys.add(feat.key);
            }
        }
    }
    return keys;
});

const planModules = computed(() =>
    props.modules
        .map((mod) => ({
            ...mod,
            features: mod.features.filter((feat) =>
                planFeatureKeys.value.has(feat.key),
            ),
        }))
        .filter((mod) => mod.features.length > 0),
);

// ── Pricing preview ─────────────────────────────────────────────────────────
function latestPublishedPrice(
    prices: PriceRow[],
    interval: string,
): PriceRow | null {
    // Rows arrive sorted by effective_from descending from the server.
    return (
        prices.find(
            (price) =>
                price.interval === interval && price.status === 'published',
        ) ??
        prices.find((price) => price.interval === interval) ??
        null
    );
}

function derivedAnnualMinor(monthlyMinor: number): number {
    const discount = Number(props.annualDiscountPercent ?? 15);

    return Math.round(monthlyMinor * 12 * (1 - discount / 100));
}

interface IntervalPrices {
    monthly: PriceRow | null;
    annual: PriceRow | null;
    currency: string;
}

function addonPrices(addon: AddonRow): IntervalPrices {
    const monthly = latestPublishedPrice(addon.prices, 'monthly');
    const annual = latestPublishedPrice(addon.prices, 'annual');

    return {
        monthly,
        annual,
        currency: monthly?.currency ?? annual?.currency ?? 'NGN',
    };
}

interface PreviewRow {
    plan_key: string;
    plan_name: string;
    currency: string;
    monthly: number | null;
    annual: number | null;
    addon_monthly: number;
    addon_annual: number;
    total_monthly: number | null;
    total_annual: number | null;
}

const pricingPreview = computed<PreviewRow[]>(() => {
    const addonMonthly = props.addons.reduce((sum, addon) => {
        const prices = addonPrices(addon);

        return sum + (prices.monthly?.amount_minor ?? 0);
    }, 0);
    const addonAnnual = props.addons.reduce((sum, addon) => {
        const prices = addonPrices(addon);
        const annual =
            prices.annual?.amount_minor ??
            (prices.monthly
                ? derivedAnnualMinor(prices.monthly.amount_minor)
                : 0);

        return sum + annual;
    }, 0);

    return props.plans.map((plan) => {
        const published = [...plan.versions]
            .filter((version) => version.status === 'published')
            .sort((a, b) => b.version - a.version)[0];
        const monthly = published
            ? latestPublishedPrice(published.prices, 'monthly')
            : null;
        const annual = published
            ? latestPublishedPrice(published.prices, 'annual')
            : null;
        const currency = plan.currency;
        const monthlyMinor = monthly?.amount_minor ?? null;
        const annualMinor =
            annual?.amount_minor ??
            (monthlyMinor !== null ? derivedAnnualMinor(monthlyMinor) : null);

        return {
            plan_key: plan.key,
            plan_name: plan.name,
            currency,
            monthly: monthlyMinor,
            annual: annualMinor,
            addon_monthly: addonMonthly,
            addon_annual: addonAnnual,
            total_monthly:
                monthlyMinor !== null ? monthlyMinor + addonMonthly : null,
            total_annual:
                annualMinor !== null ? annualMinor + addonAnnual : null,
        };
    });
});

initFeatureSelections(createPlanFeatures);
watch(showCreatePlan, (open) => {
    if (open) {
        initFeatureSelections(createPlanFeatures);
    }
});
watch(
    () => createPlanForm.name,
    (name) => {
        createPlanForm.key = slugify(name);
    },
);
function submitCreatePlan(): void {
    const selectedFeatures = serializeFeatureSelections(createPlanFeatures);

    createPlanForm
        .transform((data) => ({
            ...data,
            features: selectedFeatures,
        }))
        .post('/platform/catalog/plans', {
            onSuccess: () => {
                showCreatePlan.value = false;
                createPlanForm.reset();
                initFeatureSelections(createPlanFeatures);
            },
        });
}

// ── Edit Plan Modal ─────────────────────────────────────────────────────────
const editPlanTarget = ref<PlanRow | null>(null);
const editPlanForm = useForm({
    name: '',
    description: '',
    highlightsText: '',
    sort_order: 0,
    is_active: true,
    is_enterprise: false,
    reason: '',
});
function openEditPlan(plan: PlanRow): void {
    editPlanTarget.value = plan;
    editPlanForm.name = plan.name;
    editPlanForm.description = plan.description ?? '';
    editPlanForm.highlightsText = (plan.highlights ?? []).join('\n');
    editPlanForm.sort_order = plan.sort_order ?? 0;
    editPlanForm.is_active = plan.is_active;
    editPlanForm.is_enterprise = plan.is_enterprise;
    editPlanForm.reason = '';

    const sourceVersion =
        plan.versions.find((v) => v.status === 'draft') ?? plan.versions[0];
    initFeatureSelections(editPlanFeatures, sourceVersion?.features ?? []);
}
function submitEditPlan(): void {
    if (!editPlanTarget.value) return;
    const selectedFeatures = serializeFeatureSelections(editPlanFeatures);

    editPlanForm
        .transform((data) => ({
            name: data.name,
            description: data.description || null,
            highlights: data.highlightsText
                .split('\n')
                .map((line) => line.trim())
                .filter((line) => line.length > 0),
            sort_order: Number(data.sort_order),
            is_active: data.is_active,
            is_enterprise: data.is_enterprise,
            features: selectedFeatures,
            reason: data.reason,
        }))
        .put(`/platform/catalog/plans/${editPlanTarget.value.id}`, {
            onSuccess: () => {
                editPlanTarget.value = null;
                editPlanForm.reset();
            },
        });
}

// ── Draft Plan Version Modal ────────────────────────────────────────────────
const draftPlanTarget = ref<PlanRow | null>(null);
const draftVersionForm = useForm({
    copy_from_version_id: '' as string | number,
    reason: '',
});
function openDraftVersion(plan: PlanRow): void {
    draftPlanTarget.value = plan;
    draftVersionForm.copy_from_version_id = plan.versions[0]?.id ?? '';
    draftVersionForm.reason = '';
}
function submitDraftVersion(): void {
    if (!draftPlanTarget.value) return;
    draftVersionForm
        .transform((data) => ({
            copy_from_version_id: data.copy_from_version_id
                ? Number(data.copy_from_version_id)
                : null,
            reason: data.reason,
        }))
        .post(`/platform/catalog/plans/${draftPlanTarget.value.id}/versions`, {
            onSuccess: () => {
                draftPlanTarget.value = null;
                draftVersionForm.reset();
            },
        });
}

// ── Configure Draft Version Features Modal ──────────────────────────────────
const featureVersionTarget = ref<{ plan: PlanRow; version: VersionRow } | null>(
    null,
);
const featureSelections = reactive<Record<string, FeatureSelectionState>>({});
const syncFeaturesForm = useForm({
    features: [] as VersionFeatureRow[],
    reason: '',
});

function openConfigureFeatures(plan: PlanRow, version: VersionRow): void {
    featureVersionTarget.value = { plan, version };
    syncFeaturesForm.reason = '';

    const existing = new Map(
        version.features.map((f) => [f.entitlement_key, f]),
    );

    for (const mod of props.modules) {
        for (const feat of mod.features) {
            if (!planFeatureKeys.value.has(feat.key)) {
                continue;
            }

            const match = existing.get(feat.key);
            const isBoolean = feat.feature_type === 'boolean';
            featureSelections[feat.key] = {
                enabled: Boolean(match),
                value: match?.value ?? (isBoolean ? 'true' : '1'),
                value_type: isBoolean ? 'boolean' : 'integer',
            };
        }
    }
}

function submitConfigureFeatures(): void {
    if (!featureVersionTarget.value) return;

    const selected: VersionFeatureRow[] = [];
    for (const [key, state] of Object.entries(featureSelections)) {
        if (state.enabled) {
            selected.push({
                entitlement_key: key,
                value_type: state.value_type,
                value:
                    state.value_type === 'boolean'
                        ? 'true'
                        : String(state.value),
            });
        }
    }

    syncFeaturesForm.features = selected;
    syncFeaturesForm.put(
        `/platform/catalog/plan-versions/${featureVersionTarget.value.version.id}/features`,
        {
            onSuccess: () => {
                featureVersionTarget.value = null;
                syncFeaturesForm.reset();
            },
        },
    );
}

// ── Publish Version Modal ───────────────────────────────────────────────────
const publishTarget = ref<{ plan: PlanRow; version: VersionRow } | null>(null);
const publishForm = useForm({
    approval_request_id: '' as string | number,
    reason: '',
});
function openPublishVersion(plan: PlanRow, version: VersionRow): void {
    publishTarget.value = { plan, version };
    publishForm.approval_request_id = props.approvals[0]?.id ?? '';
    publishForm.reason = '';
}
function submitPublishVersion(): void {
    if (!publishTarget.value) return;
    publishForm
        .transform((data) => ({
            ...(data.approval_request_id
                ? { approval_request_id: Number(data.approval_request_id) }
                : {}),
            reason: data.reason,
        }))
        .post(
            `/platform/catalog/plan-versions/${publishTarget.value.version.id}/publish`,
            {
                onSuccess: () => {
                    publishTarget.value = null;
                    publishForm.reset();
                },
            },
        );
}

function rolloutVersion(version: VersionRow): void {
    router.post(`/platform/catalog/plan-versions/${version.id}/rollout`, {
        reason: `Roll out v${version.version} entitlements to active subscribers`,
    });
}

function retirePlan(plan: PlanRow): void {
    router.post(`/platform/catalog/plans/${plan.id}/retire`, {
        reason: `Retire ${plan.name} for new signups (keep grandfathered subscribers)`,
    });
}

// ── Set Plan Price Modal ────────────────────────────────────────────────────
const planPriceTarget = ref<{ plan: PlanRow; version: VersionRow } | null>(
    null,
);
const planPriceForm = useForm({
    amount_major: '',
    interval: 'monthly',
    effective_from: new Date().toISOString().slice(0, 10),
    approval_request_id: '' as string | number,
    reason: '',
});
function openSetPlanPrice(plan: PlanRow, version: VersionRow): void {
    planPriceTarget.value = { plan, version };
    planPriceForm.amount_major = '';
    planPriceForm.interval = 'monthly';
    planPriceForm.effective_from = new Date().toISOString().slice(0, 10);
    planPriceForm.approval_request_id = props.approvals[0]?.id ?? '';
    planPriceForm.reason = '';
}
function submitPlanPrice(): void {
    if (!planPriceTarget.value) return;
    const minor = Math.round(Number(planPriceForm.amount_major) * 100);
    planPriceForm
        .transform((data) => ({
            amount_minor: minor,
            currency: planPriceTarget.value!.plan.currency,
            interval: data.interval,
            effective_from: data.effective_from,
            ...(data.approval_request_id
                ? { approval_request_id: Number(data.approval_request_id) }
                : {}),
            reason: data.reason,
        }))
        .post(
            `/platform/catalog/plan-versions/${planPriceTarget.value.version.id}/prices`,
            {
                onSuccess: () => {
                    planPriceTarget.value = null;
                    planPriceForm.reset();
                },
            },
        );
}

// ── Create Add-on Modal ─────────────────────────────────────────────────────
const showCreateAddon = ref(false);
const createAddonForm = useForm({
    name: '',
    key: '',
    module_id: '' as string | number,
    feature_keys: [] as string[],
    reason: '',
});
watch(
    () => createAddonForm.name,
    (name) => {
        createAddonForm.key = slugify(name);
    },
);
function toggleAddonFeature(key: string, checked: boolean): void {
    if (checked) {
        if (!createAddonForm.feature_keys.includes(key)) {
            createAddonForm.feature_keys.push(key);
        }
    } else {
        createAddonForm.feature_keys = createAddonForm.feature_keys.filter(
            (k) => k !== key,
        );
    }
}
function submitCreateAddon(): void {
    createAddonForm
        .transform((data) => ({
            name: data.name,
            key: data.key,
            module_id: data.module_id ? Number(data.module_id) : null,
            features: data.feature_keys.map((k) => ({
                entitlement_key: k,
                value: 'true',
            })),
            reason: data.reason,
        }))
        .post('/platform/catalog/addons', {
            onSuccess: () => {
                showCreateAddon.value = false;
                createAddonForm.reset();
            },
        });
}

// ── Set Add-on Price Modal ──────────────────────────────────────────────────
const addonPriceTarget = ref<AddonRow | null>(null);
const addonPriceForm = useForm({
    amount_major: '',
    currency: 'NGN',
    interval: 'monthly',
    effective_from: new Date().toISOString().slice(0, 10),
    approval_request_id: '' as string | number,
    reason: '',
});
function openSetAddonPrice(addon: AddonRow): void {
    addonPriceTarget.value = addon;
    addonPriceForm.amount_major = '';
    addonPriceForm.currency = 'NGN';
    addonPriceForm.interval = 'monthly';
    addonPriceForm.effective_from = new Date().toISOString().slice(0, 10);
    addonPriceForm.approval_request_id = props.approvals[0]?.id ?? '';
    addonPriceForm.reason = '';
}
function submitAddonPrice(): void {
    if (!addonPriceTarget.value) return;
    const minor = Math.round(Number(addonPriceForm.amount_major) * 100);
    addonPriceForm
        .transform((data) => ({
            amount_minor: minor,
            currency: data.currency,
            interval: data.interval,
            effective_from: data.effective_from,
            ...(data.approval_request_id
                ? { approval_request_id: Number(data.approval_request_id) }
                : {}),
            reason: data.reason,
        }))
        .post(`/platform/catalog/addons/${addonPriceTarget.value.id}/prices`, {
            onSuccess: () => {
                addonPriceTarget.value = null;
                addonPriceForm.reset();
            },
        });
}

// ── Feature Priceability Modal ──────────────────────────────────────────────
const priceabilityTarget = ref<FeatureRow | null>(null);
const priceabilityForm = useForm({
    reason: '',
});
function openPriceabilityModal(feature: FeatureRow): void {
    priceabilityTarget.value = feature;
    priceabilityForm.reason = '';
}
function submitPriceability(): void {
    if (!priceabilityTarget.value) return;
    priceabilityForm
        .transform((data) => ({
            is_priceable: !priceabilityTarget.value!.is_priceable,
            reason: data.reason,
        }))
        .post(
            `/platform/catalog/features/${priceabilityTarget.value.id}/priceability`,
            {
                onSuccess: () => {
                    priceabilityTarget.value = null;
                    priceabilityForm.reset();
                },
            },
        );
}

// ── Request / Review Dual-Control Approval ──────────────────────────────────
const showRequestApproval = ref(false);
const requestApprovalForm = useForm({
    action: 'catalog.plan.publish',
    note: '',
});
function submitRequestApproval(): void {
    requestApprovalForm.post('/platform/catalog/approvals', {
        onSuccess: () => {
            showRequestApproval.value = false;
            requestApprovalForm.reset();
        },
    });
}

const reviewApprovalForm = useForm({ note: '' });
function approvePending(approval: PendingApprovalRow): void {
    reviewApprovalForm.post(
        `/platform/catalog/approvals/${approval.id}/approve`,
    );
}
function rejectPending(approval: PendingApprovalRow): void {
    reviewApprovalForm.post(
        `/platform/catalog/approvals/${approval.id}/reject`,
    );
}
</script>

<template>
    <Head title="Catalog & Pricing" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 lg:flex-row lg:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Catalog &amp; Pricing
                </h1>
                <p class="text-muted-foreground mt-1 max-w-3xl text-sm">
                    Create plans, assign module/feature entitlements, and manage
                    add-ons. Publishing and price changes enforce strict
                    dual-control approval and immutable audit logging.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    @click="showRequestApproval = true"
                >
                    <ShieldCheck class="mr-1.5 h-3.5 w-3.5" />
                    Request Approval
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    @click="showCreateAddon = true"
                >
                    <Plus class="mr-1.5 h-3.5 w-3.5" />
                    New Add-on
                </Button>
                <Button size="sm" @click="showCreatePlan = true">
                    <Plus class="mr-1.5 h-3.5 w-3.5" />
                    New Plan
                </Button>
            </div>
        </header>

        <MfaRequiredBanner
            action="Creating or updating plans, publishing versions, rolling out entitlements, setting prices, and managing approvals"
        />

        <!-- Dual-Control Approvals Section -->
        <div class="grid gap-6 lg:grid-cols-2">
            <ChartCard
                title="Pending Dual-Control Approvals"
                subtitle="A second approver must sign off before execution"
                class="delay-75"
            >
                <template #header-action>
                    <Badge variant="outline" class="tabular-nums">
                        {{ pendingList.length }} pending
                    </Badge>
                </template>

                <div
                    v-if="pendingList.length === 0"
                    class="text-muted-foreground py-3 text-sm"
                >
                    No pending approval requests.
                </div>

                <ul v-else class="divide-border/60 divide-y text-sm">
                    <li
                        v-for="approval in pendingList"
                        :key="approval.id"
                        class="flex flex-col justify-between gap-2.5 py-3 sm:flex-row sm:items-center"
                    >
                        <div class="space-y-0.5">
                            <p class="text-foreground font-medium tabular-nums">
                                #{{ approval.id }} · {{ approval.action }}
                            </p>
                            <p class="text-muted-foreground text-xs">
                                Requested by
                                {{ approval.requester_email ?? 'operator' }}
                                <template v-if="approval.payload?.note">
                                    · {{ approval.payload.note }}
                                </template>
                            </p>
                        </div>

                        <div
                            v-if="
                                currentUserId !== null &&
                                approval.requested_by === currentUserId
                            "
                            class="text-muted-foreground text-xs"
                        >
                            Awaiting second approver
                        </div>
                        <div v-else class="flex items-center gap-2">
                            <Button
                                size="sm"
                                :disabled="reviewApprovalForm.processing"
                                @click="approvePending(approval)"
                            >
                                <CheckCircle2 class="mr-1 h-3.5 w-3.5" />
                                Approve
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="reviewApprovalForm.processing"
                                @click="rejectPending(approval)"
                            >
                                <XCircle class="mr-1 h-3.5 w-3.5" />
                                Reject
                            </Button>
                        </div>
                    </li>
                </ul>
            </ChartCard>

            <ChartCard
                title="Approved Second-Approver Requests"
                subtitle="Available in Publish & Set Price dropdowns"
                class="delay-75"
            >
                <template #header-action>
                    <Badge variant="outline" class="tabular-nums">
                        {{ approvals.length }} ready
                    </Badge>
                </template>

                <ul
                    v-if="approvals.length > 0"
                    class="divide-border/60 max-h-56 divide-y overflow-y-auto text-sm"
                >
                    <li
                        v-for="approval in approvals"
                        :key="approval.id"
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-center"
                    >
                        <span class="font-medium tabular-nums"
                            >#{{ approval.id }} · {{ approval.action }}</span
                        >
                        <span
                            class="text-muted-foreground text-xs tabular-nums"
                            >{{ approval.created_at }}</span
                        >
                    </li>
                </ul>
                <p v-else class="text-muted-foreground py-3 text-sm">
                    No approved requests yet. Click "Request Approval" above and
                    have a second approver approve it.
                </p>
            </ChartCard>
        </div>

        <!-- Pricing Preview -->
        <section class="space-y-4">
            <h2 class="text-foreground text-lg font-semibold">
                Pricing preview
            </h2>
            <ChartCard
                title="What a branch pays"
                subtitle="Base plan plus every active add-on, per branch. Annual billing carries a {{ annualDiscountPercent ?? 15 }}% discount."
            >
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Plan</th>
                                <th class="py-2.5 pr-4 font-medium">
                                    Plan / month
                                </th>
                                <th class="py-2.5 pr-4 font-medium">
                                    Add-ons / month
                                </th>
                                <th class="py-2.5 pr-4 font-medium">
                                    Total / month
                                </th>
                                <th class="py-2.5 pr-4 font-medium">
                                    Total / year
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr
                                v-for="row in pricingPreview"
                                :key="row.plan_key"
                            >
                                <td class="py-3 pr-4 font-medium">
                                    {{ row.plan_name }}
                                </td>
                                <td
                                    class="text-muted-foreground py-3 pr-4 tabular-nums"
                                >
                                    <template v-if="row.monthly !== null">{{
                                        formatMinor(row.monthly, row.currency)
                                    }}</template>
                                    <template v-else>—</template>
                                </td>
                                <td
                                    class="text-muted-foreground py-3 pr-4 tabular-nums"
                                >
                                    {{
                                        formatMinor(
                                            row.addon_monthly,
                                            row.currency,
                                        )
                                    }}
                                </td>
                                <td class="py-3 pr-4 font-medium tabular-nums">
                                    <template
                                        v-if="row.total_monthly !== null"
                                        >{{
                                            formatMinor(
                                                row.total_monthly,
                                                row.currency,
                                            )
                                        }}</template
                                    >
                                    <template v-else>—</template>
                                </td>
                                <td class="py-3 pr-4 tabular-nums">
                                    <template
                                        v-if="row.total_annual !== null"
                                        >{{
                                            formatMinor(
                                                row.total_annual,
                                                row.currency,
                                            )
                                        }}</template
                                    >
                                    <template v-else>—</template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="row in pricingPreview"
                        :key="row.plan_key"
                        class="border-border/60 bg-muted/20 space-y-2 rounded-xl border p-3.5"
                    >
                        <p class="text-foreground text-sm font-semibold">
                            {{ row.plan_name }}
                        </p>
                        <div class="text-xs">
                            <p class="text-muted-foreground">
                                Plan
                                {{
                                    row.monthly !== null
                                        ? formatMinor(row.monthly, row.currency)
                                        : '—'
                                }}/month · Add-ons
                                {{
                                    formatMinor(
                                        row.addon_monthly,
                                        row.currency,
                                    )
                                }}/month
                            </p>
                            <p
                                class="text-foreground mt-1 font-medium tabular-nums"
                            >
                                Total
                                {{
                                    row.total_monthly !== null
                                        ? formatMinor(
                                              row.total_monthly,
                                              row.currency,
                                          )
                                        : '—'
                                }}/month ·
                                {{
                                    row.total_annual !== null
                                        ? formatMinor(
                                              row.total_annual,
                                              row.currency,
                                          )
                                        : '—'
                                }}/year
                            </p>
                        </div>
                    </div>
                </div>
                <p
                    v-if="pricingPreview.length === 0"
                    class="text-muted-foreground py-2 text-sm"
                >
                    No plans to preview yet.
                </p>
            </ChartCard>
        </section>

        <!-- Plans & Add-ons Grid -->
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="space-y-4">
                <h2 class="text-foreground text-lg font-semibold">Plans</h2>

                <ChartCard
                    v-for="plan in plans"
                    :key="plan.id"
                    :title="plan.name"
                    :subtitle="`Key: ${plan.key} · Currency: ${plan.currency}`"
                    class="delay-150"
                >
                    <template #header-action>
                        <div class="flex items-center gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="openEditPlan(plan)"
                            >
                                <Settings2 class="mr-1 h-3.5 w-3.5" />
                                Edit Plan
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                @click="openDraftVersion(plan)"
                            >
                                <Plus class="mr-1 h-3.5 w-3.5" />
                                Draft Version
                            </Button>
                            <Button
                                v-if="plan.is_active"
                                size="sm"
                                variant="ghost"
                                class="text-destructive hover:text-destructive"
                                @click="retirePlan(plan)"
                            >
                                Retire
                            </Button>
                            <Badge v-else variant="secondary">Retired</Badge>
                        </div>
                    </template>

                    <p
                        v-if="plan.versions.length === 0"
                        class="text-muted-foreground py-2 text-sm"
                    >
                        No versions drafted yet.
                    </p>

                    <div
                        v-for="version in plan.versions"
                        :key="version.id"
                        class="border-border/60 mt-3 border-t pt-3 first:mt-0 first:border-t-0 first:pt-0"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div
                                class="flex flex-wrap items-center gap-2 text-sm"
                            >
                                <span class="font-medium tabular-nums"
                                    >v{{ version.version }}</span
                                >
                                <Badge
                                    :variant="
                                        version.status === 'published'
                                            ? 'default'
                                            : 'outline'
                                    "
                                >
                                    {{ version.status }}
                                </Badge>
                                <span
                                    class="text-muted-foreground text-xs tabular-nums"
                                >
                                    {{ version.features?.length ?? 0 }}
                                    entitlement(s) ·
                                    {{ version.subscribers_count ?? 0 }}
                                    subscriber(s)
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <template v-if="version.status === 'draft'">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="
                                            openConfigureFeatures(plan, version)
                                        "
                                    >
                                        <Settings2 class="mr-1 h-3.5 w-3.5" />
                                        Configure Features
                                    </Button>
                                    <Button
                                        size="sm"
                                        @click="
                                            openPublishVersion(plan, version)
                                        "
                                    >
                                        Publish version
                                    </Button>
                                </template>
                                <template v-else>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="rolloutVersion(version)"
                                    >
                                        Roll out entitlements
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="openSetPlanPrice(plan, version)"
                                    >
                                        Set price
                                    </Button>
                                </template>
                            </div>
                        </div>

                        <div
                            v-if="
                                version.features && version.features.length > 0
                            "
                            class="mt-2 flex flex-wrap gap-1.5"
                        >
                            <Badge
                                v-for="feat in version.features"
                                :key="feat.entitlement_key"
                                variant="secondary"
                                class="text-xs font-normal"
                            >
                                {{ featureLabel(feat.entitlement_key) }}
                                <span
                                    v-if="feat.value_type !== 'boolean'"
                                    class="ml-1 font-medium tabular-nums"
                                >
                                    ({{ feat.value }})
                                </span>
                            </Badge>
                        </div>

                        <ul
                            v-if="version.prices.length > 0"
                            class="mt-2 space-y-1 text-sm"
                        >
                            <li
                                v-for="price in version.prices"
                                :key="price.id"
                                class="text-muted-foreground tabular-nums"
                            >
                                {{
                                    formatMinor(
                                        price.amount_minor,
                                        price.currency,
                                    )
                                }}
                                / {{ price.interval }} from
                                {{ price.effective_from }}
                                <span v-if="price.effective_until"
                                    >to {{ price.effective_until }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </ChartCard>

                <p
                    v-if="plans.length === 0"
                    class="text-muted-foreground text-sm"
                >
                    No plans defined. Click "New Plan" to create one.
                </p>
            </section>

            <section class="space-y-4">
                <h2 class="text-foreground text-lg font-semibold">Add-ons</h2>

                <ChartCard
                    v-for="addon in addons"
                    :key="addon.id"
                    :title="addon.name"
                    :subtitle="`${addon.key} · ${addon.module ?? 'no module'} · ${addon.features.length} feature(s)`"
                    class="delay-200"
                >
                    <template #header-action>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openSetAddonPrice(addon)"
                        >
                            Set price
                        </Button>
                    </template>

                    <div
                        class="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-sm tabular-nums"
                    >
                        <span v-if="addonPrices(addon).monthly">
                            <span class="text-foreground font-medium">{{
                                formatMinor(
                                    addonPrices(addon).monthly!.amount_minor,
                                    addonPrices(addon).currency,
                                )
                            }}</span>
                            <span class="text-muted-foreground">/month</span>
                        </span>
                        <span v-if="addonPrices(addon).annual">
                            <span class="text-foreground font-medium">{{
                                formatMinor(
                                    addonPrices(addon).annual!.amount_minor,
                                    addonPrices(addon).currency,
                                )
                            }}</span>
                            <span class="text-muted-foreground">/year</span>
                        </span>
                        <span
                            v-if="
                                !addonPrices(addon).monthly &&
                                !addonPrices(addon).annual
                            "
                            class="text-muted-foreground text-xs"
                        >
                            No effective prices configured yet.
                        </span>
                    </div>

                    <ul
                        v-if="addon.prices.length > 0"
                        class="space-y-1 text-sm"
                    >
                        <li
                            v-for="price in addon.prices"
                            :key="price.id"
                            class="text-muted-foreground tabular-nums"
                        >
                            {{
                                formatMinor(price.amount_minor, price.currency)
                            }}
                            / {{ price.interval }} from
                            {{ price.effective_from }}
                        </li>
                    </ul>
                    <p v-else class="text-muted-foreground text-xs">
                        No effective prices configured yet.
                    </p>
                </ChartCard>

                <p
                    v-if="addons.length === 0"
                    class="text-muted-foreground text-sm"
                >
                    No add-ons defined.
                </p>
            </section>
        </div>

        <!-- Core Modules -->
        <section class="space-y-4">
            <h2 class="text-foreground text-lg font-semibold">Core modules</h2>
            <p class="text-muted-foreground max-w-3xl text-sm">
                Included in every plan for every branch. Plans carry only these
                modules (plus numeric limits); anything paid is sold as an
                add-on below instead.
            </p>

            <ChartCard
                v-for="module in coreModules"
                :key="module.id"
                :title="module.name"
                class="delay-200"
            >
                <template #header-action>
                    <Badge variant="outline"
                        >{{ module.key }} · {{ module.billing_kind }}</Badge
                    >
                </template>

                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Feature</th>
                                <th class="py-2.5 pr-4 font-medium">Type</th>
                                <th class="py-2.5 pr-4 font-medium">Policy</th>
                                <th class="py-2.5 pr-4 font-medium">Pricing</th>
                                <th class="py-2.5 text-right font-medium">
                                    Action
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr
                                v-for="feature in module.features"
                                :key="feature.id"
                            >
                                <td class="py-3 pr-4">
                                    <div class="font-medium">
                                        {{ feature.name }}
                                    </div>
                                    <div class="text-muted-foreground text-xs">
                                        {{ feature.key }}
                                    </div>
                                    <div
                                        v-if="feature.description"
                                        class="text-muted-foreground mt-0.5 text-xs"
                                    >
                                        {{ feature.description }}
                                    </div>
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ feature.feature_type }}
                                </td>
                                <td class="py-3 pr-4">
                                    <Badge
                                        :variant="
                                            feature.monetization_policy ===
                                            'mandatory'
                                                ? 'default'
                                                : 'outline'
                                        "
                                    >
                                        {{ feature.monetization_policy }}
                                    </Badge>
                                </td>
                                <td class="py-3 pr-4">
                                    <span v-if="feature.is_priceable"
                                        >Paid module</span
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >Not priced</span
                                    >
                                </td>
                                <td class="py-3 text-right">
                                    <span
                                        v-if="module.billing_kind === 'core'"
                                        class="text-muted-foreground text-xs"
                                    >
                                        Included in every plan
                                    </span>
                                    <span
                                        v-else-if="
                                            feature.monetization_policy ===
                                                'mandatory' ||
                                            feature.is_required
                                        "
                                        class="text-muted-foreground text-xs"
                                    >
                                        Mandatory — exempt from pricing
                                    </span>
                                    <Button
                                        v-else
                                        size="sm"
                                        variant="outline"
                                        @click="openPriceabilityModal(feature)"
                                    >
                                        {{
                                            feature.is_priceable
                                                ? 'Exclude from pricing'
                                                : 'Make priceable'
                                        }}
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Feature Cards -->
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="feature in module.features"
                        :key="feature.id"
                        class="border-border/60 bg-muted/20 space-y-2.5 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {{ feature.name }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ feature.key }}
                                </p>
                            </div>
                            <Badge
                                :variant="
                                    feature.monetization_policy === 'mandatory'
                                        ? 'default'
                                        : 'outline'
                                "
                            >
                                {{ feature.monetization_policy }}
                            </Badge>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <p class="text-muted-foreground">Type</p>
                                <p class="text-foreground font-medium">
                                    {{ feature.feature_type }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">Pricing</p>
                                <p class="text-foreground font-medium">
                                    {{
                                        feature.is_priceable
                                            ? 'Paid module'
                                            : 'Not priced'
                                    }}
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="module.billing_kind === 'core'"
                            class="text-muted-foreground text-xs"
                        >
                            Included in every plan
                        </p>
                        <p
                            v-else-if="
                                feature.monetization_policy === 'mandatory' ||
                                feature.is_required
                            "
                            class="text-muted-foreground text-xs"
                        >
                            Mandatory — exempt from pricing
                        </p>
                        <Button
                            v-else
                            size="sm"
                            variant="outline"
                            class="w-full"
                            @click="openPriceabilityModal(feature)"
                        >
                            {{
                                feature.is_priceable
                                    ? 'Exclude from pricing'
                                    : 'Make priceable'
                            }}
                        </Button>
                    </div>
                </div>
            </ChartCard>

            <p
                v-if="coreModules.length === 0"
                class="text-muted-foreground text-sm"
            >
                No core modules yet. Run
                <code>php artisan features:sync</code> to publish the
                code-backed manifest.
            </p>
        </section>

        <!-- Paid Modules -->
        <section class="space-y-4">
            <h2 class="text-foreground text-lg font-semibold">Paid modules</h2>
            <p class="text-muted-foreground max-w-3xl text-sm">
                Sold through add-ons with their own monthly and annual prices.
                Attach them per branch rather than baking them into a plan.
            </p>

            <ChartCard
                v-for="module in addonModules"
                :key="module.id"
                :title="module.name"
                class="delay-200"
            >
                <template #header-action>
                    <Badge variant="outline"
                        >{{ module.key }} · {{ module.billing_kind }}</Badge
                    >
                </template>

                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Feature</th>
                                <th class="py-2.5 pr-4 font-medium">Type</th>
                                <th class="py-2.5 pr-4 font-medium">Policy</th>
                                <th class="py-2.5 pr-4 font-medium">Pricing</th>
                                <th class="py-2.5 text-right font-medium">
                                    Action
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr
                                v-for="feature in module.features"
                                :key="feature.id"
                            >
                                <td class="py-3 pr-4">
                                    <div class="font-medium">
                                        {{ feature.name }}
                                    </div>
                                    <div class="text-muted-foreground text-xs">
                                        {{ feature.key }}
                                    </div>
                                    <div
                                        v-if="feature.description"
                                        class="text-muted-foreground mt-0.5 text-xs"
                                    >
                                        {{ feature.description }}
                                    </div>
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ feature.feature_type }}
                                </td>
                                <td class="py-3 pr-4">
                                    <Badge
                                        :variant="
                                            feature.monetization_policy ===
                                            'mandatory'
                                                ? 'default'
                                                : 'outline'
                                        "
                                    >
                                        {{ feature.monetization_policy }}
                                    </Badge>
                                </td>
                                <td class="py-3 pr-4">
                                    <span v-if="feature.is_priceable"
                                        >Paid module</span
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >Not priced</span
                                    >
                                </td>
                                <td class="py-3 text-right">
                                    <span
                                        v-if="
                                            feature.monetization_policy ===
                                                'mandatory' ||
                                            feature.is_required
                                        "
                                        class="text-muted-foreground text-xs"
                                    >
                                        Mandatory — exempt from pricing
                                    </span>
                                    <Button
                                        v-else
                                        size="sm"
                                        variant="outline"
                                        @click="openPriceabilityModal(feature)"
                                    >
                                        {{
                                            feature.is_priceable
                                                ? 'Exclude from pricing'
                                                : 'Make priceable'
                                        }}
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Feature Cards -->
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="feature in module.features"
                        :key="feature.id"
                        class="border-border/60 bg-muted/20 space-y-2.5 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {{ feature.name }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ feature.key }}
                                </p>
                            </div>
                            <Badge
                                :variant="
                                    feature.monetization_policy === 'mandatory'
                                        ? 'default'
                                        : 'outline'
                                "
                            >
                                {{ feature.monetization_policy }}
                            </Badge>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <p class="text-muted-foreground">Type</p>
                                <p class="text-foreground font-medium">
                                    {{ feature.feature_type }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">Pricing</p>
                                <p class="text-foreground font-medium">
                                    {{
                                        feature.is_priceable
                                            ? 'Paid module'
                                            : 'Not priced'
                                    }}
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="
                                feature.monetization_policy === 'mandatory' ||
                                feature.is_required
                            "
                            class="text-muted-foreground text-xs"
                        >
                            Mandatory — exempt from pricing
                        </p>
                        <Button
                            v-else
                            size="sm"
                            variant="outline"
                            class="w-full"
                            @click="openPriceabilityModal(feature)"
                        >
                            {{
                                feature.is_priceable
                                    ? 'Exclude from pricing'
                                    : 'Make priceable'
                            }}
                        </Button>
                    </div>
                </div>
            </ChartCard>

            <p
                v-if="addonModules.length === 0"
                class="text-muted-foreground text-sm"
            >
                No paid modules yet.
            </p>
        </section>

        <!-- Dialog: Create Plan -->
        <Dialog v-model:open="showCreatePlan">
            <DialogContent class="max-h-[85vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Create New Plan</DialogTitle>
                    <DialogDescription>
                        Creates a plan with an initial v1 draft version and
                        selected module/feature entitlements.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitCreatePlan">
                    <div class="grid gap-2">
                        <Label for="plan-name">Plan Name</Label>
                        <Input
                            id="plan-name"
                            v-model="createPlanForm.name"
                            placeholder="Enterprise"
                            required
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="plan-key">Plan Key</Label>
                            <Input
                                id="plan-key"
                                v-model="createPlanForm.key"
                                placeholder="enterprise"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="plan-currency"
                                >Currency (3-letter)</Label
                            >
                            <Input
                                id="plan-currency"
                                v-model="createPlanForm.currency"
                                maxlength="3"
                                placeholder="NGN"
                                required
                            />
                        </div>
                    </div>
                    <div v-if="planModules.length > 0" class="space-y-2.5">
                        <Label>Core Modules &amp; Limits</Label>
                        <ModuleFeatureSelector
                            :modules="planModules"
                            :selections="createPlanFeatures"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-reason">Audit Reason</Label>
                        <Input
                            id="plan-reason"
                            v-model="createPlanForm.reason"
                            placeholder="Launching Enterprise tier"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="showCreatePlan = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="createPlanForm.processing"
                        >
                            Create Plan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Draft Plan Version -->
        <Dialog
            :open="draftPlanTarget !== null"
            @update:open="(val) => !val && (draftPlanTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Draft New Version ·
                        {{ draftPlanTarget?.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Create a new editable draft version without affecting
                        existing published agreements.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitDraftVersion">
                    <div
                        v-if="
                            draftPlanTarget &&
                            draftPlanTarget.versions.length > 0
                        "
                        class="grid gap-2"
                    >
                        <Label for="copy-version">Clone features from</Label>
                        <select
                            id="copy-version"
                            v-model="draftVersionForm.copy_from_version_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                        >
                            <option value="">Start empty</option>
                            <option
                                v-for="ver in draftPlanTarget.versions"
                                :key="ver.id"
                                :value="ver.id"
                            >
                                v{{ ver.version }} ({{ ver.status }})
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="draft-reason">Audit Reason</Label>
                        <Input
                            id="draft-reason"
                            v-model="draftVersionForm.reason"
                            placeholder="Updating included modules"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="draftPlanTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="draftVersionForm.processing"
                        >
                            Create Draft
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Configure Draft Version Features -->
        <Dialog
            :open="featureVersionTarget !== null"
            @update:open="(val) => !val && (featureVersionTarget = null)"
        >
            <DialogContent class="max-h-[85vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        Configure Features ·
                        {{ featureVersionTarget?.plan.name }} v{{
                            featureVersionTarget?.version.version
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Select which modules and features are included in this
                        draft version, and set numeric limits where applicable.
                    </DialogDescription>
                </DialogHeader>
                <form
                    class="space-y-5"
                    @submit.prevent="submitConfigureFeatures"
                >
                    <ModuleFeatureSelector
                        :modules="planModules"
                        :selections="featureSelections"
                    />

                    <div class="grid gap-2">
                        <Label for="sync-features-reason">Audit Reason</Label>
                        <Input
                            id="sync-features-reason"
                            v-model="syncFeaturesForm.reason"
                            placeholder="Configured plan entitlements"
                            required
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="featureVersionTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="syncFeaturesForm.processing"
                        >
                            Save Features
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Publish Plan Version -->
        <Dialog
            :open="publishTarget !== null"
            @update:open="(val) => !val && (publishTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Publish {{ publishTarget?.plan.name }} v{{
                            publishTarget?.version.version
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            isGlobalAdmin
                                ? 'Global Admin bypass active — enter an audit reason to publish immediately.'
                                : 'Publishing requires an approved second-approver request.'
                        }}
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitPublishVersion">
                    <div v-if="!isGlobalAdmin" class="grid gap-2">
                        <Label for="publish-approval">Approved Request</Label>
                        <select
                            id="publish-approval"
                            v-model="publishForm.approval_request_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>
                                Select an approved request…
                            </option>
                            <option
                                v-for="app in approvals"
                                :key="app.id"
                                :value="app.id"
                            >
                                #{{ app.id }} · {{ app.action }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="publish-reason">Audit Reason</Label>
                        <Input
                            id="publish-reason"
                            v-model="publishForm.reason"
                            placeholder="Publishing verified plan version"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="publishTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                publishForm.processing ||
                                (!isGlobalAdmin &&
                                    !publishForm.approval_request_id)
                            "
                        >
                            Publish
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Set Plan Price -->
        <Dialog
            :open="planPriceTarget !== null"
            @update:open="(val) => !val && (planPriceTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Set Price · {{ planPriceTarget?.plan.name }} v{{
                            planPriceTarget?.version.version
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Insert an effective-dated price ({{
                            planPriceTarget?.plan.currency
                        }}).
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitPlanPrice">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid gap-2">
                            <Label for="plan-amount"
                                >Amount ({{
                                    planPriceTarget?.plan.currency
                                }})</Label
                            >
                            <Input
                                id="plan-amount"
                                v-model="planPriceForm.amount_major"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="50000.00"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="plan-interval">Interval</Label>
                            <select
                                id="plan-interval"
                                v-model="planPriceForm.interval"
                                class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            >
                                <option value="monthly">Monthly</option>
                                <option value="annual">Annual</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-effective">Effective From</Label>
                        <Input
                            id="plan-effective"
                            v-model="planPriceForm.effective_from"
                            type="date"
                            required
                        />
                    </div>
                    <div v-if="!isGlobalAdmin" class="grid gap-2">
                        <Label for="plan-price-approval"
                            >Approved Request</Label
                        >
                        <select
                            id="plan-price-approval"
                            v-model="planPriceForm.approval_request_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>
                                Select an approved request…
                            </option>
                            <option
                                v-for="app in approvals"
                                :key="app.id"
                                :value="app.id"
                            >
                                #{{ app.id }} · {{ app.action }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-price-reason">Audit Reason</Label>
                        <Input
                            id="plan-price-reason"
                            v-model="planPriceForm.reason"
                            placeholder="Initial pricing schedule"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="planPriceTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                planPriceForm.processing ||
                                (!isGlobalAdmin &&
                                    !planPriceForm.approval_request_id)
                            "
                        >
                            Save Price
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Create Add-on -->
        <Dialog v-model:open="showCreateAddon">
            <DialogContent class="max-h-[85vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Create Add-on</DialogTitle>
                    <DialogDescription>
                        Bundle one or more features as an optional paid add-on.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitCreateAddon">
                    <div class="grid gap-2">
                        <Label for="addon-name">Add-on Name</Label>
                        <Input
                            id="addon-name"
                            v-model="createAddonForm.name"
                            placeholder="Spa &amp; Wellness"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="addon-key">Add-on Key</Label>
                        <Input
                            id="addon-key"
                            v-model="createAddonForm.key"
                            placeholder="spa-wellness"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="addon-module"
                            >Linked Module (optional)</Label
                        >
                        <select
                            id="addon-module"
                            v-model="createAddonForm.module_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                        >
                            <option value="">None</option>
                            <option
                                v-for="mod in modules"
                                :key="mod.id"
                                :value="mod.id"
                            >
                                {{ mod.name }}
                            </option>
                        </select>
                    </div>
                    <div class="space-y-2">
                        <Label>Included Features</Label>
                        <div
                            class="border-border/60 max-h-40 space-y-1.5 overflow-y-auto rounded-lg border p-3"
                        >
                            <template v-for="mod in modules" :key="mod.id">
                                <label
                                    v-for="feat in mod.features"
                                    :key="feat.id"
                                    class="flex cursor-pointer items-center gap-2 text-xs"
                                >
                                    <Checkbox
                                        :model-value="
                                            createAddonForm.feature_keys.includes(
                                                feat.key,
                                            )
                                        "
                                        @update:model-value="
                                            (val) =>
                                                toggleAddonFeature(
                                                    feat.key,
                                                    Boolean(val),
                                                )
                                        "
                                    />
                                    <span>
                                        <span class="block"
                                            >{{ feat.name }} ({{
                                                feat.key
                                            }})</span
                                        >
                                        <span
                                            v-if="feat.description"
                                            class="text-muted-foreground block text-xs"
                                        >
                                            {{ feat.description }}
                                        </span>
                                    </span>
                                </label>
                            </template>
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="addon-reason">Audit Reason</Label>
                        <Input
                            id="addon-reason"
                            v-model="createAddonForm.reason"
                            placeholder="New add-on package"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="showCreateAddon = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="createAddonForm.processing"
                        >
                            Create Add-on
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Set Add-on Price -->
        <Dialog
            :open="addonPriceTarget !== null"
            @update:open="(val) => !val && (addonPriceTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Set Price · {{ addonPriceTarget?.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Insert an effective-dated add-on price.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitAddonPrice">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid gap-2">
                            <Label for="addon-amount">Amount</Label>
                            <Input
                                id="addon-amount"
                                v-model="addonPriceForm.amount_major"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="2500.00"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="addon-currency">Currency</Label>
                            <Input
                                id="addon-currency"
                                v-model="addonPriceForm.currency"
                                maxlength="3"
                                required
                            />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="addon-effective">Effective From</Label>
                        <Input
                            id="addon-effective"
                            v-model="addonPriceForm.effective_from"
                            type="date"
                            required
                        />
                    </div>
                    <div v-if="!isGlobalAdmin" class="grid gap-2">
                        <Label for="addon-price-approval"
                            >Approved Request</Label
                        >
                        <select
                            id="addon-price-approval"
                            v-model="addonPriceForm.approval_request_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>
                                Select an approved request…
                            </option>
                            <option
                                v-for="app in approvals"
                                :key="app.id"
                                :value="app.id"
                            >
                                #{{ app.id }} · {{ app.action }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="addon-price-reason">Audit Reason</Label>
                        <Input
                            id="addon-price-reason"
                            v-model="addonPriceForm.reason"
                            placeholder="Initial add-on price"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="addonPriceTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                addonPriceForm.processing ||
                                (!isGlobalAdmin &&
                                    !addonPriceForm.approval_request_id)
                            "
                        >
                            Save Price
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Feature Priceability -->
        <Dialog
            :open="priceabilityTarget !== null"
            @update:open="(val) => !val && (priceabilityTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{
                            priceabilityTarget?.is_priceable
                                ? 'Exclude from pricing'
                                : 'Make priceable'
                        }}
                        · {{ priceabilityTarget?.name }}
                    </DialogTitle>
                    <DialogDescription>
                        Record an audit reason for this feature pricing change.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitPriceability">
                    <div class="grid gap-2">
                        <Label for="priceability-reason">Audit Reason</Label>
                        <Input
                            id="priceability-reason"
                            v-model="priceabilityForm.reason"
                            placeholder="Commercial catalog adjustment"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="priceabilityTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="priceabilityForm.processing"
                        >
                            Confirm
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Request Dual-Control Approval -->
        <Dialog v-model:open="showRequestApproval">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Request Second-Approver Sign-off</DialogTitle>
                    <DialogDescription>
                        Submit an approval request so another catalog/platform
                        operator can approve it.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitRequestApproval">
                    <div class="grid gap-2">
                        <Label for="approval-action">Action</Label>
                        <select
                            id="approval-action"
                            v-model="requestApprovalForm.action"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                        >
                            <option value="catalog.plan.publish">
                                Publish Plan Version
                            </option>
                            <option value="catalog.plan.price">
                                Set Plan Price
                            </option>
                            <option value="catalog.addon.price">
                                Set Add-on Price
                            </option>
                            <option value="subscription.plan.assign">
                                Assign / Change Tenant Plan
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="approval-note">Context / Note</Label>
                        <Input
                            id="approval-note"
                            v-model="requestApprovalForm.note"
                            placeholder="e.g. Enterprise v1 launch pricing"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="showRequestApproval = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="requestApprovalForm.processing"
                        >
                            Submit Request
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Edit Plan Modal -->
        <Dialog
            :open="editPlanTarget !== null"
            @update:open="(open) => !open && (editPlanTarget = null)"
        >
            <DialogContent class="max-h-[85vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle
                        >Edit Plan — {{ editPlanTarget?.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Update public marketing details, visibility, and
                        module/feature entitlements.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitEditPlan">
                    <div class="grid gap-2">
                        <Label for="edit-plan-name">Name</Label>
                        <Input
                            id="edit-plan-name"
                            v-model="editPlanForm.name"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="edit-plan-description"
                            >Public Description</Label
                        >
                        <Input
                            id="edit-plan-description"
                            v-model="editPlanForm.description"
                            placeholder="Short description shown on the public pricing page"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="edit-plan-highlights"
                            >Highlights (one per line)</Label
                        >
                        <textarea
                            id="edit-plan-highlights"
                            v-model="editPlanForm.highlightsText"
                            rows="4"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            placeholder="Up to 15 rooms&#10;Front desk & reservations"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="edit-plan-sort">Sort Order</Label>
                            <Input
                                id="edit-plan-sort"
                                v-model.number="editPlanForm.sort_order"
                                type="number"
                                min="0"
                            />
                        </div>
                        <div class="flex flex-col justify-end gap-2 pb-1">
                            <label class="flex items-center gap-2 text-sm">
                                <Checkbox
                                    v-model:checked="editPlanForm.is_active"
                                />
                                Active (visible on public page)
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <Checkbox
                                    v-model:checked="editPlanForm.is_enterprise"
                                />
                                Enterprise (custom pricing)
                            </label>
                        </div>
                    </div>
                    <div v-if="planModules.length > 0" class="space-y-2.5">
                        <Label
                            >Core Modules &amp; Limits (applied to draft
                            version)</Label
                        >
                        <ModuleFeatureSelector
                            :modules="planModules"
                            :selections="editPlanFeatures"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="edit-plan-reason">Audit Reason</Label>
                        <Input
                            id="edit-plan-reason"
                            v-model="editPlanForm.reason"
                            required
                            placeholder="e.g. Updated public pricing copy"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="editPlanTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="editPlanForm.processing"
                        >
                            Save Changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
