<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Transfer;
use App\Models\User;
use App\Notifications\TransferShared;
use App\Services\Audit;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class SendTransfer
{
    /** Emails sent from the app's own domain, so each person has an hourly budget against misuse as a spam relay. */
    public const int EMAILS_PER_HOUR = 50;

    /**
     * Emails the transfer to each address. Sending to an address again resends its email with the same personal link.
     *
     * @param  list<string>  $emails
     */
    public function handle(User $sender, Transfer $transfer, array $emails): void
    {
        abort_unless($transfer->isAvailable(), 410);
        $budget = 'transfer-mail:'.$sender->id;
        // Reserve first, then check: the increment is atomic, so two requests at once can't both slip under the budget.
        if (RateLimiter::increment($budget, 3600, count($emails)) > self::EMAILS_PER_HOUR) {
            RateLimiter::decrement($budget, 3600, count($emails));

            throw ValidationException::withMessages(['emails' => __('You’ve sent a lot of emails in the last hour. Try again later, or copy the link instead.')]);
        }

        // People with an account read it in their language; everyone else in the sender's.
        /** @var array<string, string|null> $locales */
        $locales = User::query()->whereIn('email', $emails)->pluck('locale', 'email')->all();
        foreach ($emails as $email) {
            $recipient = $transfer->recipients()->updateOrCreate(['email' => $email], ['sent_at' => now()]);
            Notification::route('mail', $email)->notify(new TransferShared($recipient->setRelation('transfer', $transfer))
                ->locale($locales[$email] ?? $sender->locale ?? app()->getLocale()));
        }

        Audit::event('transfer.emailed')->on($transfer)->by($sender)->details('To '.implode(', ', $emails))->log();
    }
}
