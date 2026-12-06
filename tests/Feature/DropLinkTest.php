<?php

declare(strict_types=1);

use App\Actions\CheckDropHandle;
use App\Actions\TurnOffDropLink;
use App\Actions\TurnOnDropLink;
use App\Actions\UpdateDropLink;
use App\Jobs\PurgeTransfer;
use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Organization;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    $this->withoutVite();
    config(['inertia.testing.ensure_pages_exist' => false]);
});

/** @param array<string, mixed> $overrides */
function newDropLinkInput(array $overrides = []): array
{
    return [
        'handle' => 'filippo',
        'organization_id' => auth()->user()->currentOrganization()->id,
        'title' => 'Send files to Filippo',
        'instructions' => null,
        'keep_days' => 14,
        'max_file_size' => 2_000_000_000,
        'max_submission_size' => 10_000_000_000,
        'file_types' => [],
        'extensions' => [],
        'require_email_code' => true,
        'daily_limit' => 20,
        'sender_daily_limit' => 3,
        'notify_each_upload' => false,
        ...$overrides,
    ];
}

it('makes default personal handles unique', function (): void {
    $links = Drop::factory()->count(2)->personal()->create();

    expect($links->pluck('handle')->unique())->toHaveCount(2);
});

it('gives Drop links a closing time when the migration is rolled back', function (): void {
    $this->freezeTime();
    $live = Drop::factory()->personal()->create();
    $off = Drop::factory()->personal()->create(['handle' => null, 'closed_at' => now()->subDay()]);

    $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();

    expect(DB::table('drops')->where('id', $live->id)->value('closes_at'))->toBe(now()->toDateTimeString())
        ->and(DB::table('drops')->where('id', $off->id)->value('closes_at'))->toBe(now()->subDay()->toDateTimeString())
        ->and(collect(Schema::getColumns('drops'))->firstWhere('name', 'closes_at')['nullable'])->toBeFalse();
});

it('keeps Drop links out of the Drops list and its counts', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->create(['title' => 'Fiera']);
    Drop::factory()->for($user)->personal()->create();

    $this->actingAs($user)->get(route('drops.index'))->assertInertia(fn (Assert $page): Assert => $page
        ->has('drops.data', 1)->where('statusCounts.all', 1));
});

it('hides Drop links from the API', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal()->create();
    $this->withToken(plainToken($user));

    $this->getJson(route('api.drops.index'))->assertJsonCount(0, 'data');
    $this->getJson(route('api.drops.show', $link))->assertNotFound();
    $this->postJson(route('api.drops.close', $link))->assertNotFound();
});

it('refuses to close a Drop link like a Drop', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal()->create();

    $this->actingAs($user)->post(route('drops.close', $link))->assertNotFound();
    expect($link->fresh()->closed_at)->toBeNull();
});

it('treats a paused Drop link as not open but lets started uploads continue', function (): void {
    $link = Drop::factory()->personal()->create(['paused_at' => now()]);

    expect($link->isOpen())->toBeFalse()
        ->and($link->acceptsUploadsUntil())->toBeNull();
});

it('gives a turned off Drop link the same grace day as a closed Drop', function (): void {
    $link = Drop::factory()->personal()->create(['closed_at' => now()->subHour()]);

    expect($link->isOpen())->toBeFalse()
        ->and($link->acceptsUploadsUntil()->isFuture())->toBeTrue();
});

it('counts only live submissions created since midnight in the app timezone', function (): void {
    $this->travelTo(now('Europe/Rome')->setTime(10, 0));
    $link = Drop::factory()->personal()->create();
    $make = fn (array $attributes = []) => $link->submissions()->create([
        'user_id' => $link->user_id, 'organization_id' => $link->organization_id, 'title' => 't', ...$attributes,
    ]);
    $make();
    $make(['revoked_at' => now()]);
    $make()->forceFill(['created_at' => now()->subDay()])->save();

    expect($link->submissionsToday())->toBe(1);
});

