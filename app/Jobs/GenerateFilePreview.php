<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\TransferStorageException;
use App\Models\TransferFile;
use App\Services\TransferStorage;
use finfo;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Process;
use Imagick;
use ImagickException;
use Throwable;

/**
 * Sniffs a finished file's real type and stores a small thumbnail and a larger preview as WebP: of an image, a PDF's first
 * page or a frame of a video. Video and audio also get their length, audio a waveform; the browser plays the original.
 */
#[Timeout(600)]
#[Tries(3)]
#[UniqueFor(900)]
final class GenerateFilePreview implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Only these types are ever shown in the browser; the ImageMagick coder or ffmpeg demuxer is named so a file can't pick its own. */
    public const array KINDS = [
        'image/jpeg' => ['image', 'jpeg'],
        'image/png' => ['image', 'png'],
        'image/webp' => ['image', 'webp'],
        'image/gif' => ['image', 'gif'],
        'image/avif' => ['image', 'avif'],
        'image/heic' => ['image', 'heic'],
        'image/heif' => ['image', 'heic'],
        'image/tiff' => ['image', 'tiff'],
        'application/pdf' => ['pdf', 'pdf'],
        'video/mp4' => ['video', 'mov'],
        'video/webm' => ['video', 'matroska'],
        'video/quicktime' => ['video', 'mov'],
        'video/x-matroska' => ['video', 'matroska'],
        'video/x-msvideo' => ['video', 'avi'],
        'audio/mpeg' => ['audio', 'mp3'],
        'audio/mp4' => ['audio', 'mov'],
        'audio/x-m4a' => ['audio', 'mov'],
        'audio/aac' => ['audio', 'aac'],
        'audio/wav' => ['audio', 'wav'],
        'audio/x-wav' => ['audio', 'wav'],
        'audio/ogg' => ['audio', 'ogg'],
        'audio/flac' => ['audio', 'flac'],
        'audio/x-flac' => ['audio', 'flac'],
    ];

    /** How many levels an audio waveform keeps: the viewer draws them all, tiles fewer. */
    public const int WAVEFORM_LEVELS = 80;

    /** Camera RAW files, recognised by name: what's rendered is only the JPEG found inside, so the name can't make the server decode anything else. */
    public const array RAW_EXTENSIONS = ['3fr', 'arw', 'cr2', 'cr3', 'crw', 'dng', 'erf', 'iiq', 'kdc', 'mef', 'mos', 'mrw', 'nef', 'nrw', 'orf', 'pef', 'raf', 'rw2', 'rwl', 'sr2', 'srf', 'srw', 'x3f'];

    /** Bigger images and PDFs would strain the worker's memory and temporary disk; they still download as usual. Video and audio are read where they're stored. */
    private const int MAX_RENDER_BYTES = 300_000_000;

    /** RAW files are read into memory whole to find their JPEG. */
    private const int MAX_RAW_BYTES = 150_000_000;

    public function __construct(public string $fileId) {}

    public function uniqueId(): string
    {
        return $this->fileId;
    }

    public function handle(TransferStorage $storage): void
    {
        $file = TransferFile::query()->with('transfer')->find($this->fileId);

        if (! $file || $file->status !== 'ready' || $file->preview_status !== null || $file->transfer->purged_at !== null) {
            return;
        }

        if (! $storage->disk()->exists($file->path)) {
            $file->update(['preview_status' => 'none']);

            return;
        }

        $mimeType = $this->sniff($storage, $file);
        [$kind, $coder] = in_array(mb_strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)), self::RAW_EXTENSIONS, true)
            ? ['image', 'raw']
            : self::KINDS[$mimeType] ?? [null, null];
        $details = ['page_count' => null, 'duration' => null, 'waveform' => null];

        try {
            if ($kind === 'video' || $kind === 'audio') {
                [$kind, $details['duration'], $details['waveform']] = $this->media($storage, $file, $kind, (string) $coder);
            } elseif ($coder !== null) {
                $details['page_count'] = $file->size <= self::MAX_RENDER_BYTES ? $this->render($storage, $file, $coder) : throw new ImagickException('Too large to render.');
            }
        } catch (ImagickException|ProcessFailedException|ProcessTimedOutException $exception) {
            report($exception);
            // What ffmpeg can't decode, a browser can't play either; but when ffmpeg itself can't start (missing, or a library it needs), the browser still plays the original.
            $kind = $exception instanceof ProcessFailedException && in_array($exception->result->exitCode(), [126, 127], true) ? $kind : null;
        }

        $file->update(['mime_type' => $mimeType, 'preview_kind' => $kind, 'preview_status' => $kind === null ? 'none' : 'ready', ...$details]);

        // shortcut: a purge that ran while this job rendered would leave the copies behind; delete them here instead of locking the transfer for the whole render.
        if ($file->transfer->refresh()->purged_at !== null) {
            $storage->disk()->deleteDirectory($file->previewDirectory());
        }
    }

    public function failed(?Throwable $exception): void
    {
        TransferFile::query()->whereKey($this->fileId)->whereNull('preview_status')->update(['preview_status' => 'none']);
    }

    private function sniff(TransferStorage $storage, TransferFile $file): string
    {
        $stream = $storage->readStream($file);

        try {
            $head = (string) fread($stream, 8192);
        } finally {
            fclose($stream);
        }

        return new finfo(FILEINFO_MIME_TYPE)->buffer($head) ?: 'application/octet-stream';
    }

    /** Writes both copies and returns the page count for a PDF. */
    private function render(TransferStorage $storage, TransferFile $file, string $coder): ?int
    {
        $source = tmpfile();
        $temporary = $source === false ? null : (stream_get_meta_data($source)['uri'] ?? null);
        throw_unless(is_resource($source) && is_string($temporary), TransferStorageException::class, 'Not enough temporary storage to render a preview.');

        try {
            $stream = $storage->readStream($file);

            try {
                throw_if(stream_copy_to_stream($stream, $source) !== $file->size, TransferStorageException::class, 'Could not read the whole file for its preview.');
                fflush($source);
            } finally {
                fclose($stream);
            }

            $path = $coder.':'.$temporary;
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 268435456);
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 536870912);

            $image = new Imagick;
            $jpeg = $coder === 'raw' ? $this->embeddedJpeg($temporary, $file->size) : null;
            $dimensions = $coder === 'jpeg' ? @getimagesize($temporary) : ($jpeg === null ? false : @getimagesizefromstring($jpeg));

            if ($coder === 'pdf') {
                $image->setResolution(144, 144);
            } elseif (is_array($dimensions) && max($dimensions[0], $dimensions[1]) > 2048) {
                // Decodes big JPEGs at a half, quarter or eighth of their size, never below the preview's; the hint would scale smaller ones up.
                $image->setOption('jpeg:size', '2048x2048');
            }

            if ($jpeg !== null) {
                $image->setFormat('jpeg');
                $image->readImageBlob($jpeg);

                // The JPEG inside often leaves the rotation to the RAW file around it.
                $exif = $image->getImageOrientation() === Imagick::ORIENTATION_UNDEFINED ? @exif_read_data($temporary) : false;
                if (is_array($exif) && in_array($exif['Orientation'] ?? null, [1, 2, 3, 4, 5, 6, 7, 8], true)) {
                    $image->setImageOrientation($exif['Orientation']);
                }
            } else {
                $image->readImage($path.'[0]');
            }

            if ($coder === 'pdf') {
                $image->setImageBackgroundColor('white');
                $image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            }

            $this->saveCopies($storage, $file, $image);

            if ($coder !== 'pdf') {
                return null;
            }

            $pages = new Imagick;
            $pages->pingImage($path);

            return $pages->getNumberImages();
        } finally {
            fclose($source);
        }
    }

    private function saveCopies(TransferStorage $storage, TransferFile $file, Imagick $image): void
    {
        $image->autoOrient();
        $this->convertToSrgb($image);

        // Drop EXIF (camera, GPS) and keep only the colour profile, which the browser needs to show colours right.
        $profile = $image->getImageProfiles('icc', true)['icc'] ?? null;
        $image->stripImage();
        if (is_string($profile)) {
            $image->profileImage('icc', $profile);
        }

        $image->setImageFormat('webp');
        foreach (['preview' => [2048, 82], 'thumbnail' => [640, 75]] as $variant => [$edge, $quality]) {
            if ($image->getImageWidth() > $edge || $image->getImageHeight() > $edge) {
                $image->resizeImage($edge, $edge, Imagick::FILTER_LANCZOS, 1, true);
            }

            $image->setImageCompressionQuality($quality);
            throw_unless($storage->disk()->put($file->previewPath($variant), $image->getImageBlob(), ['mimetype' => 'image/webp']), TransferStorageException::class, 'Could not save a preview.');
        }
    }

    /**
     * Reads the length, then keeps a frame of a video as its copies, or a waveform of audio. ffmpeg reads the original where
     * it's stored with range requests, so a frame costs a few megabytes, never the whole file.
     *
     * @return array{'video'|'audio', ?float, ?list<float>}
     */
    private function media(TransferStorage $storage, TransferFile $file, string $kind, string $demuxer): array
    {
        $source = $storage->isRemote() ? $storage->disk()->temporaryUrl($file->path, now()->addMinutes(15)) : $storage->disk()->path($file->path);
        // Only reading the source itself is allowed, so nothing inside a file can send ffmpeg to another address or file.
        $input = ['-protocol_whitelist', 'file,http,https,tcp,tls', '-f', $demuxer, '-i', $source];

        $probe = json_decode(Process::timeout(60)->run(['ffprobe', '-v', 'error', ...$input, '-show_entries', 'format=duration:stream=codec_type:stream_disposition=attached_pic', '-of', 'json'])->throw()->output(), true);
        $seconds = data_get($probe, 'format.duration');
        $duration = is_numeric($seconds) ? (float) $seconds : null;
        // An album cover is a video stream too, and an MP4 may hold only sound: those are audio.
        $streams = data_get($probe, 'streams');
        $hasPicture = is_array($streams) && array_any($streams, fn (mixed $stream): bool => data_get($stream, 'codec_type') === 'video' && data_get($stream, 'disposition.attached_pic') === 0);

        if ($kind === 'video' && $hasPicture) {
            $this->saveFrame($storage, $file, $input, $duration);

            return ['video', $duration, null];
        }

        return ['audio', $duration, $duration > 0 ? $this->waveform($input, $duration) : null];
    }

    /**
     * One frame from a tenth of the way in, past most fades from black, drawn at its display shape.
     * shortcut: HDR video isn't tone-mapped, so an iPhone HDR frame looks a little flat; add zscale tone mapping if people notice.
     *
     * @param  list<string>  $input
     */
    private function saveFrame(TransferStorage $storage, TransferFile $file, array $input, ?float $duration): void
    {
        $frame = tmpfile();
        $path = $frame === false ? null : (stream_get_meta_data($frame)['uri'] ?? null);
        throw_unless(is_resource($frame) && is_string($path), TransferStorageException::class, 'Not enough temporary storage to render a preview.');

        try {
            Process::timeout(120)->run([
                'ffmpeg', '-v', 'error', '-y', '-ss', (string) round(($duration ?? 0) / 10, 3), ...$input, '-frames:v', '1',
                '-vf', "scale=iw*sar:ih,setsar=1,scale=w='min(2048,iw)':h='min(2048,ih)':force_original_aspect_ratio=decrease",
                '-f', 'image2', '-c:v', 'png', $path,
            ])->throw();

            $image = new Imagick;
            $image->readImage('png:'.$path);
            $this->saveCopies($storage, $file, $image);
        } finally {
            fclose($frame);
        }
    }

    /**
     * ffmpeg decodes the whole recording once, mixed to mono at a low rate, and reports the loudness of each of the slices.
     *
     * @param  list<string>  $input
     * @return list<float>
     */
    private function waveform(array $input, float $duration): array
    {
        $slice = max(1, (int) ceil($duration * 8000 / self::WAVEFORM_LEVELS));
        $output = Process::timeout(300)->run([
            'ffmpeg', '-v', 'error', ...$input, '-vn', '-sn', '-dn', '-af',
            "aformat=sample_fmts=flt:channel_layouts=mono:sample_rates=8000,asetnsamples=n={$slice}:p=0,astats=metadata=1:reset=1:measure_perchannel=none:measure_overall=RMS_level,ametadata=mode=print:key=lavfi.astats.Overall.RMS_level:file=-",
            '-f', 'null', '-',
        ])->throw()->output();

        preg_match_all('/RMS_level=(\S+)/', $output, $matches);
        // A square-root scale, as ffmpeg's own waveform pictures offer, so quiet speech still shows; silence reads as -inf.
        $levels = array_map(fn (string $decibels): float => is_numeric($decibels) ? 10 ** ((float) $decibels / 40) : 0.0, $matches[1]);
        $loudest = max([0.0, ...$levels]) ?: 1.0;

        // The length is only an estimate for some files, such as an MP3 without a header, so a few slices more or fewer come out: each level keeps the loudest it covers.
        $count = count($levels);
        if ($count > 0 && $count !== self::WAVEFORM_LEVELS) {
            $levels = array_map(function (int $level) use ($levels, $count): float {
                $start = intdiv($level * $count, self::WAVEFORM_LEVELS);

                return max([0.0, ...array_slice($levels, $start, max(1, intdiv(($level + 1) * $count, self::WAVEFORM_LEVELS) - $start))]);
            }, range(0, self::WAVEFORM_LEVELS - 1));
        }

        return array_map(fn (float $level): float => round($level / $loudest, 2), $levels);
    }

    /**
     * No RAW decoder runs on these servers, but cameras store a JPEG of the shot inside the RAW file: this returns the biggest one.
     * shortcut: colours and crop are the camera's, not a fresh development of the sensor data; add libraw if photographers need that.
     */
    private function embeddedJpeg(string $path, int $size): string
    {
        throw_if($size > self::MAX_RAW_BYTES, ImagickException::class, 'Too large to search for a preview.');

        $bytes = (string) file_get_contents($path);
        $length = mb_strlen($bytes, '8bit');
        $word = fn (int $at): int => ord($bytes[$at]) << 8 | ord($bytes[$at + 1]);
        [$start, $largest] = [null, 0];

        // One pass over the bytes: mb_strpos rescans from the start on every call, which takes half a minute here.
        preg_match_all('/\xFF\xD8\xFF/', $bytes, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [, $offset]) {
            // Step over the header segments to the frame header, which holds the picture's size.
            for ($marker = $offset + 2; $marker + 9 <= $length && $bytes[$marker] === "\xFF"; $marker += 2 + $word($marker + 2)) {
                $type = ord($bytes[$marker + 1]);
                if ($type === 0xDA || ($type >= 0xC0 && $type <= 0xCF && ! in_array($type, [0xC4, 0xC8, 0xCC], true))) {
                    // Only baseline and progressive frames are pictures; lossless ones hold the sensor data.
                    if ($type <= 0xC2 && $word($marker + 5) * $word($marker + 7) > $largest) {
                        [$start, $largest] = [$offset, $word($marker + 5) * $word($marker + 7)];
                    }

                    break;
                }
            }
        }

        throw_if($start === null, ImagickException::class, 'No preview inside this RAW file.');

        return mb_substr($bytes, $start, null, '8bit');
    }

    /**
     * WebP can't hold CMYK, so CMYK gets ImageMagick's approximate conversion. RGB keeps its embedded profile for the browser to apply.
     * shortcut: no ICC-to-sRGB conversion, so CMYK previews' colours are approximate; convert through the file's profile if print work looks off.
     */
    private function convertToSrgb(Imagick $image): void
    {
        if ($image->getImageColorspace() !== Imagick::COLORSPACE_CMYK) {
            return;
        }

        if ($image->getImageProfiles('icc', false) !== []) {
            $image->removeImageProfile('icc');
        }

        $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
    }
}
