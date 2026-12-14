<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OrderSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $sort_order
 * @property string|null $number_label
 * @property string|null $body
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property-read Order $order
 * @property-read Collection<int, OrderGroup> $groups
 */
#[Fillable(['order_id', 'sort_order', 'number_label', 'body', 'starts_on', 'ends_on'])]
class OrderSection extends Model
{
    /** @use HasFactory<OrderSectionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderGroup, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(OrderGroup::class)->orderBy('sort_order');
    }
}
