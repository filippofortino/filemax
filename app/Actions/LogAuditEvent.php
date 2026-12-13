<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Actions\LogActivityAction;

/**
 * Saves an audit event with its sentence as written. Sentences hold names people chose, so Spatie's placeholders such
 * as ":causer.password" must stay plain text rather than be filled in from the models.
 */
final class LogAuditEvent extends LogActivityAction
{
    public function resolveDescription(Model $activity, string $description): string
    {
        return $description;
    }
}
