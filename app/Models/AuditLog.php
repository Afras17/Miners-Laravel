<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One pool URL change. Rows are insert only: updating or deleting throws.
 *
 * @property int $id
 * @property int $user_id
 * @property int $miner_id
 * @property string $old_value
 * @property string $new_value
 * @property string $ip_address
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'miner_id', 'old_value', 'new_value', 'ip_address'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log rows are insert only.'));
        static::deleting(fn () => throw new LogicException('Audit log rows are insert only.'));
    }
}
