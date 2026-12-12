<?php

namespace App\Modules\Business\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BusinessWelcomeNotification extends Notification
{
    public function __construct(
        private string $token,
        private string $businessName,
        private string $businessReference
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(
            config('irp_auth.frontend_url'),
            '/'
        ).'/reset-password?'.http_build_query([
            'email' => $notifiable->email,
            'token' => $this->token,
        ]);

        return (new MailMessage)
            ->subject('Welcome to ASHBHUB IRP')
            ->greeting('Hello '.$notifiable->name)
            ->line(
                'Your business account has been successfully registered.'
            )
            ->line('Business: '.$this->businessName)
            ->line('Business reference: '.$this->businessReference)
            ->line('Login email: '.$notifiable->email)
            ->line(
                'Create your secure password using the button below.'
            )
            ->action('Activate Your Account', $url)
            ->line(
                'After signing in, complete your business profile and upload your logo.'
            )
            ->line(
                'You can then begin managing your business operations.'
            )
            ->line(
                'If you were not expecting this invitation, please contact ASHBHUB.'
            )
            ->salutation('ASHBHUB IRP Team');
    }
}
