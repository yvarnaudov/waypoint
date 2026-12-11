<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class WelcomeNotification extends Notification
{
    public const VALID_HOURS = 24;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'welcome',
            now()->addHours(self::VALID_HOURS),
            // Explicit locale: URL defaults only exist during a web request, not in a queued job.
            ['locale' => app()->getLocale(), 'user' => $notifiable->getKey()],
        );

        return (new MailMessage)
            ->subject(__('Welcome to :app', ['app' => config('app.name')]))
            ->line(__('An account has been created for you. Choose your password to get started.'))
            ->action(__('Set your password'), $url)
            ->line(__('This link is valid for :hours hours.', ['hours' => self::VALID_HOURS]));
    }
}
