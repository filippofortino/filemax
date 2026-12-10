<?php

declare(strict_types=1);

use App\Jobs\GenerateFilePreview;
use App\Jobs\PurgeTransfer;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Services\TransferStorage;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');
    config(['filemax.disk' => 'local']);
    $this->withoutVite();
});

/** Stores bytes as a ready file the way uploads leave them: without a known type. */
function storedFile(Transfer $transfer, string $name, string $bytes): TransferFile
{
    $file = TransferFile::factory()->for($transfer)->create(['original_name' => $name, 'size' => mb_strlen($bytes, '8bit'), 'mime_type' => 'application/octet-stream']);
    Storage::disk('local')->put($file->path, $bytes);

    return $file;
}

function jpeg(int $width, int $height, bool $cmyk = false): string
{
    $image = new Imagick;
    $image->newImage($width, $height, '#c9b69c');
    if ($cmyk) {
        $image->transformImageColorspace(Imagick::COLORSPACE_CMYK);
    }

    $image->setImageProfile('xmp', '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"/></x:xmpmeta>');
    $image->setImageFormat('jpeg');

    return $image->getImageBlob();
}

function generatePreview(TransferFile $file): TransferFile
{
    new GenerateFilePreview($file->id)->handle(resolve(TransferStorage::class));

    return $file->refresh();
}

it('makes small WebP copies of an image and keeps no metadata but the colour profile', function (): void {
    $file = generatePreview(storedFile(Transfer::factory()->create(), 'Stand_001.jpg', jpeg(3000, 2000)));

    expect($file->preview_kind)->toBe('image')
        ->and($file->preview_status)->toBe('ready')
        ->and($file->mime_type)->toBe('image/jpeg');

    $small = new Imagick;
    $small->readImageBlob(Storage::disk('local')->get(generatePreview(storedFile($file->transfer, 'Stand_002.jpg', jpeg(800, 600)))->previewPath('preview')));

    expect($small->getImageWidth())->toBe(800);

    foreach (['thumbnail' => 640, 'preview' => 2048] as $variant => $edge) {
        $copy = new Imagick;
        $copy->readImageBlob(Storage::disk('local')->get($file->previewPath($variant)));
        expect($copy->getImageFormat())->toBe('WEBP')
            ->and(max($copy->getImageWidth(), $copy->getImageHeight()))->toBe($edge)
            ->and(array_keys($copy->getImageProfiles('*', false)))->not->toContain('xmp');
    }
});

it('converts CMYK images to sRGB for the browser', function (): void {
    $file = generatePreview(storedFile(Transfer::factory()->create(), 'Print.jpg', jpeg(400, 300, cmyk: true)));

    $copy = new Imagick;
    $copy->readImageBlob(Storage::disk('local')->get($file->previewPath('preview')));

    expect($copy->getImageColorspace())->toBe(Imagick::COLORSPACE_SRGB);
});

