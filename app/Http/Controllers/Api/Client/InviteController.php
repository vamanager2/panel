<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Pterodactyl\Models\User;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\Invite;
use Pterodactyl\Models\Server;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Eloquent\Builder;
use Pterodactyl\Services\Invites\InviteService;
use Pterodactyl\Services\Invites\InviteException;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Pterodactyl\Transformers\Api\Client\InviteTransformer;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The Invites page: server owners invite people to their servers, administrators also
 * invite people to create an account.
 */
class InviteController extends ClientApiController
{
    public function __construct(private InviteService $invites)
    {
        parent::__construct();
    }

    /**
     * GET /api/client/invites.
     */
    public function index(ClientApiRequest $request): array
    {
        $user = $request->user();
        $invites = $this->manageable($user)->with('server', 'creator')->latest('id')->limit(200)->get();

        $servers = Server::query()->select(['id', 'uuid', 'uuidShort', 'name', 'owner_id'])->orderBy('name')->limit(500);
        if (!$user->root_admin) {
            $servers->where('owner_id', $user->id);
        }

        // Meta is set on the result, not with addMeta(): the injected Fractal builder keeps
        // meta between calls when the controller instance is reused.
        $out = $this->fractal->collection($invites)
            ->transformWith($this->getTransformer(InviteTransformer::class))
            ->toArray();
        $out['meta'] = [
            'can_invite_to_panel' => (bool) $user->root_admin,
            'servers' => $servers->get()->map(fn (Server $s) => ['identifier' => $s->uuidShort, 'name' => $s->name])->values(),
        ];

        return $out;
    }

    /**
     * POST /api/client/invites: returns the invite and its link (shown once).
     */
    public function store(ClientApiRequest $request): array
    {
        $user = $request->user();
        $data = $request->validate([
            'type' => ['required', Rule::in([Invite::TYPE_PANEL, Invite::TYPE_SERVER])],
            'server' => 'required_if:type,server|nullable|string|max:36',
            'preset' => ['required_if:type,server', 'nullable', Rule::in(array_keys(Invite::presets()))],
            'role' => ['nullable', Rule::in([Invite::ROLE_USER, Invite::ROLE_ADMIN])],
            'email' => 'nullable|email|max:191',
            'max_uses' => 'nullable|integer|min:1|max:1000',
            'expires_in_hours' => 'nullable|integer|min:1|max:8760',
        ]);

        $server = null;
        if ($data['type'] === Invite::TYPE_PANEL) {
            if (!$user->root_admin) {
                throw new AccessDeniedHttpException('Only administrators can invite people to create an account.');
            }
        } else {
            $server = $this->ownedServer($user, $data['server']);
        }

        [$invite, $token] = $this->invites->create($user, [
            'type' => $data['type'],
            'server' => $server,
            'preset' => $data['preset'] ?? null,
            'role' => $data['role'] ?? null,
            'email' => $data['email'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'expires_at' => isset($data['expires_in_hours']) ? Carbon::now()->addHours((int) $data['expires_in_hours']) : null,
        ]);
        $invite->load('creator');

        $out = $this->fractal->item($invite)
            ->transformWith($this->getTransformer(InviteTransformer::class))
            ->toArray();
        $out['meta'] = ['url' => InviteService::url($token)];

        return $out;
    }

    /**
     * DELETE /api/client/invites/{uuid}: revoke.
     */
    public function delete(ClientApiRequest $request, string $uuid): JsonResponse
    {
        /** @var Invite|null $invite */
        $invite = $this->manageable($request->user())->where('uuid', $uuid)->first();
        if (is_null($invite)) {
            throw new NotFoundHttpException();
        }
        $this->invites->revoke($invite);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    /**
     * POST /api/client/invites/redeem: the signed-in user accepts a server invite.
     */
    public function redeem(ClientApiRequest $request): array
    {
        $data = $request->validate(['token' => 'required|string|max:128']);
        $invite = $this->invites->find($data['token']);
        if (is_null($invite)) {
            throw new InviteException('This invite link is not valid.');
        }
        $invite = $this->invites->redeem($invite, $request->user());

        return ['object' => 'invite_redemption', 'attributes' => ['server' => $invite->server->uuidShort]];
    }

    /**
     * Invites the user may see and revoke: their own, those for servers they own, or all
     * for administrators.
     */
    private function manageable(User $user): Builder
    {
        $query = Invite::query();
        if (!$user->root_admin) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereIn('server_id', Server::query()->select('id')->where('owner_id', $user->id));
            });
        }

        return $query;
    }

    private function ownedServer(User $user, string $identifier): Server
    {
        /** @var Server|null $server */
        $server = Server::query()->where('uuidShort', $identifier)->orWhere('uuid', $identifier)->first();
        if (is_null($server) || (!$user->root_admin && $server->owner_id !== $user->id)) {
            throw new NotFoundHttpException('Server not found.');
        }

        return $server;
    }
}
