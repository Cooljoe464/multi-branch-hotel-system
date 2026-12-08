<?php

namespace App\Notifications;

use App\Models\Invite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InviteSent extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Invite $invite) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invite = $this->invite;

        return (new MailMessage)
            ->subject('You have been invited to HospitalityOS')
            ->greeting($invite->email)
            ->line('You have been invited to join a HospitalityOS property workspace.')
            ->line('Email: '.$invite->email)
            ->line('Branch: '.($invite->branch?->name ?? 'The invited property'))
            ->line('Role: '.($invite->role ?? 'Front Desk'))
            ->action('Accept invite', url(route('register', ['invite' => $invite->token])))
            ->line('The invite expires '.($invite->expires_at?->toDateString() ?? 'soon').'.');
    }
}
