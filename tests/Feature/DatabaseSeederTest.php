<?php

declare(strict_types=1);

use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
});

it('seeds demo data that can be signed in to and downloaded, only once', function (): void {
    $this->seed();
    $this->seed();

    $demo = User::query()->where('email', DatabaseSeeder::DEMO_EMAIL)->sole();
    expect(User::query()->count())->toBe(2)
        ->and($demo->is_admin)->toBeTrue()
        ->and($demo->organizations()->count())->toBe(2)
        ->and(Transfer::history($demo)->count())->toBe(3)
        ->and(Transfer::receivedBy($demo)->count())->toBe(1)
        ->and($demo->dropLink)->not->toBeNull();

    TransferFile::query()->each(fn (TransferFile $file) => Storage::disk('local')->assertExists($file->path));

    $this->post(route('login.store'), ['email' => DatabaseSeeder::DEMO_EMAIL, 'password' => 'password']);
    $this->assertAuthenticatedAs($demo);
});
