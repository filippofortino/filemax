<?php

declare(strict_types=1);

use App\Exceptions\TransferStorageException;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
});

it('seeds demo data that can be signed in to and downloaded, only once', function (): void {
    $this->seed();
    $this->seed();

    $demo = User::query()->where('email', UserSeeder::DEMO_EMAIL)->sole();
    expect(User::query()->count())->toBe(2)
        ->and($demo->is_admin)->toBeTrue()
        ->and($demo->organizations()->count())->toBe(2)
        ->and(Transfer::history($demo)->count())->toBe(3)
        ->and(Transfer::receivedBy($demo)->count())->toBe(1)
        ->and($demo->dropLink)->not->toBeNull();

    TransferFile::query()->each(fn (TransferFile $file) => Storage::disk('local')->assertExists($file->path));

    $this->post(route('login.store'), ['email' => UserSeeder::DEMO_EMAIL, 'password' => 'password']);
    $this->assertAuthenticatedAs($demo);
});

it('rolls back a run that fails, so the next deploy seeds again', function (): void {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->andReturnFalse();
    Storage::set('local', $disk);

    expect(fn () => $this->seed())->toThrow(TransferStorageException::class)
        ->and(User::query()->count())->toBe(0);
});
