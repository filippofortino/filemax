<?php

declare(strict_types=1);

use App\Models\Drop;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\User;
use App\Notifications\DropSenderCode;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
    Notification::fake();
    TransferFile::creating(static function (TransferFile $file): void {
        $file->part_size = 4;
    });
});

it('turns on a Drop link from the Drops page', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Filippo Fortino']));

    $page = visit('/drops')->resize(1280, 1100)
        ->assertSee('Get a link that’s always open')
        ->assertSee(config('filemax.drop_domain').'/filippo')
        ->click('section[aria-labelledby="drop-link-title"] a:text-is("Turn on")')
        ->assertSee('Turn on your Drop link')
        ->assertSee('/filippo is available.')
        ->fill('#link-handle', 'filippo-studio')
        ->assertSee(config('filemax.drop_domain').'/filippo-studio is available.')
        ->click('button[type="submit"]:text-is("Turn on link")')
        ->assertSee('Your Drop link is on')
        ->assertSee('Always open · Any file type · up to 2 GB per file · senders confirm their email')
        ->assertValue('#share-link', route('drop-link.show', 'filippo-studio'))
        ->assertNoJavascriptErrors();

    expect(Drop::query()->where('personal', true)->sole()->handle)->toBe('filippo-studio')
        ->and($page->resize(390, 844)->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
});

it('keeps the turn on form working when the handle is cleared', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Filippo Fortino']));

    visit('/drops/link/create')->resize(1280, 1100)
        ->assertSee('/filippo is available.')
        ->fill('#link-handle', '')
        ->wait(0.6)
        ->assertSee('Turn on your Drop link')
        ->assertDontSee('/filippo is available.')
        ->fill('#link-handle', 'filippo-studio')
        ->assertSee(config('filemax.drop_domain').'/filippo-studio is available.')
        ->assertNoJavascriptErrors();
});

it('pauses and resumes from the card', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $this->actingAs($user);

    visit('/drops')->resize(1280, 1100)
        ->assertSee('Your Drop link')
        ->click('section[aria-labelledby="drop-link-title"] button:text-is("Pause")')
        ->assertSee('Pause your Drop link?')
        ->click('[role="dialog"] button:text-is("Pause link")')
        ->assertSee('Paused since today')
        ->assertPresent('section[aria-labelledby="drop-link-title"] span:text-is("Paused")')
        ->click('section[aria-labelledby="drop-link-title"] button:text-is("Turn back on")')
        ->assertSee('Always open')
        ->assertNoJavascriptErrors();

    expect($link->fresh()->isPaused())->toBeFalse();
});

it('renames, pauses, unblocks and turns off from the settings page', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $link->blockedSenders()->create(['email' => 'spam@example.com']);
    $this->actingAs($user);

    $page = visit('/drops/link')->resize(1280, 1100)
        ->assertSee('Drop link settings')
        ->fill('#link-handle', 'filippo-studio')
        ->assertSee('/filippo-studio is available.')
        ->assertSee('keeps forwarding there for 90 days')
        ->click('form button:text-is("Pause link")')
        ->click('[role="dialog"] button:text-is("Pause link")')
        ->assertSee('Drop link paused')
        ->assertValue('#link-handle', 'filippo-studio');

    expect($link->fresh())->handle->toBe('filippo')->isPaused()->toBeTrue();

    $page->click('form button:text-is("Turn back on")')
        ->assertSee('Drop link is on again')
        ->fill('#daily-limit', '40')
        ->click('button[aria-label="Unblock spam@example.com"]')
        ->assertSee('Sender unblocked')
        ->assertDontSee('Blocked '.now()->format('j M Y'))
        ->click('button[type="submit"]:text-is("Save changes")')
        ->assertSee('Settings saved')
        ->assertSee('This is your link now.');

    expect($link->fresh())->handle->toBe('filippo-studio')->daily_limit->toBe(40)->isPaused()->toBeFalse()
        ->and($link->blockedSenders()->count())->toBe(0);

    $page->click('section[aria-labelledby="link-off"] button:text-is("Turn off")')
        ->assertSee('Turn off your Drop link?')
        ->click('[role="dialog"] button:text-is("Turn off")')
        ->assertSee('Get a link that’s always open')
        ->assertPathIs('/drops')
        ->assertNoJavascriptErrors();

    expect($link->fresh()->closed_at)->not->toBeNull();
});