it('reports each handle status', function (string $handle, string $status): void {
    $owner = User::factory()->create();
    Drop::factory()->for(User::factory())->personal('giulia')->create();
    DropHandleHold::factory()->create(['handle' => 'held', 'expires_at' => now()->addDays(30)]);

    $this->actingAs($owner)->getJson(route('drops.link.handle', ['handle' => $handle]))->assertOk()->assertJsonPath('status', $status);
})->with([
    ['filippo', 'available'], ['giulia', 'taken'], ['admin', 'reserved'], ['held', 'reserved'],
    ['fi', 'invalid'], ['9lives', 'invalid'], ['ends-', 'invalid'], ['a--b', 'invalid'], ['Filippo', 'invalid'],
]);

it('rejects a handle check that is not a string', function (): void {
    $this->actingAs(User::factory()->create())->getJson(route('drops.link.handle', ['handle' => ['x']]))->assertUnprocessable();
});

it('treats your own handle as current and your own hold as available', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('mine')->create();
    DropHandleHold::factory()->create(['handle' => 'before', 'user_id' => $user->id]);
    $this->actingAs($user);

    $this->getJson(route('drops.link.handle', ['handle' => 'mine']))->assertJsonPath('status', 'current')->assertJsonPath('message', 'This is your link now.');
    $this->getJson(route('drops.link.handle', ['handle' => 'before']))->assertJsonPath('status', 'available');
});

it('suggests names built from the person and the organization', function (): void {
    $user = User::factory()->create(['name' => 'Filippo Fortino']);
    Drop::factory()->for(User::factory())->personal('filippo')->create();

    $response = $this->actingAs($user)->getJson(route('drops.link.handle', ['handle' => 'filippo']))->assertJsonPath('status', 'taken');

    expect($response->json('suggestions'))->toBe(['filippo-fortino', 'filippo-personal']);
});

it('turns on a Drop link with the defaults', function (): void {
    $user = User::factory()->create(['name' => 'Filippo Fortino']);

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput(['handle' => 'filippo']))->assertRedirect(route('drops.index'));

    expect($user->dropLink)->handle->toBe('filippo')->personal->toBeTrue()->closes_at->toBeNull()
        ->daily_limit->toBe(20)->sender_daily_limit->toBe(3)->require_email_code->toBeTrue();
});

it('allows one Drop link per person', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('filippo')->create();

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput(['handle' => 'other']))->assertRedirect(route('drops.index'));
    expect(Drop::query()->where('personal', true)->count())->toBe(1);
});

it('sends someone with a link away from the turn on form', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal()->create();

    $this->actingAs($user)->get(route('drops.link.create'))->assertRedirect(route('drops.index'));
});

it('renders the turn on form with its defaults', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Filippo Fortino']))->get(route('drops.link.create'))
        ->assertInertia(fn (Assert $page): Assert => $page->component('drops/link/create', false)
            ->where('defaults.title', 'Send files to Filippo')->where('defaults.keep_days', 14)->has('organizations', 1)
            ->where('dropDomain', config('filemax.drop_domain')));
});

it('frees your own expired or held handle when turning the link on', function (): void {
    $user = User::factory()->create();
    DropHandleHold::factory()->create(['handle' => 'filippo', 'user_id' => $user->id]);

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput())->assertRedirect(route('drops.index'));

    expect($user->dropLink->handle)->toBe('filippo')->and(DropHandleHold::query()->count())->toBe(0);
});

it('refuses a handle held for someone else', function (): void {
    $user = User::factory()->create();
    DropHandleHold::factory()->create(['handle' => 'filippo']);

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput())->assertSessionHasErrors(['handle' => 'filippo is reserved. Pick another name.']);
});

it('rejects an organization the user is not in', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput(['organization_id' => Organization::factory()->create()->id]))
        ->assertSessionHasErrors('organization_id');
});

it('validates the limits', function (array $override, string $field): void {
    $this->actingAs(User::factory()->create())->post(route('drops.link.store'), newDropLinkInput($override))->assertSessionHasErrors($field);
})->with([
    [['keep_days' => 3], 'keep_days'], [['daily_limit' => 4], 'daily_limit'], [['daily_limit' => 101], 'daily_limit'],
    [['sender_daily_limit' => 0], 'sender_daily_limit'], [['sender_daily_limit' => 21], 'sender_daily_limit'],
    [['max_submission_size' => 1], 'max_submission_size'], [['handle' => 'a--b'], 'handle'],
]);

