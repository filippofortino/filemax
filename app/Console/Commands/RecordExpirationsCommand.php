<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Services\Expirations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Records what ran out in the last two days, so a missed run catches up, but never before the log's first event. */
#[Description('Record transfers, Secrets, Drops, invites and tokens that ran out in the audit log')]
#[Signature('filemax:record-expirations')]
final class RecordExpirationsCommand extends Command
{
    public function handle(Expirations $expirations): int
    {
        $oldest = AuditEvent::query()->min('created_at');
        if ($oldest === null) {
            $this->components->info('The audit log is empty, so there is nothing to catch up on.');

            return self::SUCCESS;
        }

        $recorded = $expirations->record(now()->subDays(2)->max($oldest));
        $this->components->info("Recorded {$recorded} expirations.");

        return self::SUCCESS;
    }
}
