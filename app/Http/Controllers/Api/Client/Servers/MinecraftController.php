<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Services\Minecraft\ProfileLookupService;
use Pterodactyl\Repositories\Wings\DaemonMinecraftRepository;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Http\Requests\Api\Client\Servers\Minecraft\GetPlayersRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Minecraft\LookupProfileRequest;

class MinecraftController extends ClientApiController
{
    public function __construct(
        private DaemonMinecraftRepository $repository,
        private ProfileLookupService $profiles,
    ) {
        parent::__construct();
    }

    /**
     * Who is online. The node asks the game server, since the Panel cannot reach it.
     *
     * @throws DaemonConnectionException
     */
    public function players(GetPlayersRequest $request, Server $server): JsonResponse
    {
        $report = $this->repository->setServer($server)->players();

        return new JsonResponse([
            'reachable' => (bool) ($report['reachable'] ?? false),
            'version' => $report['version'] ?? null,
            'motd' => $report['motd'] ?? null,
            'online' => (int) ($report['online'] ?? 0),
            'max' => (int) ($report['max'] ?? 0),
            'players' => array_values(array_map(fn ($p) => [
                'name' => (string) ($p['name'] ?? ''),
                'uuid' => $p['uuid'] ?? null,
            ], is_array($report['players'] ?? null) ? $report['players'] : [])),
            'complete' => (bool) ($report['complete'] ?? false),
            'source' => $report['source'] ?? null,
            'latency_ms' => $report['latency_ms'] ?? null,
            'error' => $report['error'] ?? null,
        ]);
    }

    /**
     * The UUID of a player, for adding them to whitelist.json or ops.json while the
     * server is stopped. offline=1 gives the UUID an offline-mode server uses.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function profile(LookupProfileRequest $request, Server $server): JsonResponse
    {
        $name = $request->input('name');

        return new JsonResponse(
            $request->boolean('offline') ? $this->profiles->offline($name) : $this->profiles->online($name)
        );
    }
}
