<?php

declare(strict_types=1);

use App\Models\AuditEvent;
use App\Models\Drop;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\PersonalAccessToken;
use App\Models\Secret;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\User;
use App\Services\Audit;
use App\Services\AuditLog;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

const CHROME_ON_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/** @return array{0: User, 1: Organization, 2: User} An admin, their organization, and a member of it. */
function auditedOrganization(): array
{
    $admin = User::factory()->create(['name' => 'Ada Admin']);
    $organization = joinOrganization($admin, 'admin');
    $member = User::factory()->create(['name' => 'Mia Member']);
    joinOrganization($member, 'member', $organization);

    return [$admin, $organization, $member];
}

test('an event records who did it, in which role, from where and what changed', function (): void {
    [$admin, $organization] = auditedOrganization();
    $organization->update(['name' => 'Old name']);

    $this->actingAs($admin)->withHeader('User-Agent', CHROME_ON_MAC)
        ->post(route('organization.update'), ['organization_id' => $organization->id, 'name' => 'New name'])->assertRedirect();

    $event = AuditEvent::query()->where('event', 'organization.renamed')->sole();
    expect($event->organization_id)->toBe($organization->id)
        ->and($event->log_name)->toBe('settings')
        ->and($event->description)->toBe('Renamed the organization to New name')
        ->and($event->subject_label)->toBe('New name')
        ->and($event->causer_id)->toBe($admin->id)
        ->and($event->actor_type)->toBe('user')
        ->and($event->actor_name)->toBe('Ada Admin')
        ->and($event->actor_role)->toBe('admin')
        ->and($event->via)->toBe('web')
        ->and($event->ip_address)->toBe('127.0.0.1')
        ->and($event->device)->toBe('Chrome on macOS')
        ->and($event->attribute_changes?->toArray())->toBe(['old' => ['Name' => 'Old name'], 'attributes' => ['Name' => 'New name']]);

    // Saving without a change records nothing.
    $this->post(route('organization.update'), ['organization_id' => $organization->id, 'name' => 'New name']);
    expect(AuditEvent::query()->where('event', 'organization.renamed')->count())->toBe(1);
});

test('an unknown event is a programming error', function (): void {
    Audit::event('transfer.teleported');
})->throws(InvalidArgumentException::class);

test('role changes and removals say what went with the member', function (): void {
    [$admin, $organization, $member] = auditedOrganization();
    $context = ['organization_id' => $organization->id];
    $this->actingAs($admin);

    $this->patch(route('organization.members.update', $member), $context + ['role' => 'admin'])->assertRedirect();
    $this->patch(route('organization.members.update', $member), $context + ['role' => 'admin'])->assertRedirect();
    $changed = AuditEvent::query()->where('event', 'member.role_changed')->sole();
    expect($changed->description)->toBe('Changed the role of Mia Member')
        ->and($changed->owner_id)->toBe($member->id)
        ->and($changed->attribute_changes?->toArray())->toBe(['old' => ['Role' => 'Member'], 'attributes' => ['Role' => 'Admin']]);

    plainToken($member, $organization->id);
    $this->delete(route('organization.members.destroy', $member), $context)->assertRedirect();
    $removed = AuditEvent::query()->where('event', 'member.removed')->sole();
    expect($removed->description)->toBe('Removed Mia Member from the organization')
        ->and($removed->properties?->get('details'))->toBe(['1 token revoked']);
});

test('sending, emailing, extending and deleting a transfer are recorded on it', function (): void {
    $owner = User::factory()->create();
    $transfer = Transfer::factory()->for($owner)->create(['title' => 'Brand book', 'expires_at' => now()->addDays(3)]);
    $this->actingAs($owner);

    $this->post(route('transfers.recipients.store', $transfer), ['emails' => ['anna@client.test']])->assertRedirect();
    $this->postJson(route('transfers.extend', $transfer), ['expected_expires_at' => $transfer->expires_at->toIso8601String()])->assertOk();
    $this->deleteJson(route('transfers.destroy', $transfer))->assertOk();

    expect(AuditEvent::query()->where('subject_id', $transfer->id)->oldest()->orderBy('id')->pluck('description', 'event')->all())->toBe([
        'transfer.emailed' => 'Emailed Brand book',
        'transfer.extended' => 'Extended Brand book',
        'transfer.deleted' => 'Deleted the transfer Brand book',
    ]);
    expect(AuditEvent::query()->where('event', 'transfer.emailed')->sole()->properties?->get('details'))->toBe(['To anna@client.test']);
});

