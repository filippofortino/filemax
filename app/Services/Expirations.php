<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Drop;
use App\Models\OrganizationInvitation;
use App\Models\PersonalAccessToken;
use App\Models\Secret;
use App\Models\Transfer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Nothing happens in a request when something runs out, so this notices it afterwards and records it at the moment it
 * happened: hourly for everything, and just before a deadline that already passed is moved or deleted, since the next
 * hourly run could no longer see it.
 */
final class Expirations
{
    /** Records what ran out after the given time, and says how many. Given a model, only that one. */
    public function record(CarbonInterface $since, ?Model $only = null): int
    {
        return $this->each(Transfer::query()->whereNull('drop_id')->where('status', 'ready')
            // Deleting a transfer that had already run out still leaves its expiry to record.
            ->where(fn (Builder $query): Builder => $query->whereNull('revoked_at')->orWhereColumn('revoked_at', '>=', 'expires_at')),
            'expires_at', $since, $only, 'transfer.expired',
            fn (Transfer $transfer): string => 'Can be extended until '.Audit::date($transfer->expires_at?->copy()->addDays(30)))
            + $this->each(Secret::query()->whereNull('revoked_at')->whereColumn('view_count', '<', 'max_views'), 'expires_at', $since, $only, 'secret.expired',
                fn (Secret $secret): string => "Opened {$secret->view_count} of ".Audit::count($secret->max_views, 'time'))
            + $this->each(Drop::query()->where('personal', false)->whereNull('closed_at'), 'closes_at', $since, $only, 'drop.closed',
                fn (Drop $drop): string => 'It reached its deadline · '.Audit::count($drop->submissions()->where('status', 'ready')->count(), 'upload').' received')
            + $this->each(OrganizationInvitation::query(), 'expires_at', $since, $only, 'invite.expired',
                fn (OrganizationInvitation $invitation): string => 'Sent '.Audit::date($invitation->created_at))
            + $this->each(PersonalAccessToken::query(), 'expires_at', $since, $only, 'token.expired',
                fn (PersonalAccessToken $token): string => $token->cli ? 'A CLI sign-in' : 'An API token');
    }

    /** Records the model's deadline if it already passed unrecorded, before the caller moves or deletes it. */
    public function catchUp(Model $model): void
    {
        $oldest = AuditEvent::query()->min('created_at');
        if (is_string($oldest)) {
            $this->record(Date::parse($oldest), $model);
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): ?string  $details
     */
    private function each(Builder $query, string $column, CarbonInterface $since, ?Model $only, string $event, callable $details): int
    {
        if ($only instanceof Model) {
            if ($query->getModel()::class !== $only::class) {
                return 0;
            }

            $query->whereKey($only->getKey());
        }

        $count = 0;
        $query->where($column, '>', $since)->where($column, '<=', now())->chunkById(200, function (Collection $models) use ($column, $event, $details, &$count): void {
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
                $count++;
            }
        });

        return $count;
    }
}
