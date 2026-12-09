<?php

namespace Pterodactyl\Http\Controllers\Api\Application\Invites;

use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\Invite;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Spatie\QueryBuilder\QueryBuilder;
use Pterodactyl\Services\Invites\InviteService;
use Pterodactyl\Transformers\Api\Application\InviteTransformer;
use Pterodactyl\Http\Requests\Api\Application\Invites\GetInvitesRequest;
use Pterodactyl\Http\Requests\Api\Application\Invites\StoreInviteRequest;
use Pterodactyl\Http\Controllers\Api\Application\ApplicationApiController;
use Pterodactyl\Http\Requests\Api\Application\Invites\DeleteInviteRequest;

class InviteController extends ApplicationApiController
{
    public function __construct(private InviteService $invites)
    {
        parent::__construct();
    }

    /**
     * GET /api/application/invites (filters: type, server_id, email).
     */
    public function index(GetInvitesRequest $request): array
    {
        $invites = QueryBuilder::for(Invite::query())
            ->allowedFilters(['type', 'server_id', 'email'])
            ->allowedSorts(['id', 'created_at', 'expires_at'])
            ->paginate($request->query('per_page') ?? 50);

        return $this->fractal->collection($invites)
            ->transformWith($this->getTransformer(InviteTransformer::class))
            ->toArray();
    }

    public function view(GetInvitesRequest $request, Invite $invite): array
    {
        return $this->fractal->item($invite)
            ->transformWith($this->getTransformer(InviteTransformer::class))
            ->toArray();
    }

    /**
     * POST /api/application/invites: the response's meta.url is the invite link (shown once).
     */
    public function store(StoreInviteRequest $request): JsonResponse
    {
        $data = $request->validated();
        [$invite, $token] = $this->invites->create($request->user(), [
            'type' => $data['type'],
            'server' => isset($data['server_id']) ? Server::query()->find($data['server_id']) : null,
            'preset' => $data['preset'] ?? null,
            'role' => $data['role'] ?? null,
            'email' => $data['email'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'expires_at' => isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : null,
        ]);

        // Meta is set on the result: the injected Fractal builder keeps meta between calls.
        $out = $this->fractal->item($invite)
            ->transformWith($this->getTransformer(InviteTransformer::class))
            ->toArray();
        $out['meta'] = [
            'url' => InviteService::url($token),
            'resource' => route('api.application.invites.view', ['invite' => $invite->id]),
        ];

        return new JsonResponse($out, 201);
    }

    /**
     * DELETE /api/application/invites/{invite}: revoke (kept for the record).
     */
    public function delete(DeleteInviteRequest $request, Invite $invite): Response
    {
        $this->invites->revoke($invite);

        return response('', 204);
    }
}
