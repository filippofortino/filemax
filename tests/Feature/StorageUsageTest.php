<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\Transfer;
use App\Models\TransferArchive;
use App\Models\TransferFile;
use App\Models\User;
use App\Services\StorageUsage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  list<int>  $sizes
 * @param  array<string, mixed>  $attributes
 */
function transferWithFiles(User $user, array $sizes, array $attributes = [], bool $received = false): Transfer
{
    $factory = Transfer::factory()->for($user);
    $transfer = ($received ? $factory->received() : $factory)->create($attributes);

    foreach ($sizes as $size) {
        TransferFile::factory()->for($transfer)->create(['size' => $size]);
    }

    return $transfer;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(Date::parse('2026-12-09 12:00', 'Europe/Rome'));

    $this->admin = User::factory()->create(['name' => 'Ada Admin']);
    $this->organization = joinOrganization($this->admin, 'admin');
    $this->member = User::factory()->create(['name' => 'Mia Member']);
    joinOrganization($this->member, 'member', $this->organization);

    // Active transfer with a zip of everything, one finished folder zip and one still being built.
    $this->active = transferWithFiles($this->admin, [100, 60], ['title' => 'Active', 'archive_status' => 'ready', 'archive_path' => 'archives/a.zip', 'archive_size' => 30]);
    TransferArchive::factory()->for($this->active)->create(['archive_status' => 'ready', 'archive_size' => 20]);
    TransferArchive::factory()->for($this->active)->create(['folder' => 'Other', 'archive_status' => 'pending']);

    $this->expired = transferWithFiles($this->member, [200], ['title' => 'Expired', 'expires_at' => now()->subDays(5)]);
    $this->upload = transferWithFiles($this->member, [400], ['expires_at' => now()->addDays(3), 'sender_name' => 'Sam Sender'], received: true);
    $this->former = User::factory()->create(['name' => 'Fred Former']);
    transferWithFiles($this->former, [10], ['title' => 'Left behind', 'organization_id' => $this->organization->id]);

    // None of these take up space in the organization any more, or never did.
    transferWithFiles($this->admin, [1000], ['revoked_at' => now()]);
    transferWithFiles($this->admin, [1000], ['purged_at' => now()->subDays(5), 'created_at' => now()->subDays(10)]);
    Transfer::factory()->for($this->admin)->uploading()->create(['organization_id' => $this->organization->id]);
    transferWithFiles($this->admin, [5], ['organization_id' => $this->admin->organizations()->where('personal', true)->sole()->id]);
});

test('admins see what the organization keeps, split by kind and by member', function (): void {
    $usage = StorageUsage::forOrganization($this->organization, $this->admin);

    expect($usage['summary'])->toBe([
        'total' => 820,
        'files' => 5,
        'zips' => 50,
        'transfers' => ['size' => 220, 'files' => 3],
        'expired' => ['size' => 200, 'files' => 1],
        'drops' => ['size' => 400, 'files' => 1],
        // The Drop upload goes in 3 days, the expired transfer 30 days after it expired.
        'freeing' => ['week' => 400, 'month' => 600],
    ])
        ->and(array_map(fn (array $row): array => Arr::only($row, ['name', 'you', 'transfers', 'drops']), $usage['members']))->toBe([
            ['name' => 'Mia Member', 'you' => false, 'transfers' => 200, 'drops' => 400],
            ['name' => 'Ada Admin', 'you' => true, 'transfers' => 210, 'drops' => 0],
        ])
        ->and($usage['former'])->toBe(['count' => 1, 'transfers' => 10, 'drops' => 0])
        ->and(array_map(fn (array $row): array => Arr::only($row, ['title', 'kind', 'size', 'owner', 'former']), $usage['largest']))->toBe([
            ['title' => $this->upload->title, 'kind' => 'drop', 'size' => 400, 'owner' => 'Mia Member', 'former' => false],
            ['title' => 'Active', 'kind' => 'transfer', 'size' => 210, 'owner' => 'Ada Admin', 'former' => false],
            ['title' => 'Expired', 'kind' => 'expired', 'size' => 200, 'owner' => 'Mia Member', 'former' => false],
            ['title' => 'Left behind', 'kind' => 'transfer', 'size' => 10, 'owner' => 'Fred Former', 'former' => true],
        ])
        ->and($usage['largest'][0]['deletes_at'])->toBe($this->upload->expires_at->toIso8601String())
        ->and($usage['largest'][2]['deletes_at'])->toBe($this->expired->expires_at->addDays(30)->toIso8601String());
});

test('the trend rebuilds what was kept at the end of each day', function (): void {
    $history = StorageUsage::forOrganization($this->organization, $this->admin)['history'];

    // The purged transfer was kept from 10 days ago until the day it was purged, 5 days ago.
    expect($history)->toHaveCount(StorageUsage::HISTORY_DAYS)
        ->and($history[364])->toBe(['date' => '2026-12-09', 'transfers' => 420, 'drops' => 400])
        ->and($history[354])->toBe(['date' => '2026-11-29', 'transfers' => 1000, 'drops' => 0])
        ->and($history[358]['transfers'])->toBe(1000)
        ->and($history[359]['transfers'])->toBe(0)
        ->and($history[0]['date'])->toBe('2025-12-10');
});

test('members see their own storage and what they keep in their other organizations', function (): void {
    $personal = $this->member->organizations()->where('personal', true)->sole();
    transferWithFiles($this->member, [7], ['organization_id' => $personal->id]);
    $elsewhere = Organization::factory()->create(['name' => 'Zeta']);
    $this->member->organizations()->attach($elsewhere, ['role' => 'member']);

    $this->actingAs($this->member)->get(route('account.settings.storage'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('account/settings')
        ->where('section', 'storage')
        ->where('storage.organization', ['name' => $this->organization->name, 'personal' => false])
        ->where('storage.summary.total', 600)
        ->where('storage.summary.expired', ['size' => 200, 'files' => 1])
        ->where('storage.largest.0.sender_name', 'Sam Sender')
        ->where('storage.largest.1.sender_name', null)
        ->has('storage.largest', 2)
        ->where('storage.others.0.id', $personal->id)
        ->where('storage.others.0.size', 7)
        ->where('storage.others.1.name', 'Zeta')
        ->where('storage.others.1.size', 0)
        ->has('storage.others', 2)
        ->missing('storage.members'));
});

test('the storage tab gives admins the whole organization and loads only there', function (): void {
    $this->actingAs($this->admin)->get(route('organization.storage'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->component('organization/settings')
        ->where('section', 'storage')
        ->where('storage.summary.total', 820)
        ->has('storage.history', StorageUsage::HISTORY_DAYS));

    $this->get(route('organization.members'))->assertInertia(fn (Assert $page): Assert => $page->where('storage', null));
});
