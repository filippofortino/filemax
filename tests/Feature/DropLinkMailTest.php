<?php

declare(strict_types=1);

use App\Models\Drop;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Notifications\DropLinkLimitReached;
use App\Notifications\DropLinkSummary;
use App\Notifications\DropReceived;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    config(['inertia.testing.ensure_pages_exist' => false]);
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
    Notification::fake();
    $this->travelTo(Date::parse('2026-12-05 18:03', 'Europe/Rome')->utc());
});

/** Sends one file through the link and finalizes it. */
function sendThroughLink(Drop $link, array $overrides = []): string
{
    $response = test()->postJson(route('shared.drops.submissions.store', $link->token), [
        'sender_name' => 'Giulia Neri',
        'files' => [['name' => 'Stand_001.jpg', 'size' => 5]],
        ...$overrides,
    ])->assertCreated();
    $id = $response->json('submission.id');
    $fileId = $response->json('submission.files.0.id');
    test()->postJson(route('shared.drops.uploads.sign', [$id, $fileId, 1]))->assertOk();
    test()->call('PUT', route('shared.drops.uploads.upload', [$id, $fileId, 1]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'hello')->assertOk();
    test()->postJson(route('shared.drops.uploads.complete', [$id, $fileId]))->assertOk();
    test()->postJson(route('shared.drops.uploads.finalize', $id))->assertOk();

    return $id;
}

/** A finished submission received through the link. */
function receivedThroughLink(Drop $link, array $attributes = []): Transfer
{
    $transfer = Transfer::factory()->received()->create([
        'drop_id' => $link->id,
        'user_id' => $link->user_id,
        'sender_email' => 'giulia@example.com',
        'sender_name' => 'Giulia Neri',
        'received_at' => now()->subHour(),
        ...$attributes,
    ]);
    TransferFile::factory()->create(['transfer_id' => $transfer->id, 'size' => 1_000_000]);

    return $transfer->load('files');
}

it('skips the per-upload email in daily mode', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'notify_each_upload' => false]);

    sendThroughLink($link);

    Notification::assertNotSentTo($link->user, DropReceived::class);
});

it('sends the per-upload email in each mode with the link, the block line and the settings line', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['require_email_code' => false, 'notify_each_upload' => true]);
    $transfer = receivedThroughLink($link);

    $mail = new DropReceived($transfer)->toMail($link->user);
    $lines = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

    expect($mail->subject)->toBe('Giulia Neri sent you 1 file')
        ->and($lines)->toContain('Through your Drop link, '.config('filemax.drop_domain').'/filippo.')
        ->toContain('Their email, **giulia@example.com**, was confirmed with a code.')
        ->toContain('[Block giulia@example.com]('.route('received.show', $transfer).')')
        ->toContain('[Drop link settings]('.route('drops.link.edit').')')
        ->not->toContain('stays open until');

    $transfer->update(['sender_email' => null]);
    $plain = implode("\n", [...new DropReceived($transfer->fresh('files'))->toMail($link->user)->introLines]);
    expect($plain)->not->toContain('confirmed with a code');
});

it('still sends the per-upload email when the link is in each mode', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'notify_each_upload' => true]);

    sendThroughLink($link);

    Notification::assertSentToTimes($link->user, DropReceived::class, 1);
});

it('sends one summary with every submission of the last 24 hours', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['notify_each_upload' => false]);
    receivedThroughLink($link);
    receivedThroughLink($link, ['sender_email' => null, 'sender_name' => 'Marco']);
    receivedThroughLink($link, ['received_at' => now()->subHours(25)]);
    receivedThroughLink($link, ['revoked_at' => now()]);

    $this->artisan('filemax:send-drop-link-summaries')->assertSuccessful();

    Notification::assertSentToTimes($link->user, DropLinkSummary::class, 1);
    Notification::assertSentTo($link->user, DropLinkSummary::class, function (DropLinkSummary $notification) use ($link): bool {
        $mail = $notification->toMail($link->user);
        $lines = implode("\n", $mail->introLines);

        return $mail->subject === '2 uploads through your Drop link today'
            && $mail->greeting === '2 uploads today'
            && str_contains($lines, config('filemax.drop_domain').'/filippo')
            && str_contains($lines, '2 files, 2 MB in all')
            && str_contains($lines, 'giulia@example.com') && str_contains($lines, 'Marco')
            && $mail->actionText === 'View in Received';
    });
});

it('summarises from yesterday 18:00 up to but not including today 18:00', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['notify_each_upload' => false]);
    receivedThroughLink($link, ['received_at' => Date::parse('2026-12-04 17:59', 'Europe/Rome')->utc()]);
    $atWindowStart = receivedThroughLink($link, ['received_at' => Date::parse('2026-12-04 18:00', 'Europe/Rome')->utc()]);
    receivedThroughLink($link, ['received_at' => Date::parse('2026-12-05 18:00', 'Europe/Rome')->utc()]);

    $this->artisan('filemax:send-drop-link-summaries')->assertSuccessful();

    Notification::assertSentTo($link->user, DropLinkSummary::class, fn (DropLinkSummary $notification): bool => $notification->transfers->pluck('id')->all() === [$atWindowStart->id]);
});

