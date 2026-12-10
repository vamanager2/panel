<?php

namespace Pterodactyl\Repositories\Wings;

use Webmozart\Assert\Assert;
use Pterodactyl\Models\Server;
use GuzzleHttp\Exception\TransferException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Minecraft-specific calls to the node (GET /api/servers/{uuid}/minecraft/players).
 *
 * @method \Pterodactyl\Repositories\Wings\DaemonMinecraftRepository setNode(\Pterodactyl\Models\Node $node)
 * @method \Pterodactyl\Repositories\Wings\DaemonMinecraftRepository setServer(\Pterodactyl\Models\Server $server)
 */
class DaemonMinecraftRepository extends DaemonRepository
{
    /**
     * Who is online, as the node sees it: {reachable, version, motd, online, max,
     * players: [{name, uuid}], complete, source, error}.
     *
     * @throws DaemonConnectionException
     */
    public function players(): array
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $response = $this->getHttpClient()->get(
                sprintf('/api/servers/%s/minecraft/players', $this->server->uuid),
                ['timeout' => 15]
            );
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }

        return json_decode($response->getBody()->__toString(), true) ?? [];
    }
}
