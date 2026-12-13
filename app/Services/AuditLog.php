<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Inertia\ScrollMetadata;
use Inertia\ScrollProp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reads the audit log for the organization page, Settings › Activity and their CSV exports: the filters in the URL,
 * the query they make, and how one event is shown.
 */
final class AuditLog
{
    /** @var array<int, string> Days back => label. */
    public const array PERIODS = ['1' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last year'];

    /** @var array<string, string> */
    private const array VIA = [
        'web' => 'Web', 'cli' => 'CLI', 'api' => 'API', 'link' => 'Public link', 'email' => 'Email link',
        'secret' => 'Secret link', 'drop' => 'Drop page', 'system' => 'Automatic',
    ];

    /**
     * The filters in the URL. Anything unknown falls back to its default, so an old or edited link still opens.
     *
     * @return array{q: string, person: string, period: string, from: ?string, to: ?string, category: string, subject: ?string, mode: 'mine'|'things', where: string}
     */
    public static function filters(Request $request): array
    {
        $string = fn (string $key, string $default = ''): string => is_string($value = $request->query($key)) ? Str::limit(mb_trim($value), 200, '') : $default;
        $day = fn (string $key): ?string => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $string($key), $date) === 1
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]) ? $date[0] : null;
        $period = $string('period', '30');
        $from = $day('from');
        $to = $day('to');
        $custom = $period === 'custom' && $from !== null && $to !== null && $from <= $to;

        return [
            'q' => $string('q'),
            'person' => $string('person', 'all') ?: 'all',
            'period' => $custom || isset(self::PERIODS[(int) $period]) && (string) (int) $period === $period ? $period : '30',
            'from' => $custom ? $from : null,
            'to' => $custom ? $to : null,
            'category' => isset(Audit::CATEGORIES[$string('category')]) ? $string('category') : 'all',
            'subject' => $string('subject') ?: null,
            'mode' => $string('mode') === 'things' ? 'things' : 'mine',
            'where' => $string('where', 'all') ?: 'all',
        ];
    }

    /**
     * @param  Builder<AuditEvent>  $query
     * @param  array{q: string, person: string, period: string, from: ?string, to: ?string, category: string, subject: ?string, mode: string, where: string}  $filters
     * @return Builder<AuditEvent>
     */
    public static function apply(Builder $query, array $filters, bool $everything = false): Builder
    {
        [$from, $to] = self::range($filters);
        $query->where('created_at', '>=', $from)->when($to, fn (Builder $query, CarbonInterface $to): Builder => $query->where('created_at', '<', $to));

        if ($everything) {
            return $query;
        }

        $search = $filters['q'];

        return $query
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->whereLike('description', "%{$search}%")->orWhereLike('subject_label', "%{$search}%")
                ->orWhereLike('actor_name', "%{$search}%")->orWhereLike('actor_email', "%{$search}%")))
            ->when($filters['category'] !== 'all', fn (Builder $query): Builder => $query->where('log_name', $filters['category']))
            ->when($filters['subject'] !== null, fn (Builder $query): Builder => $query->where('subject_id', $filters['subject']))
            ->when($filters['where'] === 'account', fn (Builder $query): Builder => $query->whereNull('organization_id'))
            ->unless(in_array($filters['where'], ['all', 'account'], true), fn (Builder $query): Builder => $query->where('organization_id', $filters['where']))
            ->when($filters['person'] !== 'all', fn (Builder $query): Builder => match ($filters['person']) {
                'guests' => $query->whereIn('actor_type', ['guest', 'anonymous']),
                'system' => $query->where('actor_type', 'system'),
                default => $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $filters['person']),
            });
    }

    /**
     * Newest first. The id breaks ties, so the cursor never skips or repeats an event.
     *
     * @param  Builder<AuditEvent>  $query
     * @return Builder<AuditEvent>
     */
    public static function newestFirst(Builder $query): Builder
    {
        return $query->with(['causer', 'organization:id,name,personal', 'owner:id,name'])->latest()->orderByDesc('id');
    }

    /**
     * One page of events for Inertia's infinite scroll, newest first. The cursor is read from the models before they
     * become arrays, since it needs their columns.
     *
     * @param  Builder<AuditEvent>  $events
     * @param  Closure(AuditEvent, Collection<array-key, mixed>): array<string, mixed>  $present  Given the organization's member ids, when there is one.
     * @return ScrollProp<array{data: list<array<string, mixed>>}>
     */
    public static function scroll(Builder $events, Closure $present, ?Organization $organization = null): ScrollProp
    {
        $page = self::newestFirst($events)->cursorPaginate(50);
        $metadata = ScrollMetadata::fromPaginator($page);
        $members = $organization?->users()->pluck('users.id') ?? new Collection;

        return new ScrollProp(['data' => array_values($page->getCollection()->map(fn (AuditEvent $event): array => $present($event, $members))->all())], metadata: $metadata);
    }

    /**
     * The period as a start and an end, days counted in the log's time zone.
     *
     * @param  array{period: string, from: ?string, to: ?string, ...}  $filters
     * @return array{0: CarbonInterface, 1: ?CarbonInterface}
     */
    public static function range(array $filters): array
    {
        $timezone = Config::string('filemax.timezone');

        return match (true) {
            $filters['period'] === 'custom' && $filters['from'] !== null && $filters['to'] !== null => [
                CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc(),
                CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc(),
            ],
            $filters['period'] === '1' => [CarbonImmutable::now($timezone)->startOfDay()->utc(), null],
            default => [CarbonImmutable::now()->subDays((int) $filters['period']), null],
        };
    }

    /**
     * The period as the end of a sentence: "today", "the last 30 days", "1 Dec to 11 Dec".
     *
     * @param  array{period: string, from: ?string, to: ?string, ...}  $filters
     */
    public static function periodLabel(array $filters): string
    {
        if ($filters['period'] === 'custom' && $filters['from'] !== null && $filters['to'] !== null) {
            return Audit::date(CarbonImmutable::parse($filters['from'])).' to '.Audit::date(CarbonImmutable::parse($filters['to']));
        }

        return $filters['period'] === '1' ? 'today' : 'the '.mb_lcfirst(self::PERIODS[(int) $filters['period']] ?? self::PERIODS[30]);
    }

    /**
     * Who to filter by on the organization page: current members, then former ones who are still in the log.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function people(Organization $organization, User $viewer): array
    {
        $members = $organization->users()->orderBy('name')->get(['users.id', 'users.name']);
        $former = AuditEvent::query()->where('organization_id', $organization->id)->where('actor_type', 'user')
            ->whereNotIn('causer_id', $members->modelKeys())->whereNotNull('causer_id')
            ->groupBy('causer_id')->selectRaw('causer_id, max(actor_name) as actor_name')->orderBy('actor_name')->get();

        return [
            ...$members->map(fn (User $member): array => ['id' => $member->id, 'name' => $member->is($viewer) ? "{$member->name} (you)" : $member->name])->all(),
            ...$former->map(fn (AuditEvent $event): array => ['id' => (string) $event->causer_id, 'name' => "{$event->actor_name} (former member)"])->all(),
        ];
    }

    /**
     * One event as the page shows it: the sentence split around the bold item, who did it and through what, and
     * everything the details dialog lists.
     *
     * @param  Collection<array-key, mixed>|null  $memberIds  The organization's members, to mark former ones. Null on Settings › Activity.
     * @return array<string, mixed>
     */
    public static function present(AuditEvent $event, User $viewer, ?Collection $memberIds = null): array
    {
        $label = $event->subject_label;
        $position = $label === null || $label === '' ? false : mb_strpos($event->description, $label);
        $changes = self::changes($event);
        $details = $event->properties?->get('details');
        $causer = $event->causer;
        $you = $event->actor_type === 'user' && $event->causer_id === $viewer->id;
        $former = $memberIds instanceof Collection && $event->actor_type === 'user' && $memberIds->doesntContain($event->causer_id);

        return [
            'id' => $event->id,
            'event' => $event->event,
            'category' => $event->log_name,
            'category_label' => Audit::CATEGORIES[$event->log_name] ?? $event->log_name,
            'at' => $event->created_at->toIso8601String(),
            'before' => $position === false ? $event->description : mb_substr($event->description, 0, $position),
            'item' => $position === false ? null : $label,
            'after' => $position === false ? '' : mb_substr($event->description, $position + mb_strlen((string) $label)),
            'flagged' => isset(Audit::EVENTS[$event->event][2]),
            'details' => is_array($details) ? array_values(array_filter($details, is_string(...))) : [],
            'owner' => $event->owner_id !== null && $event->owner_id !== $event->causer_id ? $event->owner?->name : null,
            'changes' => $changes,
            'actor' => [
                'type' => $event->actor_type,
                'id' => $event->actor_type === 'user' ? $event->causer_id : null,
                'name' => match ($event->actor_type) {
                    'user', 'guest' => $event->actor_name ?? $event->actor_email ?? 'Someone',
                    'anonymous' => 'Someone with the link',
                    'system' => 'Filemax',
                },
                'email' => $event->actor_email,
                'role' => $event->actor_role === null ? null : ucfirst($event->actor_role),
                'avatar_url' => $causer instanceof User ? $causer->avatarUrl() : null,
                'you' => $you,
                'former' => $former,
            ],
            'via' => self::VIA[$event->via],
            'token_name' => $event->token_name,
            'ip_address' => $event->ip_address,
            'device' => $event->device,
            'organization' => $event->organization === null ? null : [
                'id' => $event->organization->id,
                'name' => $event->organization->personal ? 'Personal' : $event->organization->name,
            ],
            'subject_id' => $event->subject_id,
        ];
    }

    /**
     * One CSV row, in the columns of header().
     *
     * @return list<string>
     */
    public static function row(AuditEvent $event): array
    {
        $details = $event->properties?->get('details');
        $changes = array_map(fn (array $change): string => "{$change['name']}: {$change['before']} → {$change['after']}", self::changes($event));

        return array_map(self::cell(...), [
            $event->created_at->timezone(Config::string('filemax.timezone'))->format('Y-m-d H:i:s'),
            match ($event->actor_type) {
                'user', 'guest' => (string) ($event->actor_name ?? $event->actor_email),
                'anonymous' => 'Someone with the link',
                'system' => 'Filemax',
            },
            (string) $event->actor_email,
            $event->actor_role === null ? '' : ucfirst($event->actor_role),
            $event->description,
            (string) $event->subject_label,
            implode(' · ', [...(is_array($details) ? array_filter($details, is_string(...)) : []), ...$changes]),
            $event->organization === null ? 'Your account' : ($event->organization->personal ? 'Personal' : $event->organization->name),
            implode(' · ', array_filter([self::VIA[$event->via], $event->token_name])),
            (string) $event->ip_address,
            (string) $event->device,
            $event->id,
        ]);
    }

    /**
     * Streams the events as a CSV file, newest first, without holding them all in memory.
     *
     * @param  Builder<AuditEvent>  $events
     */
    public static function download(Builder $events, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($events): void {
            $file = fopen('php://output', 'w');
            if ($file === false) {
                return;
            }

            // The byte-order mark tells Excel the file is UTF-8, so accents and arrows survive.
            fwrite($file, "\u{FEFF}");
            fputcsv($file, self::header(), escape: '');
            foreach ($events->with('organization:id,name,personal')->lazyByIdDesc(500) as $event) {
                fputcsv($file, self::row($event), escape: '');
            }

            fclose($file);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return list<string> */
    public static function header(): array
    {
        return ['Time (Rome)', 'Person', 'Email', 'Role', 'Event', 'Item', 'Details', 'Organization', 'Via', 'IP address', 'Device', 'Event ID'];
    }

    /** @return list<array{name: string, before: string, after: string}> */
    private static function changes(AuditEvent $event): array
    {
        $old = $event->attribute_changes?->get('old');
        $new = $event->attribute_changes?->get('attributes');
        if (! is_array($old) || ! is_array($new)) {
            return [];
        }

        $changes = [];
        foreach ($new as $name => $after) {
            $before = $old[$name] ?? null;
            $changes[] = ['name' => (string) $name, 'before' => is_string($before) ? $before : '—', 'after' => is_string($after) ? $after : '—'];
        }

        return $changes;
    }

    /** A spreadsheet runs a cell that starts like a formula, so those get a leading apostrophe. */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
