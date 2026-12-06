<?php

declare(strict_types=1);

use App\Actions\TurnOffDropLink;
use App\Actions\UpdateDropLink;
use App\Http\Resources\DropLinkResource;
use App\Jobs\PurgeTransfer;
use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @param array<string, mixed> $overrides */
function apiDropLinkInput(User $user, array $overrides = []): array
{
    return [
        'handle' => 'filippo',
        'organization_id' => $user->organizations()->where('personal', true)->sole()->id,
        'title' => 'Send files to Filippo',
        'keep_days' => 14,
        'require_email_code' => true,
        'daily_limit' => 20,
        'sender_daily_limit' => 3,
        'notify_each_upload' => false,
        ...$overrides,
    ];
}

it('turns on, reads, updates, pauses and turns off the Drop link', function (): void {
    $user = User::factory()->create();
    $this->withToken(plainToken($user));

    $this->getJson(route('api.drop-link.show'))->assertNotFound();
    $this->getJson(route('api.drop-link.handle', ['handle' => 'filippo']))->assertOk()->assertJsonPath('data.status', 'available');

    $this->postJson(route('api.drop-link.store'), apiDropLinkInput($user))
        ->assertCreated()
        ->assertJsonPath('data.handle', 'filippo')
        ->assertJsonPath('data.today', 0)
        ->assertJsonPath('data.blocked', []);
    $this->postJson(route('api.drop-link.store'), apiDropLinkInput($user, ['handle' => 'another']))->assertConflict();
    $this->getJson(route('api.drop-link.handle', ['handle' => 'filippo']))->assertJsonPath('data.status', 'current');

    $link = $user->dropLink()->sole();
    Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'ada@example.com']);
    $blocked = $link->blockedSenders()->create(['email' => 'spam@example.com']);
    $this->getJson(route('api.drop-link.show'))->assertOk()
        ->assertJsonPath('data.today', 1)
        ->assertJsonPath('data.blocked.0.email', 'spam@example.com');

    $this->putJson(route('api.drop-link.update'), apiDropLinkInput($user, ['handle' => 'filippo-f', 'title' => 'Files for Filippo']))
        ->assertOk()
        ->assertJsonPath('data.handle', 'filippo-f')
        ->assertJsonPath('data.title', 'Files for Filippo');
    $this->putJson(route('api.drop-link.update'), apiDropLinkInput($user, ['handle' => 'admin']))->assertJsonValidationErrors('handle');

    $this->postJson(route('api.drop-link.pause'))->assertOk()->assertJsonPath('data.paused_at', fn (?string $at): bool => $at !== null);
    $this->deleteJson(route('api.drop-link.resume'))->assertOk()->assertJsonPath('data.paused_at', null);

    $this->deleteJson(route('api.drop-link.blocked.destroy', $blocked))->assertNoContent();
    expect($blocked->fresh())->toBeNull();

    $this->deleteJson(route('api.drop-link.destroy'))->assertNoContent();
    $this->getJson(route('api.drop-link.show'))->assertNotFound();
    expect($link->refresh()->closed_at)->not->toBeNull()
        ->and(DropHandleHold::query()->where('handle', 'filippo-f')->value('user_id'))->toBe($user->id);
});

it('pauses and resumes again without failing when nothing changes', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('filippo')->create();
    $this->withToken(plainToken($user));

    $this->postJson(route('api.drop-link.pause'))->assertOk();
    $this->postJson(route('api.drop-link.pause'))->assertOk()->assertJsonPath('data.paused_at', now()->toIso8601String());
    $this->deleteJson(route('api.drop-link.resume'))->assertOk();
    $this->deleteJson(route('api.drop-link.resume'))->assertOk()->assertJsonPath('data.paused_at', null);
});

it('validates the Drop link like the web app does', function (): void {
    $user = User::factory()->create();
    Drop::factory()->personal('taken')->create();
    $this->withToken(plainToken($user));

    $this->getJson(route('api.drop-link.handle'))->assertJsonValidationErrors('handle');
    $this->getJson(route('api.drop-link.handle', ['handle' => 'taken']))->assertOk()->assertJsonPath('data.status', 'taken');
    $this->postJson(route('api.drop-link.store'), apiDropLinkInput($user, ['handle' => 'taken', 'keep_days' => 9, 'title' => '']))
        ->assertJsonValidationErrors(['handle', 'keep_days', 'title']);
    expect($user->dropLink()->exists())->toBeFalse();
});

