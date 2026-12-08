<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sellable capability in the platform feature catalog. Boolean features
 * gate routes through entitlement keys; limit features carry a numeric
 * ceiling; metered features bill per unit of usage. Mandatory features are
 * exempt from pricing and can never be unbought.
 *
 * @property int $id
 * @property int $module_id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $feature_type
 * @property string $monetization_policy
 * @property bool $is_required
 * @property bool $is_priceable
 * @property string|null $unit
 * @property array<string, mixed>|null $config
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Module $module
 */
#[Fillable([
    'module_id', 'key', 'name', 'description', 'feature_type', 'monetization_policy',
    'is_required', 'is_priceable', 'unit', 'config', 'is_active',
])]
class Feature extends Model
{
    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_LIMIT = 'limit';

    public const TYPE_METERED = 'metered';

    public const POLICY_MANDATORY = 'mandatory';

    public const POLICY_INCLUDED = 'included';

    public const POLICY_ADDON = 'addon';

    public const POLICY_METERED = 'metered';

    public const POLICY_CONTRACT = 'contract';

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    protected function casts(): array
    {
        return [
            'module_id' => 'integer',
            'is_required' => 'boolean',
            'is_priceable' => 'boolean',
            'is_active' => 'boolean',
            'config' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
