<?php

declare(strict_types=1);

use App\Models\PersonalAccessToken;
use App\Models\Secret;
use App\Models\User;

/** @return array<string, mixed> */
function apiSecretInput(array $overrides = []): array
{
    return [
        'label' => 'Staging .env',
        'payload' => base64_encode(random_bytes(268)),
        'verifier' => str_repeat('V', 43),
        'max_views' => 1,
        'expires_in_hours' => 24,
        ...$overrides,
    ];
}

it('creates, lists, shows and deletes Secrets in the token’s organization', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $inPersonal = Secret::factory()->for($user)->create(['organization_id' => $personal->id, 'created_at' => now()->subHour()]);
    Secret::factory()->for($user)->expired()->create(['organization_id' => $team->id]);
    Secret::factory()->create(['organization_id' => $team->id]);
    $this->withToken(plainToken($user, $team->id));

    $created = $this->postJson(route('api.secrets.store'), apiSecretInput())
        ->assertCreated()
        ->assertJsonPath('data.title', 'Staging .env')
        ->assertJsonPath('data.available', true)
        ->assertJsonMissingPath('data.payload')
        ->assertJsonMissingPath('data.token');
    $secret = Secret::query()->findOrFail($created->json('data.id'));
    $created->assertJsonPath('data.url', route('shared.secrets.show', $secret->token));
    expect($secret->organization_id)->toBe($team->id)
        ->and($secret->verifier_hash)->toBe(hash('sha256', str_repeat('V', 43)));

    $this->getJson(route('api.secrets.index'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $secret->id)->assertJsonMissingPath('data.0.url');
    $this->getJson(route('api.secrets.index', ['status' => 'active']))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('api.secrets.index', ['search' => 'STAGING']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $secret->id);
    $this->getJson(route('api.secrets.show', $secret))->assertOk()->assertJsonPath('data.view_count', 0)->assertJsonMissingPath('data.url');
    $this->getJson(route('api.secrets.show', $inPersonal))->assertNotFound();
    $this->deleteJson(route('api.secrets.destroy', $inPersonal))->assertNotFound();

    $this->deleteJson(route('api.secrets.destroy', $secret))->assertNoContent();
    $this->deleteJson(route('api.secrets.destroy', $secret))->assertNoContent();
    expect($secret->refresh()->revoked_at)->not->toBeNull()
        ->and($secret->payload)->toBeNull()
        ->and($inPersonal->refresh()->revoked_at)->toBeNull();
    $this->getJson(route('api.secrets.show', $secret))->assertJsonPath('data.reason', 'deleted');
});

it('keeps other people’s Secrets out of reach', function (): void {
    $user = User::factory()->create();
    $team = joinOrganization($user);
    $colleague = User::factory()->create();
    joinOrganization($colleague, organization: $team);
    $theirs = Secret::factory()->for($colleague)->create(['organization_id' => $team->id]);
    $this->withToken(plainToken($user, $team->id));

    $this->getJson(route('api.secrets.index'))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(route('api.secrets.show', $theirs))->assertForbidden();
    $this->deleteJson(route('api.secrets.destroy', $theirs))->assertForbidden();
    expect($theirs->refresh()->revoked_at)->toBeNull();
});

it('lets a read-only token list Secrets but not create or delete them', function (): void {
    $user = User::factory()->create();
    $secret = Secret::factory()->for($user)->create();
    $this->withToken(plainToken($user, abilities: ['read']));

    $this->getJson(route('api.secrets.index'))->assertOk()->assertJsonCount(1, 'data');
    $this->postJson(route('api.secrets.store'), apiSecretInput())->assertForbidden();
    $this->deleteJson(route('api.secrets.destroy', $secret))->assertForbidden();
});

it('rejects malformed Secrets', function (array $overrides, string $field): void {
    $this->withToken(plainToken(User::factory()->create()));

    $this->postJson(route('api.secrets.store'), apiSecretInput($overrides))->assertJsonValidationErrors($field);
})->with([
    'plain text' => [['payload' => 'my password is hunter2, not encrypted at all'], 'payload'],
    'short verifier' => [['verifier' => 'abc'], 'verifier'],
    'too many views' => [['max_views' => 3], 'max_views'],
    'odd expiry' => [['expires_in_hours' => 48], 'expires_in_hours'],
]);

it('revokes the token that makes the request, and only that one', function (): void {
    $user = User::factory()->create();
    $token = plainToken($user, abilities: ['read']);
    $other = plainToken($user);

    $this->withToken($token)->deleteJson(route('api.user.token.destroy'))->assertNoContent();

    expect(PersonalAccessToken::query()->where('token', hash('sha256', $token))->exists())->toBeFalse()
        ->and(PersonalAccessToken::query()->where('token', hash('sha256', $other))->exists())->toBeTrue();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson(route('api.user'))->assertUnauthorized();
    $this->withToken($other)->getJson(route('api.user'))->assertOk();
});
