<?php

namespace Pterodactyl\Http\Controllers\Api\Node;

use Illuminate\Http\Request;
use Pterodactyl\Models\Node;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodes\Pairing\SignatureVerifier;
use Pterodactyl\Services\Nodes\Pairing\NodePairingService;
use Pterodactyl\Services\Nodes\Pairing\NodeRevocationService;

/**
 * Public endpoints used by unpaired nodes. Nodes prove who they are with signatures made
 * by their Ed25519 identity key; there is no user session here.
 */
class PairingController extends Controller
{
    public function __construct(
        private NodePairingService $pairing,
        private SignatureVerifier $verifier,
        private NodeRevocationService $revocation,
    ) {
    }

    /**
     * GET /api/node/hello: lets Setup Mode check that an address is a VAManager 2.0 Panel.
     */
    public function hello(): JsonResponse
    {
        return new JsonResponse([
            'product' => 'vamanager2',
            'name' => config('app.name'),
            'version' => config('app.version'),
            'edition' => config('vamanager.edition'),
            'pairing' => (bool) config('vamanager.pairing.enabled'),
        ]);
    }

    /**
     * POST /api/node/pairing: a node asks for a pairing code.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'public_key' => 'required|string|max:64',
            'timestamp' => 'required|integer',
            'signature' => 'required|string|max:128',
            'system' => 'sometimes|array',
        ]);

        [$code, $token] = $this->pairing->requestCode(
            $data['public_key'],
            (int) $data['timestamp'],
            $data['signature'],
            $data['system'] ?? [],
            $request->ip(),
        );

        return new JsonResponse([
            'id' => $code->uuid,
            'code' => $code->code,
            'expires_at' => $code->expires_at->toIso8601ZuluString(),
            'poll_token' => $token,
        ], JsonResponse::HTTP_CREATED);
    }

    /**
     * GET /api/node/pairing/{uuid}?wait=N: long-poll until the code is claimed or expires.
     */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $token = (string) $request->bearerToken();
        $code = $this->pairing->findForPoll($uuid, $token);
        if (is_null($code)) {
            return new JsonResponse(['status' => 'expired'], JsonResponse::HTTP_NOT_FOUND);
        }

        $wait = min(max((int) $request->query('wait', 0), 0), (int) config('vamanager.pairing.max_wait', 20));
        $deadline = microtime(true) + $wait;
        while (true) {
            $state = $this->pairing->pollState($code);
            if ($state['status'] !== 'pending' || microtime(true) >= $deadline) {
                return new JsonResponse($state);
            }
            usleep(1_000_000);
            $code->refresh();
        }
    }

    /**
     * POST /api/node/unpair: the node was reset by its owner (`vamanager2-node reset`).
     */
    public function unpair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'node_uuid' => 'required|string|size:36',
            'timestamp' => 'required|integer',
            'signature' => 'required|string|max:128',
        ]);

        /** @var Node|null $node */
        $node = Node::query()->where('uuid', $data['node_uuid'])->where('connection_mode', Node::MODE_TUNNEL)->first();
        if (is_null($node) || is_null($node->public_key)
            || !$this->verifier->verify($node->public_key, 'unpair', $node->uuid, (int) $data['timestamp'], $data['signature'])) {
            return new JsonResponse(['error' => 'Unknown node or bad signature.'], JsonResponse::HTTP_FORBIDDEN);
        }

        $this->revocation->handle($node);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }
}
