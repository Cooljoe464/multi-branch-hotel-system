<?php

namespace App\Notifications;

use App\Models\ApprovalRequest;
use App\Models\OnboardingApplication;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OnboardingSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public OnboardingApplication $application,
        public ApprovalRequest $approval,
        public CarbonInterface $expiresAt,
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
            ->subject('We received your HospitalityOS onboarding application')
            ->line('Thanks — your property onboarding application for '.$this->application->email.' was received.')
            ->line('Status: pending review.')
            ->line('Reference: '.$this->approval->id)
            ->line('Review window closes on '.$this->expiresAt->toDateString().'.');
    }
}