it('sends no summary on a day without uploads, to a quiet owner, or in each mode', function (): void {
    $empty = Drop::factory()->personal('empty')->create(['notify_each_upload' => false]);
    $quiet = Drop::factory()->personal('quiet')->create(['notify_each_upload' => false]);
    $quiet->user->settings()->create(['notify_drop_received' => false]);
    $each = Drop::factory()->personal('each')->create(['notify_each_upload' => true]);
    receivedThroughLink($quiet);
    receivedThroughLink($each);

    $this->artisan('filemax:send-drop-link-summaries')->assertSuccessful();

    Notification::assertNothingSent();
    expect($empty->exists)->toBeTrue();
});

it('still summarises a paused link but not a turned-off one', function (): void {
    $paused = Drop::factory()->personal('paused')->create(['notify_each_upload' => false, 'paused_at' => now()]);
    $off = Drop::factory()->personal('off')->create(['notify_each_upload' => false, 'closed_at' => now()]);
    receivedThroughLink($paused);
    receivedThroughLink($off);

    $this->artisan('filemax:send-drop-link-summaries')->assertSuccessful();

    Notification::assertSentTo($paused->user, DropLinkSummary::class);
    Notification::assertNotSentTo($off->user, DropLinkSummary::class);
});

it('emails the owner once when the daily limit is reached', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['require_email_code' => false, 'daily_limit' => 2, 'sender_daily_limit' => 20]);

    sendThroughLink($link);
    Notification::assertNotSentTo($link->user, DropLinkLimitReached::class);
    sendThroughLink($link);
    Notification::assertSentToTimes($link->user, DropLinkLimitReached::class, 1);

    Transfer::query()->latest()->first()->update(['revoked_at' => now()]);
    sendThroughLink($link);
    Notification::assertSentToTimes($link->user, DropLinkLimitReached::class, 1);

    $notification = new DropLinkLimitReached($link);
    $mail = $notification->toMail($link->user);
    $lines = implode("\n", $mail->introLines);
    expect($mail->subject)->toBe('Your Drop link reached today’s limit')
        ->and($lines)->toContain('has received 2 submissions today')
        ->toContain('2 of 2')
        ->and($mail->actionText)->toBe('Review uploads');
});

it('still answers 201 when the limit email fails to send', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 1, 'sender_daily_limit' => 20]);
    Notification::shouldReceive('send')->andThrow(new RuntimeException('Mail is down'));

    $this->postJson(route('shared.drops.submissions.store', $link->token), ['sender_name' => 'Giulia Neri', 'files' => [['name' => 'a.jpg', 'size' => 5]]])
        ->assertCreated()->assertJsonStructure(['submission' => ['id']]);
});

it('describes the day whose cap filled and skips the limit email once the cap has reset', function (): void {
    $link = Drop::factory()->personal()->create(['daily_limit' => 1]);
    receivedThroughLink($link, ['created_at' => now()->subHour()]);
    $notification = new DropLinkLimitReached($link->fresh(), $link->startOfToday());

    expect($notification->shouldSend($link->user, 'mail'))->toBeTrue();

    $this->travelTo(now()->addDay());
    receivedThroughLink($link, ['created_at' => now()->subHour()]);
    receivedThroughLink($link, ['created_at' => now()->subHour()]);

    expect($notification->shouldSend($link->user, 'mail'))->toBeFalse()
        ->and(implode("\n", $notification->toMail($link->user)->introLines))->toContain('| Received today | 1 MB |');
});

it('skips a queued limit email once the owner raised or removed the cap', function (): void {
    $link = Drop::factory()->personal()->create(['daily_limit' => 1]);
    receivedThroughLink($link, ['created_at' => now()->subHour()]);
    $notification = new DropLinkLimitReached($link->fresh(), $link->startOfToday());
    expect($notification->shouldSend($link->user, 'mail'))->toBeTrue();

    $link->update(['daily_limit' => 10]);
    expect(new DropLinkLimitReached($link->fresh(), $link->startOfToday())->shouldSend($link->user, 'mail'))->toBeFalse();

    $link->update(['daily_limit' => null]);
    expect(new DropLinkLimitReached($link->fresh(), $link->startOfToday())->shouldSend($link->user, 'mail'))->toBeFalse();
});