it('reserves every single-segment path the app already answers', function (): void {
    $paths = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => $route->getDomain() === null && preg_match('#^[a-z0-9-]+$#', $route->uri()) === 1)
        ->map(fn ($route): string => $route->uri())
        ->filter(fn (string $uri): bool => preg_match(Drop::HANDLE_PATTERN, $uri) === 1)
        ->unique();

    expect($paths->diff(Drop::RESERVED_HANDLES)->values()->all())->toBe([]);
});

it('turns a race for the same handle into a validation error', function (): void {
    $user = User::factory()->create();
    $rival = User::factory()->create();
    $raced = false;
    Drop::creating(function () use (&$raced, $rival): void {
        if (! $raced) {
            $raced = true;
            Drop::factory()->for($rival)->personal('filippo')->create();
        }
    });

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput())->assertSessionHasErrors(['handle' => 'Someone already uses filippo.']);
    expect($user->dropLink)->toBeNull();
});

it('checks the handle again when it claims it, after validation', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    DropHandleHold::factory()->create(['handle' => 'filippo']);

    expect(fn () => resolve(TurnOnDropLink::class)->handle($user, newDropLinkInput()))->toThrow(ValidationException::class, 'filippo is reserved. Pick another name.')
        ->and($user->dropLink)->toBeNull();

    $link = Drop::factory()->for($user)->personal('mine')->create();
    expect(fn () => resolve(UpdateDropLink::class)->handle($link, newDropLinkInput()))->toThrow(ValidationException::class, 'filippo is reserved. Pick another name.')
        ->and($link->fresh()->handle)->toBe('mine');
});

it('rolls back a claim when another owner holds the handle by the time it writes', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $holdLands = fn () => DropHandleHold::factory()->create(['handle' => 'filippo', 'user_id' => $other->id]);

    expect(fn () => resolve(CheckDropHandle::class)->claim('filippo', $user, function () use ($user, $holdLands): Drop {
        $holdLands();

        return Drop::factory()->for($user)->personal('filippo')->create();
    }))->toThrow(ValidationException::class, 'filippo is reserved. Pick another name.')
        ->and(Drop::query()->where('handle', 'filippo')->exists())->toBeFalse();
});

it('refuses an organization the owner left after validation', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $left = ['organization_id' => Organization::factory()->create()->id];

    expect(fn () => resolve(TurnOnDropLink::class)->handle($user, newDropLinkInput($left)))->toThrow(ValidationException::class, 'Pick an organization you belong to.');

    $link = Drop::factory()->for($user)->personal('filippo')->create();
    expect(fn () => resolve(UpdateDropLink::class)->handle($link, newDropLinkInput($left)))->toThrow(ValidationException::class, 'Pick an organization you belong to.')
        ->and($link->fresh()->organization_id)->not->toBe($left['organization_id']);
});

it('does not rename a link turned off since it was loaded', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $stale = Drop::factory()->for($user)->personal('filippo')->create();
    resolve(TurnOffDropLink::class)->handle($stale->fresh());

    expect(fn () => resolve(UpdateDropLink::class)->handle($stale, newDropLinkInput(['handle' => 'bravo'])))->toThrow(HttpException::class)
        ->and($stale->fresh()->handle)->toBeNull()
        ->and(Drop::query()->where('handle', 'bravo')->exists())->toBeFalse();
});

it('holds the handle a rename just set when a stale turn off lands', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $stale = Drop::factory()->for($user)->personal('filippo')->create();
    resolve(UpdateDropLink::class)->handle($stale->fresh(), newDropLinkInput(['handle' => 'bravo']));

    resolve(TurnOffDropLink::class)->handle($stale);

    expect(DropHandleHold::query()->where('handle', 'bravo')->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(DropHandleHold::query()->where('handle', 'filippo')->value('drop_id'))->toBe($stale->id);
});

it('renames and holds the old handle for 90 days', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();

    $this->actingAs($user)->put(route('drops.link.update'), newDropLinkInput(['handle' => 'filippo-fortino']))->assertRedirect();

    $hold = DropHandleHold::query()->where('handle', 'filippo')->firstOrFail();
    expect($link->fresh()->handle)->toBe('filippo-fortino')
        ->and($hold->drop_id)->toBe($link->id)
        ->and($hold->expires_at->isSameSecond(now()->addDays(90)))->toBeTrue();
});

