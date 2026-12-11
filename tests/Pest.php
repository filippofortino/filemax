<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Aws\MockHandler;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        Str::createRandomStringsNormally();
        Str::createUuidsNormally();
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        Sleep::fake();

        $this->freezeTime();
    })
    ->in('Browser', 'Feature', 'Unit');

expect()->extend('toBeOne', fn () => $this->toBe(1));

function something(): void
{
    // ..
}

/** Adds the user to an organization (a new one unless given) and makes it the one they are working in. */
function joinOrganization(User $user, string $role = 'member', ?Organization $organization = null): Organization
{
    $organization ??= Organization::factory()->create();
    $organization->users()->attach($user, ['role' => $role]);
    $user->forceFill(['current_organization_id' => $organization->id])->save();

    return $organization;
}

/**
 * Issues a token directly and returns its plain text.
 *
 * @param  list<string>  $abilities
 */
function plainToken(User $user, ?string $organizationId = null, array $abilities = ['read', 'write'], ?DateTimeInterface $expiresAt = null): string
{
    $plainText = $user->generateTokenString();
    PersonalAccessToken::factory()->for($user, 'tokenable')->plainText($plainText)->create(array_filter([
        'organization_id' => $organizationId,
        'abilities' => $abilities,
        'expires_at' => $expiresAt,
    ]));

    return $plainText;
}

/**
 * Points the transfer disk at a mocked S3 bucket whose client answers with `$results` in order.
 *
 * @param  list<mixed>  $results
 */
function fakeRemoteTransferStorage(array $results): MockInterface&AwsS3V3Adapter
{
    $client = new S3Client([
        'version' => 'latest',
        'region' => 'auto',
        'credentials' => ['key' => 'test', 'secret' => 'test'],
        'endpoint' => 'https://r2.example.com',
        'handler' => new MockHandler($results),
    ]);
    $disk = Mockery::mock(AwsS3V3Adapter::class);
    $disk->shouldReceive('getClient')->andReturn($client);
    $disk->shouldReceive('getConfig')->andReturn(['bucket' => 'private-filemax']);
    config(['filemax.disk' => 'r2']);
    Storage::shouldReceive('disk')->with('r2')->andReturn($disk);

    return $disk;
}

/** Defines window.dropFolder([name, [children…]]), dropping a folder the way the browser hands one over: as entries to walk. */
function folderDropScript(): string
{
    return <<<'JS'
() => {
    const file = (name, text) => {
        const value = new File([text], name);
        return { isFile: true, isDirectory: false, name, file: (resolve) => resolve(value) };
    };
    const folder = (name, children) => ({
        isFile: false,
        isDirectory: true,
        name,
        createReader: () => {
            let read = false;
            return { readEntries: (resolve) => { resolve(read ? [] : children); read = true; } };
        },
    });
    window.dropFolder = (tree) => {
        const build = ([name, content]) => Array.isArray(content) ? folder(name, content.map(build)) : file(name, content);
        const root = build(tree);
        const event = new Event('drop', { bubbles: true, cancelable: true });
        Object.defineProperty(event, 'dataTransfer', { value: { types: ['Files'], files: [], items: [{ webkitGetAsEntry: () => root }] } });
        document.querySelector('main').dispatchEvent(event);
    };
}
JS;
}

/** Drops files of the given names and byte sizes onto the page, as dragging them from the desktop would. */
function dropFilesOnPage(): string
{
    return <<<'JS'
() => {
    window.dropFiles = (files) => {
        const data = new DataTransfer();
        files.forEach(([name, size]) => data.items.add(new File([new Uint8Array(size)], name)));
        document.querySelector('main').dispatchEvent(new DragEvent('drop', {bubbles: true, dataTransfer: data}));
    };
}
JS;
}

/**
 * Real video or audio, made by ffmpeg from its own test sources.
 *
 * @param  list<string>  $arguments
 */
function media(string $name, array $arguments): string
{
    $path = sys_get_temp_dir().'/'.Str::uuid().'-'.$name;
    Process::run(['ffmpeg', '-v', 'error', '-y', ...$arguments, $path])->throw();

    try {
        return (string) file_get_contents($path);
    } finally {
        File::delete($path);
    }
}

function withoutFfmpeg(): bool
{
    return ! is_executable((string) exec('command -v ffmpeg'));
}
