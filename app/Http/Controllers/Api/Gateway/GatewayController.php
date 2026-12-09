<?php

namespace Pterodactyl\Http\Controllers\Api\Gateway;

use Illuminate\Http\Request;
use Pterodactyl\Models\Node;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;

/**
 * Internal API for vamanager2-gateway (protected by the shared secret).
 */
class GatewayController extends Controller
{
    /**
     * GET /api/internal/gateway/nodes/{uuid}: the key a connecting node must sign with.
     */
    public function key(string $uuid): JsonResponse
    {
        /** @var Node|null $node */
        $node = Node::query()->where('uuid', $uuid)->where('connection_mode', Node::MODE_TUNNEL)->first();
        if (is_null($node) || is_null($node->public_key)) {
            return new JsonResponse(['error' => 'unknown node'], JsonResponse::HTTP_NOT_FOUND);
        }
        if ($node->isRevoked()) {
            return new JsonResponse(['error' => 'revoked'], JsonResponse::HTTP_GONE);
        }

        return new JsonResponse(['public_key' => $node->public_key]);
    }

    /**
     * POST /api/internal/gateway/events: a node connected or disconnected.
     */
    public function event(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:connected,disconnected',
            'node.uuid' => 'required|string|size:36',
            'node.version' => 'nullable|string|max:32',
        ]);

        $update = ['connected' => $data['type'] === 'connected', 'last_seen_at' => now()];
        if ($data['type'] === 'connected' && !empty($data['node']['version'])) {
            $update['node_version'] = $data['node']['version'];
        }
        Node::query()->where('uuid', $data['node']['uuid'])->where('connection_mode', Node::MODE_TUNNEL)->update($update);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    /**
     * POST /api/internal/gateway/heartbeat: the full list of connected nodes, so missed
     * events (e.g. the Panel was down) cannot leave a node marked wrongly.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nodes' => 'present|array',
            'nodes.*.uuid' => 'required|string|size:36',
        ]);
        $connected = collect($data['nodes'])->pluck('uuid')->all();

        Node::query()->where('connection_mode', Node::MODE_TUNNEL)->whereIn('uuid', $connected)
            ->update(['connected' => true, 'last_seen_at' => now()]);
        Node::query()->where('connection_mode', Node::MODE_TUNNEL)->whereNotIn('uuid', $connected)->where('connected', true)
            ->update(['connected' => false]);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }
}
