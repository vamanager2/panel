<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\RelayMapping;

/**
 * Creates a raw TCP/UDP resource on the admin's Pangolin server for every mapping.
 */
class PangolinProvider implements RelayProvider
{
    public function __construct(private PangolinClient $client)
    {
    }

    public function ensure(RelayMapping $mapping): void
    {
        if (!PangolinClient::configured()) {
            throw new RelayException('Pangolin is not set up on this Panel. An admin can add it under Settings > Relay.');
        }
        $node = $mapping->node;
        if (empty($node->relay_site_id)) {
            throw new RelayException('Waiting for the node to connect to Pangolin.');
        }

        if (empty($mapping->remote_ref)) {
            $port = $this->publicPort($mapping);
            $id = $this->client->createResource(
                sprintf('vamanager2 %s %d/%s', $node->name, $mapping->local_port, $mapping->protocol),
                $mapping->protocol,
                $port,
                $node->relay_site_id,
                $mapping->targetIp(),
                $mapping->local_port,
            );
            $mapping->remote_ref = (string) $id;
            $mapping->public_address = RelayAddress::join(PangolinClient::publicHost(), $port);
        }

        $mapping->status = RelayMapping::STATUS_ACTIVE;
        $mapping->error = null;
    }

    public function remove(RelayMapping $mapping): void
    {
        if (!empty($mapping->remote_ref)) {
            $this->client->deleteResource((int) $mapping->remote_ref);
        }
    }

    /**
     * The port on the Pangolin server. Without a port range it is the game port; with a
     * range (several nodes sharing one Pangolin server, all using 25565) the first free
     * port of the range.
     */
    private function publicPort(RelayMapping $mapping): int
    {
        $range = config('vamanager.relay.pangolin.port_range');
        if (empty($range) || !preg_match('/^(\d+)-(\d+)$/', trim($range), $m)) {
            return $mapping->local_port;
        }

        $used = RelayMapping::query()
            ->where('provider', $mapping->provider)
            ->where('protocol', $mapping->protocol)
            ->whereNotNull('public_address')
            ->pluck('public_address')
            ->map(fn ($a) => RelayAddress::port($a))
            ->flip();
        for ($port = (int) $m[1]; $port <= (int) $m[2]; ++$port) {
            if (!isset($used[$port])) {
                return $port;
            }
        }

        throw new RelayException('All ports of the Pangolin port range are in use.');
    }
}