it('saves settings without a rename', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();

    $this->actingAs($user)->put(route('drops.link.update'), newDropLinkInput(['title' => 'New title']))
        ->assertRedirect()->assertInertiaFlash('toast.title', 'Settings saved');

    expect($link->fresh()->title)->toBe('New title')->and(DropHandleHold::query()->count())->toBe(0);
});

it('renames onto an expired hold or a handle the owner held, but not onto a taken one', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('filippo')->create();
    DropHandleHold::factory()->create(['handle' => 'old-name', 'user_id' => $user->id, 'expires_at' => now()->addDays(10)]);

    $this->actingAs($user)->put(route('drops.link.update'), newDropLinkInput(['handle' => 'old-name']))->assertRedirect();
    expect($user->fresh()->dropLink->handle)->toBe('old-name');

    Drop::factory()->personal('taken-one')->create();
    $this->put(route('drops.link.update'), newDropLinkInput(['handle' => 'taken-one']))->assertSessionHasErrors('handle');
});

it('caps the old handles one person holds at three', function (): void {
    $this->travelTo(Date::parse('2026-12-06 12:00', 'Europe/Rome'));
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('alpha')->create();
    $this->actingAs($user);

    foreach (['bravo', 'charlie', 'delta'] as $handle) {
        $this->put(route('drops.link.update'), newDropLinkInput(['handle' => $handle]))->assertSessionHasNoErrors();
        $this->travel(1)->day();
    }

    $this->put(route('drops.link.update'), newDropLinkInput(['handle' => 'echo']))
        ->assertSessionHasErrors(['handle' => 'You’ve changed your handle 3 times in the last 90 days. You can pick a new one on 6 Mar 2027.']);
    // Taking back a handle you hold is still fine, and settings save without a rename.
    $this->put(route('drops.link.update'), newDropLinkInput(['handle' => 'alpha']))->assertSessionHasNoErrors();
    $this->put(route('drops.link.update'), newDropLinkInput(['handle' => 'alpha', 'title' => 'New title']))->assertSessionHasNoErrors();
    expect(DropHandleHold::query()->where('user_id', $user->id)->count())->toBe(3);

    // Taking back alpha freed its hold, so bravo's is the first to expire.
    $this->travelTo(Date::parse('2027-03-07 12:01', 'Europe/Rome'));
    $this->put(route('drops.link.update'), newDropLinkInput(['handle' => 'echo']))->assertSessionHasNoErrors();
});

it('counts handles held by turning off against the cap when turning back on', function (): void {
    $user = User::factory()->create();
    foreach (['alpha', 'bravo', 'charlie'] as $handle) {
        DropHandleHold::factory()->create(['handle' => $handle, 'user_id' => $user->id, 'expires_at' => now()->addDays(30)]);
    }
    $this->actingAs($user);

    expect(fn () => resolve(TurnOnDropLink::class)->handle($user, newDropLinkInput(['handle' => 'delta'])))->toThrow(ValidationException::class, 'You’ve changed your handle 3 times');
    expect(resolve(TurnOnDropLink::class)->handle($user, newDropLinkInput(['handle' => 'bravo']))->handle)->toBe('bravo');
});

it('pauses and resumes', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();

    $this->actingAs($user)->post(route('drops.link.pause'))->assertRedirect()->assertInertiaFlash('toast.title', 'Drop link paused');
    expect($link->fresh()->isPaused())->toBeTrue();

    $this->delete(route('drops.link.resume'))->assertRedirect()->assertInertiaFlash('toast.title', 'Drop link is on again');
    expect($link->fresh()->isPaused())->toBeFalse();
});

it('answers 404 when there is no Drop link to manage', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('drops.link.edit'))->assertNotFound();
    $this->put(route('drops.link.update'), newDropLinkInput())->assertNotFound();
    $this->post(route('drops.link.pause'))->assertNotFound();
    $this->delete(route('drops.link.resume'))->assertNotFound();
    $this->delete(route('drops.link.destroy'))->assertNotFound();
});

