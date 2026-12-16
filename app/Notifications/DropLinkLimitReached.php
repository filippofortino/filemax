<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Drop;
use App\Models\Transfer;
use App\Notifications\Concerns\FormatsTransferMail;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;

/** Tells the owner their Drop link hit its daily cap; sent at most once a day. */
final class DropLinkLimitReached extends Notification implements ShouldQueue
{
    use FormatsTransferMail;
    use Queueable;

    /** Midnight of the Rome day whose cap filled, so a late queue still describes that day. */
    public CarbonInterface $day;

    public function __construct(public Drop $link, ?CarbonInterface $day = null)
    {
        $this->day = $day ?? $link->startOfToday();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Skipped once the cap has reset, the owner raised or removed it, or turned these emails off while it waited in the queue. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $link = $this->link;

        return $link->user->settings->notify_drop_received && now()->lt($this->until())
            && $link->daily_limit !== null && $this->submissions()->count() >= $link->daily_limit;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $link = $this->link;
        $submissions = $this->submissions()->withSum('files', 'size')->get();
        // Without the email code there are no addresses to tell senders apart, so each submission counts as one.
        $senders = $link->require_email_code ? $submissions->pluck('sender_email')->filter()->unique()->count() : $submissions->count();

        return new MailMessage()
            ->subject(__('Your Drop link reached today’s limit'))
            ->greeting(__('Your Drop link reached today’s limit'))
            ->line(__(':address has received :count submissions today, the most you allow. People who open it now are asked to try again tomorrow. It accepts files again at midnight.', ['address' => Config::string('filemax.drop_domain').'/'.$link->handle, 'count' => $link->daily_limit]))
            ->line(new HtmlString("| | |\n|:--|--:|\n| ".__('Submissions today').' | '.__(':count of :limit', ['count' => $link->daily_limit, 'limit' => $link->daily_limit])." |\n| ".__('Different senders')." | {$senders} |\n| ".__('Received today').' | '.$this->bytes($submissions->sum(fn (Transfer $transfer): int => (int) $transfer->files_sum_size)).' |'))
            ->action(__('Review uploads'), route('received.index'))
            ->line(__('Expected the extra traffic? Raise the daily limit in :settings.', ['settings' => '['.__('Drop link settings').']('.route('drops.link.edit').')']))
            ->line(__('Looks like spam? Pause the link there, and block senders from their uploads in Received.'))
            ->line(__('We send this at most once a day.'));
    }

    /** @return HasMany<Transfer, Drop> */
    private function submissions(): HasMany
    {
        return $this->link->submissions()->where('created_at', '>=', $this->day)->where('created_at', '<', $this->until())->whereNull('revoked_at');
    }

    private function until(): CarbonInterface
    {
        return $this->day->copy()->setTimezone(Config::string('filemax.timezone'))->addDay()->utc();
    }
}
