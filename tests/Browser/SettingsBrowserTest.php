<?php

declare(strict_types=1);

use App\Models\AuditEvent;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

it('saves the profile name and renders settings on desktop and phone', function (): void {
    $user = User::factory()->create(['name' => 'Filippo Fortino']);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $page = visit('/account/settings')->resize(1280, 1512)
        ->assertTitle('Profile · Settings · Filemax')
        ->assertSee('Your profile, language, privacy, notifications, storage, password, and the devices you sign in with.')
        ->assertSeeIn('nav[aria-label="Settings"] [aria-current="page"]', 'Profile')
        ->assertSee('Upload photo')
        ->assertSee('Show my name and photo')
        ->assertDontSee('Update password')
        ->assertNoJavascriptErrors();

    expect($page->script('() => document.querySelector("#account-email").readOnly'))->toBeTrue();
    $page->script('() => document.fonts.ready');
    $page->screenshot(filename: 'settings-desktop');
    $page->resize(390, 844)->screenshot(filename: 'settings-phone');
    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->click('nav[aria-label="Settings"] a:has-text("Security")')
        ->assertPathIs('/account/settings/security')
        ->assertTitle('Security · Settings · Filemax')
        ->assertSeeIn('nav[aria-label="Settings"] [aria-current="page"]', 'Security')
        ->assertSee('Update password')
        ->assertSee('Add passkey')
        ->click('nav[aria-label="Settings"] a:has-text("Notifications")')
        ->assertPathIs('/account/settings/notifications')
        ->assertSee('Transfer about to expire')
        ->click('nav[aria-label="Settings"] a:has-text("Storage")')
        ->assertPathIs('/account/settings/storage')
        ->assertSee('Your personal storage')
        ->assertSee('Nothing is stored right now.')
        ->click('nav[aria-label="Settings"] a:has-text("Profile")')
        ->assertPathIs('/account/settings')
        ->assertNoJavascriptErrors();

    $page->fill('#full-name', 'Alice Updated')->press('Save profile')
        ->assertSeeIn('[data-slot="toast"]', 'Profile saved')
        ->click('[aria-label$="account menu"]')
        ->assertSee('Alice Updated')
        ->assertNoJavascriptErrors();

    expect($user->refresh()->name)->toBe('Alice Updated');
});

it('fits the new token and its curl example inside the dialog', function (): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $page = visit('/account/settings/tokens')->resize(390, 844)
        ->click('Create token')
        ->fill('name', 'Deploy script')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Your token is ready')
        ->assertNoJavascriptErrors();

    // The create dialog may still be closing, so measure the one holding the curl example.
    expect($page->script('() => { const dialog = document.querySelector("[role=dialog] pre").closest("[role=dialog]"); return dialog.scrollWidth <= dialog.clientWidth; }'))->toBeTrue();
});

it('tells people about the CLI on the tokens tab and copies its install command', function (): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $page = visit('/account/settings/tokens')
        ->assertSeeIn('#cli', 'Filemax in your terminal')
        ->assertSeeIn('#cli pre', 'npm install -g @filemax/cli')
        ->assertSeeIn('#cli', 'filemax login')
        ->assertSee('The CLI doesn’t need one')
        ->assertNoJavascriptErrors();

    $page->script(<<<'JS'
() => {
    window.copied = [];
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: async (text) => window.copied.push(text) } });
}
JS);
    $page->click('#cli button:has-text("Copy")')->assertSeeIn('#cli button', 'Copied');
    expect($page->script('() => window.copied'))->toBe(['npm install -g @filemax/cli']);

    $page->resize(390, 844)->screenshot(filename: 'settings-cli-phone');
    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
});

it('keeps the active settings tab in view on a narrow phone', function (): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    visit('/account/settings/security')->resize(360, 740)->refresh()
        ->assertScript(<<<'JS'
() => {
    const nav = document.querySelector('nav[aria-label="Settings"]');
    const tab = nav.querySelector('[aria-current="page"]').getBoundingClientRect();
    const strip = nav.getBoundingClientRect();
    return nav.scrollWidth > nav.clientWidth && tab.left >= strip.left && tab.right <= strip.right;
}
JS)
        ->assertNoJavascriptErrors();
});

