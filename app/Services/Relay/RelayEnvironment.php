<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\RelayMapping;
use Illuminate\Support\Facades\Cache;

/**
 * Tells a game server the public address of its UDP game port. Bedrock (1.26.50 and later)
 * takes players in over TCP and then moves them to WebRTC over UDP, sending them the UDP
 * address to use. Behind a relay or a router it only knows its private address, so players
 * outside the network cannot connect unless it is told the public one. The Bedrock egg
 * writes these values to server-public-ip and server-udp-ports; empty values keep
 * Bedrock's defaults.
 */
class RelayEnvironment
{
    /** The public IP address of the primary allocation's UDP port. */
    public const PUBLIC_IP = 'RELAY_PUBLIC_IP';
    /** "public:local" when the public UDP port differs from the game port, else empty. */
    public const UDP_PORTS = 'RELAY_UDP_PORTS';

    /**
     * @return array<string, string>
     */
    public function handle(Server $server): array
    {
        $values = [self::PUBLIC_IP => '', self::UDP_PORTS => ''];
        if (is_null($server->allocation_id)) {
            return $values;
        }

        $mapping = RelayMapping::query()
            ->where('allocation_id', $server->allocation_id)
            ->where('provider', $server->node->relay_provider)
            ->where('protocol', RelayMapping::UDP)
            ->where('status', RelayMapping::STATUS_ACTIVE)
            ->whereNotNull('public_address')
            ->first();
        if (is_null($mapping)) {
            return $values;
        }

        [$host, $port] = RelayAddress::split($mapping->public_address);
        $ip = $this->resolve($host);
        if (is_null($ip) || $port < 1) {
            return $values;
        }

        $values[self::PUBLIC_IP] = $ip;
        if ($port !== $mapping->local_port) {
            $values[self::UDP_PORTS] = $port . ':' . $mapping->local_port;
        }

        return $values;
    }

    /**
     * Bedrock needs an IP address, while playit hands out host names. A failed lookup is
     * not cached, so it is tried again the next time the node asks.
     */
    protected function resolve(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        return Cache::remember('relay:resolve:' . $host, 300, function () use ($host) {
            $ip = gethostbyname($host);

            return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
        });
    }
}
