<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Models\Drop;
use App\Models\OrganizationInvitation;
use App\Models\PersonalAccessToken;
use App\Models\Secret;
use App\Models\Transfer;
use App\Services\Audit;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Nothing happens in a request when something runs out, so this notices it afterwards and records it at the moment it
 * happened. It looks two days back, so a missed run catches up, but never before the log's first event.
 */
#[Description('Record transfers, Secrets, Drops, invites and tokens that ran out in the audit log')]
#[Signature('filemax:record-expirations')]
final class RecordExpirationsCommand extends Command
{
    private int $recorded = 0;

    public function handle(): int
    {
        $oldest = AuditEvent::query()->min('created_at');
        if ($oldest === null) {
            $this->components->info('The audit log is empty, so there is nothing to catch up on.');

            return self::SUCCESS;
        }

        $since = now()->subDays(2)->max($oldest);

        $this->record(Transfer::query()->whereNull('drop_id')->where('status', 'ready')->whereNull('revoked_at'), 'expires_at', $since, 'transfer.expired',
            fn (Transfer $transfer): string => 'Can be extended until '.Audit::date($transfer->expires_at?->copy()->addDays(30)));
        $this->record(Secret::query()->whereNull('revoked_at')->whereColumn('view_count', '<', 'max_views'), 'expires_at', $since, 'secret.expired',
            fn (Secret $secret): string => "Opened {$secret->view_count} of ".Audit::count($secret->max_views, 'time'));
        $this->record(Drop::query()->where('personal', false)->whereNull('closed_at'), 'closes_at', $since, 'drop.closed',
            fn (Drop $drop): string => 'It reached its deadline · '.Audit::count($drop->submissions()->where('status', 'ready')->count(), 'upload').' received');
        $this->record(OrganizationInvitation::query(), 'expires_at', $since, 'invite.expired',
            fn (OrganizationInvitation $invitation): string => 'Sent '.Audit::date($invitation->created_at));
        $this->record(PersonalAccessToken::query(), 'expires_at', $since, 'token.expired',
            fn (PersonalAccessToken $token): string => $token->cli ? 'A CLI sign-in' : 'An API token');

        $this->components->info("Recorded {$this->recorded} expirations.");

        return self::SUCCESS;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): ?string  $details
     */
    private function record(Builder $query, string $column, CarbonInterface $since, string $event, callable $details): void
    {
        $query->where($column, '>', $since)->where($column, '<=', now())->chunkById(200, function (Collection $models) use ($column, $event, $details): void {
            // The latest of each: an extended transfer that ran out again gets a second line.
            $recorded = AuditEvent::query()->where('event', $event)->where('subject_type', $models->first()?->getMorphClass())
                ->whereIn('subject_id', array_map(strval(...), $models->modelKeys()))->oldest()->pluck('created_at', 'subject_id');

            foreach ($models as $model) {
                /** @var CarbonInterface $at */
                $at = $model->getAttribute($column);
                $key = $model->getKey();
                $last = is_int($key) || is_string($key) ? $recorded->get((string) $key) : null;
                if ($last instanceof CarbonInterface && $last->gte($at)) {
                    continue;
                }

                Audit::event($event)->on($model)->bySystem()->at($at)->details($details($model))->log();
                $this->recorded++;
            }
        });
    }
}
