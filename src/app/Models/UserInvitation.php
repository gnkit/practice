<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $channel
 * @property string|null $destination
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property int|null $sent_by
 * @property Carbon|null $sent_at
 * @property Carbon|null $used_at
 * @property Carbon|null $revoked_at
 * @property-read User $user
 */
class UserInvitation extends Model
{
    protected $fillable = [
        'user_id',
        'channel',
        'destination',
        'token_hash',
        'expires_at',
        'sent_by',
        'sent_at',
        'used_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
