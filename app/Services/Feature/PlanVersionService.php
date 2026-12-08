<?php

namespace App\Services\Feature;

use App\Models\ApprovalRequest;
use App\Models\Plan;
use App\Models\PlanVersion;
use App\Models\PlanVersionFeature;
use App\Services\Platform\ApprovalService;
use DomainException;
use Illuminate\Support\Carbon;

/**
 * Drafts, publishes and versioned feature composition for plans. A
 * published version is immutable: publishing v2 creates a new version and
 * never rewrites v1.
 */
class PlanVersionService
{
    public function __construct(
        private readonly ApprovalService $approvals,
    ) {}

    /**
     * @param  array<string, array{value: string, value_type: string}>  $features
     * @param  array<string, int>  $limits
     */
    public function draft(Plan $plan, array $features, array $limits = []): PlanVersion
    {
        $version = PlanVersion::create([
            'plan_id' => $plan->id,
            'version' => 1,
            'key' => $plan->key,
            'name' => $plan->name,
            'sort_order' => $plan->sort_order,
            'monthly_price_minor' => $plan->monthly_price_minor,
            'currency' => $plan->currency,
            'status' => PlanVersion::STATUS_DRAFT,
            'published_at' => null,
        ]);

        foreach ($features as $key => $definition) {
            PlanVersionFeature::create([
                'plan_version_id' => $version->id,
                'entitlement_key' => (string) $key,
                'value_type' => (string) ($definition['value_type'] ?? 'boolean'),
                'value' => (string) ($definition['value'] ?? 'false'),
                'sort_order' => 0,
            ]);
        }

        return $version;
    }

    public function publish(PlanVersion $version, ?int $approvalRequestId = null): PlanVersion
    {
        if ($version->status === PlanVersion::STATUS_PUBLISHED) {
            throw new DomainException('Plan version is already published.');
        }

        if ($version->status !== PlanVersion::STATUS_DRAFT) {
            throw new DomainException('Only draft plan versions can be published.');
        }

        if ($approvalRequestId !== null) {
            $approval = $this->approvals->findOrFail($approvalRequestId);

            if ($approval->status !== ApprovalRequest::STATUS_APPROVED) {
                throw new DomainException('Plan publish requires an approved second approver.');
            }
        }

        $version->status = PlanVersion::STATUS_PUBLISHED;
        $version->published_at = Carbon::now();
        $version->save();

        return $version->fresh();
    }
}
