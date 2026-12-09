<?php

namespace Pterodactyl\Services\Invites;

use Pterodactyl\Exceptions\DisplayException;

/**
 * An invite cannot be created or used; the message is shown to the user.
 */
class InviteException extends DisplayException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous, self::LEVEL_WARNING);
    }
}
