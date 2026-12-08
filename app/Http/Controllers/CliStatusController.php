<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/** Where the CLI sends the browser once it has its answer. */
final class CliStatusController
{
    public function __invoke(string $reason): Response
    {
        return Inertia::render('cli/status', ['reason' => $reason]);
    }
}
