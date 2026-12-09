<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\Transfer;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;

/**
 * How many bytes an organization, or one of its members, keeps in storage: the files of every transfer and Drop upload
 * that hasn't been deleted yet, plus their finished zips. Sent transfers count for their sender, Drop uploads for the Drop's owner.
 *
 * shortcut: loads every stored transfer of the organization into memory; move the sums into grouped SQL if one holds tens of thousands.
 *
 * @phpstan-type Part array{size: int, files: int}
 * @phpstan-type Summary array{total: int, files: int, zips: int, transfers: Part, expired: Part, drops: Part, freeing: array{week: int, month: int}}
 * @phpstan-type Item array{id: string, title: string, kind: 'transfer'|'expired'|'drop', size: int, expires_at: string|null, deletes_at: string|null}
 * @phpstan-type OrganizationItem array{id: string, title: string, kind: 'transfer'|'expired'|'drop', size: int, expires_at: string|null, deletes_at: string|null, owner: string, former: bool}
 * @phpstan-type MemberItem array{id: string, title: string, kind: 'transfer'|'expired'|'drop', size: int, expires_at: string|null, deletes_at: string|null, sender_name: string|null}
 */
final class StorageUsage
{
    public const int HISTORY_DAYS = 365;

    /**
     * @return array{summary: Summary, members: list<array{id: string, name: string, avatar_url: string|null, you: bool, transfers: int, drops: int}>, former: array{count: int, transfers: int, drops: int}, largest: list<OrganizationItem>, history: list<array{date: string, transfers: int, drops: int}>}
     */
    public static function forOrganization(Organization $organization, User $viewer): array
    {
        $stored = self::stored(Transfer::query()->whereBelongsTo($organization))->get();
        $members = $organization->users()->get(['users.id', 'users.name', 'users.avatar_path']);
        $former = $stored->whereNotIn('user_id', $members->modelKeys());

        return [
            'summary' => self::summary($stored),
            'members' => array_values($members
                ->map(function (User $member) use ($stored, $viewer): array {
                    $owned = $stored->where('user_id', $member->id);

                    return [
                        'id' => $member->id,
                        'name' => $member->name,
                        'avatar_url' => $member->avatarUrl(),
                        'you' => $member->is($viewer),
                        'transfers' => self::bytes($owned->whereNull('drop_id')),
                        'drops' => self::bytes($owned->whereNotNull('drop_id')),
                    ];
                })
                ->sort(fn (array $a, array $b): int => [$b['transfers'] + $b['drops'], $a['name']] <=> [$a['transfers'] + $a['drops'], $b['name']])
                ->all()),
            'former' => [
                'count' => $former->unique('user_id')->count(),
                'transfers' => self::bytes($former->whereNull('drop_id')),
                'drops' => self::bytes($former->whereNotNull('drop_id')),
            ],
            'largest' => array_values(self::largest($stored)->map(fn (Transfer $transfer): array => [
                ...self::item($transfer),
                'owner' => $transfer->user->name,
                'former' => $members->doesntContain('id', $transfer->user_id),
            ])->all()),
            'history' => self::history($organization),
        ];
    }

    /**
     * @return array{organization: array{name: string, personal: bool}, summary: Summary, largest: list<MemberItem>, others: list<array{id: string, name: string, personal: bool, logo_url: string|null, size: int}>}
     */
    public static function forMember(Organization $organization, User $member): array
    {
        $stored = self::stored(Transfer::query()->whereBelongsTo($member)->whereBelongsTo($organization))->get();
        $others = $member->organizations()->whereKeyNot($organization->id)->orderByDesc('personal')->orderBy('name')->get();
        $elsewhere = self::stored(Transfer::query()->whereBelongsTo($member)->whereIn('organization_id', $others->modelKeys()))->get();

        return [
            'organization' => ['name' => $organization->name, 'personal' => $organization->personal],
            'summary' => self::summary($stored),
            'largest' => array_values(self::largest($stored)->map(fn (Transfer $transfer): array => [
                ...self::item($transfer),
                'sender_name' => $transfer->sender_name,
            ])->all()),
            'others' => array_values($others->map(fn (Organization $other): array => [
                'id' => $other->id,
                'name' => $other->name,
                'personal' => $other->personal,
                'logo_url' => $other->logoUrl(),
                'size' => self::bytes($elsewhere->where('organization_id', $other->id)),
            ])->all()),
        ];
    }

    /**
     * Transfers whose files are still kept, with what they take up. Revoked ones are already on their way out.
     *
     * @param  Builder<Transfer>  $query
     * @return Builder<Transfer>
     */
    private static function stored(Builder $query): Builder
    {
        return self::withSizes($query->where('status', 'ready')->whereNull('revoked_at')->whereNull('purged_at'))->withCount('files');
    }

    /**
     * @param  Builder<Transfer>  $query
     * @return Builder<Transfer>
     */
    private static function withSizes(Builder $query): Builder
    {
        return $query->withSum('files', 'size')->withSum(['archives' => fn (Builder $archives): Builder => $archives->where('archive_status', 'ready')], 'archive_size');
    }

    /** Sums and counts from withSum() and withCount(): numeric strings on some databases, null when there's nothing to add up. */
    private static function aggregate(Transfer $transfer, string $attribute): int
    {
        $value = $transfer->getAttribute($attribute);

        return is_numeric($value) ? (int) $value : 0;
    }

