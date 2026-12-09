<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Invite;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Invites\InviteService;
use Pterodactyl\Services\Invites\InviteException;

/**
 * The public side of invite links (/invite/{token} in the frontend).
 */
class InviteController extends Controller
{
    public function __construct(private InviteService $invites, private AuthManager $auth)
    {
    }

    /**
     * GET /auth/invites/{token}: what the invite is for.
     */
    public function show(Request $request, string $token): JsonResponse
    {
        $invite = $this->invites->find($token);
        if (is_null($invite)) {
            return new JsonResponse(['errors' => [['detail' => 'This invite link is not valid.']]], 404);
        }
        if (is_null($request->user())) {
            // "Log in" on the invite page brings the user back here afterwards.
            $request->session()->put('url.intended', '/invite/' . $token);
        }

        return new JsonResponse([
            'type' => $invite->type,
            'status' => $invite->status(),
            'server' => $invite->server?->name,
            'preset' => $invite->preset,
            'role' => $invite->role,
            'email' => $invite->email,
            'invited_by' => $invite->creator?->username,
            'expires_at' => $invite->expires_at?->toAtomString(),
            'app_name' => config('app.name'),
        ]);
    }

    /**
     * POST /auth/invites/{token}/register: create an account through the invite and sign in.
     */
    public function register(Request $request, string $token): JsonResponse
    {
        $rules = User::getRules();
        $data = $request->validate([
            'username' => $rules['username'],
            'email' => $rules['email'],
            'name_first' => $rules['name_first'],
            'name_last' => $rules['name_last'],
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);

        $invite = $this->invites->find($token);
        if (is_null($invite)) {
            throw new InviteException('This invite link is not valid.');
        }
        $user = $this->invites->register($invite, $data);

        $this->auth->guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        return new JsonResponse([
            'complete' => true,
            'intended' => $invite->type === Invite::TYPE_SERVER ? '/server/' . $invite->server->uuidShort : '/',
        ]);
    }
}
