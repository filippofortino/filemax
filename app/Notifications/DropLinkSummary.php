<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Drop;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Notifications\Concerns\FormatsTransferMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;

/** The daily email listing what arrived through a Drop link, for owners who prefer one summary to one email per upload. */
final class DropLinkSummary extends Notification implements ShouldQueue
{
    use FormatsTransferMail;
    use Queueable;

    /** @param Collection<int, Transfer> $transfers Ready submissions with their files loaded. */
    public function __construct(public Drop $link, public Collection $transfers) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Skipped when the owner turned these emails off while it waited in the queue. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->link->user->settings->notify_drop_received;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->transfers->count();
        $files = $this->transfers->sum(fn (Transfer $transfer): int => $transfer->files->count());
        $size = $this->transfers->sum(fn (Transfer $transfer): int => $transfer->files->sum(fn (TransferFile $file): int => $file->size));
        $rows = $this->transfers->map(fn (Transfer $transfer): string => '| '.$this->cell(($transfer->sender_name ?? __('Someone')).($transfer->sender_email === null ? '' : ' · '.$transfer->sender_email)).' | '
            .'['.trans_choice(':count file|:count files', $transfer->files->count()).' · '.$this->bytes((int) $transfer->files->sum(fn (TransferFile $file): int => $file->size)).']('.route('received.show', $transfer).') | '
            .$this->date($transfer->received_at, 'H:i').' |');

        return new MailMessage()
            ->subject(trans_choice(':count upload through your Drop link today|:count uploads through your Drop link today', $count))
            ->greeting(trans_choice(':count upload today|:count uploads today', $count))
            ->line(trans_choice('Through :address on :date: :count file, :size in all.|Through :address on :date: :count files, :size in all.', $files, ['address' => Config::string('filemax.drop_domain').'/'.$this->link->handle, 'date' => $this->date(now(), 'l j F'), 'size' => $this->bytes($size)]))
            ->line(new HtmlString("| | | |\n|:--|--:|--:|\n".$rows->implode("\n")))
            // Received lists only the current organization; the upload pages open whichever organization the link receives into.
            ->action($count === 1 ? __('View upload') : __('View in Received'), $count === 1 ? route('received.show', $this->transfers->first()) : route('received.index'))
            ->line($this->retention())
            ->line(__('More than you expected? Pause the link or lower the daily limit in :settings.', ['settings' => '['.__('Drop link settings').']('.route('drops.link.edit').')']))
            ->line(__('This summary comes at 18:00 on days with uploads. You can switch to an email per upload in the same settings.'));
    }

    /** Each upload keeps the retention the link had when it arrived, which may differ from today's setting. */
    private function retention(): string
    {
        $days = $this->transfers->map(fn (Transfer $transfer): int => $transfer->expires_in_days)->unique()->sort()->values();

        return $days->count() === 1
            ? __('Files are kept for :count days after each upload.', ['count' => $days->first()])
            : __('Files are kept for :from to :to days after each upload, as set when each arrived.', ['from' => $days->first(), 'to' => $days->last()]);
    }
}