it('shows the settings page with activity and blocked senders', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_name' => 'Ada']);
    $link->blockedSenders()->create(['email' => 'spam@example.com']);

    $this->actingAs($user)->get(route('drops.link.edit'))->assertInertia(fn (Assert $page): Assert => $page
        ->component('drops/link/edit')
        ->where('link.handle', 'filippo')
        ->where('link.today', 1)
        ->where('link.last_7_days.count', 1)
        ->where('link.latest.sender_name', 'Ada')
        ->where('link.blocked.0.email', 'spam@example.com')
        ->where('dropDomain', config('filemax.drop_domain')));
});

it('does not show a revoked upload as the latest', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_name' => 'Ada', 'created_at' => now()->subHour()]);
    Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_name' => 'Spam', 'revoked_at' => now()]);

    $this->actingAs($user)->get(route('drops.link.edit'))->assertInertia(fn (Assert $page): Assert => $page->where('link.latest.sender_name', 'Ada'));
});

it('shows the upload received last as the latest, with its id', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $finishedLast = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_name' => 'Ada', 'created_at' => now()->subMinutes(20), 'received_at' => now()]);
    Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_name' => 'Bea', 'created_at' => now()->subMinutes(15), 'received_at' => now()->subMinutes(10)]);

    $this->actingAs($user)->get(route('drops.link.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('link.latest.sender_name', 'Ada')->where('link.latest.id', $finishedLast->id));
});

it('keeps received files when the link is turned off', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $received = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready']);

    $this->actingAs($user)->delete(route('drops.link.destroy'))->assertRedirect(route('drops.index'));

    expect($received->fresh())->not->toBeNull()
        ->and($link->fresh()->handle)->toBeNull()
        ->and($link->fresh()->closed_at)->not->toBeNull()
        ->and($user->fresh()->dropLink)->toBeNull()
        ->and(DropHandleHold::query()->where('handle', 'filippo')->value('user_id'))->toBe($user->id);
});

it('lets the owner reclaim a released handle', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('filippo')->create();
    $this->actingAs($user)->delete(route('drops.link.destroy'));

    expect(resolve(CheckDropHandle::class)->handle('filippo', User::factory()->create()))->toBe('reserved');
    $this->get(route('drops.link.handle', ['handle' => 'filippo']))->assertJson(['status' => 'available']);
    $this->post(route('drops.link.store'), newDropLinkInput())->assertSessionHasNoErrors();
    expect($user->fresh()->dropLink->handle)->toBe('filippo');

});

it('turns off the link when its owner leaves the receiving organization', function (): void {
    $admin = User::factory()->create();
    $organization = joinOrganization($admin, 'admin');
    $owner = User::factory()->create();
    joinOrganization($owner, 'member', $organization);
    $link = Drop::factory()->for($owner)->personal('filippo')->create(['organization_id' => $organization->id]);

    $this->actingAs($admin)->delete(route('organization.members.destroy', $owner), ['organization_id' => $organization->id])->assertRedirect();

    expect($link->fresh()->closed_at)->not->toBeNull()->and($link->fresh()->handle)->toBeNull()
        ->and(DropHandleHold::query()->where('handle', 'filippo')->value('user_id'))->toBe($owner->id);
});

it('leaves a Drop link pointed at another organization alone when its owner is removed', function (): void {
    $admin = User::factory()->create();
    $organization = joinOrganization($admin, 'admin');
    $owner = User::factory()->create();
    $elsewhere = joinOrganization($owner, 'member');
    joinOrganization($owner, 'member', $organization);
    $link = Drop::factory()->for($owner)->personal('filippo')->create(['organization_id' => $elsewhere->id]);

    $this->actingAs($admin)->delete(route('organization.members.destroy', $owner), ['organization_id' => $organization->id])->assertRedirect();

    expect($link->fresh()->closed_at)->toBeNull()->and($link->fresh()->handle)->toBe('filippo');
});

it('blocks a sender from Received, once', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $transfer = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'spam@example.com']);

    $this->actingAs($user)->get(route('received.show', $transfer))->assertInertia(fn (Assert $page): Assert => $page
        ->where('transfer.sender_email', 'spam@example.com')->where('transfer.can_block', true)->where('transfer.blocked', false));

    $this->actingAs($user)->post(route('received.block', $transfer))->assertRedirect();
    $this->actingAs($user)->post(route('received.block', $transfer))->assertRedirect();

    expect($link->blockedSenders()->pluck('email')->all())->toBe(['spam@example.com']);
    $this->actingAs($user)->get(route('received.show', $transfer))->assertInertia(fn (Assert $page): Assert => $page
        ->where('transfer.can_block', false)->where('transfer.blocked', true));
});

