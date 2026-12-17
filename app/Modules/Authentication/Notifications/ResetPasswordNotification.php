<?php

namespace App\Modules\Authentication\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(
        private string $token
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('irp_auth.frontend_url'), '/')
            .'/reset-password/#'
            .http_build_query([
                'email' => $notifiable->email,
                'token' => $this->token,
            ]);

        return (new MailMessage)
            ->subject('360 View Apartment Password Reset')
            ->greeting('Hello '.$notifiable->name)
            ->line('You requested a password reset.')
            ->action('Reset Password', $url)
            ->line('Ignore this email if you did not request a reset.');
    }
}
