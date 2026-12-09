<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\RelayMapping;

/**
 * Classic port forwarding: the address is the node's public host and the game port.
 */
class DirectProvider implements RelayProvider
{
    public function ensure(RelayMapping $mapping): void
    {
        $host = $mapping->node->relay_public_host;
        if (empty($host) && $mapping->allocation) {
            $alloc = $mapping->allocation;
            $candidate = $alloc->has_alias ? $alloc->alias : $alloc->ip;
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || !filter_var($candidate, FILTER_VALIDATE_IP)) {
                $host = $candidate;
            }
        }
        if (empty($host)) {
            $mapping->status = RelayMapping::STATUS_ERROR;
            $mapping->error = 'Enter the public address of this node\'s network, and forward the port on its router.';
            $mapping->public_address = null;

            return;
        }

        $mapping->public_address = RelayAddress::join($host, $mapping->local_port);
        $mapping->status = RelayMapping::STATUS_ACTIVE;
        $mapping->error = null;
    }

    public function remove(RelayMapping $mapping): void
    {
    }
}