test('downloads through a public link are recorded with the address, and the owner’s own are not', function (): void {
    $transfer = Transfer::factory()->create(['title' => 'Brand book']);
    $file = TransferFile::factory()->for($transfer)->create(['original_name' => 'guide.pdf', 'size' => 48_000_000]);
    Storage::disk('local')->put($file->path, 'pdf');

    $this->withHeader('User-Agent', CHROME_ON_MAC)->postJson(route('shared.files.download', [$transfer->token, $file]))->assertOk();
    $this->actingAs($transfer->user)->postJson(route('shared.files.download', [$transfer->token, $file]))->assertOk();

    $download = AuditEvent::query()->where('event', 'transfer.downloaded')->sole();
    expect($download->actor_type)->toBe('anonymous')
        ->and($download->via)->toBe('link')
        ->and($download->ip_address)->toBe('127.0.0.1')
        ->and($download->owner_id)->toBe($transfer->user_id)
        ->and($download->properties?->get('details'))->toBe(['guide.pdf', '48 MB']);
});

test('Secrets record who opened them and every wrong key', function (): void {
    $verifier = str_repeat('V', 43);
    $secret = Secret::factory()->create(['label' => 'Wi-Fi', 'max_views' => 1, 'verifier_hash' => hash('sha256', $verifier)]);

    $this->postJson(route('shared.secrets.open', $secret->token), ['verifier' => str_repeat('W', 43)])->assertUnprocessable();
    $this->postJson(route('shared.secrets.open', $secret->token), ['verifier' => $verifier])->assertOk();

    expect(AuditEvent::query()->where('subject_id', $secret->id)->orderBy('id')->get(['event', 'via', 'actor_type', 'properties'])->map(fn (AuditEvent $event): array => [
        $event->event, $event->via, $event->actor_type, $event->properties?->get('details'),
    ])->all())->toBe([
        ['secret.wrong_key', 'secret', 'anonymous', ['Try 1 of 5 this minute']],
        ['secret.opened', 'secret', 'anonymous', ['View 1 of 1', 'Nothing is left to open']],
    ]);
});

test('the API records the token that did it', function (): void {
    $user = User::factory()->create();
    $this->withToken(plainToken($user))->postJson(route('api.secrets.store'), [
        'label' => 'Staging .env',
        'payload' => base64_encode(random_bytes(268)),
        'verifier' => str_repeat('V', 43),
        'max_views' => 1,
        'expires_in_hours' => 24,
    ])->assertCreated();

    $event = AuditEvent::query()->where('event', 'secret.created')->sole();
    expect($event->via)->toBe('api')
        ->and($event->token_name)->toBe(PersonalAccessToken::query()->sole()->name)
        ->and($event->device)->toBeNull();
});

test('sign-ins are recorded on the account only, so organization admins never see them', function (): void {
    [$admin, $organization, $member] = auditedOrganization();

    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'wrong'])->assertSessionHasErrors();
    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])->assertRedirect();

    $events = AuditEvent::query()->whereIn('event', ['account.signed_in', 'account.sign_in_failed'])->orderBy('id')->get();
    expect($events->pluck('description')->all())->toBe(['A sign-in with your email failed', 'Signed in with your password'])
        ->and($events->pluck('organization_id')->filter()->all())->toBe([])
        ->and($events->pluck('owner_id')->unique()->all())->toBe([$member->id]);

    $this->flushSession()->actingAs($admin)->get(route('organization.audit'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('section', 'audit')->has('events.data', 0));
    $this->flushSession()->actingAs($member)->get(route('account.settings.activity'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('events.data.0.event', 'account.signed_in')->where('events.data.0.organization', null));
    $this->get(route('account.settings.activity', ['mode' => 'things']))->assertInertia(fn (Assert $page): Assert => $page
        ->has('events.data', 1)->where('events.data.0.event', 'account.sign_in_failed')->where('events.data.0.flagged', true));
});