it('previews saves and removes a photo in settings and on sent transfers', function (): void {
    $disk = Storage::fake('local');
    $disk->buildTemporaryUrlsUsing(fn (string $path, DateTimeInterface $expiration): string => URL::temporarySignedRoute('storage.local', $expiration, ['path' => $path], absolute: false));
    Storage::fake('transfers');
    config(['filesystems.default' => 'local', 'filemax.disk' => 'transfers']);
    $user = User::factory()->create(['name' => 'Filippo Fortino']);
    $transfer = Transfer::factory()->for($user, 'user')->create();
    $photo = UploadedFile::fake()->image('avatar.png', 400, 300);
    $this->actingAs($user);

    $page = visit('/account/settings')
        ->attach('#avatar', $photo->getPathname())
        ->assertVisible('#profile-form img');

    expect($user->refresh()->avatar_path)->toBeNull();
    expect($page->attribute('#profile-form img', 'src'))->toStartWith('blob:');

    // ponytail: Pest's HTTP server cannot parse multipart yet; submit in-browser when supported.
    $this->from(route('account.settings'))->post(route('user-profile-information.update'), [
        '_method' => 'PUT',
        'name' => $user->name,
        'avatar' => $photo,
    ])->assertRedirect(route('account.settings'))->assertSessionHasNoErrors();
    $path = $user->refresh()->avatar_path;
    $native = $this->get($user->avatarUrl())->assertOk()->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('Content-Length', (string) $disk->size($path));
    expect($native->streamedContent())->toBe($disk->get($path));
    // ponytail: Pest's mb_trim truncates streamed binary; use native streaming when its server preserves bytes.
    $disk->serveUsing(fn (Request $request, string $path, array $headers): Response => response($disk->get($path), headers: [...$headers, 'Content-Type' => 'image/webp']));

    $page = visit('/account/settings')->assertSee('Settings');
    $page->assertVisible('header img[src]')->assertVisible('#profile-form img')->assertNoJavascriptErrors();
    $path = $user->refresh()->avatar_path;
    expect($path)->toBeString();
    Storage::disk('local')->assertExists($path);
    Storage::disk('transfers')->assertDirectoryEmpty('/');
    expect($page->script('() => Promise.all([...document.querySelectorAll("header img, #profile-form img")].map(image => image.decode())).then(() => true)'))->toBeTrue();

    $recipient = visit(route('shared.show', $transfer->token))->assertVisible('main img[src]');
    expect($recipient->script('() => document.querySelector("main img").decode().then(() => true)'))->toBeTrue();
    $recipient->script('() => document.querySelector("main img").dispatchEvent(new Event("error"))');
    $recipient->assertMissing('main img[src]')->assertSee('FF');

    $page->press('#profile-form button:has-text("Remove")')->assertMissing('#profile-form img');
    expect($user->refresh()->avatar_path)->toBe($path);
    $page->press('Save profile')->assertSeeIn('[data-slot="toast"]', 'Profile saved')
        ->assertMissing('#profile-form img')->assertMissing('header img[src]')
        ->assertNoJavascriptErrors();
    expect($user->refresh()->avatar_path)->toBeNull();
    Storage::disk('local')->assertMissing($path);
});

it('hides the sender name on transfers with the privacy switch', function (): void {
    $user = User::factory()->create(['name' => 'Filippo Fortino']);
    $transfer = Transfer::factory()->for($user, 'user')->create(['title' => 'Spot autunno']);
    $this->actingAs($user);

    visit('/account/settings')
        ->assertSee('Sent by Filippo Fortino')
        ->assertAttribute('[aria-labelledby="show-name-label"]', 'aria-checked', 'true')
        ->click('[aria-labelledby="show-name-label"]')
        ->assertSee('No name or photo, only what you share')
        ->assertSeeIn('[data-slot="toast"]', 'Privacy saved')
        ->assertSee('People no longer see your name or photo.')
        ->assertAttribute('[aria-labelledby="show-name-label"]', 'aria-checked', 'false')
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'settings-privacy-hidden');

    expect($user->settings()->sole()->show_name_on_transfers)->toBeFalse();

    visit(route('shared.show', $transfer->token))->resize(1280, 940)
        ->assertSee('Spot autunno')
        ->assertDontSee('Filippo Fortino')
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'filemax-recipient-sender-hidden');
});

it('turns on the first-download email and keeps the expiry reminder on', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    visit('/account/settings/notifications')
        ->assertSee("Emails about your transfers, sent to {$user->email}.")
        ->assertAttribute('[aria-labelledby="notify-expiry-label"]', 'aria-checked', 'true')
        ->assertAttribute('[aria-labelledby="notify-download-label"]', 'aria-checked', 'false')
        ->click('[aria-labelledby="notify-download-label"]')
        ->assertSeeIn('[data-slot="toast"]', 'Notifications saved')
        ->assertSee('We’ll email you the first time someone downloads a transfer.')
        ->assertAttribute('[aria-labelledby="notify-download-label"]', 'aria-checked', 'true')
        ->assertAttribute('[aria-labelledby="notify-expiry-label"]', 'aria-checked', 'true')
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'settings-notifications');

    expect($user->settings()->sole()->only(['notify_transfer_expiring', 'notify_transfer_downloaded']))
        ->toBe(['notify_transfer_expiring' => true, 'notify_transfer_downloaded' => true]);
});