it('keys the limit email to the day the cap filled when midnight passes before it goes out', function (): void {
    $this->travelTo(Date::parse('2026-12-05 23:59:59', 'Europe/Rome')->utc());
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 1, 'sender_daily_limit' => 20]);
    TransferFile::creating(function (): void {
        $this->travelTo(Date::parse('2026-12-06 00:00:01', 'Europe/Rome')->utc());
    });

    $this->postJson(route('shared.drops.submissions.store', $link->token), ['sender_name' => 'Giulia Neri', 'files' => [['name' => 'a.jpg', 'size' => 5]]])->assertCreated();

    // The stale alert is skipped, and the new day's key stays free for that day's own alert.
    Notification::assertNotSentTo($link->user, DropLinkLimitReached::class);
    expect(Cache::has('drop-limit-mail:'.$link->id.':2026-12-05'))->toBeTrue()
        ->and(Cache::has('drop-limit-mail:'.$link->id.':2026-12-06'))->toBeFalse();
});

it('sends the limit email for the new day when midnight passes before the submission is saved', function (): void {
    $this->travelTo(Date::parse('2026-12-05 23:59:59', 'Europe/Rome')->utc());
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 1, 'sender_daily_limit' => 20]);
    Transfer::creating(function (): void {
        $this->travelTo(Date::parse('2026-12-06 00:00:01', 'Europe/Rome')->utc());
    });

    $this->postJson(route('shared.drops.submissions.store', $link->token), ['sender_name' => 'Giulia Neri', 'files' => [['name' => 'a.jpg', 'size' => 5]]])->assertCreated();

    Notification::assertSentTo($link->user, DropLinkLimitReached::class, fn (DropLinkLimitReached $mail): bool => $mail->day->equalTo(Date::parse('2026-12-06', 'Europe/Rome')));
    expect(Cache::has('drop-limit-mail:'.$link->id.':2026-12-06'))->toBeTrue();
});

it('skips queued owner emails after the owner turns them off', function (): void {
    $link = Drop::factory()->personal()->create(['daily_limit' => 1]);
    $summary = new DropLinkSummary($link, collect([receivedThroughLink($link)]));
    $limit = new DropLinkLimitReached($link);
    expect($summary->shouldSend($link->user, 'mail'))->toBeTrue()->and($limit->shouldSend($link->user, 'mail'))->toBeTrue();

    $link->user->settings()->create(['notify_drop_received' => false]);
    $link->unsetRelation('user');

    expect($summary->shouldSend($link->user, 'mail'))->toBeFalse()->and($limit->shouldSend($link->user, 'mail'))->toBeFalse();
});

it('links each summarised upload and states the retention each upload got', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['keep_days' => 30]);
    $week = receivedThroughLink($link, ['expires_in_days' => 7]);
    $month = receivedThroughLink($link, ['expires_in_days' => 30]);

    $mail = new DropLinkSummary($link, collect([$week, $month]))->toMail($link->user);
    $lines = implode("\n", $mail->introLines).implode("\n", $mail->outroLines);
    expect($lines)->toContain(route('received.show', $week))->toContain(route('received.show', $month))
        ->toContain('Files are kept for 7 to 30 days after each upload, as set when each arrived.');

    $single = new DropLinkSummary($link, collect([$week]))->toMail($link->user);
    expect($single->actionText)->toBe('View upload')->and($single->actionUrl)->toBe(route('received.show', $week))
        ->and(implode("\n", $single->outroLines))->toContain('Files are kept for 7 days after each upload.');
});

it('sends the limit email again the next Rome day', function (): void {
    $this->travelTo(Date::parse('2026-12-05 10:00', 'UTC'));
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 1, 'sender_daily_limit' => 20]);
    sendThroughLink($link);

    $this->travelTo(Date::parse('2026-12-06 10:00', 'UTC'));
    sendThroughLink($link);

    Notification::assertSentToTimes($link->user, DropLinkLimitReached::class, 2);
});

it('does not send the limit email to an owner who turned notifications off', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false, 'daily_limit' => 1, 'sender_daily_limit' => 20]);
    $link->user->settings()->create(['notify_drop_received' => false]);

    sendThroughLink($link);

    Notification::assertNothingSent();
});

it('counts distinct senders in the limit email when the code is on', function (): void {
    $link = Drop::factory()->personal()->create(['daily_limit' => 3]);
    receivedThroughLink($link, ['sender_email' => 'a@example.com']);
    receivedThroughLink($link, ['sender_email' => 'a@example.com']);
    receivedThroughLink($link, ['sender_email' => 'b@example.com']);

    $lines = implode("\n", new DropLinkLimitReached($link->fresh())->toMail($link->user)->introLines);

    expect($lines)->toContain('| Different senders | 2 |');
});

it('schedules the summaries at 18:00 Rome time', function (): void {
    $event = collect(resolve(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'filemax:send-drop-link-summaries'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 18 * * *')
        ->and($event->timezone)->toBe('Europe/Rome')
        ->and($event->withoutOverlapping)->toBeTrue();
});
