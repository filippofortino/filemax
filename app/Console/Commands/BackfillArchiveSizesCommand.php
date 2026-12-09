<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Transfer;
use App\Models\TransferArchive;
use App\Services\TransferStorage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Description('Record the size of zips built before Filemax kept track of it')]
#[Signature('filemax:backfill-archive-sizes')]
final class BackfillArchiveSizesCommand extends Command
{
    public function handle(TransferStorage $storage): int
    {
        $count = 0;

        foreach ([Transfer::query(), TransferArchive::query()] as $archives) {
            $archives->where('archive_status', 'ready')->whereNotNull('archive_path')->whereNull('archive_size')
                ->lazyById()->each(function (Transfer|TransferArchive $archive) use ($storage, &$count): void {
                    try {
                        $archive->forceFill(['archive_size' => $storage->disk()->size((string) $archive->archive_path)])->save();
                        $count++;
                    } catch (Throwable $throwable) {
                        // A zip deleted with its purged transfer has nothing left to measure.
                        report($throwable);
                    }
                });
        }

        $this->components->info("Recorded the size of {$count} zips.");

        return self::SUCCESS;
    }
}
