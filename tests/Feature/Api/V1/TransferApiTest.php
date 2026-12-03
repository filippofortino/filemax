<?php

declare(strict_types=1);

use App\Jobs\GenerateFilePreview;
use App\Jobs\PurgeTransfer;
use App\Models\Drop;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\User;
use App\Notifications\TransferShared;
use Aws\Result;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
    Queue::fake([GenerateFilePreview::class, PurgeTransfer::class]);
    Notification::fake();
});

/** @return array{visibility: string, expires_in_days: int, files: list<array{name: string, size: int}>} */
function apiTransferPayload(string $visibility = 'public'): array
{
    return ['visibility' => $visibility, 'expires_in_days' => 7, 'files' => [['name' => 'hello.txt', 'size' => 5]]];
}

it('uploads, publishes and downloads a transfer', function (): void {
    $user = User::factory()->create();
    $token = plainToken($user);
    $this->withToken($token);

    $created = $this->postJson(route('api.transfers.store'), ['title' => 'Report', 'visibility' => 'public', 'expires_in_days' => 7, 'files' => [['name' => 'hello.txt', 'size' => 5, 'folder' => 'docs']]])
        ->assertCreated()
        ->assertJsonPath('data.status', 'uploading')
        ->assertJsonPath('data.url', null)
        ->assertJsonStructure(['data' => ['id', 'title', 'status', 'visibility', 'expires_at', 'total_size', 'url', 'files' => [['id', 'original_name', 'folder', 'size', 'part_size', 'status']]]]);
    $id = $created->json('data.id');
    $fileId = $created->json('data.files.0.id');

    $signed = $this->postJson(route('api.transfers.files.parts.sign', [$id, $fileId]), ['parts' => [1]])
        ->assertOk()
        ->assertJsonPath('data.0.part', 1)
        ->assertJsonPath('data.0.completed', false);
    $this->call('PUT', $signed->json('data.0.url'), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'], 'hello')->assertOk();
    $this->postJson(route('api.transfers.files.parts.sign', [$id, $fileId]), ['parts' => [1]])->assertJsonPath('data.0.completed', true);
    $this->postJson(route('api.transfers.files.complete', [$id, $fileId]))->assertOk()->assertJsonPath('data.status', 'ready');

    $link = url('/t/'.Transfer::query()->findOrFail($id)->token);
    $this->postJson(route('api.transfers.finalize', $id))->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.url', $link);
    $this->postJson(route('api.transfers.finalize', $id))->assertOk()->assertJsonPath('data.url', $link);

    $download = $this->postJson(route('api.transfers.files.download', [$id, $fileId]))->assertOk()->assertJsonPath('data.expires_at', now()->addMinutes(5)->toIso8601String());
    expect($download->headers->get('Cache-Control'))->toContain('no-store')
        ->and($this->get($download->json('data.url'))->assertOk()->streamedContent())->toBe('hello')
        ->and(TransferFile::query()->findOrFail($fileId)->download_count)->toBe(1);
    Notification::assertNothingSent();
});

it('signs a batch of parts with one listing of what storage already has', function (): void {
    $user = User::factory()->create();
    $transfer = Transfer::factory()->for($user)->uploading()->create();
    $partSize = 5 * 1024 * 1024;
    $file = TransferFile::factory()->for($transfer)->create(['status' => 'uploading', 'size' => 2 * $partSize + 10, 'part_size' => $partSize]);
    // Only two answers queued: a third S3 call would fail the request.
    fakeRemoteTransferStorage([
        new Result(['UploadId' => 'upload-1']),
        new Result(['Parts' => [['PartNumber' => 2, 'Size' => $partSize, 'ETag' => 'etag-2']], 'IsTruncated' => false]),
    ]);

    $signed = $this->withToken(plainToken($user))->postJson(route('api.transfers.files.parts.sign', [$transfer, $file]), ['parts' => [1, 2, 3]])->assertOk();

    expect($signed->json('data.*.part'))->toBe([1, 2, 3])
        ->and($signed->json('data.*.completed'))->toBe([false, true, false])
        ->and($signed->json('data.0.url'))->toContain('X-Amz-Signature')
        ->and($file->refresh()->upload_id)->toBe('upload-1');
});

it('rejects part numbers the file does not have', function (array $parts): void {
    $user = User::factory()->create();
    $transfer = Transfer::factory()->for($user)->uploading()->create();
    $file = TransferFile::factory()->for($transfer)->create(['status' => 'uploading', 'size' => 5, 'part_size' => 5 * 1024 * 1024]);

    $this->withToken(plainToken($user))->postJson(route('api.transfers.files.parts.sign', [$transfer, $file]), ['parts' => $parts])->assertUnprocessable();
})->with([
    'none' => [[]],
    'past the end' => [[2]],
    'repeated' => [[1, 1]],
    'too many at once' => [range(1, 101)],
]);

it('lets a read-only token read but change nothing', function (): void {
    $user = User::factory()->create();
    $transfer = Transfer::factory()->for($user)->create();
    $file = TransferFile::factory()->for($transfer)->create();
    $received = Transfer::factory()->for($user)->received()->create();
    $drop = Drop::factory()->for($user)->create();
    $this->withToken(plainToken($user, abilities: ['read']));

    foreach ([
        ['POST', route('api.transfers.store')],
        ['DELETE', route('api.transfers.destroy', $transfer)],
        ['POST', route('api.transfers.extend', $transfer)],
        ['POST', route('api.transfers.recipients.store', $transfer)],
        ['POST', route('api.transfers.finalize', $transfer)],
        ['POST', route('api.transfers.files.parts.sign', [$transfer, $file])],
        ['PUT', route('api.transfers.files.parts.upload', [$transfer, $file, 1])],
        ['POST', route('api.transfers.files.complete', [$transfer, $file])],
        ['DELETE', route('api.received.destroy', $received)],
        ['POST', route('api.drops.store')],
        ['POST', route('api.drops.close', $drop)],
    ] as [$method, $url]) {
        $this->json($method, $url)->assertForbidden();
    }

    $this->getJson(route('api.transfers.index'))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('api.transfers.show', $transfer))->assertOk();
    $this->postJson(route('api.transfers.files.download', [$transfer, $file]))->assertOk();
    $this->getJson(route('api.received.index'))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('api.drops.index'))->assertOk()->assertJsonCount(2, 'data');
    expect($transfer->refresh()->revoked_at)->toBeNull()
        ->and($drop->refresh()->closed_at)->toBeNull();
});

