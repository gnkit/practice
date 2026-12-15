<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $order_id
 * @property int $round
 * @property int $step
 * @property string $role
 * @property string $decision
 * @property int|null $user_id
 * @property string|null $user_name
 * @property int|null $acted_by_id
 * @property string|null $acted_by_name
 * @property string|null $comment
 * @property Carbon|null $decided_at
 */
final class OrderApproval extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'round',
        'step',
        'role',
        'decision',
        'user_id',
        'user_name',
        'acted_by_id',
        'acted_by_name',
        'comment',
        'decided_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'step' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by_id');
    }
}
