<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\RelayMapping;

/**
 * Gives one allocation + protocol a public address.
 */
interface RelayProvider
{
    /**
     * Brings the mapping to its final state: sets status, public_address, remote_ref and
     * error on the model (the caller saves it).
     *
     * @throws RelayException
     */
    public function ensure(RelayMapping $mapping): void;

    /**
     * Removes whatever the provider created for the mapping.
     *
     * @throws RelayException
     */
    public function remove(RelayMapping $mapping): void;
}
