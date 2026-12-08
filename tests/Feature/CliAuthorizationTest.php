<?php

declare(strict_types=1);

use App\Models\CliAuthorization;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

const CLI_VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
const CLI_STATE = 'state-0123456789abcdef';

/** @return array<string, mixed> */
function cliLink(array $overrides = []): array
{
    return [
        'challenge' => mb_rtrim(strtr(base64_encode(hash('sha256', CLI_VERIFIER, true)), '+/', '-_'), '='),
        'port' => 51234,
        'state' => CLI_STATE,
        'name' => 'Filemax CLI on MacBook',
        ...$overrides,
    ];
}

/** Approves the sign-in in the browser and returns the one-time code Filemax sent to the CLI. */
function approveCli(User $user, array $choices = []): string
{
    $response = test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->withHeader('X-Inertia', 'true')
        ->post(route('cli.authorize.store'), [
            ...cliLink(),
            'organization_ids' => $user->organizations()->pluck('organizations.id')->all(),
            'access' => 'full',
            'expires_in_days' => '90',
            ...$choices,
        ])
        ->assertStatus(409);

    $location = parse_url((string) $response->headers->get('X-Inertia-Location'));
    parse_str($location['query'] ?? '', $query);
    expect("{$location['scheme']}://{$location['host']}:{$location['port']}{$location['path']}")->toBe('http://127.0.0.1:51234/callback')
        ->and($query['state'])->toBe(CLI_STATE);

    return $query['code'];
}

it('asks a signed-in user to confirm their password, then shows what the CLI asks for', function (): void {
    $user = User::factory()->create();

    $this->get(route('cli.authorize', cliLink()))->assertRedirect(route('login'));
    $this->actingAs($user)->get(route('cli.authorize', cliLink()))->assertRedirect(route('password.confirm'));

    $response = $this->withSession(['auth.password_confirmed_at' => time()])->get(route('cli.authorize', cliLink()));
    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue();
    $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('cli/authorize')
        ->where('link.name', 'Filemax CLI on MacBook')
        ->where('cancelUrl', 'http://127.0.0.1:51234/callback?error=access_denied&state='.CLI_STATE));
});

it('refuses a broken sign-in link', function (array $overrides): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('cli.authorize', cliLink($overrides)))
        ->assertBadRequest()
        ->assertInertia(fn (Assert $page): Assert => $page->component('cli/status')->where('reason', 'broken'));
})->with([
    'no challenge' => [['challenge' => '']],
    'privileged port' => [['port' => 80]],
    'short state' => [['state' => 'abc']],
]);

it('shows the pages the CLI sends the browser to, signed out too', function (string $route, string $reason): void {
    $this->get(route($route))->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component('cli/status')->where('reason', $reason));
})->with([
    'allowed' => ['cli.signed-in', 'signed-in'],
    'cancelled' => ['cli.cancelled', 'cancelled'],
]);

it('swaps the code and verifier for one token per chosen organization, once', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    joinOrganization($user);
    $code = approveCli($user, ['organization_ids' => [$personal->id, $team->id], 'access' => 'read', 'expires_in_days' => '30']);

    $response = $this->postJson(route('api.cli.token'), ['code' => $code, 'code_verifier' => CLI_VERIFIER])
        ->assertOk()
        ->assertJsonPath('data.user.email', $user->email)
        ->assertJsonCount(2, 'data.tokens')
        ->assertJsonPath('data.tokens.*.abilities', [['read'], ['read']]);
    expect(collect($response->json('data.tokens'))->pluck('organization.id')->sort()->values()->all())->toBe(collect([$personal->id, $team->id])->sort()->values()->all());

    $token = $response->json('data.tokens.0.token');
    $stored = PersonalAccessToken::query()->where('token', hash('sha256', $token))->sole();
    expect($stored->name)->toBe('Filemax CLI on MacBook')
        ->and($stored->expires_at?->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(CliAuthorization::query()->count())->toBe(0);
    $this->withToken($token)->getJson(route('api.user'))->assertOk();

    $this->postJson(route('api.cli.token'), ['code' => $code, 'code_verifier' => CLI_VERIFIER])->assertBadRequest();
});

it('spends the code on a wrong verifier, and refuses it after five minutes', function (): void {
    $user = User::factory()->create();

    $code = approveCli($user);
    $this->postJson(route('api.cli.token'), ['code' => $code, 'code_verifier' => str_repeat('a', 43)])->assertBadRequest();
    $this->postJson(route('api.cli.token'), ['code' => $code, 'code_verifier' => CLI_VERIFIER])->assertBadRequest();

    $code = approveCli($user);
    $this->travel(6)->minutes();
    $abandoned = CliAuthorization::factory()->create(['expires_at' => now()->subMinute()]);
    $this->postJson(route('api.cli.token'), ['code' => $code, 'code_verifier' => CLI_VERIFIER])->assertBadRequest();

    expect($user->tokens()->count())->toBe(0);
    approveCli($user);
    expect($abandoned->fresh())->toBeNull();
});

it('only grants organizations the user belongs to, and still does when they left one since', function (): void {
    $user = User::factory()->create();
    $team = joinOrganization($user);
    $stranger = joinOrganization(User::factory()->create());

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('cli.authorize.store'), [...cliLink(), 'organization_ids' => [$stranger->id], 'access' => 'full', 'expires_in_days' => '90'])
        ->assertSessionHasErrors('organization_ids.0');

    $code = approveCli($user, ['organization_ids' => [$team->id]]);
    $team->users()->detach($user);

    $this->postJson(route('api.cli.token'), ['code' => $code, 'code_verifier' => CLI_VERIFIER])
        ->assertOk()
        ->assertJsonCount(0, 'data.tokens');
});
