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
        $failed = 0;

        foreach ([Transfer::query(), TransferArchive::query()] as $archives) {
            $archives->where('archive_status', 'ready')->whereNotNull('archive_path')->whereNull('archive_size')
                ->lazyById()->each(function (Transfer|TransferArchive $archive) use ($storage, &$count, &$failed): void {
                    try {
                        $archive->forceFill(['archive_size' => $storage->disk()->size((string) $archive->archive_path)])->save();
                        $count++;
                    } catch (Throwable $throwable) {
                        // Purging clears the path, so a ready zip that can't be measured is worth a look; a rerun retries only these.
                        report($throwable);
                        $failed++;
                    }
                });
        }

        $this->components->info("Recorded the size of {$count} zips.");

        if ($failed > 0) {
            $this->components->error("Could not measure {$failed} zips. They're in the error log, and they count as 0 until a rerun measures them.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
