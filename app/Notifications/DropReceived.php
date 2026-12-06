<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Drop;
use App\Models\Transfer;
use App\Notifications\Concerns\FormatsTransferMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;

final class DropReceived extends Notification implements ShouldQueueAfterCommit
{
    use FormatsTransferMail;
    use Queueable;

    public function __construct(public Transfer $transfer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->transfer->isAvailable() && $this->transfer->user->settings->notify_drop_received;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transfer = $this->transfer;
        $drop = $transfer->drop;
        $count = $transfer->files->count();
        $headline = ($transfer->sender_name ?? 'Someone').' sent you '.$count.' '.($count === 1 ? 'file' : 'files');

        $mail = new MailMessage()->subject($headline)->greeting($this->escape($headline));

        if ($drop?->personal === true) {
            return $this->personalMail($mail, $transfer, $drop);
        }

        $mail->line('Through your Drop “'.$this->escape($drop->title ?? $transfer->displayTitle()).'”.');

        $this->listFiles($this->quote($mail, $transfer->message), $transfer)
            ->action('View files', route('received.show', $transfer))
            ->line('Only you can see these files. They’re kept until '.$this->date($transfer->expires_at, 'j M Y').'.');

        if ($drop?->isOpen() === true && $drop->closes_at !== null) {
            $mail->line('The Drop stays open until '.$this->date($drop->closes_at, 'j M Y, H:i').'. To stop new uploads sooner, close it in Drops.');
        }

        return $mail->line('You can turn these emails off in [Settings]('.route('account.settings.notifications').').');
    }

    /** The email for an upload through the owner's Drop link. */
    private function personalMail(MailMessage $mail, Transfer $transfer, Drop $drop): MailMessage
    {
        $email = $transfer->sender_email;
        $address = Config::string('filemax.drop_domain').'/'.$drop->handle;
        $mail->line('Through your Drop link, '.$address.'.'.($email === null ? '' : ' Their email, **'.$this->escape($email).'**, was confirmed with a code.'));

        $this->listFiles($this->quote($mail, $transfer->message), $transfer)
            ->action('View files', route('received.show', $transfer))
            ->line('Only you can see these files. They’re kept until '.$this->date($transfer->expires_at, 'j M Y').'.');

        if ($email !== null) {
            $mail->line('Not expecting this? ['.'Block '.$this->escape($email).']('.route('received.show', $transfer).') and nothing else they send will reach you.');
        }

        return $mail->line('You get an email for each upload. To get one summary a day instead, or to pause the link, open ['.'Drop link settings]('.route('drops.link.edit').').');
    }
}
