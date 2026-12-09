<?php

namespace Pterodactyl\Notifications;

use Illuminate\Bus\Queueable;
use Pterodactyl\Models\Invite;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Emails an invite link (sent with the Panel's mail settings).
 */
class InviteReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Invite $invite, public string $url, public ?string $inviter = null)
    {
    }

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $app = config('app.name');
        $server = $this->invite->server?->name;
        $who = $this->inviter ?? 'An administrator';

        $message = (new MailMessage())
            ->subject($server ? "You're invited to {$server} on {$app}" : "You're invited to {$app}")
            ->greeting('Hello!')
            ->line($server
                ? "{$who} invited you to help run the game server \"{$server}\" on {$app}."
                : "{$who} invited you to create an account on {$app}.")
            ->action('Accept invite', $this->url);

        if ($this->invite->expires_at) {
            $message->line('This invite expires on ' . $this->invite->expires_at->toDayDateTimeString() . ' (UTC).');
        }

        return $message->line('If you were not expecting this, you can ignore this email.');
    }
}
