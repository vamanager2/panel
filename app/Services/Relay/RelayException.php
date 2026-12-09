<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Exceptions\DisplayException;

/**
 * A relay operation failed; the message is shown to the user.
 */
class RelayException extends DisplayException
{
    public function __construct(string $message, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous, self::LEVEL_WARNING, $code);
    }
}
