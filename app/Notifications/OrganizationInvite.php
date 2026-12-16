<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\OrganizationInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

final class OrganizationInvite extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public OrganizationInvitation $invitation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $organization = $this->invitation->organization->name;
        $expires = $this->invitation->expires_at->timezone(config()->string('filemax.timezone'))->translatedFormat('j M Y');

        return new MailMessage()
            ->subject(__(':name invited you to :organization', ['name' => $this->invitation->inviter->name ?? __('Someone'), 'organization' => $organization]))
            ->line(__(':organization uses Filemax to send and receive files. Join to send transfers as a member and to open the links shared with members only.', ['organization' => $organization]))
            ->action(__('Join :organization', ['organization' => $organization]), url(URL::signedRoute('invitations.show', $this->invitation, absolute: false)))
            ->line(__('This invite is for :email and works until :date.', ['email' => $this->invitation->email, 'date' => $expires]))
            ->line(__('If you weren’t expecting it, no further action is required.'));
    }
}
