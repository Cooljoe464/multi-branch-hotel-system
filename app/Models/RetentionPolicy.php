<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Retention rule per data class. folio_lines is a legal hold and is
 * never purged — the scheduler skips it by design.
 *
 * Rows without a tenant are platform defaults (from gdpr config); a
 * tenant's own row overrides the default for that tenant's data only.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property string $data_class
 * @property int $retain_days
 * @property string $action
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'data_class',
    'retain_days',
    'action',
])]
class RetentionPolicy extends Model
{
    public const ACTION_ANONYMIZE = 'anonymize';

    public const ACTION_PURGE = 'purge';

    /**
     * Data classes a tenant may set a retention rule for; folio_lines is
     * a legal hold and deliberately absent.
     *
     * @var list<string>
     */
    public const TENANT_DATA_CLASSES = [
        'id_scans',
        'wifi_sessions',
        'call_records',
        'concierge_messages',
        'marketing_consents',
        'activity_logs',
    ];

    protected function casts(): array
    {
        return [
            'retain_days' => 'integer',
        ];
    }

    /**
     * The rules in force for a tenant: its own overrides over the platform
     * defaults, one per data class.
     *
     * @return Collection<string, static>
     */
    public static function effectiveFor(?int $tenantId): Collection
    {
        $effective = [];

        foreach (static::query()->whereNull('tenant_id')->get() as $default) {
            $effective[$default->data_class] = $default;
        }

        if ($tenantId !== null) {
            foreach (static::query()->where('tenant_id', $tenantId)->get() as $override) {
                $effective[$override->data_class] = $override;
            }
        }

        ksort($effective);

        return new Collection($effective);
    }
}
