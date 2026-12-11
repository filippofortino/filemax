<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Blank the IP address and device of audit log events older than 90 days')]
#[Signature('filemax:forget-audit-network-details')]
final class ForgetAuditNetworkDetailsCommand extends Command
{
    public function handle(): int
    {
        $count = AuditEvent::query()
            ->where('created_at', '<=', now()->subDays(90))
            ->where(fn ($query) => $query->whereNotNull('ip_address')->orWhereNotNull('device'))
            ->update(['ip_address' => null, 'device' => null]);

        $this->components->info("Forgot the network details of {$count} events.");

        return self::SUCCESS;
    }
}
