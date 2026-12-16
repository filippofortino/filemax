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
        $headline = trans_choice(':name sent you :count file|:name sent you :count files', $count, ['name' => $transfer->sender_name ?? __('Someone')]);

        $mail = new MailMessage()->subject($headline)->greeting($this->escape($headline));

        if ($drop?->personal === true) {
            return $this->personalMail($mail, $transfer, $drop);
        }

        $mail->line(__('Through your Drop “:title”.', ['title' => $this->escape($drop->title ?? $transfer->displayTitle())]));

        $this->listFiles($this->quote($mail, $transfer->message), $transfer)
            ->action(__('View files'), route('received.show', $transfer))
            ->line(__('Only you can see these files. They’re kept until :date.', ['date' => $this->date($transfer->expires_at, 'j M Y')]));

        if ($drop?->isOpen() === true && $drop->closes_at !== null) {
            $mail->line(__('The Drop stays open until :date. To stop new uploads sooner, close it in Drops.', ['date' => $this->date($drop->closes_at, 'j M Y, H:i')]));
        }

        return $mail->line(__('You can turn these emails off in :settings.', ['settings' => '['.__('Settings').']('.route('account.settings.notifications').')']));
    }

    /** The email for an upload through the owner's Drop link. */
    private function personalMail(MailMessage $mail, Transfer $transfer, Drop $drop): MailMessage
    {
        $email = $transfer->sender_email;
        $address = Config::string('filemax.drop_domain').'/'.$drop->handle;
        $mail->line($email === null
            ? __('Through your Drop link, :address.', ['address' => $address])
            : __('Through your Drop link, :address. Their email, :email, was confirmed with a code.', ['address' => $address, 'email' => '**'.$this->escape($email).'**']));

        $this->listFiles($this->quote($mail, $transfer->message), $transfer)
            ->action(__('View files'), route('received.show', $transfer))
            ->line(__('Only you can see these files. They’re kept until :date.', ['date' => $this->date($transfer->expires_at, 'j M Y')]));

        if ($email !== null) {
            $mail->line(__('Not expecting this? :block and nothing else they send will reach you.', ['block' => '['.__('Block :email', ['email' => $this->escape($email)]).']('.route('received.show', $transfer).')']));
        }

        return $mail->line(__('You get an email for each upload. To get one summary a day instead, or to pause the link, open :settings.', ['settings' => '['.__('Drop link settings').']('.route('drops.link.edit').')']));
    }
}
