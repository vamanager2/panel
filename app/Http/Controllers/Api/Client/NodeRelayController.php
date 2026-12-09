<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Pterodactyl\Models\Node;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Jobs\SyncNodeRelayJob;
use Pterodactyl\Services\Relay\PangolinClient;
use Pterodactyl\Services\Relay\RelayException;
use Pterodactyl\Services\Relay\RelaySetupService;
use Pterodactyl\Repositories\Wings\DaemonRelayRepository;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * "Public address" settings of a node: which relay gives its game servers a public
 * address, its status, and linking a playit account.
 */
class NodeRelayController extends ClientApiController
{
    public function __construct(private RelaySetupService $setup, private DaemonRelayRepository $daemon)
    {
        parent::__construct();
    }

    /**
     * GET /api/client/nodes/{uuid}/relay.
     */
    public function show(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);

        return $this->present($node, $this->setup->status($node, (bool) $request->query('fresh')));
    }

    /**
     * PUT /api/client/nodes/{uuid}/relay {provider, public_host?}.
     */
    public function update(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);
        $data = $request->validate([
            'provider' => ['required', Rule::in(Node::RELAY_PROVIDERS)],
            'public_host' => ['nullable', 'string', 'max:191', 'regex:/^[A-Za-z0-9.:\-\[\]]+$/'],
        ]);
        if ($data['provider'] === Node::RELAY_PANGOLIN && !PangolinClient::configured()) {
            throw new RelayException('Pangolin is not set up on this Panel.');
        }

        $node->forceFill([
            'relay_provider' => $data['provider'],
            'relay_public_host' => $data['public_host'] ?? $node->relay_public_host,
        ])->save();

        $error = null;
        try {
            $this->setup->apply($node);
        } catch (DaemonConnectionException) {
            $error = 'Saved. The node is offline; it switches when it connects.';
        } catch (RelayException $exception) {
            $error = $exception->getMessage();
        }
        SyncNodeRelayJob::dispatchFor($node->id);

        Activity::event('user:node.relay')->property(['node' => $node->uuid, 'provider' => $data['provider']])->log();

        return $this->present($node, $this->setup->status($node, true), $error);
    }

    /**
     * POST /api/client/nodes/{uuid}/relay/playit/link -> {claim_url}.
     */
    public function linkPlayit(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);
        try {
            $url = $this->daemon->setNode($node)->linkPlayit();
        } catch (DaemonConnectionException $exception) {
            throw new RelayException('The node could not start linking playit. Is it online and is playit installed?', 0, $exception);
        }

        return ['claim_url' => $url];
    }

    /**
     * DELETE /api/client/nodes/{uuid}/relay/playit.
     */
    public function unlinkPlayit(ClientApiRequest $request, string $uuid): JsonResponse
    {
        $node = $this->node($request, $uuid);
        try {
            $this->daemon->setNode($node)->unlinkPlayit();
        } catch (DaemonConnectionException $exception) {
            throw new RelayException('The node is offline.', 0, $exception);
        }
        $this->setup->status($node, true);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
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

    private function present(Node $node, array $status, ?string $error = null): array
    {
        return [
            'object' => 'node_relay',
            'attributes' => [
                'provider' => $node->relay_provider,
                'public_host' => $node->relay_public_host,
                'available' => [
                    Node::RELAY_PLAYIT => true,
                    Node::RELAY_PANGOLIN => PangolinClient::configured(),
                    Node::RELAY_DIRECT => true,
                ],
                'state' => $status['state'] ?? 'starting',
                'error' => $error ?? ($status['error'] ?? null),
                'playit' => isset($status['playit']) ? [
                    'linked' => (bool) ($status['playit']['linked'] ?? false),
                    'claim' => $status['playit']['claim'] ?? null,
                    'claim_url' => $status['playit']['claim_url'] ?? null,
                    'claim_error' => $status['playit']['claim_error'] ?? null,
                ] : null,
                'mappings' => $node->relayMappings()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            ],
        ];
    }
}
