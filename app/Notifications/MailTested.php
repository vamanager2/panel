<?php

namespace Pterodactyl\Notifications;

use Pterodactyl\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class MailTested extends Notification
{
    public function __construct(private User $user)
    {
    }

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage())
            ->subject('VAManager 2.0 Test Message')
            ->greeting('Hello ' . $this->user->name . '!')
            ->line('This is a test of the VAManager 2.0 mail system. You\'re good to go!');
    }
}
