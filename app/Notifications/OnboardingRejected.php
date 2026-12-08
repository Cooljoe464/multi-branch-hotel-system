<?php

namespace App\Notifications;

use App\Models\ApprovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OnboardingRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public ApprovalRequest $approval,
        public string $reason,
        public string $email,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your HospitalityOS onboarding was not approved')
            ->line('Your onboarding application was reviewed and not approved.')
            ->line('Reason: '.$this->reason)
            ->line('Reference: '.$this->approval->id)
            ->line('Applicant email: '.$this->email);
    }
}
