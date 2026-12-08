<?php

namespace App\Models;

use Database\Factories\MinerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $ip_address
 * @property string $pool_url
 * @property string $worker
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Miner extends Model
{
    /** @use HasFactory<MinerFactory> */
    use HasFactory;

    /**
     * The owner (user_id) is never fillable: it is set through $user->miners().
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'ip_address', 'pool_url', 'worker'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer']; // MinerPolicy compares with ===
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
