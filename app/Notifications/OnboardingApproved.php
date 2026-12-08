<?php

namespace App\Notifications;

use App\Models\ApprovalRequest;
use App\Models\OnboardingApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OnboardingApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public ApprovalRequest $approval,
        public OnboardingApplication $application,
        public string $mode,
        public int $trialDays = 30,
        public ?string $activationUrl = null,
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
        $mail = (new MailMessage)
            ->subject($this->mode === 'trial' ? 'Your HospitalityOS onboarding trial was approved' : 'Your HospitalityOS onboarding was approved')
            ->line('Your onboarding application was approved by the platform team.')
            ->line('Status: approved.')
            ->line('Reference: '.$this->approval->id);

        if ($this->activationUrl !== null && $this->activationUrl !== '') {
            $mail->action('Set your password', $this->activationUrl);
        }

        return $mail;
    }
}
