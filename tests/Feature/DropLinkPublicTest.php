<?php

declare(strict_types=1);

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    config(['inertia.testing.ensure_pages_exist' => false]);
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
});

/** @param array<string, mixed> $overrides */
function startLinkSubmission(Drop $link, array $overrides = []): TestResponse
{
    return test()->postJson(route('shared.drops.submissions.store', $link->token), [
        'sender_name' => 'Giulia Neri',
        'files' => [['name' => 'Stand_001.jpg', 'size' => 5]],
        ...$overrides,
    ]);
}

function unavailableLink(TestResponse $response): void
{
    $response->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex')
        ->assertInertia(fn (Assert $page): Assert => $page->component('shared/unavailable')->where('reason', 'link')->missing('drop')->missing('branding'));
}

it('shows an open Drop link with its owner and organization', function (): void {
    $owner = User::factory()->create(['name' => 'Filippo Fortino']);
    $owner->settings->update(['show_name_on_transfers' => false]);
    Drop::factory()->for($owner)->personal('filippo')->create();

    $this->get(route('drop-link.show', 'filippo'))->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page): Assert => $page->component('shared/drop')
            ->where('drop.personal', true)->where('drop.handle', 'filippo')->where('drop.owner.name', 'Filippo Fortino')
            ->where('drop.closes_at', null)->where('drop.open', true)->where('drop.limit_reached', null)->has('branding'));
});

it('answers paused, unknown and held handles identically', function (): void {
    Drop::factory()->personal('paused')->create(['paused_at' => now()]);
    DropHandleHold::factory()->create(['handle' => 'released', 'drop_id' => null, 'expires_at' => now()->addDays(10)]);

    foreach (['paused', 'nobody', 'released', 'admin'] as $handle) {
        unavailableLink($this->get(route('drop-link.show', $handle)));
    }
});

it('forwards a renamed handle while the link is open', function (): void {
    $link = Drop::factory()->personal('filippo-fortino')->create();
    DropHandleHold::factory()->create(['handle' => 'filippo', 'user_id' => $link->user_id, 'drop_id' => $link->id, 'expires_at' => now()->addDays(10)]);

    $this->get(route('drop-link.show', 'filippo'))->assertRedirect(route('drop-link.show', 'filippo-fortino'));

    $link->update(['paused_at' => now()]);
    unavailableLink($this->get(route('drop-link.show', 'filippo')));

    $link->update(['paused_at' => null, 'handle' => null, 'closed_at' => now()]);
    unavailableLink($this->get(route('drop-link.show', 'filippo')));
});

it('does not forward an expired hold', function (): void {
    $link = Drop::factory()->personal('filippo-fortino')->create();
    DropHandleHold::factory()->create(['handle' => 'filippo', 'user_id' => $link->user_id, 'drop_id' => $link->id, 'expires_at' => now()->subDay()]);

    unavailableLink($this->get(route('drop-link.show', 'filippo')));
});

it('redirects a capitalised handle to the lowercase one', function (): void {
    $this->get(route('drop-link.show', 'Filippo'))->assertRedirect(route('drop-link.show', 'filippo'));
});

it('does not serve handles on the main domain', function (): void {
    Drop::factory()->personal('filippo')->create();
    $this->get(url('/filippo'))->assertNotFound();
});

it('sends the /d/{token} address of a Drop link to its handle', function (): void {
    $link = Drop::factory()->personal('filippo')->create();

    $this->get(route('shared.drops.show', $link->token))->assertRedirect(route('drop-link.show', 'filippo'));

    $link->update(['paused_at' => now()]);
    unavailableLink($this->get(route('shared.drops.show', $link->token)));
});

it('accepts a submission without a code when the owner turned codes off', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false]);

    startLinkSubmission($link)->assertCreated();
    expect(Transfer::query()->sole()->sender_email)->toBeNull();
});

it('refuses a paused link', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'paused_at' => now()]);

    startLinkSubmission($link)->assertStatus(410);
});

it('lets uploads started before a pause finish', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false]);
    $response = startLinkSubmission($link)->assertCreated();
    $id = $response->json('submission.id');
    $fileId = $response->json('submission.files.0.id');
    $link->update(['paused_at' => now()]);

    $this->postJson(route('shared.drops.uploads.sign', [$id, $fileId, 1]))->assertOk();
    $this->call('PUT', route('shared.drops.uploads.upload', [$id, $fileId, 1]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'hello')->assertOk();
    $this->postJson(route('shared.drops.uploads.complete', [$id, $fileId]))->assertOk();
    $this->postJson(route('shared.drops.uploads.finalize', $id))->assertOk();
});

it('stops at the daily link cap and says so on the page', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['require_email_code' => false, 'daily_limit' => 5, 'sender_daily_limit' => 20]);
    Transfer::factory()->count(5)->create(['drop_id' => $link->id, 'user_id' => $link->user_id]);

    startLinkSubmission($link)->assertStatus(429)->assertJsonPath('reason', 'link_limit');
    $this->get(route('drop-link.show', 'filippo'))->assertInertia(fn (Assert $page): Assert => $page->where('drop.limit_reached', 'link'));
});

it('does not count cancelled submissions toward the cap', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 5, 'sender_daily_limit' => 20]);
    Transfer::factory()->count(5)->create(['drop_id' => $link->id, 'user_id' => $link->user_id, 'revoked_at' => now()]);

    startLinkSubmission($link)->assertCreated();
});

it('resets the link cap at midnight Rome time', function (): void {
    $this->travelTo(Carbon::parse('2026-12-05 22:30', 'UTC')); // 23:30 in Rome
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 5, 'sender_daily_limit' => 20]);
    Transfer::factory()->count(5)->create(['drop_id' => $link->id, 'user_id' => $link->user_id]);
    startLinkSubmission($link)->assertStatus(429);

    $this->travelTo(Carbon::parse('2026-12-05 23:05', 'UTC')); // 00:05 in Rome
    startLinkSubmission($link)->assertCreated();
});

it('caps one sender at their daily limit', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 20, 'sender_daily_limit' => 2]);

    startLinkSubmission($link)->assertCreated();
    startLinkSubmission($link)->assertCreated();
    startLinkSubmission($link)->assertStatus(429)->assertJsonPath('reason', 'sender_limit');
});
