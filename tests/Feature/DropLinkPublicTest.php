<?php

declare(strict_types=1);

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\DropReceived;
use App\Notifications\DropSenderCode;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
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
        'sender_email' => 'giulia@studiorossi.it',
        'files' => [['name' => 'Stand_001.jpg', 'size' => 5]],
        ...$overrides,
    ]);
}

function unavailableLink(TestResponse $response): void
{
    $response->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeader('Cache-Control')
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
            ->where('drop.closes_at', null)->where('drop.domain', config('filemax.drop_domain'))->where('drop.open', true)->where('drop.limit_reached', null)->has('branding'));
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
    Drop::factory()->personal('filippo')->create();

    $this->get(route('drop-link.show', 'Filippo'))->assertRedirect(route('drop-link.show', 'filippo'));
    $this->followingRedirects()->get(route('drop-link.show', 'Filippo'))->assertOk();
    $this->get(route('drop-link.show', 'filippo').'/')->assertOk();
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

    $transfer = Transfer::query()->findOrFail($id);
    expect($transfer->status)->toBe('ready');
    $this->actingAs($link->user)->get(route('received.index'))->assertInertia(fn (Assert $page): Assert => $page->where('received.data.0.id', $id));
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
    $this->travelTo(Date::parse('2026-12-05 22:30', 'UTC')); // 23:30 in Rome
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 5, 'sender_daily_limit' => 20]);
    Transfer::factory()->count(5)->create(['drop_id' => $link->id, 'user_id' => $link->user_id]);
    startLinkSubmission($link)->assertStatus(429);

    $this->travelTo(Date::parse('2026-12-05 23:05', 'UTC')); // 00:05 in Rome
    startLinkSubmission($link)->assertCreated();
});

it('caps one sender at their daily limit', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 20, 'sender_daily_limit' => 2]);

    startLinkSubmission($link)->assertCreated();
    startLinkSubmission($link)->assertCreated();
    startLinkSubmission($link)->assertStatus(429)->assertJsonPath('reason', 'sender_limit');
});

/** Requests a code for the email and returns it from the faked notification. */
function requestSenderCode(Drop $link, string $email = 'giulia@studiorossi.it'): string
{
    test()->postJson(route('shared.drops.sender.store', $link->token), ['email' => $email])->assertStatus(202);
    $code = null;
    Notification::assertSentOnDemand(DropSenderCode::class, function (DropSenderCode $mail) use (&$code): bool {
        $code = $mail->code;

        return true;
    });

    return (string) $code;
}

function verifySenderCode(Drop $link, string $code): TestResponse
{
    return test()->postJson(route('shared.drops.sender.verify', $link->token), ['code' => $code]);
}

it('sends a 6-digit code and verifies it', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();

    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'Giulia@StudioRossi.it'])->assertStatus(202)->assertExactJson(['sent' => true, 'resend_in' => 60]);

    $code = null;
    Notification::assertSentOnDemand(DropSenderCode::class, function (DropSenderCode $mail, array $channels, object $notifiable) use (&$code): bool {
        $code = $mail->code;

        return $notifiable->routes['mail'] === 'giulia@studiorossi.it' && preg_match('/^\d{6}$/', $code) === 1;
    });
    verifySenderCode($link, $code)->assertOk()->assertJson(['verified' => true]);
    startLinkSubmission($link, ['sender_email' => 'spoofed@evil.test'])->assertForbidden();
    startLinkSubmission($link)->assertCreated();

    expect(Transfer::query()->latest()->value('sender_email'))->toBe('giulia@studiorossi.it');
});

it('shows the verified email on the page', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    $this->get(route('drop-link.show', $link->handle))->assertInertia(fn (Assert $page): Assert => $page->where('drop.verified_email', null));

    verifySenderCode($link, requestSenderCode($link))->assertOk();

    $this->get(route('drop-link.show', $link->handle))->assertInertia(fn (Assert $page): Assert => $page->where('drop.verified_email', 'giulia@studiorossi.it'));
});

it('refuses a submission before the email is confirmed', function (): void {
    $link = Drop::factory()->personal()->create();
    startLinkSubmission($link, ['sender_email' => 'giulia@studiorossi.it'])->assertForbidden()->assertJson(['message' => 'Confirm your email first.']);
    expect(Transfer::query()->count())->toBe(0);
});