it('shows password errors separately and keeps the current session after updating', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $page = visit('/account/settings/security')
        ->fill('#password-current', 'incorrect-password')
        ->fill('#password-new', 'new-password')
        ->fill('#password-repeat', 'new-password')
        ->press('Update password')
        ->assertSeeIn('#password-form', 'The password is incorrect.');

    $page->fill('#password-current', 'password')->press('Update password')
        ->assertSeeIn('[data-slot="toast"]', 'Password updated')
        ->assertSee('You’re signed out everywhere else.')
        ->assertSee('Add passkey')
        ->assertNoJavascriptErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
    expect($page->script('() => [...document.querySelectorAll("#password-form input")].every(input => input.value === "")'))->toBeTrue();
    $page->click('New transfer')->assertSee('Transfer details');
});

it('shows one connection toast when saves cannot reach the server and fans the stack out on hover', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $page = visit('/account/settings')->resize(1280, 940);
    $page->script(<<<'JS'
() => {
    window.realSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function () {
        this.dispatchEvent(new ProgressEvent('error'));
    };
}
JS);

    $page->fill('#full-name', 'Alice Updated')
        ->press('Save profile')
        ->assertSeeIn('[data-slot="toast"]', 'Connection lost')
        ->assertSee('Check your connection and try again.')
        ->click('[aria-labelledby="show-name-label"]')
        ->wait(0.3)
        ->assertCount('[data-slot="toast"]', 1)
        ->assertAttribute('[aria-labelledby="show-name-label"]', 'aria-checked', 'true')
        ->assertNoJavascriptErrors();

    $page->script('() => { XMLHttpRequest.prototype.send = window.realSend; }');
    $page->press('Save profile')
        ->assertSeeIn('[data-slot="toast"]', 'Profile saved')
        ->assertCount('[data-slot="toast"]', 2)
        ->assertScript(<<<'JS'
() => {
    const toast = [...document.querySelectorAll('[data-slot="toast"]')]
        .find(toast => toast.textContent.includes('Connection lost'));
    return toast.querySelector('[data-slot="toast-content"]').offsetHeight > toast.offsetHeight;
}
JS)
        ->press('[data-slot="toast"]:has-text("Profile saved") [aria-label="Dismiss"]')
        ->assertCount('[data-slot="toast"]', 1)
        ->assertNoJavascriptErrors();

    $page->click('[aria-labelledby="show-name-label"]')
        ->assertSeeIn('[data-slot="toast"]', 'Privacy saved')
        ->assertCount('[data-slot="toast"]', 2)
        ->assertMissing('[data-slot="toast-viewport"][data-expanded]')
        ->wait(0.3)
        ->screenshot(fullPage: false, filename: 'toast-stacked')
        ->hover('[data-slot="toast"]:has-text("Privacy saved")')
        ->assertPresent('[data-slot="toast-viewport"][data-expanded]')
        ->wait(0.3)
        ->screenshot(fullPage: false, filename: 'toast-expanded')
        ->assertNoJavascriptErrors();
    $page->resize(390, 844)->wait(0.3)->screenshot(fullPage: false, filename: 'toast-phone');

    expect($user->refresh()->name)->toBe('Alice Updated')
        ->and($user->settings()->sole()->show_name_on_transfers)->toBeFalse();
});

it('tabs from the settings navigation straight to Upload photo, which announces the photo requirements', function (): void {
    $this->actingAs(User::factory()->create());

    visit('/account/settings')
        ->keys('#profile-form button:has-text("Upload photo")', 'Shift+Tab')
        ->assertScript('document.activeElement.closest("nav")?.getAttribute("aria-label")', 'Settings')
        ->keys(':focus', 'Tab')
        ->assertScript('document.activeElement.innerText', 'Upload photo')
        ->assertScript('document.getElementById(document.activeElement.getAttribute("aria-describedby"))?.innerText.startsWith("JPG or PNG")')
        ->assertNoJavascriptErrors();
});

it('switches Activity between what you did and what was done to your things, and back', function (): void {
    $user = User::factory()->create();
    AuditEvent::factory()->create(['causer_type' => $user->getMorphClass(), 'causer_id' => $user->id, 'actor_type' => 'user', 'description' => 'Sent Quarterly report', 'subject_label' => 'Quarterly report']);
    AuditEvent::factory()->create(['owner_id' => $user->id, 'event' => 'transfer.downloaded', 'actor_type' => 'anonymous', 'via' => 'link', 'description' => 'Downloaded Brand guidelines', 'subject_label' => 'Brand guidelines']);
    $this->actingAs($user);
    $mine = '[data-slot="toggle-group-item"]:has-text("Done by you")';
    $things = '[data-slot="toggle-group-item"]:has-text("On your things")';

    visit('/account/settings/activity')
        ->assertSee('Quarterly report')
        ->assertDontSee('Brand guidelines')
        ->click($things)
        ->assertQueryStringHas('mode', 'things')
        ->assertAttribute($things, 'aria-pressed', 'true')
        ->assertSee('Brand guidelines')
        ->assertDontSee('Quarterly report')
        ->click($mine)
        ->assertQueryStringMissing('mode')
        ->assertAttribute($mine, 'aria-pressed', 'true')
        ->assertSee('Quarterly report')
        ->assertDontSee('Brand guidelines')
        ->assertNoJavaScriptErrors();
});
