<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\TransferFile;
use App\Models\TransferRecipient;
use App\Notifications\Concerns\FormatsTransferMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The owner emailed a transfer: the recipient gets its files listed and their own link to them. */
final class TransferShared extends Notification implements ShouldQueueAfterCommit
{
    use FormatsTransferMail;
    use Queueable;

    public function __construct(public TransferRecipient $recipient) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->recipient->transfer->isAvailable();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transfer = $this->recipient->transfer;
        $sender = $transfer->user->settings->show_name_on_transfers ? $transfer->user : null;
        $organization = $transfer->organization->publicName();
        $count = $transfer->files->count();
        $headline = match (true) {
            $sender !== null => trans_choice(':name sent you :count file|:name sent you :count files', $count, ['name' => $sender->name]),
            $organization !== null => trans_choice('You’ve received :count file from :organization|You’ve received :count files from :organization', $count, ['organization' => $organization]),
            default => trans_choice('You’ve received :count file|You’ve received :count files', $count),
        };

        $mail = new MailMessage()
            ->subject($headline)
            ->greeting($this->escape($headline))
            ->line('“'.$this->escape($transfer->displayTitle()).'” · '.$this->bytes($transfer->files->reduce(fn (int $total, TransferFile $file): int => $total + $file->size, 0)));

        $this->listFiles($this->quote($mail, $transfer->message), $transfer)
            ->action(__('Get your files'), $this->recipient->url())
            ->line(__('The link works until :date.', ['date' => $this->date($transfer->expires_at, 'j M Y, H:i')]));

        $firstName = $sender !== null ? $this->escape(str($sender->name)->before(' ')->toString()) : null;
        if ($transfer->password_hash !== null) {
            $mail->line($firstName === null
                ? __('It’s protected by a password. The sender will give it to you separately.')
                : __('It’s protected by a password. :name will give it to you separately.', ['name' => $firstName]));
        }

        if ($transfer->visibility === 'members') {
            $mail->line(__('Only members of :organization can open it. Sign in with your :organization account to download.', ['organization' => $this->escape($transfer->organization->name)]));
        }

        if ($sender !== null) {
            $mail->replyTo($sender->email, $sender->name)->line(__('Reply to this email to answer :name directly.', ['name' => $firstName]));
        }

        return $mail;
    }
}