it('refuses a verified sender who was blocked afterwards', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    verifySenderCode($link, requestSenderCode($link))->assertOk();
    $link->blockedSenders()->create(['email' => 'giulia@studiorossi.it']);

    startLinkSubmission($link)->assertForbidden();
    expect(Transfer::query()->count())->toBe(0);
});

it('refuses a submission sent under a different address than the one confirmed', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    verifySenderCode($link, requestSenderCode($link))->assertOk();

    startLinkSubmission($link, ['sender_email' => 'marco@studiorossi.it'])->assertForbidden()->assertJson(['message' => 'Confirm your email first.']);
    startLinkSubmission($link, ['sender_email' => null])->assertForbidden();
    startLinkSubmission($link, ['sender_email' => 'Giulia@StudioRossi.it'])->assertCreated();

    expect(Transfer::query()->sole()->sender_email)->toBe('giulia@studiorossi.it');
});

it('quietly drops an upload from a sender blocked while it was uploading', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    verifySenderCode($link, requestSenderCode($link))->assertOk();
    $started = startLinkSubmission($link)->assertCreated();
    [$id, $fileId] = [$started->json('submission.id'), $started->json('submission.files.0.id')];
    $this->postJson(route('shared.drops.uploads.sign', [$id, $fileId, 1]))->assertOk();
    $this->call('PUT', route('shared.drops.uploads.upload', [$id, $fileId, 1]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'hello')->assertOk();
    $this->postJson(route('shared.drops.uploads.complete', [$id, $fileId]))->assertOk();

    $link->blockedSenders()->create(['email' => 'giulia@studiorossi.it']);

    $this->postJson(route('shared.drops.uploads.finalize', $id))->assertOk()->assertJson(['sent' => true]);
    $this->postJson(route('shared.drops.uploads.finalize', $id))->assertOk()->assertJson(['sent' => true]);
    $transfer = Transfer::query()->findOrFail($id);
    expect($transfer->status)->not->toBe('ready')->and($transfer->revoked_at)->not->toBeNull()->and($transfer->received_at)->toBeNull();
    Notification::assertNotSentTo($link->user, DropReceived::class);
});

it('keeps an upload the owner already received when its sender is blocked and finalize is retried', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    verifySenderCode($link, requestSenderCode($link))->assertOk();
    $started = startLinkSubmission($link)->assertCreated();
    [$id, $fileId] = [$started->json('submission.id'), $started->json('submission.files.0.id')];
    $this->postJson(route('shared.drops.uploads.sign', [$id, $fileId, 1]))->assertOk();
    $this->call('PUT', route('shared.drops.uploads.upload', [$id, $fileId, 1]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'hello')->assertOk();
    $this->postJson(route('shared.drops.uploads.complete', [$id, $fileId]))->assertOk();
    $this->postJson(route('shared.drops.uploads.finalize', $id))->assertOk();

    $link->blockedSenders()->create(['email' => 'giulia@studiorossi.it']);

    $this->postJson(route('shared.drops.uploads.finalize', $id))->assertOk()->assertJson(['sent' => true]);
    $transfer = Transfer::query()->findOrFail($id);
    expect($transfer->status)->toBe('ready')->and($transfer->revoked_at)->toBeNull()->and($transfer->purged_at)->toBeNull();
});

it('rejects wrong codes, locks after five tries, and expires old codes', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    $code = requestSenderCode($link);
    $wrong = $code === '000000' ? '000001' : '000000';

    foreach ([4, 3, 2, 1, 0] as $left) {
        verifySenderCode($link, $wrong)->assertStatus(422)->assertJson(['reason' => 'wrong', 'tries_left' => $left]);
    }
    verifySenderCode($link, $wrong)->assertStatus(429)->assertJson(['reason' => 'too_many_tries']);
    verifySenderCode($link, $code)->assertStatus(429)->assertJson(['reason' => 'too_many_tries']);

    $this->travel(11)->minutes();
    verifySenderCode($link, $code)->assertStatus(422)->assertJson(['reason' => 'expired']);
});

it('keeps only the latest code', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    $first = requestSenderCode($link);
    $this->travel(61)->seconds();
    Notification::fake();
    $second = requestSenderCode($link);

    if ($first !== $second) {
        verifySenderCode($link, $first)->assertStatus(422)->assertJson(['reason' => 'wrong']);
    }
    verifySenderCode($link, $second)->assertOk();
});

