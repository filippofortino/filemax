<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schedule;

Schedule::command('filemax:cleanup')->daily()->withoutOverlapping();
Schedule::command('filemax:send-expiry-reminders')->everyThreeHours()->withoutOverlapping();
Schedule::command('filemax:purge-secrets')->daily()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=168')->daily()->withoutOverlapping();
Schedule::command('filemax:send-drop-link-summaries')->dailyAt('18:00')->timezone(Config::string('filemax.timezone'))->withoutOverlapping();
Schedule::command('filemax:record-expirations')->hourly()->withoutOverlapping();
Schedule::command('activitylog:clean --force')->daily()->withoutOverlapping();
Schedule::command('filemax:forget-audit-network-details')->daily()->withoutOverlapping();
