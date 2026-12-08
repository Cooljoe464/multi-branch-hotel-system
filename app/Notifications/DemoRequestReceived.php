<?php

namespace App\Notifications;

use App\Models\DemoRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DemoRequestReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public DemoRequest $demoRequest) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $demo = $this->demoRequest;

        return (new MailMessage)
            ->subject('New demo request — '.$demo->company)
            ->greeting('New demo request')
            ->line('**Name:** '.$demo->name)
            ->line('**Company:** '.$demo->company)
            ->line('**Email:** '.$demo->email)
            ->line('**Phone:** '.($demo->phone ?: 'Not provided'))
            ->line('**Properties:** '.($demo->properties_count ?: 'Not provided'))
            ->line('**Rooms:** '.($demo->rooms_count ?: 'Not provided'))
            ->line('**Preferred billing:** '.ucfirst($demo->billing_interval))
            ->line('**Message:** '.($demo->message ?: 'None'))
            ->action('Open HospitalityOS', url('/login'))
            ->line('Captured '.$demo->created_at?->toDayDateTimeString().'.');
    }
}
