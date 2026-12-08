<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A lead captured from the public marketing site.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $company
 * @property int|null $properties_count
 * @property int|null $rooms_count
 * @property string $billing_interval
 * @property string|null $message
 * @property string $source
 * @property string $status
 * @property bool $consent
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DemoRequest extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_QUALIFIED = 'qualified';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'company',
        'properties_count',
        'rooms_count',
        'billing_interval',
        'message',
        'source',
        'status',
        'consent',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'properties_count' => 'integer',
            'rooms_count' => 'integer',
            'consent' => 'boolean',
        ];
    }
}