it('throttles code requests per email and per network', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();

    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'a@studiorossi.it'])->assertStatus(202);
    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'A@studiorossi.it'])->assertStatus(429);

    foreach (range(1, 9) as $number) {
        $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'person'.$number.'@studiorossi.it'])->assertStatus(202);
    }
    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'person10@studiorossi.it'])->assertStatus(429)->assertJson(['message' => 'Too many codes requested. Try again later.']);
});

it('answers a blocked sender like anyone else but sends nothing', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    $link->blockedSenders()->create(['email' => 'offers@quick-print-deals.biz']);

    $blocked = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'Offers@quick-print-deals.biz']);
    $normal = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'giulia@studiorossi.it']);

    expect($blocked->status())->toBe($normal->status())->and($blocked->json())->toBe($normal->json());
    Notification::assertSentOnDemandTimes(DropSenderCode::class, 1);
});

it('answers a paused link like a normal request but sends nothing', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create(['paused_at' => now()]);

    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'giulia@studiorossi.it'])->assertStatus(202)->assertExactJson(['sent' => true, 'resend_in' => 60]);
    Notification::assertNothingSent();
});

it('keeps a verified sender verified for the session', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create(['sender_daily_limit' => 3]);
    verifySenderCode($link, requestSenderCode($link))->assertOk();

    foreach (range(1, 3) as $ignored) {
        startLinkSubmission($link)->assertCreated();
    }
    startLinkSubmission($link)->assertStatus(429)->assertJson(['reason' => 'sender_limit']);
});

it('answers a code request the same way however often the address sent today', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create(['sender_daily_limit' => 1]);
    Transfer::factory()->create(['drop_id' => $link->id, 'user_id' => $link->user_id, 'sender_email' => 'giulia@studiorossi.it']);
    $link->blockedSenders()->create(['email' => 'blocked@studiorossi.it']);
    Transfer::factory()->create(['drop_id' => $link->id, 'user_id' => $link->user_id, 'sender_email' => 'blocked@studiorossi.it']);

    $overCap = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'giulia@studiorossi.it']);
    $blockedOverCap = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'blocked@studiorossi.it']);
    $fresh = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'marco@studiorossi.it']);

    expect([$overCap->status(), $overCap->json()])->toBe([$fresh->status(), $fresh->json()])
        ->and([$blockedOverCap->status(), $blockedOverCap->json()])->toBe([$fresh->status(), $fresh->json()]);
});

it('tells a sender over the cap only after they confirm the email', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create(['sender_daily_limit' => 1]);
    Transfer::factory()->create(['drop_id' => $link->id, 'user_id' => $link->user_id, 'sender_email' => 'giulia@studiorossi.it']);

    verifySenderCode($link, requestSenderCode($link))->assertOk();

    startLinkSubmission($link)->assertStatus(429)->assertJson(['reason' => 'sender_limit']);
});

it('counts the sender cap by email, not by network, and ignores cancelled submissions', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create(['sender_daily_limit' => 1]);
    verifySenderCode($link, requestSenderCode($link))->assertOk();

    $first = startLinkSubmission($link)->assertCreated();
    Transfer::query()->findOrFail($first->json('submission.id'))->update(['revoked_at' => now()]);
    startLinkSubmission($link)->assertCreated();
    startLinkSubmission($link)->assertStatus(429)->assertJson(['reason' => 'sender_limit']);
});

it('treats a blocked email like any other when its code is checked', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    $link->blockedSenders()->create(['email' => 'offers@quick-print-deals.biz']);

    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'offers@quick-print-deals.biz'])->assertStatus(202);

    verifySenderCode($link, '123456')->assertStatus(422)->assertJson(['reason' => 'wrong', 'tries_left' => 4]);
    Notification::assertNothingSent();
});

it('writes the owner and organization names into the code email without double escaping', function (): void {
    $owner = User::factory()->create(['name' => 'Luca D’Angelo & Co']);
    $link = Drop::factory()->for($owner)->personal()->create();
    $link->organization->forceFill(['name' => 'Rossi & [Figli]', 'personal' => false])->save();

    $rendered = new DropSenderCode($link->fresh(), '123456')->toMail(new AnonymousNotifiable())->render()->toHtml();

    expect($rendered)->toContain('Luca D’Angelo &amp; Co')->not->toContain('&amp;amp;')->not->toContain('&#039;')
        ->and($rendered)->toContain('Rossi &amp; [Figli]');
});