it('keeps a token to its own organization, whatever the web app has selected', function (): void {
    $user = User::factory()->create();
    $personal = $user->organizations()->where('personal', true)->sole();
    $team = joinOrganization($user);
    $inTeam = Transfer::factory()->for($user)->create(['organization_id' => $team->id]);
    $teamFile = TransferFile::factory()->for($inTeam)->create();
    $teamDrop = Drop::factory()->for($user)->create(['organization_id' => $team->id]);
    $inPersonal = Transfer::factory()->for($user)->create(['organization_id' => $personal->id]);
    $this->withToken(plainToken($user, $personal->id));

    $this->getJson(route('api.transfers.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $inPersonal->id);
    $this->getJson(route('api.drops.index'))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(route('api.transfers.show', $inTeam))->assertNotFound();
    $this->deleteJson(route('api.transfers.destroy', $inTeam))->assertNotFound();
    $this->postJson(route('api.transfers.extend', $inTeam), ['expected_expires_at' => $inTeam->expires_at?->toIso8601String()])->assertNotFound();
    $this->postJson(route('api.transfers.recipients.store', $inTeam), ['emails' => ['ada@example.com']])->assertNotFound();
    $this->postJson(route('api.transfers.files.download', [$inTeam, $teamFile]))->assertNotFound();
    $this->getJson(route('api.drops.show', $teamDrop))->assertNotFound();
    $this->postJson(route('api.drops.close', $teamDrop))->assertNotFound();

    $this->postJson(route('api.transfers.store'), apiTransferPayload('members'))->assertJsonValidationErrors('visibility');
    $transferId = $this->postJson(route('api.transfers.store'), apiTransferPayload())->assertCreated()->json('data.id');
    $dropId = $this->postJson(route('api.drops.store'), ['title' => 'Photos', 'accept_days' => 7, 'keep_days' => 14])->assertCreated()->json('data.id');

    expect(Transfer::query()->findOrFail($transferId)->organization_id)->toBe($personal->id)
        ->and(Drop::query()->findOrFail($dropId)->organization_id)->toBe($personal->id)
        ->and($inTeam->refresh()->revoked_at)->toBeNull()
        ->and($teamDrop->refresh()->closed_at)->toBeNull();
});

it('shares members-only transfers within the token’s organization', function (): void {
    $owner = User::factory()->create();
    $transfer = Transfer::factory()->for($owner)->membersOnly()->create();
    $file = TransferFile::factory()->for($transfer)->create();
    $colleague = User::factory()->create();
    joinOrganization($colleague, organization: $transfer->organization);
    $this->withToken(plainToken($colleague, $transfer->organization_id));

    $this->postJson(route('api.transfers.files.download', [$transfer, $file]))->assertOk();
    $this->getJson(route('api.transfers.show', $transfer))->assertForbidden();
    $this->postJson(route('api.transfers.store'), apiTransferPayload('members'))->assertCreated()->assertJsonPath('data.visibility', 'members');
});

it('extends, emails and deletes a transfer', function (): void {
    $user = User::factory()->create();
    $transfer = Transfer::factory()->for($user)->create(['expires_at' => now()->addDays(2)]);
    $this->withToken(plainToken($user));

    $this->postJson(route('api.transfers.extend', $transfer), ['expected_expires_at' => now()->addDays(2)->toIso8601String()])
        ->assertOk()
        ->assertJsonPath('data.expires_at', now()->addDays(9)->toIso8601String());
    $this->postJson(route('api.transfers.recipients.store', $transfer), ['emails' => ['ada@example.com']])->assertNoContent();
    Notification::assertSentOnDemand(TransferShared::class);

    $this->deleteJson(route('api.transfers.destroy', $transfer))->assertNoContent();
    expect($transfer->refresh()->revoked_at)->not->toBeNull();
    Queue::assertPushed(PurgeTransfer::class);
    $this->postJson(route('api.transfers.recipients.store', $transfer), ['emails' => ['bob@example.com']])->assertGone();
});

it('lists, opens, downloads and deletes received files', function (): void {
    $user = User::factory()->create();
    $received = Transfer::factory()->for($user)->received()->create(['sender_name' => 'Ada Lovelace']);
    $file = TransferFile::factory()->for($received)->create();
    Transfer::factory()->for($user)->received()->create(['sender_name' => 'Grace Hopper']);
    Transfer::factory()->for($user)->create();
    $this->withToken(plainToken($user));

    $this->getJson(route('api.received.index', ['search' => 'ada', 'per_page' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.is_new', true)
        ->assertJsonStructure(['data' => [['id', 'sender_name', 'title', 'drop' => ['id', 'title'], 'files', 'total_size', 'received_at', 'expires_at', 'available', 'is_new']], 'links', 'meta']);
    auth()->forgetGuards();
    $this->withToken(plainToken($user, abilities: ['read']))->getJson(route('api.received.show', $received))->assertOk()->assertJsonPath('data.is_new', true);
    expect($received->refresh()->first_opened_at)->toBeNull();
    auth()->forgetGuards();
    $this->withToken(plainToken($user))->getJson(route('api.received.show', $received))
        ->assertOk()
        ->assertJsonPath('data.sender_name', 'Ada Lovelace')
        ->assertJsonPath('data.is_new', false);
    expect($received->refresh()->first_opened_at)->not->toBeNull();

    $this->postJson(route('api.transfers.files.download', [$received, $file]))->assertOk();
    $this->deleteJson(route('api.received.destroy', $received))->assertNoContent();
    expect($received->refresh()->revoked_at)->not->toBeNull();
    Queue::assertPushed(PurgeTransfer::class);
});

it('creates, lists and closes Drops', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->closed()->create();
    $this->withToken(plainToken($user));

    $id = $this->postJson(route('api.drops.store'), ['title' => 'Photos', 'accept_days' => 7, 'keep_days' => 14, 'extensions' => ['jpg']])
        ->assertCreated()
        ->assertJsonPath('data.open', true)
        ->assertJsonStructure(['data' => ['id', 'title', 'url', 'open', 'closes_at', 'closed_at', 'closed_early', 'keep_days', 'extensions', 'uploads_count']])
        ->json('data.id');

    $this->getJson(route('api.drops.index', ['status' => 'open']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    $this->getJson(route('api.drops.index', ['per_page' => 1]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
    $this->postJson(route('api.drops.close', $id))->assertOk()->assertJsonPath('data.open', false)->assertJsonPath('data.closed_early', true);
    $this->postJson(route('api.drops.close', $id))->assertOk()->assertJsonPath('data.open', false);
    $this->getJson(route('api.drops.show', $id))->assertOk()->assertJsonPath('data.uploads_count', 0);
});