it('cancels the blocked sender’s uploads in progress and keeps the ones already received', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $received = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'spam@example.com']);
    $uploading = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'uploading', 'sender_email' => 'spam@example.com']);
    $someoneElse = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'uploading', 'sender_email' => 'giulia@example.com']);

    $this->actingAs($user)->post(route('received.block', $received))->assertRedirect();

    expect($uploading->fresh()->revoked_at)->not->toBeNull()
        ->and($received->fresh()->revoked_at)->toBeNull()
        ->and($someoneElse->fresh()->revoked_at)->toBeNull();
    Queue::assertPushed(PurgeTransfer::class, 1);
    Queue::assertPushed(PurgeTransfer::class, fn (PurgeTransfer $job): bool => $job->transferId === $uploading->id);
});

it('does not let you block from an upload received through a turned-off link', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create(['closed_at' => now()]);
    $transfer = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'spam@example.com']);

    $this->actingAs($user)->get(route('received.show', $transfer))->assertInertia(fn (Assert $page): Assert => $page->where('transfer.can_block', false));
    $this->actingAs($user)->post(route('received.block', $transfer))->assertNotFound();
    expect(DB::table('drop_blocked_senders')->count())->toBe(0);
});

it('refuses to block from a regular Drop’s transfer', function (): void {
    $user = User::factory()->create();
    $drop = Drop::factory()->for($user)->create();
    $regular = Transfer::factory()->for($user)->create(['drop_id' => $drop->id, 'status' => 'ready', 'sender_email' => 'b@example.com']);

    $this->actingAs($user)->get(route('received.show', $regular))->assertInertia(fn (Assert $page): Assert => $page->where('transfer.can_block', false));
    $this->actingAs($user)->post(route('received.block', $regular))->assertNotFound();
    expect(DB::table('drop_blocked_senders')->count())->toBe(0);
});

it('unblocks a sender', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $blocked = $link->blockedSenders()->create(['email' => 'spam@example.com']);

    $this->actingAs($user)->delete(route('drops.link.blocked.destroy', $blocked))->assertRedirect();
    expect($blocked->fresh())->toBeNull();

});

it('refuses to block from someone else’s transfer', function (): void {
    $owner = User::factory()->create();
    $link = Drop::factory()->for($owner)->personal('filippo')->create();
    $transfer = Transfer::factory()->for($owner)->create(['drop_id' => $link->id, 'status' => 'ready', 'sender_email' => 'a@example.com']);

    $this->actingAs(User::factory()->create())->post(route('received.block', $transfer))->assertForbidden();
    expect($link->blockedSenders()->count())->toBe(0);
});

it('refuses another owner’s unblock', function (): void {
    $link = Drop::factory()->for(User::factory()->create())->personal('filippo')->create();
    $blocked = $link->blockedSenders()->create(['email' => 'spam@example.com']);

    $this->actingAs(User::factory()->create())->delete(route('drops.link.blocked.destroy', $blocked))->assertNotFound();
    expect($blocked->fresh())->not->toBeNull();
});

it('gives the Drops page a null dropLink without a link', function (): void {
    $this->actingAs(User::factory()->create())->get(route('drops.index'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('dropLink', null)
        ->where('dropDomain', config('filemax.drop_domain')));
});

it('gives the Drops page the dropLink whatever the current organization', function (): void {
    $user = User::factory()->create();
    $other = Organization::factory()->create();
    $other->users()->attach($user);
    $link = Drop::factory()->for($user)->for($other)->personal('filippo')->create();
    Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready']);

    expect($user->currentOrganization()->id)->not->toBe($other->id);

    $this->actingAs($user)->get(route('drops.index'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('dropLink.handle', 'filippo')
        ->where('dropLink.today', 1)
        ->where('dropLink.url', route('drop-link.show', 'filippo'))
        ->where('dropLink.organization.id', $other->id));
});