it('keeps a frame of a video at the shape it is shown, and reads its length', function (string $name, array $arguments, string $mimeType, array $size): void {
    $file = generatePreview(storedFile(Transfer::factory()->create(), $name, media($name, ['-f', 'lavfi', '-i', 'testsrc=size=320x240:rate=10:duration=2', ...$arguments])));

    expect($file->preview_kind)->toBe('video')
        ->and($file->preview_status)->toBe('ready')
        ->and($file->mime_type)->toBe($mimeType)
        ->and($file->duration)->toEqualWithDelta(2, 0.1)
        ->and($file->waveform)->toBeNull();

    $copy = new Imagick;
    $copy->readImageBlob(Storage::disk('local')->get($file->previewPath('preview')));
    expect($copy->getImageFormat())->toBe('WEBP')
        ->and([$copy->getImageWidth(), $copy->getImageHeight()])->toBe($size);
    Storage::disk('local')->assertExists($file->previewPath('thumbnail'));
})->with([
    'MP4' => ['Reel.mp4', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p'], 'video/mp4', [320, 240]],
    'MKV' => ['Reel.mkv', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p'], 'video/x-matroska', [320, 240]],
    'AVI' => ['Reel.avi', ['-c:v', 'mpeg4'], 'video/x-msvideo', [320, 240]],
    'anamorphic' => ['Reel.mov', ['-vf', 'setsar=2', '-c:v', 'libx264', '-pix_fmt', 'yuv420p'], 'video/quicktime', [640, 240]],
])->skip(withoutFfmpeg(...), 'ffmpeg reads video and audio; it is not installed here.');

it('reads the length of audio and how loud it gets along the way, without making copies', function (string $name, array $arguments, string $mimeType): void {
    // A quiet first second, then loud.
    $file = generatePreview(storedFile(Transfer::factory()->create(), $name, media($name, ['-f', 'lavfi', '-i', 'sine=frequency=440:duration=3', '-af', "volume='if(lt(t,1),0.01,1)':eval=frame", ...$arguments])));

    expect($file->preview_kind)->toBe('audio')
        ->and($file->preview_status)->toBe('ready')
        ->and($file->mime_type)->toBe($mimeType)
        ->and($file->duration)->toEqualWithDelta(3, 0.1)
        ->and($file->waveform)->toHaveCount(GenerateFilePreview::WAVEFORM_LEVELS)
        ->and(max($file->waveform))->toEqual(1)
        ->and($file->waveform[2])->toBeLessThan(0.2)
        ->and($file->waveform[60])->toBeGreaterThan(0.9)
        ->and(Storage::disk('local')->allFiles($file->previewDirectory()))->toBe([]);
})->with([
    'WAV' => ['Intervista.wav', [], 'audio/x-wav'],
    'MP3' => ['Intervista.mp3', ['-c:a', 'libmp3lame'], 'audio/mpeg'],
    'MP4 with only sound' => ['Intervista.mp4', ['-c:a', 'aac'], 'video/mp4'],
])->skip(withoutFfmpeg(...), 'ffmpeg reads video and audio; it is not installed here.');

it('still plays video and audio from the original when ffmpeg can’t start', function (): void {
    Process::fake(['*' => Process::result(errorOutput: 'ffprobe: error while loading shared libraries: libxml2.so.2', exitCode: 127)]);

    $file = generatePreview(storedFile(Transfer::factory()->create(), 'Reel.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64)));

    expect($file->preview_kind)->toBe('video')
        ->and($file->preview_status)->toBe('ready')
        ->and($file->duration)->toBeNull();
    Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'ffprobe');
});

it('never shows other files in the browser, whatever their name says', function (string $name, string $bytes): void {
    $transfer = Transfer::factory()->create();
    $file = generatePreview(storedFile($transfer, $name, $bytes));

    expect($file->preview_kind)->toBeNull()->and($file->preview_status)->toBe('none');
    $this->postJson(route('shared.files.preview', [$transfer->token, $file]))->assertNotFound();
    $media = URL::temporarySignedRoute('shared.files.media', now()->addMinute(), ['transfer' => $transfer->token, 'file' => $file->id, 'variant' => 'original']);
    $this->get($media)->assertNotFound();
})->with([
    'html' => ['photo.jpg', '<html><body><script>alert(1)</script></body></html>'],
    'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'broken image' => ['Stand_002.jpg', "\xFF\xD8\xFF\xE0".str_repeat('x', 200)],
    'broken video' => ['Reel.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64)],
    'RAW without a JPEG inside' => ['DSC_0001.NEF', "II*\x00".str_repeat('x', 200)],
]);

it('shows camera RAW files through the biggest JPEG inside them, turned the way the camera was held', function (): void {
    $raw = new Imagick;
    $raw->newImage(16, 16, 'black');
    $raw->setImageOrientation(Imagick::ORIENTATION_LEFTBOTTOM);
    $raw->setImageFormat('tiff');
    // Sensor data is stored as lossless JPEG frames, bigger than any picture: those must be skipped.
    $sensor = "\xFF\xD8\xFF\xC3\x00\x0B\x08".pack('nn', 9000, 9000)."\x01\x01\x11\x00";

    $file = generatePreview(storedFile(Transfer::factory()->create(), 'DSC04188.ARW', $raw->getImageBlob().jpeg(160, 120).$sensor.jpeg(800, 600)));

    expect($file->preview_kind)->toBe('image')->and($file->preview_status)->toBe('ready');
    $copy = new Imagick;
    $copy->readImageBlob(Storage::disk('local')->get($file->previewPath('preview')));

    expect([$copy->getImageWidth(), $copy->getImageHeight()])->toBe([600, 800]);
});

it('renders the first page of a PDF and counts its pages', function (): void {
    $pdf = new Imagick;
    $pdf->newImage(200, 300, 'white');
    $pdf->setImageFormat('pdf');

    $page = clone $pdf;
    $pdf->addImage($page);
    $file = generatePreview(storedFile(Transfer::factory()->create(), 'Brochure.pdf', $pdf->getImagesBlob()));

    expect($file->preview_kind)->toBe('pdf')->and($file->page_count)->toBe(2);
    Storage::disk('local')->assertExists($file->previewPath('thumbnail'));
})->skip(fn (): bool => ! is_executable((string) exec('command -v gs')), 'Ghostscript renders PDFs; it is not installed here.');

it('counts opening a preview apart from downloads and emails nobody', function (): void {
    Notification::fake();
    $transfer = Transfer::factory()->create();
    $transfer->user->settings->update(['notify_transfer_downloaded' => true]);

    $file = generatePreview(storedFile($transfer, 'Stand_001.jpg', jpeg(800, 600)));

    $url = $this->postJson(route('shared.files.preview', [$transfer->token, $file]))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('url');
    $this->get($url)->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Disposition', 'inline; filename=Stand_001.jpg');
    expect($this->get($url)->headers->get('Content-Security-Policy'))->toStartWith('sandbox');

    expect($file->refresh()->preview_count)->toBe(1)
        ->and($transfer->refresh()->preview_count)->toBe(1)
        ->and($transfer->last_previewed_at)->not->toBeNull()
        ->and($transfer->download_count)->toBe(0)
        ->and($transfer->first_downloaded_at)->toBeNull();
    Notification::assertNothingSent();
});

it('streams video originals inline with their own type and frame, and PDFs without a sandbox', function (): void {
    $transfer = Transfer::factory()->create();
    $video = TransferFile::factory()->for($transfer)->create(['preview_kind' => 'video', 'preview_status' => 'ready', 'mime_type' => 'video/mp4']);
    Storage::disk('local')->put($video->path, 'mp4');
    Storage::disk('local')->put($video->previewPath('preview'), 'webp');
    $pdf = TransferFile::factory()->for($transfer)->create(['preview_kind' => 'pdf', 'preview_status' => 'ready', 'mime_type' => 'application/pdf']);
    Storage::disk('local')->put($pdf->path, '%PDF-1.4');

    $video = $this->postJson(route('shared.files.preview', [$transfer->token, $video]))->assertOk();
    $this->get($video->json('poster'))->assertOk()->assertHeader('Content-Type', 'image/webp');
    $response = $this->get($video->json('url'))->assertOk()->assertHeader('Content-Type', 'video/mp4');
    expect($response->headers->get('Content-Security-Policy'))->toStartWith('sandbox');

    $pdfUrl = $this->postJson(route('shared.files.preview', [$transfer->token, $pdf]))->assertOk()->json('url');
    $response = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->has('Content-Security-Policy'))->toBeFalse();
});

it('asks for the same access as a download', function (): void {
    $members = Transfer::factory()->membersOnly()->create();
    $locked = Transfer::factory()->create(['password_hash' => Hash::make('Transfer123')]);
    $revoked = Transfer::factory()->create();

    foreach ([$members, $locked, $revoked] as $transfer) {
        $file = TransferFile::factory()->for($transfer)->create(['preview_kind' => 'image', 'preview_status' => 'ready']);
        $media[] = URL::temporarySignedRoute('shared.files.media', now()->addMinute(), ['transfer' => $transfer->token, 'file' => $file->id, 'variant' => 'thumbnail']);
        $previews[] = route('shared.files.preview', [$transfer->token, $file]);
    }

    $revoked->update(['revoked_at' => now()]);

    $this->postJson($previews[0])->assertForbidden();
    $this->postJson($previews[1])->assertForbidden();
    $this->postJson($previews[2])->assertStatus(410);
    $this->get($media[1])->assertForbidden();
    $this->get($media[2])->assertStatus(410);
    expect(TransferFile::query()->sum('preview_count'))->toBe(0);
});

it('gives the share page each file’s preview and the owner its counts', function (): void {
    $transfer = Transfer::factory()->create();
    $photo = generatePreview(storedFile($transfer, 'Stand_001.jpg', jpeg(800, 600)));
    storedFile($transfer, 'Stand_002.jpg', jpeg(800, 600));
    $this->postJson(route('shared.files.preview', [$transfer->token, $photo]))->assertOk();

    $this->get(route('shared.show', $transfer->token))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->where('transfer.files.0.preview.kind', 'image')
        ->where('transfer.files.0.preview.pending', false)
        ->where('transfer.files.0.preview.thumbnail_url', fn (string $url): bool => str_contains($url, '/media/thumbnail'))
        ->where('transfer.files.1.preview.kind', null)
        ->where('transfer.files.1.preview.pending', true)
        ->missing('transfer.preview_count'));

    $this->actingAs($transfer->user)->get(route('transfers.show', $transfer))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->where('transfer.preview_count', 1)
        ->where('transfer.files.0.preview_count', 1)
        ->where('previews.'.$photo->id.'.kind', 'image'));
});

it('gives the share page the length of video and audio, a video’s frame and the levels audio draws', function (): void {
    $transfer = Transfer::factory()->create();
    TransferFile::factory()->for($transfer)->create(['position' => 0, 'mime_type' => 'video/mp4', 'preview_kind' => 'video', 'preview_status' => 'ready', 'duration' => 12.5]);
    TransferFile::factory()->for($transfer)->create(['position' => 1, 'mime_type' => 'audio/mpeg', 'preview_kind' => 'audio', 'preview_status' => 'ready', 'duration' => 30, 'waveform' => [0.5, 1]]);

    $this->get(route('shared.show', $transfer->token))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->where('transfer.files.0.preview.kind', 'video')
        ->where('transfer.files.0.preview.duration', 12.5)
        ->where('transfer.files.0.preview.waveform', null)
        ->where('transfer.files.0.preview.thumbnail_url', fn (string $url): bool => str_contains($url, '/media/thumbnail'))
        ->where('transfer.files.1.preview.kind', 'audio')
        ->where('transfer.files.1.preview.duration', fn (float|int $seconds): bool => $seconds === 30)
        ->where('transfer.files.1.preview.waveform', fn (Collection $levels): bool => $levels->all() === [0.5, 1])
        ->where('transfer.files.1.preview.thumbnail_url', null));
});

