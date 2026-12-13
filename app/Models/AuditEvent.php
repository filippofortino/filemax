<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\AuditEventFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * One line of the audit log: who did what, where and through what. Written by App\Services\Audit.
 *
 * @property string $id
 * @property ?string $organization_id
 * @property string $log_name
 * @property string $event
 * @property string $description
 * @property ?string $subject_type
 * @property ?string $subject_id
 * @property ?string $subject_label
 * @property ?string $owner_id
 * @property ?string $causer_type
 * @property ?string $causer_id
 * @property 'user'|'guest'|'anonymous'|'system' $actor_type
 * @property ?string $actor_name
 * @property ?string $actor_email
 * @property ?string $actor_role
 * @property 'web'|'cli'|'api'|'link'|'email'|'secret'|'drop'|'system' $via
 * @property ?int $token_id
 * @property ?string $token_name
 * @property ?string $ip_address
 * @property ?string $device
 * @property Collection<string, mixed>|null $attribute_changes
 * @property Collection<string, mixed>|null $properties
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read ?Organization $organization
 * @property-read ?User $owner
 */
#[Table(name: 'audit_events')]
final class AuditEvent extends Activity
{
    /** @use HasFactory<AuditEventFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * What a person sees in Settings › Activity: what they did themselves, or what others did to their things, in
     * Personal, in the organizations they belong to now, and on their account.
     *
     * @param  'mine'|'things'  $mode
     * @return Builder<self>
     */
    public static function visibleTo(User $user, string $mode = 'mine'): Builder
    {
        $organizations = $user->organizations()->pluck('organizations.id');

        return self::query()
            ->where(fn (Builder $query): Builder => $query->whereNull('organization_id')->orWhereIn('organization_id', $organizations))
            ->when(
                $mode === 'mine',
                fn (Builder $query): Builder => $query->where('causer_type', $user->getMorphClass())->where('causer_id', $user->id),
                fn (Builder $query): Builder => $query->where('owner_id', $user->id)->where(fn (Builder $query): Builder => $query
                    ->whereNull('causer_id')->orWhere('causer_id', '!=', $user->id)),
            );
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return array<string, string> */
    public function casts(): array
    {
        return ['attribute_changes' => 'collection', 'properties' => 'collection', 'token_id' => 'integer'];
    }
}