test('admins read and filter their organization’s log, a page at a time', function (): void {
    [$admin, $organization, $member] = auditedOrganization();
    $other = Organization::factory()->create();
    foreach (range(1, 52) as $minute) {
        $this->travelTo(now()->subMinutes(100 - $minute), fn (): ?AuditEvent => Audit::event('domain.added')->in($organization)->by($member)->label("example{$minute}.com")->log());
    }
    Audit::event('organization.renamed')->in($organization)->by($admin)->label('Acme')->log();
    Audit::event('organization.renamed')->in($other)->by($admin)->label('Elsewhere')->log();

    $this->actingAs($member)->get(route('organization.audit'))->assertForbidden();
    $this->flushSession()->actingAs($admin)->get(route('organization.audit'))->assertInertia(fn (Assert $page): Assert => $page
        ->component('organization/settings')
        ->where('audit.total', 53)
        ->has('events.data', 50)
        ->where('events.data.0.before', 'Renamed the organization to ')
        ->where('events.data.0.item', 'Acme')
        ->where('events.data.0.actor.you', true)
        ->where('events.data.0.actor.role', 'Admin')
        ->where('events.data.1.actor.name', 'Mia Member')
        ->where('audit.people.0', ['id' => $admin->id, 'name' => 'Ada Admin (you)']));

    preg_match('#<script data-page="app" type="application/json">(.+?)</script>#s', (string) $this->get(route('organization.audit'))->getContent(), $script);
    $next = json_decode($script[1], true)['scrollProps']['events'];
    expect($next['pageName'])->toBe('cursor')->and($next['nextPage'])->toBeString();
    $this->get(route('organization.audit', ['cursor' => $next['nextPage']]))->assertInertia(fn (Assert $page): Assert => $page
        ->has('events.data', 3)->where('events.data.2.item', 'example1.com'));

    $this->get(route('organization.audit', ['category' => 'members']))->assertInertia(fn (Assert $page): Assert => $page->where('audit.total', 0));
    $this->get(route('organization.audit', ['person' => $member->id, 'q' => 'example7']))->assertInertia(fn (Assert $page): Assert => $page
        ->where('audit.total', 1)->where('events.data.0.item', 'example7.com'));
    $this->get(route('organization.audit', ['period' => 'nonsense', 'category' => 'nonsense']))->assertInertia(fn (Assert $page): Assert => $page
        ->where('audit.filters.period', '30')->where('audit.filters.category', 'all'));

    $organization->users()->detach($member);
    $this->get(route('organization.audit'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('events.data.1.actor.former', true)
        ->where('audit.people.1', ['id' => $member->id, 'name' => 'Mia Member (former member)']));
});

test('Activity shows only what you did, or what was done to your things, where you still belong', function (): void {
    [$admin, $organization, $member] = auditedOrganization();
    $elsewhere = Organization::factory()->create();
    $transfer = Transfer::factory()->for($member)->create(['organization_id' => $organization->id, 'title' => 'Moodboard']);

    Audit::event('transfer.extended')->on($transfer)->by($member)->log();
    Audit::event('transfer.downloaded')->on($transfer)->byGuest('anna@client.test')->via('email')->log();
    Audit::event('transfer.deleted')->on($transfer)->by($admin)->log();
    Audit::event('organization.renamed')->in($elsewhere)->by($member)->label('Gone')->log();

    $this->actingAs($member)->get(route('account.settings.activity'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('section', 'activity')
        ->where('activity.total', 1)
        ->where('events.data.0.event', 'transfer.extended')
        ->where('activity.organizations.1', ['id' => $organization->id, 'name' => $organization->name]));
    $this->get(route('account.settings.activity', ['mode' => 'things']))->assertInertia(fn (Assert $page): Assert => $page
        ->where('activity.total', 2)
        ->where('events.data.0.actor.name', 'Ada Admin')
        ->where('events.data.1.actor.email', 'anna@client.test'));
    $this->get(route('account.settings.activity', ['where' => 'account']))->assertInertia(fn (Assert $page): Assert => $page->where('activity.total', 0));
});

test('the CSV export streams the filtered log, guards against formulas, and is itself recorded', function (): void {
    [$admin, $organization, $member] = auditedOrganization();
    Audit::event('domain.added')->in($organization)->by($member)->label('=HYPERLINK("x")')->log();
    Audit::event('organization.renamed')->in($organization)->by($admin)->label('Acme')->log();

    $response = $this->actingAs($admin)->get(route('organization.audit.export', ['person' => $member->id]))->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertDownload('filemax-audit-log-'.now()->format('Y-m-d').'.csv');
    $csv = $response->streamedContent();
    $rows = array_map(str_getcsv(...), explode("\n", mb_trim(mb_substr($csv, 1))));

    expect(str_starts_with($csv, "\u{FEFF}"))->toBeTrue()
        ->and($rows[0])->toBe(AuditLog::header())
        ->and($rows)->toHaveCount(2)
        ->and($rows[1][1])->toBe('Mia Member')
        ->and($rows[1][5])->toBe('\'=HYPERLINK("x")');

    $exported = AuditEvent::query()->where('event', 'audit.exported')->sole();
    expect($exported->causer_id)->toBe($admin->id)
        ->and($exported->properties?->get('details'))->toBe(['1 event', 'The last 30 days', 'As filtered']);

    $this->flushSession()->actingAs($member)->get(route('organization.audit.export'))->assertForbidden();
    $mine = $this->get(route('account.activity.export'))->assertOk()->streamedContent();
    expect(mb_substr_count($mine, "\n"))->toBe(2);
});

test('expirations are recorded once, at the moment they happened, and never before the log began', function (): void {
    $transfer = Transfer::factory()->create(['title' => 'Moodboard', 'expires_at' => now()->subHours(3)]);
    Secret::factory()->create(['label' => 'Wi-Fi', 'expires_at' => now()->subHour()]);

    $this->artisan('filemax:record-expirations')->assertSuccessful();
    expect(AuditEvent::query()->count())->toBe(0);

    $this->travelTo(now()->subHours(4), fn (): ?AuditEvent => Audit::event('organization.renamed')->bySystem()->label('Start')->log());
    $this->artisan('filemax:record-expirations')->assertSuccessful();
    $this->artisan('filemax:record-expirations')->assertSuccessful();

    $expired = AuditEvent::query()->where('event', 'transfer.expired')->sole();
    expect($expired->description)->toBe('Moodboard expired')
        ->and($expired->actor_type)->toBe('system')
        ->and($expired->created_at->equalTo($transfer->expires_at))->toBeTrue()
        ->and(AuditEvent::query()->where('event', 'secret.expired')->count())->toBe(1);

    // Extended after it ran out, then run out again: a second line.
    $transfer->update(['expires_at' => now()->subMinute()]);
    $this->artisan('filemax:record-expirations')->assertSuccessful();
    expect(AuditEvent::query()->where('event', 'transfer.expired')->count())->toBe(2);
});

test('retention keeps a year, and forgets addresses and devices after 90 days', function (): void {
    $network = ['ip_address' => '93.41.208.17', 'device' => 'Chrome on macOS'];
    AuditEvent::factory()->create([...$network, 'subject_label' => 'Ancient', 'created_at' => now()->subDays(366)]);
    $old = AuditEvent::factory()->create([...$network, 'subject_label' => 'Old', 'created_at' => now()->subDays(91)]);
    $recent = AuditEvent::factory()->create([...$network, 'subject_label' => 'Recent']);

    $this->artisan('activitylog:clean --force')->assertSuccessful();
    $this->artisan('filemax:forget-audit-network-details')->assertSuccessful();

    expect(AuditEvent::query()->pluck('subject_label')->sort()->values()->all())->toBe(['Old', 'Recent'])
        ->and($old->refresh()->ip_address)->toBeNull()
        ->and($old->device)->toBeNull()
        ->and($recent->refresh()->ip_address)->toBe('93.41.208.17');
});

test('names are written as they are, even when they look like placeholders, and match the bold item', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.test']);
    $organization = Organization::factory()->create(['name' => ':causer.email']);

    expect(Audit::event('organization.joined')->on($organization)->by($user)->log()?->description)->toBe('Joined :causer.email');

    foreach (['Quarterly  report', str_repeat('Long title ', 30)] as $label) {
        $event = Audit::event('organization.renamed')->bySystem()->label($label)->log();
        expect($event?->description)->toContain((string) $event?->subject_label);
    }
});

test('a deadline that passed is still recorded when it is extended, deleted or invited again before the next run', function (): void {
    Notification::fake();
    [$owner, $organization] = auditedOrganization();
    $this->travelTo(now()->subDay(), fn (): ?AuditEvent => Audit::event('organization.renamed')->bySystem()->label('Start')->log());
    $extended = Transfer::factory()->for($owner)->create(['title' => 'Extended', 'expires_at' => now()->subMinutes(10)]);
    $deleted = Transfer::factory()->for($owner)->create(['title' => 'Deleted', 'expires_at' => now()->subMinutes(10)]);
    $invitation = OrganizationInvitation::factory()->for($organization)->create(['email' => 'anna@example.test', 'expires_at' => now()->subMinutes(10)]);

    $this->actingAs($owner)->postJson(route('transfers.extend', $extended), ['expected_expires_at' => $extended->expires_at?->toIso8601String()])->assertOk();
    $deleted->revoke();
    $this->post(route('organization.invitations.store'), ['organization_id' => $organization->id, 'emails' => ['anna@example.test'], 'role' => 'member'])->assertRedirect();
    $this->artisan('filemax:record-expirations')->assertSuccessful();

    expect(AuditEvent::query()->where('subject_id', $extended->id)->orderBy('id')->pluck('event')->all())->toBe(['transfer.expired', 'transfer.extended'])
        ->and(AuditEvent::query()->where('subject_id', $deleted->id)->orderBy('id')->pluck('event')->all())->toBe(['transfer.expired', 'transfer.deleted'])
        ->and(AuditEvent::query()->where('subject_id', $invitation->id)->orderBy('id')->pluck('event')->all())->toBe(['invite.expired', 'invite.sent']);
});

test('pausing or resuming a Drop link that is already so records nothing', function (): void {
    $owner = User::factory()->create();
    Drop::factory()->personal()->for($owner)->create();
    $this->actingAs($owner);

    $this->get(route('drops.link.edit'))->assertInertia(fn (Assert $page): Assert => $page->where('link.paused_at', null));
    $this->post(route('drops.link.pause'))->assertRedirect();
    $this->post(route('drops.link.pause'))->assertRedirect();
    // The same signed-in user, as in browser tests, sees the change on the settings page.
    $this->get(route('drops.link.edit'))->assertInertia(fn (Assert $page): Assert => $page->whereNot('link.paused_at', null));
    $this->delete(route('drops.link.resume'))->assertRedirect();
    $this->delete(route('drops.link.resume'))->assertRedirect();

    expect(AuditEvent::query()->orderBy('id')->pluck('event')->all())->toBe(['droplink.paused', 'droplink.resumed']);
});

test('a custom period with a date that does not exist falls back to the last 30 days', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('account.settings.activity', ['period' => 'custom', 'from' => '2026-99-01', 'to' => '2026-99-02']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->where('activity.filters.period', '30')->where('activity.filters.from', null));
});