it('queues new previews for video and audio sent before ffmpeg read them', function (): void {
    Queue::fake([GenerateFilePreview::class]);
    $transfer = Transfer::factory()->create();
    $video = TransferFile::factory()->for($transfer)->create(['mime_type' => 'video/mp4', 'preview_kind' => 'video', 'preview_status' => 'ready']);
    $matroska = TransferFile::factory()->for($transfer)->create(['mime_type' => 'video/x-matroska', 'preview_kind' => null, 'preview_status' => 'none']);
    $photo = TransferFile::factory()->for($transfer)->create(['mime_type' => 'image/jpeg', 'preview_kind' => 'image', 'preview_status' => 'ready']);
    TransferFile::factory()->for(Transfer::factory()->create(['purged_at' => now()]))->create(['mime_type' => 'audio/mpeg', 'preview_kind' => 'audio', 'preview_status' => 'ready']);

    $this->artisan('filemax:regenerate-media-previews')->expectsOutputToContain('Queued new previews for 2 video and audio files.')->assertSuccessful();

    Queue::assertPushed(GenerateFilePreview::class, 2);
    Queue::assertPushed(GenerateFilePreview::class, fn (GenerateFilePreview $job): bool => in_array($job->fileId, [$video->id, $matroska->id], true));
    expect($video->refresh()->preview_status)->toBeNull()
        ->and($matroska->refresh()->preview_status)->toBeNull()
        ->and($photo->refresh()->preview_status)->toBe('ready');
});

