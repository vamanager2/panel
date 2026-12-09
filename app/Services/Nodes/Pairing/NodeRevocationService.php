<?php

namespace Pterodactyl\Services\Nodes\Pairing;

use Pterodactyl\Models\Node;

/**
 * Revoking a tunnel node stops its key from connecting again and drops its tunnel. The
 * node notices, forgets its pairing and goes back to showing a pairing code; its
 * servers stay in the Panel until the node record is deleted.
 */
class NodeRevocationService
{
    public function __construct(private GatewayClient $gateway)
    {
    }

    public function handle(Node $node): Node
    {
        if (!$node->isRevoked()) {
            $node->forceFill(['revoked_at' => now(), 'connected' => false])->save();
        }
        if ($node->isTunnel()) {
            $this->gateway->disconnect($node->uuid);
        }

        return $node;
    }
}
