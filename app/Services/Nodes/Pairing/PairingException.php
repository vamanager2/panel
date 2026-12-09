<?php

namespace Pterodactyl\Services\Nodes\Pairing;

use Pterodactyl\Exceptions\DisplayException;

class PairingException extends DisplayException
{
    public function __construct(string $message, private int $status = 422)
    {
        parent::__construct($message);
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }
}
