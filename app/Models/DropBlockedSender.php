<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DropBlockedSenderFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email address a Drop link refuses uploads from.
 *
 * @property string $id
 * @property string $drop_id
 * @property string $email
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read Drop $drop
 */
#[Guarded(['id'])]
final class DropBlockedSender extends Model
{
    /** @use HasFactory<DropBlockedSenderFactory> */
    use HasFactory;

    use HasUuids;

    /** @return BelongsTo<Drop, $this> */
    public function drop(): BelongsTo
    {
        return $this->belongsTo(Drop::class);
    }
}
