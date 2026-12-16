<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Drop;
use App\Notifications\Concerns\FormatsTransferMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** The code a sender enters on a Drop link page; sent on demand to an address nobody has verified yet. */
final class DropSenderCode extends Notification
{
    use FormatsTransferMail;

    public function __construct(public Drop $drop, public readonly string $code) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $owner = $this->drop->user;
        $organization = $this->drop->organization->publicName();

        return new MailMessage()
            ->subject(__(':code is your code to send files to :name', ['code' => $this->code, 'name' => $owner->name]))
            ->greeting(__('Confirm your email'))
            ->line($organization === null
                ? __('Enter this code on the upload page to send your files to :name.', ['name' => $this->escape($owner->name)])
                : __('Enter this code on the upload page to send your files to :name at :organization.', ['name' => $this->escape($owner->name), 'organization' => $this->escape($organization)]))
            ->line(new HtmlString('<p style="font-family: ui-monospace, Menlo, monospace; font-size: 32px; letter-spacing: 6px; font-weight: 600; margin: 16px 0;">'.$this->code.'</p>'))
            ->line(__('It expires in 10 minutes. Only the latest code works.'))
            ->line(__('Didn’t try to send files to :name? You can ignore this email: nothing is sent without this code.', ['name' => $this->escape(Str::before($owner->name, ' '))]));
    }
}
