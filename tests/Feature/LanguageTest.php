<?php

declare(strict_types=1);

use App\Models\AuditEvent;
use App\Models\Drop;
use App\Models\Secret;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\TransferRecipient;
use App\Models\User;
use App\Notifications\OrganizationInvite;
use App\Notifications\TransferShared;
use App\Services\Audit;
use App\Services\AuditLog;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

it('speaks the browser’s language to guests, until they pick one at the foot of the page', function (): void {
    $this->withHeader('Accept-Language', 'it-IT,it;q=0.9,en;q=0.8')->get(route('login'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'it')->where('translations.Sent with', 'Inviato con'));
    $this->withHeader('Accept-Language', 'fr-FR')->get(route('login'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'en'));

    $this->from(route('login'))->put(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('login'))->assertCookie('locale', 'en');
    $this->withCookie('locale', 'en')->withHeader('Accept-Language', 'it-IT')->get(route('login'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'en'));

    $this->put(route('locale.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

it('speaks an account’s own language, whatever the browser says', function (): void {
    $this->actingAs(User::factory()->create(['locale' => 'it']))->withHeader('Accept-Language', 'en-GB')->get(route('transfers.index'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'it'));
});

it('finds unlabelled secrets by their displayed Italian title', function (): void {
    $owner = User::factory()->create(['locale' => 'it']);
    Secret::factory()->for($owner)->create(['label' => null]);
    Secret::factory()->for($owner)->create(['label' => 'Wi-Fi']);

    $this->actingAs($owner)->get(route('secrets.index', ['search' => 'senza etichetta']))
        ->assertInertia(fn (Assert $page): Assert => $page->has('secrets.data', 1)->where('secrets.data.0.title', 'Secret senza etichetta'));
});

it('finds untitled transfers by their displayed Italian title only when there is no filename', function (): void {
    $owner = User::factory()->create(['locale' => 'it']);
    Transfer::factory()->for($owner)->create(['title' => null]);
    $named = Transfer::factory()->for($owner)->create(['title' => null]);
    TransferFile::factory()->for($named)->create(['original_name' => 'Brief.pdf']);

    $this->actingAs($owner)->get(route('transfers.index', ['search' => 'senza titolo']))
        ->assertInertia(fn (Assert $page): Assert => $page->has('transfers.data', 1)->where('transfers.data.0.title', 'Trasferimento senza titolo'));
});

it('gives accounts made before languages existed their browser’s language on their next visit', function (): void {
    $older = User::factory()->create();
    expect($older->refresh()->locale)->toBeNull();

    $this->actingAs($older)->withHeader('Accept-Language', 'it-IT')->get(route('transfers.index'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'it'));
    expect($older->refresh()->locale)->toBe('it');
});

it('changes the language in Settings and records it in the activity', function (): void {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->from(route('account.settings'))->put(route('account.settings.update'), ['locale' => 'it'])
        ->assertRedirect(route('account.settings'))->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBe('it')
        ->and(AuditEvent::query()->where('event', 'account.settings_changed')->sole()->attribute_changes?->toArray())
        ->toBe(['old' => ['Language' => 'English'], 'attributes' => ['Language' => 'Italiano']]);

    $this->put(route('account.settings.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
    expect($user->refresh()->locale)->toBe('it');
});

it('emails a transfer in the recipient’s language, or the sender’s when they have no account', function (): void {
    Notification::fake();
    $transfer = Transfer::factory()->create();
    $transfer->user->update(['locale' => 'it']);
    User::factory()->create(['email' => 'anna@studio.it', 'locale' => 'en']);

    $this->actingAs($transfer->user)->post(route('transfers.recipients.store', $transfer), ['emails' => 'anna@studio.it, luca@example.com'])
        ->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(TransferShared::class, fn (TransferShared $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'anna@studio.it' && $notification->locale === 'en');
    Notification::assertSentOnDemand(TransferShared::class, fn (TransferShared $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'luca@example.com' && $notification->locale === 'it');
});

it('emails an invite in the invitee’s language, or the admin’s when they have no account', function (): void {
    Notification::fake();
    $admin = User::factory()->create(['locale' => 'it']);
    $organization = joinOrganization($admin, 'admin');
    User::factory()->create(['email' => 'anna@studio.it', 'locale' => 'en']);

    $this->actingAs($admin)->post(route('organization.invitations.store'), ['organization_id' => $organization->id, 'emails' => ['anna@studio.it', 'luca@example.com'], 'role' => 'member'])
        ->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(OrganizationInvite::class, fn (OrganizationInvite $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'anna@studio.it' && $notification->locale === 'en');
    Notification::assertSentOnDemand(OrganizationInvite::class, fn (OrganizationInvite $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'luca@example.com' && $notification->locale === 'it');
});

it('writes the transfer email in Italian, with Italian dates and sizes', function (): void {
    $transfer = Transfer::factory()->create(['expires_at' => '2026-12-23 13:00:00']);
    $transfer->user->update(['name' => 'Filippo Fortino']);
    TransferFile::factory()->for($transfer)->count(2)->create(['size' => 840_000_000]);

    app()->setLocale('it');
    $mail = new TransferShared(TransferRecipient::factory()->for($transfer)->create())->toMail(new AnonymousNotifiable);

    expect($mail->subject)->toBe('Filippo Fortino ti ha inviato 2 file')
        ->and($mail->actionText)->toBe('Scarica i tuoi file')
        ->and(implode("\n", $mail->introLines))->toContain('1,68 GB')
        ->and(implode("\n", $mail->outroLines))->toContain('Il link funziona fino al 23 dic 2026, 14:00.');
});

it('shows the audit log in the reader’s language, from the words each event was logged with', function (): void {
    $user = User::factory()->create();
    $transfer = Transfer::factory()->for($user)->create(['title' => 'Brief']);
    $sent = Audit::event('transfer.visibility_changed')->on($transfer)->by($user)->with(['visibility' => 'public'])
        ->changes(['Who can open it' => ['Members only', 'Anyone with the link']])->log();

    app()->setLocale('it');
    $event = AuditLog::present($sent, $user);

    expect($event)->toMatchArray(['before' => 'Ha reso ', 'item' => 'Brief', 'after' => ' pubblico', 'category_label' => 'Trasferimenti', 'subject_first' => false])
        ->and($event['changes'])->toBe([['name' => 'Chi può aprirlo', 'before' => 'Solo membri', 'after' => 'Chiunque abbia il link']]);

    app()->setLocale('en');
    expect(AuditLog::present($sent, $user))->toMatchArray(['before' => 'Made ', 'item' => 'Brief', 'after' => ' public']);
});

it('keeps literal titles alongside translated settings in the audit log and CSV', function (): void {
    $link = Drop::factory()->personal()->create();
    $event = Audit::event('droplink.updated')->on($link)->by($link->user)->with(['settings' => '2 settings'])
        ->changes(['Title' => ['On', 'Off'], 'Email me about each upload' => [true, false]])->log();

    app()->setLocale('it');
    expect(AuditLog::present($event, $link->user)['changes'])->toBe([
        ['name' => 'Titolo', 'before' => 'On', 'after' => 'Off'],
        ['name' => 'Inviami un’email per ogni caricamento', 'before' => 'Attivo', 'after' => 'Disattivo'],
    ])->and(AuditLog::row($event)[6])->toBe('Titolo: On → Off · Inviami un’email per ogni caricamento: Attivo → Disattivo');
});

it('has an Italian line for every text the app shows, with the same placeholders', function (): void {
    $italian = json_decode(File::get(lang_path('it.json')), true, flags: JSON_THROW_ON_ERROR);
    $keys = [...array_values(Audit::CATEGORIES), ...array_column(Audit::EVENTS, 1), ...array_values(AuditLog::PERIODS), ...array_values(AuditLog::VIA), ...AuditLog::WORDS];

    foreach (File::allFiles(resource_path('scripts')) as $file) {
        if (preg_match('#/(actions|routes|wayfinder)/#', $file->getPathname()) === 0 && preg_match_all('/\b(?:t|tx|tChoice)\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s', $file->getContents(), $matches) > 0) {
            $keys = [...$keys, ...array_map(stripcslashes(...), $matches[2])];
        }
    }

    foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
        if (preg_match_all('/\b(?:__|trans_choice)\(\s*\'((?:\\\\.|[^\'])*)\'/s', $file->getContents(), $matches) > 0) {
            $keys = [...$keys, ...array_map(fn (string $key): string => str_replace(["\\'", '\\\\'], ["'", '\\'], $key), $matches[1])];
        }
    }

    $placeholders = function (string $line): array {
        preg_match_all('/:[a-zA-Z_]+|\{\w+\}/', $line, $found);

        return [array_values(array_unique($found[0])), mb_substr_count($line, '|')];
    };

    foreach (array_unique($keys) as $key) {
        expect($italian)->toHaveKey($key);
        expect($placeholders($italian[$key]))->toEqualCanonicalizing($placeholders($key));
    }

    expect(count(array_unique($keys)))->toBeGreaterThan(1000);
});
