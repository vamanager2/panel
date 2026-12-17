<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Pterodactyl\Models\Node;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Pterodactyl\Services\Nodes\Pairing\NodePairingService;
use Pterodactyl\Services\Nodes\Pairing\NodeRevocationService;
use Pterodactyl\Services\Nodes\Updates\NodeReleaseRepository;
use Pterodactyl\Transformers\Api\Client\PairedNodeTransformer;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Nodes page: list nodes, pair a node with its code, remove a node.
 *
 * Administrators see every node. In the cloud edition users see the nodes they paired.
 */
class NodeController extends ClientApiController
{
    public function __construct(
        private NodePairingService $pairing,
        private NodeRevocationService $revocation,
        private NodeReleaseRepository $releases,
    ) {
        parent::__construct();
    }

    public function index(ClientApiRequest $request): array
    {
        $user = $request->user();
        $query = Node::query()->with('owner')->withCount('servers')->orderBy('name');
        if (!$user->root_admin) {
            $query->where('owner_id', $user->id);
        }

        return $this->fractal->collection($query->get())
            ->transformWith($this->getTransformer(PairedNodeTransformer::class))
            ->addMeta([
                'can_pair' => $this->canPair($request),
                'node_release' => $this->releases->latest()['version'] ?? null,
            ])
            ->toArray();
    }

    /**
     * POST /api/client/nodes: pair the node showing this code.
     */
    public function store(ClientApiRequest $request): array
    {
        $data = $request->validate([
            'code' => 'required|string|max:16',
            'name' => ['required', 'string', 'regex:/^([\w .-]{1,100})$/'],
            'location_id' => 'sometimes|nullable|integer|exists:locations,id',
        ]);

        $node = $this->pairing->claim($request->user(), $data['code'], $data['name'], $data['location_id'] ?? null);

        Activity::event('user:node.pair')->property(['node' => $node->uuid, 'name' => $node->name])->log();

        return $this->fractal->item($node)
            ->transformWith($this->getTransformer(PairedNodeTransformer::class))
            ->toArray();
    }

    /**
     * DELETE /api/client/nodes/{uuid}: revoke the node. It stops connecting and goes back to
     * showing a pairing code. Its servers are kept until an administrator deletes the node.
     */
    public function delete(ClientApiRequest $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        /** @var Node|null $node */
        $node = Node::query()->where('uuid', $uuid)->first();
        if (is_null($node) || (!$user->root_admin && $node->owner_id !== $user->id)) {
            throw new NotFoundHttpException();
        }

        $this->revocation->handle($node);
        Activity::event('user:node.revoke')->property(['node' => $node->uuid, 'name' => $node->name])->log();

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    private function canPair(ClientApiRequest $request): bool
    {
        try {
            $this->pairing->assertCanPair($request->user());

            return (bool) config('vamanager.pairing.enabled');
        } catch (\Throwable) {
            return false;
        }
    }
}
