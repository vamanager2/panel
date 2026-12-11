<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\RelayMapping;

/**
 * playit has no documented API for creating tunnels, so the user creates each one in
 * playit (the Panel shows exactly which) and pastes the address playit gives them.
 */
class PlayitProvider implements RelayProvider
{
    public function ensure(RelayMapping $mapping): void
    {
        if (!empty($mapping->public_address)) {
            $mapping->status = RelayMapping::STATUS_ACTIVE;
            $mapping->error = null;

            return;
        }
        $mapping->status = RelayMapping::STATUS_MANUAL;
        $mapping->error = null;
    }

    public function remove(RelayMapping $mapping): void
    {
        // The tunnel lives in the user's playit account; the UI reminds them to delete it.
    }

    /**
     * What to create in playit for this mapping.
     */
    public static function instructions(RelayMapping $mapping, bool $bedrock = false): array
    {
        // Bedrock's TCP port is a plain HTTP handshake and its UDP port carries WebRTC, so
        // both get playit's plain tunnels; its "Minecraft Bedrock" type is for the older
        // RakNet protocol.
        $type = match (true) {
            $mapping->protocol === RelayMapping::UDP => 'UDP (protocol)',
            $bedrock => 'TCP (protocol)',
            default => 'Minecraft Java (game)',
        };

        return [
            'tunnel_type' => $type,
            'local_address' => $mapping->targetIp(),
            'local_port' => $mapping->local_port,
            'agent' => 'vamanager2-' . ($mapping->node->hostname ?: $mapping->node->name),
        ];
    }
}