it('sends files after confirming the email with a code', function (): void {
    $owner = User::factory()->create(['name' => 'Filippo Fortino']);
    Drop::factory()->for($owner)->personal('filippo')->create(['title' => 'Send files to Filippo']);

    $page = visit('/filippo')->withHost(config('filemax.drop_domain'))->resize(1280, 1500)
        ->assertSee('is accepting files')
        ->assertSee('Send files to Filippo')
        ->assertSee('Open any time')
        ->assertSee('Any file type')
        ->assertSee('Requested with');
    $page->script(dropFilesOnPage());
    $page->script("() => window.dropFiles([['a.jpg', 8], ['b.pdf', 4]])");
    $page->fill('#uploader-name', 'Giulia Rossi')
        ->fill('#sender-email', 'giulia@studiorossi.it')
        ->assertSee('We’ll send you a 6-digit code to confirm it’s you. Filippo sees this address.')
        ->resize(390, 1600)
        ->screenshot(filename: 'drop-link-form-phone');
    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->resize(1280, 1500)
        ->click('button[type="submit"]:text-is("Continue")')
        ->assertSee('Check your email')
        ->assertSee('We sent a 6-digit code to giulia@studiorossi.it')
        ->assertSee('Enter it to send your 2 files to Filippo.')
        ->assertSee('Send a new code in');
    expect($page->script('() => document.activeElement?.id'))->toBe('sender-code');

    $page->click('button:text-is("Change email")')
        ->assertValue('#sender-email', 'giulia@studiorossi.it')
        ->assertSee('2 files')
        ->click('button[type="submit"]:text-is("Continue")')
        ->assertSee('Check your email');

    $code = null;
    Notification::assertSentOnDemand(DropSenderCode::class, function (DropSenderCode $mail, array $channels, object $notifiable) use (&$code): bool {
        $code = $mail->code;

        return $notifiable->routes['mail'] === 'giulia@studiorossi.it';
    });

    $page->fill('#sender-code', $code === '000000' ? '111111' : '000000')
        ->click('button[type="submit"]:text-is("Confirm and send")')
        ->assertSee('That code isn’t right. 4 tries left.')
        ->screenshot(filename: 'drop-link-code-desktop');
    expect($page->script('() => document.activeElement?.id'))->toBe('sender-code');

    $page->fill('#sender-code', (string) $code)
        ->click('button[type="submit"]:text-is("Confirm and send")')
        ->assertSee('Files sent')
        ->assertSee('Send more files')
        ->assertDontSee('takes more files until')
        ->assertNoJavascriptErrors();

    $transfer = Transfer::query()->sole();
    expect($transfer->status)->toBe('ready')->and($transfer->sender_email)->toBe('giulia@studiorossi.it');

    $page->click('Send more files')->assertSee('Sending as giulia@studiorossi.it')->assertDontSee('Your email');

    // Going back with the same email reuses the code; the in-process server reruns after-response callbacks, so count distinct codes.
    $codes = [];
    Notification::assertSentOnDemand(DropSenderCode::class, function (DropSenderCode $mail) use (&$codes): bool {
        $codes[] = $mail->code;

        return true;
    });
    expect(array_unique($codes))->toBe([$code]);

    $this->actingAs($owner);
    $received = visit('/transfers/received/'.$transfer->id)->resize(320, 740)->assertSee('Block sender');
    expect($received->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $received->resize(1280, 1100)
        ->assertSee('Through your Drop link.')
        ->click('button:text-is("Block sender")')
        ->assertSee('Block giulia@studiorossi.it?')
        ->click('[role="dialog"] button:text-is("Block sender")')
        ->assertSee('Sender blocked')
        ->assertPresent('span:text-is("Blocked")')
        ->assertNoJavascriptErrors();

    expect($transfer->drop->blockedSenders()->pluck('email')->all())->toBe(['giulia@studiorossi.it']);
});

it('shows try again tomorrow when the cap is reached', function (): void {
    $owner = User::factory()->create(['name' => 'Filippo Fortino']);
    $link = Drop::factory()->for($owner)->personal('filippo')->create(['require_email_code' => false, 'daily_limit' => 5]);
    Transfer::factory()->count(4)->create(['drop_id' => $link->id, 'user_id' => $owner->id]);

    $page = visit('/filippo')->withHost(config('filemax.drop_domain'))->resize(1280, 1300)->assertSee('is accepting files');
    $page->script(dropFilesOnPage());
    $page->script("() => window.dropFiles([['a.jpg', 8]])");
    Transfer::factory()->create(['drop_id' => $link->id, 'user_id' => $owner->id]);

    $page->fill('#uploader-name', 'Giulia Rossi')
        ->click('button[type="submit"]')
        ->assertSee('Try again tomorrow')
        ->assertSee('Filippo has received a lot of files today')
        ->assertNoJavascriptErrors();

    visit('/filippo')->withHost(config('filemax.drop_domain'))->resize(390, 844)
        ->assertSee('Try again tomorrow')
        ->assertSee('Filippo Fortino · '.config('filemax.drop_domain').'/filippo')
        ->assertDontSee('Your name')
        ->screenshot(filename: 'drop-link-limit-phone')
        ->assertNoJavascriptErrors();

    expect(Transfer::query()->count())->toBe(5);
});

it('shows you’ve sent a lot today when one sender reaches their cap', function (): void {
    $owner = User::factory()->create(['name' => 'Filippo Fortino']);
    Drop::factory()->for($owner)->personal('filippo')->create(['require_email_code' => false, 'sender_daily_limit' => 1]);

    $page = visit('/filippo')->withHost(config('filemax.drop_domain'))->resize(1280, 1300)->assertSee('is accepting files');
    $page->script(dropFilesOnPage());
    $page->script("() => window.dropFiles([['a.jpg', 8]])");
    $page->fill('#uploader-name', 'Giulia Rossi')
        ->click('button[type="submit"]')
        ->assertSee('Files sent')
        ->click('Send more files');
    $page->script("() => window.dropFiles([['b.jpg', 4]])");
    $page->click('button[type="submit"]')
        ->assertSee('You’ve sent a lot today')
        ->assertSee('You’ve already sent Filippo files 1 time today.')
        ->assertNoJavascriptErrors();

    expect(Transfer::query()->count())->toBe(1);
});

it('shows the same page for a paused link and an unknown handle', function (): void {
    Drop::factory()->for(User::factory()->create(['name' => 'Filippo Fortino']))->personal('filippo')->create(['paused_at' => now()]);

    $paused = visit('/filippo')->withHost(config('filemax.drop_domain'))
        ->assertSee('This link isn’t accepting files right now')
        ->assertDontSee('Filippo')
        ->assertDontSee('Sent with')
        ->assertNoJavascriptErrors();
    $unknown = visit('/nobody-here')->withHost(config('filemax.drop_domain'))
        ->assertSee('This link isn’t accepting files right now')
        ->assertNoJavascriptErrors();

    $text = '() => document.body.innerText';
    expect($paused->script($text))->toBe($unknown->script($text));
});
