<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Pterodactyl\Repositories\Wings\DaemonUpdateRepository;
use Pterodactyl\Repositories\Wings\DaemonMinecraftRepository;
use Pterodactyl\Services\Nodes\Updates\NodeReleaseRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Updating a Windows node from the Panel. The node's owner and administrators may.
 */
class NodeUpdateController extends ClientApiController
{
    public function __construct(
        private NodeReleaseRepository $releases,
        private DaemonUpdateRepository $daemon,
        private DaemonMinecraftRepository $minecraft,
    ) {
        parent::__construct();
    }

    /**
     * GET /api/client/nodes/{uuid}/update: the running and newest versions, the update's
     * progress, and the servers an update would restart (with their players).
     */
    public function show(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);
        $latest = $this->releases->latest();

        $status = null;
        $servers = [];
        $supported = true;
        try {
            $status = $this->daemon->setNode($node)->status();
            $supported = ($status['state'] ?? null) !== 'unsupported';
            if ($request->boolean('servers')) {
                $servers = $this->running($node);
            }
        } catch (DaemonConnectionException $exception) {
            // Offline, restarting into the new version, or too old to know the endpoint.
            $supported = $exception->getStatusCode() !== 404;
        }

        return [
            'object' => 'node_update',
            'attributes' => [
                'current' => $node->node_version,
                'latest' => $latest['version'] ?? null,
                'available' => $this->available($node, $latest),
                // False for nodes from before updates from the Panel: they need the
                // installer once.
                'supported' => $supported,
                'status' => $status,
                'servers' => $servers,
            ],
        ];
    }

    /**
     * POST /api/client/nodes/{uuid}/update {version, warn_seconds}.
     */
    public function store(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);
        $data = $request->validate([
            'version' => ['required', 'string', 'regex:' . NodeReleaseRepository::VERSION],
            'warn_seconds' => ['required', 'integer', 'min:0', 'max:600'],
        ]);
        $release = $this->releases->latest();
        if (!$this->available($node, $release) || $release['version'] !== $data['version']) {
            throw new DisplayException('That update is not available for this node any more. Reload the page.');
        }

        try {
            $this->daemon->setNode($node)->start($release['signed'], (int) $data['warn_seconds']);
        } catch (DaemonConnectionException $exception) {
            throw new DisplayException('The node is not reachable, so it cannot update now.', $exception);
        }

        Activity::event('user:node.update')
            ->property(['node' => $node->uuid, 'name' => $node->name, 'from' => $node->node_version, 'to' => $release['version']])
            ->log();

        return $this->show($request, $uuid);
    }

    /**
     * GET /api/client/nodes/{uuid}/update/installer: the newest installer for the node's
     * edition, for the one time a node from before updates from the Panel needs it run by
     * hand on its computer.
     */
    public function installer(ClientApiRequest $request, string $uuid): BinaryFileResponse
    {
        $node = $this->node($request, $uuid);
        $release = $this->releases->latest();
        $file = $release['files'][$node->edition ?: 'selfhosted'] ?? null;
        $path = $file ? $this->releases->file($release['version'], $file['name']) : null;
        if (is_null($path)) {
            throw new NotFoundHttpException();
        }

        return response()->download($path, $file['name'], ['Content-Type' => 'application/octet-stream']);
    }

    private function available(Node $node, ?array $release): bool
    {
        return !is_null($release)
            && $node->isTunnel()
            && $node->os === 'windows'
            && NodeReleaseRepository::newer($release['version'], $node->node_version);
    }

    /**
     * The running servers, with how many players each has (null when the node cannot tell).
     */
    private function running(Node $node): array
    {
        $states = collect($this->daemon->setNode($node)->servers())->pluck('state', 'uuid');
        $out = [];
        foreach (Server::query()->where('node_id', $node->id)->orderBy('name')->get() as $server) {
            if (!in_array($states[$server->uuid] ?? 'offline', ['running', 'starting'], true)) {
                continue;
            }
            $players = null;
            try {
                $info = $this->minecraft->setNode($node)->setServer($server)->players();
                if ($info['reachable'] ?? false) {
                    $players = (int) ($info['online'] ?? 0);
                }
            } catch (DaemonConnectionException) {
            }
            $out[] = ['name' => $server->name, 'players' => $players];
        }

        return $out;
    }

    private function node(ClientApiRequest $request, string $uuid): Node
    {
        $user = $request->user();
        /** @var Node|null $node */
        $node = Node::query()->where('uuid', $uuid)->whereNull('revoked_at')->first();
        if (is_null($node) || (!$user->root_admin && $node->owner_id !== $user->id)) {
            throw new NotFoundHttpException();
        }

        return $node;
    }
}
