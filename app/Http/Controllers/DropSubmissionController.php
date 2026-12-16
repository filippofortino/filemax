<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreDropSubmissionRequest;
use App\Http\Resources\TransferFileResource;
use App\Jobs\PurgeTransfer;
use App\Models\Drop;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Notifications\DropLinkLimitReached;
use App\Notifications\DropReceived;
use App\Services\Audit;
use App\Services\Network;
use App\Services\TransferStorage;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DropSubmissionController
{
    public function store(StoreDropSubmissionRequest $request, Drop $drop, TransferStorage $storage): JsonResponse
    {
        /** @var array{sender_name: string, message?: ?string, sender_email?: ?string, files: list<array{name: string, size: int, type?: ?string, folder?: ?string}>} $data */
        $data = $request->validated();
        $limitReached = false;
        $capDay = $drop->startOfToday();
        $transfer = DB::transaction(function () use ($drop, $data, $storage, $request, &$limitReached, &$capDay): Transfer {
            // Member removal locks the owner before closing their Drops and cancelling unfinished submissions.
            $drop->user()->sharedLock()->firstOrFail(['id']);
            // A personal Drop's daily cap is checked and filled under one exclusive lock, so concurrent senders can't slip past it.
            $drop = ($drop->personal ? Drop::query()->lockForUpdate() : Drop::query()->sharedLock())->findOrFail($drop->id);
            abort_unless($drop->isOpen(), 410, __('This Drop is closed.'));
            $senderEmail = $drop->personal ? $this->enforceDailyLimits($drop, $request) : null;
            $transfer = $drop->submissions()->create([
                'user_id' => $drop->user_id,
                'organization_id' => $drop->organization_id,
                'title' => $drop->title,
                'sender_name' => $data['sender_name'],
                'message' => $data['message'] ?? null,
                'sender_email' => $senderEmail,
                'visibility' => 'drop',
                'expires_in_days' => $drop->keep_days,
            ]);
            // The day this submission counts for, kept for the owner email: midnight may pass before it goes out.
            $capDay = $transfer->created_at->copy()->setTimezone(Config::string('filemax.timezone'))->startOfDay()->utc();
            $limitReached = $drop->personal && $drop->daily_limit !== null && $drop->submissionsToday() === $drop->daily_limit;
            if ($limitReached) {
                Audit::event('droplink.limit_reached')->on($drop)->bySystem()
                    ->details('Up to '.Audit::count((int) $drop->daily_limit, 'upload').' a day', 'New uploads wait until midnight')->log();
            }
            foreach ($data['files'] as $position => $file) {
                $transfer->files()->create([
                    'original_name' => $file['name'],
                    'folder' => TransferFile::normaliseFolder($file['folder'] ?? null),
                    'path' => 'transfers/'.$transfer->id.'/'.Str::uuid(),
                    'size' => $file['size'],
                    'position' => $position,
                    'part_size' => $storage->partSize((int) $file['size']),
                ]);
            }

            return $transfer;
        });
        $request->session()->put('drop_uploads.'.$transfer->id, true);
        if ($limitReached) {
            // The submission is committed: a failed owner email must not cost the sender its id.
            rescue(fn () => $this->notifyLimitReached($drop, $capDay));
        }

        return response()->json(['submission' => ['id' => $transfer->id, 'files' => TransferFileResource::collection($transfer->files)->resolve($request)]], 201);
    }

    /** Sends the submission to the Drop owner once every file has arrived. Safe to retry. */
    public function update(Transfer $transfer, TransferStorage $storage): JsonResponse
    {
        Gate::authorize('submit', $transfer);

        $blocked = false;
        // Blocking a sender locks the Drop, so a block lands either before this check or after the upload is received, never between.
        // Taken first, like member removal, and before any other read so a block committed while this waited is visible.
        $transfer = DB::transaction(function () use ($transfer, $storage, &$blocked): Transfer {
            $lockedDrop = $transfer->sender_email !== null ? Drop::query()->sharedLock()->find($transfer->drop_id) : null;

            return $storage->withTransferLock($transfer, function (Transfer $transfer) use ($storage, &$blocked, $lockedDrop): Transfer {
                // An upload a block landed on mid-way looks sent to its sender, like every blocked request, but never reaches the owner.
                // One the owner already received stays theirs: a retried finalize must not undo it.
                if ($transfer->status !== 'ready' && $lockedDrop?->blockedSenders()->where('email', $transfer->sender_email)->exists()) {
                    $blocked = true;
                    if ($transfer->revoked_at === null) {
                        $transfer->update(['revoked_at' => now()]);
                    }

                    return $transfer;
                }

                abort_if($transfer->revoked_at !== null || $transfer->purged_at !== null, 410, __('This upload was cancelled.'));
                if ($transfer->status === 'ready') {
                    return $transfer;
                }

                $transfer->load('files');
                if ($transfer->files->isEmpty() || $transfer->files->contains(fn (TransferFile $file): bool => $file->status !== 'ready')) {
                    throw ValidationException::withMessages(['files' => __('Upload every file, or remove the ones that failed, before sending.')]);
                }

                foreach ($transfer->files as $file) {
                    $storage->verify($file);
                }

                $transfer->update(['status' => 'ready', 'received_at' => now(), 'expires_at' => now()->addDays($transfer->expires_in_days)]);
                $drop = $transfer->drop ?? abort(404);
                // Filed where the upload is kept, even if the Drop link has moved to another organization since it started.
                Audit::event('drop.received')->on($drop)->in($transfer->organization_id)->byGuest($transfer->sender_email, $transfer->sender_name)->via('drop')
                    ->with(['files' => Audit::count($transfer->files->count(), 'file'), 'target' => $drop->personal ? 'the Drop link' : 'the Drop'])
                    ->details(Audit::bytes($transfer->files->sum(fn (TransferFile $file): int => $file->size)), 'Kept until '.Audit::date($transfer->expires_at))->log();

                $owner = $transfer->user;
                // A Drop link in daily mode sends its owner a summary instead.
                $perUpload = ! $drop->personal || $drop->notify_each_upload;
                if ($perUpload && $owner->settings->notify_drop_received) {
                    // Ten emails an hour per Drop; beyond that submissions still arrive, just quietly.
                    RateLimiter::attempt('drop-mail:'.$transfer->drop_id, 10, fn () => $owner->notify(new DropReceived($transfer)), 3600);
                }

                return $transfer;
            });
        });
        if ($blocked) {
            dispatch(new PurgeTransfer($transfer->id));
        }

        $drop = $transfer->drop ?? abort(404);

        return response()->json(['sent' => true, 'open' => $drop->isOpen(), 'closes_at' => $drop->closes_at?->toIso8601String()]);
    }

    /** Lets the uploader cancel a submission that hasn't been sent yet. */
    public function destroy(Transfer $transfer, TransferStorage $storage): JsonResponse
    {
        Gate::authorize('submit', $transfer);

        $storage->withTransferLock($transfer, function (Transfer $transfer): void {
            abort_unless($transfer->status === 'uploading', 409, __('These files were already sent.'));
            if ($transfer->revoked_at === null) {
                $transfer->update(['revoked_at' => now()]);
            }
        });
        dispatch(new PurgeTransfer($transfer->id));

        return response()->json(['cancelled' => true]);
    }

    /**
     * Rejects a Drop link submission past the link's or the sender's cap for today, and counts it against the sender.
     * Returns the verified sender email when the link asks for one.
     */
    private function enforceDailyLimits(Drop $drop, Request $request): ?string
    {
        $firstName = Str::before($drop->user->name, ' ');
        $senderEmail = null;
        if ($drop->require_email_code) {
            $verified = $request->session()->get('drop_senders.'.$drop->id);
            $senderEmail = is_string($verified) ? $verified : null;
            // The page names the address it shows; another tab confirming a different one must not send under it.
            $shown = $request->string('sender_email')->lower()->value();
            if ($senderEmail === null || $shown !== $senderEmail || $drop->blockedSenders()->where('email', $senderEmail)->exists()) {
                throw new HttpResponseException(response()->json(['message' => __('Confirm your email first.')], 403));
            }
        }

        if ($drop->daily_limit !== null && $drop->submissionsToday() >= $drop->daily_limit) {
            $this->tooMany('link_limit', __(':name has received a lot of files today, so this link is taking a break. It opens again at midnight, Rome time.', ['name' => $firstName]));
        }

        $tooManyFromSender = fn (int $limit): never => $this->tooMany('sender_limit', trans_choice('You’ve already sent :name files :count time today. You can send more tomorrow, or ask :name for a Drop just for you.|You’ve already sent :name files :count times today. You can send more tomorrow, or ask :name for a Drop just for you.', $limit, ['name' => $firstName]));
        if ($senderEmail !== null) {
            if ($drop->sender_daily_limit !== null && $drop->submissionsTodayFrom($senderEmail) >= $drop->sender_daily_limit) {
                $tooManyFromSender($drop->sender_daily_limit);
            }

            return $senderEmail;
        }

        // Without an email the sender is their network.
        $key = 'drop-sender:'.$drop->id.':'.Network::of((string) $request->ip());
        if ($drop->sender_daily_limit !== null && RateLimiter::tooManyAttempts($key, $drop->sender_daily_limit)) {
            $tooManyFromSender($drop->sender_daily_limit);
        }
        RateLimiter::hit($key, (int) max(1, ceil(now()->diffInSeconds(now(Config::string('filemax.timezone'))->addDay()->startOfDay(), true))));

        return null;
    }

    /** Emails the owner once per Rome day when the link's cap fills. */
    private function notifyLimitReached(Drop $drop, CarbonInterface $day): void
    {
        $romeDay = $day->copy()->setTimezone(Config::string('filemax.timezone'));
        $owner = $drop->user;
        if ($owner->settings->notify_drop_received && Cache::add('drop-limit-mail:'.$drop->id.':'.$romeDay->toDateString(), true, (int) max(1, ceil(now()->diffInSeconds($romeDay->copy()->addDay(), true))))) {
            $owner->notify(new DropLinkLimitReached($drop, $day));
        }
    }

    private function tooMany(string $reason, string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, 'reason' => $reason], 429));
    }
}