it('makes previews of files sent before previews existed once every migration has run', function (): void {
    $file = storedFile(Transfer::factory()->create(), 'Stand_001.jpg', jpeg(800, 600));
    $this->artisan('migrate:rollback', ['--step' => 10])->assertSuccessful();

    $this->artisan('migrate')->assertSuccessful();

    expect($file->refresh()->preview_kind)->toBe('image')->and($file->preview_status)->toBe('ready');
});

it('makes previews once each file finishes uploading', function (): void {
    Queue::fake([GenerateFilePreview::class]);
    $transfer = Transfer::factory()->uploading()->create();
    $file = TransferFile::factory()->for($transfer)->create(['status' => 'uploading', 'size' => 5]);
    Storage::disk('local')->put('uploads/'.$transfer->id.'/'.$file->id.'/1', 'hello');

    $this->actingAs($transfer->user)->postJson(route('transfers.uploads.complete', [$transfer, $file]))->assertOk();

    Queue::assertPushed(GenerateFilePreview::class, fn (GenerateFilePreview $job): bool => $job->fileId === $file->id);
});

it('deletes previews with the transfer', function (): void {
    $transfer = Transfer::factory()->create();
    $file = generatePreview(storedFile($transfer, 'Stand_001.jpg', jpeg(800, 600)));
    $transfer->update(['revoked_at' => now()]);

    new PurgeTransfer($transfer->id)->handle(resolve(TransferStorage::class));

    Storage::disk('local')->assertMissing($file->previewPath('thumbnail'));
});
