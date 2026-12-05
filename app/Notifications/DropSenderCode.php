<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Drop;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** The code a sender enters on a Drop link page; sent on demand to an address nobody has verified yet. */
final class DropSenderCode extends Notification
{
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
            ->subject($this->code.' is your code to send files to '.$owner->name)
            ->greeting('Confirm your email')
            ->line('Enter this code on the upload page to send your files to '.e($owner->name).($organization === null ? '' : ' at '.e($organization)).'.')
            ->line(new HtmlString('<p style="font-family: ui-monospace, Menlo, monospace; font-size: 32px; letter-spacing: 6px; font-weight: 600; margin: 16px 0;">'.$this->code.'</p>'))
            ->line('It expires in 10 minutes. Only the latest code works.')
            ->line('Didn’t try to send files to '.e(Str::before($owner->name, ' ')).'? You can ignore this email: nothing is sent without this code.');
    }
}
