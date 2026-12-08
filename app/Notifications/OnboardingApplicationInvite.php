<?php

namespace App\Notifications;

use App\Models\OnboardingApplication;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OnboardingApplicationInvite extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public OnboardingApplication $application,
        public string $token,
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
            ->line('Your property onboarding application was received.')
            ->action('Open onboarding', url(route('onboarding.apply.token', ['token' => $this->token])))
            ->line('The invitation expires on '.$this->expiresAt->toDateString().'.');
    }
}