it('refuses a new handle once three old ones are held', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('alpha')->create();
    foreach (['bravo', 'charlie', 'delta'] as $handle) {
        DropHandleHold::factory()->create(['handle' => $handle, 'user_id' => $user->id, 'expires_at' => now()->addDays(30)]);
    }
    $this->withToken(plainToken($user));

    $this->putJson(route('api.drop-link.update'), apiDropLinkInput($user, ['handle' => 'echo']))->assertUnprocessable()->assertJsonValidationErrors('handle');
    $this->putJson(route('api.drop-link.update'), apiDropLinkInput($user, ['handle' => 'bravo']))->assertOk()->assertJsonPath('data.handle', 'bravo');
    expect($link->refresh()->handle)->toBe('bravo');
});

it('lets a read-only token read the Drop link but change nothing', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $blocked = $link->blockedSenders()->create(['email' => 'spam@example.com']);
    $received = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'ada@example.com']);
    $this->withToken(plainToken($user, abilities: ['read']));

    foreach ([
        ['POST', route('api.drop-link.store')],
        ['PUT', route('api.drop-link.update')],
        ['DELETE', route('api.drop-link.destroy')],
        ['POST', route('api.drop-link.pause')],
        ['DELETE', route('api.drop-link.resume')],
        ['DELETE', route('api.drop-link.blocked.destroy', $blocked)],
        ['POST', route('api.received.block', $received)],
    ] as [$method, $url]) {
        $this->json($method, $url, apiDropLinkInput($user))->assertForbidden();
    }

    $this->getJson(route('api.drop-link.show'))->assertOk()->assertJsonPath('data.handle', 'filippo');
    $this->getJson(route('api.drop-link.handle', ['handle' => 'filippo']))->assertOk()->assertJsonPath('data.status', 'current');
    expect($link->refresh()->paused_at)->toBeNull()
        ->and($link->closed_at)->toBeNull()
        ->and($blocked->fresh())->not->toBeNull()
        ->and($link->blockedSenders()->count())->toBe(1);
});

it('keeps the Drop link to a token of the organization it receives into', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $link = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $team->id]);
    $blocked = $link->blockedSenders()->create(['email' => 'spam@example.com']);
    $received = Transfer::factory()->for($user)->create(['organization_id' => $team->id, 'drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'ada@example.com']);
    $this->withToken(plainToken($user, $personal->id));

    $this->getJson(route('api.drop-link.show'))->assertNotFound();
    $this->putJson(route('api.drop-link.update'), apiDropLinkInput($user))->assertNotFound();
    $this->postJson(route('api.drop-link.pause'))->assertNotFound();
    $this->deleteJson(route('api.drop-link.resume'))->assertNotFound();
    $this->deleteJson(route('api.drop-link.blocked.destroy', $blocked))->assertNotFound();
    $this->postJson(route('api.received.block', $received))->assertNotFound();
    $this->deleteJson(route('api.drop-link.destroy'))->assertNotFound();
    // Turning on a second link while one exists elsewhere is a conflict, not a duplicate.
    $this->postJson(route('api.drop-link.store'), apiDropLinkInput($user, ['handle' => 'another']))->assertConflict();
    $this->postJson(route('api.drop-link.store'), apiDropLinkInput($user, ['handle' => 'another', 'organization_id' => $team->id]))->assertJsonValidationErrors('organization_id');

    expect($link->refresh()->closed_at)->toBeNull()
        ->and($link->paused_at)->toBeNull()
        ->and($link->handle)->toBe('filippo')
        ->and($blocked->fresh())->not->toBeNull()
        ->and($link->blockedSenders()->count())->toBe(1);
});

it('leaves a link alone that moved out of the token’s organization after it was looked up', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $stale = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $personal->id]);
    Drop::query()->whereKey($stale->id)->update(['organization_id' => $team->id]);

    expect(fn () => resolve(TurnOffDropLink::class)->handle($stale, $personal))->toThrow(HttpException::class)
        ->and(fn () => resolve(UpdateDropLink::class)->handle($stale, apiDropLinkInput($user, ['title' => 'Changed']), $personal))->toThrow(HttpException::class);
    $link = $stale->fresh();
    expect($link->closed_at)->toBeNull()
        ->and($link->title)->not->toBe('Changed')
        ->and($link->organization_id)->toBe($team->id);
});

it('refuses to move the Drop link out of the token’s organization', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $link = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $personal->id]);
    $team = joinOrganization($user);
    $this->withToken(plainToken($user, $personal->id));

    $this->putJson(route('api.drop-link.update'), apiDropLinkInput($user, ['organization_id' => $team->id]))->assertJsonValidationErrors('organization_id');
    expect($link->refresh()->organization_id)->toBe($personal->id);
});

