<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\GenerateFilePreview;
use App\Models\TransferFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Description('Queue new previews for video and audio sent before Filemax read them with ffmpeg')]
#[Signature('filemax:regenerate-media-previews')]
final class RegenerateMediaPreviewsCommand extends Command
{
    public function handle(): int
    {
        $types = array_keys(array_filter(GenerateFilePreview::KINDS, fn (array $kind): bool => in_array($kind[0], ['video', 'audio'], true)));
        $count = 0;

        TransferFile::query()
            ->where('status', 'ready')
            ->where(fn (Builder $query): Builder => $query->whereIn('mime_type', $types)->orWhereIn('preview_kind', ['video', 'audio']))
            ->whereHas('transfer', fn (Builder $transfer): Builder => $transfer->whereNull('purged_at')->whereNull('revoked_at'))
            ->lazyById()
            ->each(function (TransferFile $file) use (&$count): void {
                // Tiles show "Preparing preview" until the job has run again.
                $file->update(['preview_status' => null]);
                dispatch(new GenerateFilePreview($file->id));
                $count++;
            });

        $this->components->info("Queued new previews for {$count} video and audio files.");

        return self::SUCCESS;
    }
}
