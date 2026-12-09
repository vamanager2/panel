<?php

namespace Pterodactyl\Transformers\Api\Client;

use Pterodactyl\Models\Node;

class PairedNodeTransformer extends BaseClientTransformer
{
    public function getResourceName(): string
    {
        return Node::RESOURCE_NAME;
    }

    public function transform(Node $node): array
    {
        $status = match (true) {
            $node->isRevoked() => 'revoked',
            !$node->isTunnel() => 'direct',
            $node->connected => 'online',
            default => 'offline',
        };

        return [
            'uuid' => $node->uuid,
            'name' => $node->name,
            'status' => $status,
            'connection_mode' => $node->connection_mode,
            'os' => $node->os,
            'edition' => $node->edition,
            'version' => $node->node_version,
            'hostname' => $node->hostname,
            'relay_provider' => $node->relay_provider,
            'memory' => $node->memory,
            'disk' => $node->disk,
            'servers' => $node->servers_count ?? $node->servers()->count(),
            'owner' => $node->owner?->username,
            'last_seen_at' => $node->last_seen_at?->toAtomString(),
            'created_at' => $node->created_at->toAtomString(),
        ];
    }
}
