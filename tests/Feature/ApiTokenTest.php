<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

/** @param array<string, mixed> $overrides */
function createToken(User $user, array $overrides = []): TestResponse
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('account.tokens.store'), [
            'name' => 'MacBook CLI',
            'organization_id' => $user->currentOrganization()->id,
            'access' => 'full',
            'expires_in_days' => '90',
            ...$overrides,
        ]);
}

/** Issues a token directly and returns its plain text. */
/** @param list<string> $abilities */
function plainToken(User $user, ?string $organizationId = null, array $abilities = ['read', 'write'], ?DateTimeInterface $expiresAt = null): string
{
    $plainText = $user->generateTokenString();
    PersonalAccessToken::factory()->for($user, 'tokenable')->plainText($plainText)->create(array_filter([
        'organization_id' => $organizationId,
        'abilities' => $abilities,
        'expires_at' => $expiresAt,
    ]));

    return $plainText;
}

test('the tokens tab asks to confirm the password and lists the user’s tokens', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    plainToken($user, abilities: ['read']);
    plainToken($other);

    $this->actingAs($user)->get(route('account.settings.tokens'))->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('account.settings.tokens'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('account/settings')
            ->where('section', 'tokens')
            ->has('tokens', 1)
            ->where('tokens.0.access', 'read')
            ->where('tokens.0.organization.personal', true)
            ->where('tokens.0.expires_at', null));
});

test('creating a token flashes it once and stores only its hash', function (): void {
    $user = User::factory()->create();
    $organization = joinOrganization($user);

    createToken($user, ['access' => 'read', 'expires_in_days' => '30'])->assertRedirect()->assertInertiaFlash('token');

    $token = PersonalAccessToken::query()->sole();
    $flashed = session('inertia.flash_data.token');
    expect($token->tokenable_id)->toBe($user->id)
        ->and($token->organization_id)->toBe($organization->id)
        ->and($token->abilities)->toBe(['read'])
        ->and($token->expires_at?->toDateTimeString())->toBe(now()->addDays(30)->toDateTimeString())
        ->and($flashed['id'])->toBe($token->id)
        ->and($flashed['plain_text'])->toStartWith('fmx_')
        ->and($token->token)->toBe(hash('sha256', $flashed['plain_text']));
});

test('full access tokens can read and write, and no expiry means none', function (): void {
    $user = User::factory()->create();

    createToken($user, ['expires_in_days' => 'never'])->assertRedirect();

    $token = PersonalAccessToken::query()->sole();
    expect($token->abilities)->toBe(['read', 'write'])->and($token->expires_at)->toBeNull();
});

test('a token can only be created in an organization the user belongs to, with valid choices', function (Closure $overrides, string $field): void {
    createToken(User::factory()->create(), $overrides())->assertSessionHasErrors($field);
    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'someone else’s organization' => [fn (): array => ['organization_id' => User::factory()->create()->currentOrganization()->id], 'organization_id'],
    'missing name' => [fn (): array => ['name' => ''], 'name'],
    'unknown access' => [fn (): array => ['access' => 'admin'], 'access'],
    'unknown expiry' => [fn (): array => ['expires_in_days' => '7'], 'expires_in_days'],
]);

test('a user can revoke only their own tokens', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    plainToken($other);
    $theirs = PersonalAccessToken::query()->sole();
    plainToken($user);
    $mine = PersonalAccessToken::query()->whereKeyNot($theirs->id)->sole();

    $this->actingAs($user)->delete(route('account.tokens.destroy', $theirs->id))->assertNotFound();
    $this->delete(route('account.tokens.destroy', $mine->id))->assertRedirect();

    expect(PersonalAccessToken::query()->pluck('id')->all())->toBe([$theirs->id]);
});

test('the API answers who a valid token acts as', function (): void {
    $user = User::factory()->create();
    $organization = joinOrganization($user);
    $token = plainToken($user, $organization->id, ['read']);

    $this->withToken($token)->getJson(route('api.user'))
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.organization.id', $organization->id)
        ->assertJsonPath('data.abilities', ['read']);

    expect(PersonalAccessToken::query()->sole()->last_used_at)->not->toBeNull();
});

test('the API rejects tokens that should no longer work', function (Closure $setup): void {
    $user = User::factory()->create();
    $organization = joinOrganization($user);
    $token = plainToken($user, $organization->id, expiresAt: now()->addDay());

    $setup($user, $organization);

    $this->withToken($token)->getJson(route('api.user'))->assertUnauthorized();
})->with([
    'expired' => [fn (): mixed => test()->travel(2)->days()],
    'revoked' => [fn (User $user): mixed => $user->tokens()->delete()],
    'left the organization' => [fn (User $user, Organization $organization): int => $organization->users()->detach($user)],
]);

test('the API rejects requests without a token or with a session only', function (): void {
    $this->getJson(route('api.user'))->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson(route('api.user'))->assertUnauthorized();
});
