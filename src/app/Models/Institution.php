<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\InstitutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $bin
 * @property string|null $region
 * @property string|null $address
 * @property string|null $contract_number
 * @property Carbon|null $contract_starts_on
 * @property Carbon|null $contract_ends_on
 * @property int|null $quota
 */
#[Fillable([
    'name',
    'bin',
    'region',
    'address',
    'contract_number',
    'contract_starts_on',
    'contract_ends_on',
    'quota',
])]
class Institution extends Model
{
    /** @use HasFactory<InstitutionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'contract_starts_on' => 'date',
            'contract_ends_on' => 'date',
            'quota' => 'integer',
        ];
    }

    /** @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
