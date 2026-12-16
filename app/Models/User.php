<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Audit;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property-read string $id
 * @property-read string $name
 * @property-read string $email
 * @property-read string|null $locale
 * @property-read string|null $avatar_path
 * @property-read bool $is_admin
 * @property-read string|null $current_organization_id
 * @property-read CarbonInterface|null $email_verified_at
 * @property-read CarbonInterface|null $onboarded_at
 * @property-read string $password
 * @property-read string|null $remember_token
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read UserSettings $settings
 */
#[Hidden([
    'password',
    'remember_token',
    'avatar_path',
])]
#[Fillable(['name', 'email', 'locale', 'password'])]
final class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasUuids;
    use Notifiable;
    use PasskeyAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = ['is_admin' => false, 'avatar_path' => null, 'current_organization_id' => null, 'locale' => null];

    public static function booted(): void
    {
        self::saving(function (self $user): void {
            $user->setAttribute('email', Str::lower(mb_trim($user->email)));
        });
        self::created(function (self $user): void {
            $user->organizations()->save(new Organization()->forceFill(['name' => 'Personal', 'personal' => true]), ['role' => 'admin']);
        });
    }

    /** @return MorphMany<PersonalAccessToken, $this> */
    public function tokens(): MorphMany
    {
        return $this->morphMany(PersonalAccessToken::class, 'tokenable');
    }

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->withPivot('role')->withTimestamps();
    }

    /**
     * The organization chosen in the header, or Personal when none is chosen or the user has since left it.
     * Through the API it is always the token's organization.
     */
    public function currentOrganization(): Organization
    {
        $token = $this->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            // The shared lock lets a member removal wait for a create in flight, as EnsureCurrentOrganization does on the web.
            return $this->organizations()->whereKey($token->organization_id)->sharedLock()->firstOrFail();
        }

        return $this->organizations()
            ->where(fn (Builder $query) => $query->whereKey($this->current_organization_id)->orWhere('personal', true))
            ->orderBy('personal')
            ->firstOrFail();
    }

    /** Joins every organization that lists this email's domain. Only call once the email is verified. */
    public function joinOrganizationsByDomain(): void
    {
        $organizations = OrganizationDomain::query()->where('domain', OrganizationDomain::of($this->email))->pluck('organization_id');
        $joined = $this->organizations()->syncWithoutDetaching($organizations->all())['attached'];
        foreach (Organization::query()->whereKey($joined)->get() as $organization) {
            Audit::event('organization.joined')->on($organization)->owner($this)->by($this)
                ->details('Verified an email on the allowed domain '.OrganizationDomain::of($this->email))
                ->log();
        }
    }

    /** @return HasMany<Secret, $this> */
    public function secrets(): HasMany
    {
        return $this->hasMany(Secret::class);
    }

    /** @return HasMany<Drop, $this> */
    public function drops(): HasMany
    {
        return $this->hasMany(Drop::class);
    }

    /** @return HasOne<Drop, $this> */
    public function dropLink(): HasOne
    {
        return $this->hasOne(Drop::class)->where('personal', true)->whereNull('closed_at');
    }

    /** The Drop link, if it receives into the current organization: through the API, the token's. */
    public function dropLinkInCurrentOrganization(): ?Drop
    {
        return $this->dropLink()->whereBelongsTo($this->currentOrganization())->with('organization')->first();
    }

    /** @return HasOne<UserSettings, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(UserSettings::class)->withDefault();
    }

    /** Emails to this person go out in their language. */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path === null ? null : Storage::temporaryUrl($this->avatar_path, now()->addHour());
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'name' => 'string',
            'email' => 'string',
            'avatar_path' => 'string',
            'is_admin' => 'boolean',
            'email_verified_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'password' => 'hashed',
            'remember_token' => 'string',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
