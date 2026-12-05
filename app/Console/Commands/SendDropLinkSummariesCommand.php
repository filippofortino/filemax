<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Drop;
use App\Notifications\DropLinkSummary;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;

#[Description('Email Drop link owners a summary of the last 24 hours of uploads')]
#[Signature('filemax:send-drop-link-summaries')]
final class SendDropLinkSummariesCommand extends Command
{
    public function handle(): int
    {
        $count = 0;
        $sixPm = now(Config::string('filemax.timezone'))->setTime(18, 0);
        $until = $sixPm->copy()->utc();
        $since = $sixPm->copy()->subDay()->utc();

        Drop::query()->with('user.settings')
            ->where('personal', true)->whereNull('closed_at')->where('notify_each_upload', false)
            ->whereDoesntHave('user.settings', fn (Builder $settings) => $settings->where('notify_drop_received', false))
            ->lazyById()->each(function (Drop $link) use ($since, $until, &$count): void {
                $transfers = $link->submissions()->with('files')
                    ->where('status', 'ready')->whereNull('revoked_at')->where('received_at', '>=', $since)->where('received_at', '<', $until)
                    ->oldest('received_at')->get();

                if ($transfers->isNotEmpty()) {
                    $link->user->notify(new DropLinkSummary($link, $transfers));
                    $count++;
                }
            });

        $this->components->info("Sent {$count} Drop link summaries.");

        return self::SUCCESS;
    }
}