    private static function zipBytes(Transfer $transfer): int
    {
        return ($transfer->archive_status === 'ready' ? (int) $transfer->archive_size : 0) + self::aggregate($transfer, 'archives_sum_archive_size');
    }

    private static function size(Transfer $transfer): int
    {
        return self::aggregate($transfer, 'files_sum_size') + self::zipBytes($transfer);
    }

    /** @param  \Illuminate\Support\Collection<int, Transfer>  $transfers */
    private static function files(\Illuminate\Support\Collection $transfers): int
    {
        return (int) $transfers->sum(fn (Transfer $transfer): int => self::aggregate($transfer, 'files_count'));
    }

    /** @param  \Illuminate\Support\Collection<int, Transfer>  $transfers */
    private static function bytes(\Illuminate\Support\Collection $transfers): int
    {
        return (int) $transfers->sum(fn (Transfer $transfer): int => self::size($transfer));
    }

    /** Received files go when their keep period ends; sent transfers stay 30 more days so they can be extended. */
    private static function deletesAt(Transfer $transfer): ?CarbonInterface
    {
        return $transfer->drop_id === null ? $transfer->expires_at?->copy()->addDays(30) : $transfer->expires_at;
    }

    /** @return 'transfer'|'expired'|'drop' */
    private static function kind(Transfer $transfer): string
    {
        return match (true) {
            $transfer->drop_id !== null => 'drop',
            $transfer->expires_at?->isFuture() === true => 'transfer',
            default => 'expired',
        };
    }

    /**
     * @param  Collection<int, Transfer>  $stored
     * @return Summary
     */
    private static function summary(Collection $stored): array
    {
        $part = fn (string $kind): array => [
            'size' => self::bytes($stored->filter(fn (Transfer $transfer): bool => self::kind($transfer) === $kind)),
            'files' => self::files($stored->filter(fn (Transfer $transfer): bool => self::kind($transfer) === $kind)),
        ];
        $deletedBy = fn (CarbonInterface $moment): int => self::bytes($stored->filter(fn (Transfer $transfer): bool => self::deletesAt($transfer)?->lte($moment) === true));

        return [
            'total' => self::bytes($stored),
            'files' => self::files($stored),
            'zips' => (int) $stored->sum(fn (Transfer $transfer): int => self::zipBytes($transfer)),
            'transfers' => $part('transfer'),
            'expired' => $part('expired'),
            'drops' => $part('drop'),
            'freeing' => ['week' => $deletedBy(now()->addDays(7)), 'month' => $deletedBy(now()->addDays(30))],
        ];
    }

    /**
     * @param  Collection<int, Transfer>  $stored
     * @return Collection<int, Transfer>
     */
    private static function largest(Collection $stored): Collection
    {
        return $stored->sortByDesc(fn (Transfer $transfer): int => self::size($transfer))->take(10)->values()->load(['files', 'user:id,name']);
    }

    /** @return Item */
    private static function item(Transfer $transfer): array
    {
        return [
            'id' => $transfer->id,
            'title' => $transfer->displayTitle(),
            'kind' => self::kind($transfer),
            'size' => self::size($transfer),
            'expires_at' => $transfer->expires_at?->toIso8601String(),
            'deletes_at' => self::deletesAt($transfer)?->toIso8601String(),
        ];
    }

    /**
     * Bytes kept at the end of each day, rebuilt from when each transfer was created and deleted, so it needs no snapshots.
     * shortcut: a zip counts from the day its transfer was created, not the day it was built, and zips of transfers deleted since
     * don't show in past days; record when each zip is built and keep its size on purge if the history must be exact.
     *
     * @return list<array{date: string, transfers: int, drops: int}>
     */
    private static function history(Organization $organization): array
    {
        $timezone = Config::string('filemax.timezone');
        $first = today($timezone)->subDays(self::HISTORY_DAYS - 1);
        $day = fn (CarbonInterface $moment): int => (int) round($first->diffInDays($moment->copy()->setTimezone($timezone)->startOfDay()));
        $change = ['transfers' => array_fill(0, self::HISTORY_DAYS + 1, 0), 'drops' => array_fill(0, self::HISTORY_DAYS + 1, 0)];

        $transfers = self::withSizes(Transfer::query()->whereBelongsTo($organization)->where('status', 'ready')
            ->where(fn (Builder $query): Builder => $query->whereNull('purged_at')->orWhere('purged_at', '>=', $first->copy()->utc())))
            ->get(['id', 'drop_id', 'created_at', 'revoked_at', 'purged_at', 'archive_status', 'archive_size']);

        foreach ($transfers as $transfer) {
            // Revoked files are on their way out, as in the summary, even before the purge gets to them.
            $ended = $transfer->revoked_at ?? $transfer->purged_at;
            $from = max(0, $day($transfer->created_at));
            $until = $ended === null ? self::HISTORY_DAYS : min(self::HISTORY_DAYS, $day($ended));

            if ($until > $from) {
                $kind = $transfer->drop_id === null ? 'transfers' : 'drops';
                $change[$kind][$from] += self::size($transfer);
                $change[$kind][$until] -= self::size($transfer);
            }
        }

        $points = [];
        $kept = ['transfers' => 0, 'drops' => 0];

        for ($index = 0; $index < self::HISTORY_DAYS; $index++) {
            $kept['transfers'] += $change['transfers'][$index];
            $kept['drops'] += $change['drops'][$index];
            $points[] = ['date' => $first->copy()->addDays($index)->toDateString(), ...$kept];
        }

        return $points;
    }
}