it('does not block from an upload whose link has moved to another organization', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $link = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $team->id]);
    $received = Transfer::factory()->for($user)->create(['organization_id' => $personal->id, 'drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'spam@example.com']);

    $this->withToken(plainToken($user, $personal->id))->postJson(route('api.received.block', $received))->assertNotFound();
    expect($link->blockedSenders()->count())->toBe(0);
});

it('blocks a sender, stopping their uploads in progress and keeping the ones received', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $received = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'spam@example.com']);
    $uploading = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'uploading', 'sender_email' => 'spam@example.com']);
    $someoneElse = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'uploading', 'sender_email' => 'giulia@example.com']);
    $this->withToken(plainToken($user));

    $this->getJson(route('api.received.show', $received))->assertOk()
        ->assertJsonPath('data.sender_email', 'spam@example.com')
        ->assertJsonPath('data.drop.personal', true)
        ->assertJsonPath('data.can_block', true);

    $this->postJson(route('api.received.block', $received))->assertOk()->assertJsonPath('data.can_block', false);
    $this->postJson(route('api.received.block', $received))->assertOk();

    expect($link->blockedSenders()->pluck('email')->all())->toBe(['spam@example.com'])
        ->and($uploading->fresh()->revoked_at)->not->toBeNull()
        ->and($received->fresh()->revoked_at)->toBeNull()
        ->and($someoneElse->fresh()->revoked_at)->toBeNull();
    Queue::assertPushed(PurgeTransfer::class, 1);
    Queue::assertPushed(PurgeTransfer::class, fn (PurgeTransfer $job): bool => $job->transferId === $uploading->id);
});

it('stops only the blocked sender’s uploads in the token’s organization', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $link = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $team->id]);
    $received = Transfer::factory()->for($user)->create(['organization_id' => $team->id, 'drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'spam@example.com']);
    $inTeam = Transfer::factory()->for($user)->create(['organization_id' => $team->id, 'drop_id' => $link->id, 'status' => 'uploading', 'sender_email' => 'spam@example.com']);
    $inPersonal = Transfer::factory()->for($user)->create(['organization_id' => $personal->id, 'drop_id' => $link->id, 'status' => 'uploading', 'sender_email' => 'spam@example.com']);

    $this->withToken(plainToken($user, $team->id))->postJson(route('api.received.block', $received))->assertOk();

    expect($inTeam->fresh()->revoked_at)->not->toBeNull()
        ->and($inPersonal->fresh()->revoked_at)->toBeNull();
    Queue::assertPushed(PurgeTransfer::class, 1);
    Queue::assertPushed(PurgeTransfer::class, fn (PurgeTransfer $job): bool => $job->transferId === $inTeam->id);
});

it('shows only what arrived in the link’s organization', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $link = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $team->id]);
    Transfer::factory()->for($user)->create(['organization_id' => $personal->id, 'drop_id' => $link->id, 'status' => 'ready', 'received_at' => now(), 'sender_email' => 'before@example.com']);

    $this->withToken(plainToken($user, $team->id))->getJson(route('api.drop-link.show'))->assertOk()
        ->assertJsonPath('data.latest', null)
        ->assertJsonPath('data.last_7_days.count', 0);
});

it('answers with the organization it read when the link moves before the response is built', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $link = Drop::factory()->for($user)->personal('filippo')->create(['organization_id' => $personal->id]);
    Transfer::factory()->for($user)->create(['organization_id' => $team->id, 'drop_id' => $link->id, 'status' => 'ready', 'received_at' => now(), 'sender_email' => 'team@example.com']);
    $read = $link->fresh()->load('organization');
    Drop::query()->whereKey($link->id)->update(['organization_id' => $team->id]);

    $data = new DropLinkResource($read)->resolve(request());

    expect($data['organization']['id'])->toBe($personal->id)
        ->and($data['latest'])->toBeNull()
        ->and($data['last_7_days']['count'])->toBe(0);
});

it('refuses to block from a regular Drop’s upload', function (): void {
    $user = User::factory()->create();
    $drop = Drop::factory()->for($user)->create();
    $transfer = Transfer::factory()->for($user)->create(['drop_id' => $drop->id, 'status' => 'ready', 'sender_email' => 'ada@example.com']);

    $this->withToken(plainToken($user))->postJson(route('api.received.block', $transfer))->assertNotFound();
    expect($drop->blockedSenders()->count())->toBe(0);
});
