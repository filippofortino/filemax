<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Drop;
use App\Models\Transfer;
use App\Notifications\Concerns\FormatsTransferMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;

/** Tells the owner their Drop link hit its daily cap; sent at most once a day. */
final class DropLinkLimitReached extends Notification implements ShouldQueue
{
    use FormatsTransferMail;
    use Queueable;

    public function __construct(public Drop $link) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $link = $this->link;
        $today = $link->submissions()->where('created_at', '>=', $link->startOfToday())->whereNull('revoked_at');
        $submissions = (clone $today)->withSum('files', 'size')->get();
        // Without the email code there are no addresses to tell senders apart, so each submission counts as one.
        $senders = $link->require_email_code ? $submissions->pluck('sender_email')->filter()->unique()->count() : $submissions->count();

        return new MailMessage()
            ->subject('Your Drop link reached today’s limit')
            ->greeting('Your Drop link reached today’s limit')
            ->line(Config::string('filemax.drop_domain').'/'.$link->handle.' has received '.$link->daily_limit.' submissions today, the most you allow. People who open it now are asked to try again tomorrow. It accepts files again at midnight.')
            ->line(new HtmlString("| | |\n|:--|--:|\n| Submissions today | {$link->daily_limit} of {$link->daily_limit} |\n| Different senders | {$senders} |\n| Received today | ".$this->bytes($submissions->sum(fn (Transfer $transfer): int => (int) $transfer->files_sum_size)).' |'))
            ->action('Review uploads', route('received.index'))
            ->line('Expected the extra traffic? Raise the daily limit in ['.'Drop link settings]('.route('drops.link.edit').').')
            ->line('Looks like spam? Pause the link there, and block senders from their uploads in Received.')
            ->line('We send this at most once a day.');
    }
}
