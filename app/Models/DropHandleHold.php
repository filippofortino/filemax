<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DropHandleHoldFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reserves a released Drop link handle for its previous owner.
 *
 * @property string $id
 * @property string $handle
 * @property string $user_id
 * @property ?string $drop_id
 * @property CarbonInterface $expires_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read User $user
 * @property-read ?Drop $drop
 */
#[Guarded(['id'])]
final class DropHandleHold extends Model
{
    /** @use HasFactory<DropHandleHoldFactory> */
    use HasFactory;

    use HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Drop, $this> */
    public function drop(): BelongsTo
    {
        return $this->belongsTo(Drop::class);
    }

    /** @return array<string, string> */
    public function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
