<?php

namespace Pterodactyl\Services\Invites;

use Ramsey\Uuid\Uuid;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\Invite;
use Pterodactyl\Models\Server;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\InviteRedemption;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Notification;
use Pterodactyl\Notifications\InviteReceived;
use Pterodactyl\Services\Users\UserCreationService;
use Pterodactyl\Services\Subusers\SubuserCreationService;

/**
 * Creates and redeems invites. Links carry a random token; only its hash is stored.
 */
class InviteService
{
    public function __construct(
        private ConnectionInterface $connection,
        private UserCreationService $users,
        private SubuserCreationService $subusers,
    ) {
    }

    public static function url(string $token): string
    {
        return rtrim((string) config('app.url'), '/') . '/invite/' . $token;
    }

    /**
     * Creates an invite and returns it with its token (shown once, or emailed).
     *
     * $data: type, server (Server, for server invites), role, preset, email, max_uses,
     * expires_at (Carbon|null).
     *
     * @return array{0: Invite, 1: string}
     */
    public function create(?User $creator, array $data): array
    {
        $type = $data['type'] ?? null;
        $email = isset($data['email']) && $data['email'] !== '' ? Str::lower(trim($data['email'])) : null;
        $attributes = [
            'uuid' => Uuid::uuid4()->toString(),
            'type' => $type,
            'created_by' => $creator?->id,
            'email' => $email,
            // An emailed invite is for that person only.
            'max_uses' => $email ? 1 : ($data['max_uses'] ?? null),
            'expires_at' => $data['expires_at'] ?? null,
        ];

        if ($type === Invite::TYPE_PANEL) {
            $role = $data['role'] ?? Invite::ROLE_USER;
            if (!in_array($role, [Invite::ROLE_USER, Invite::ROLE_ADMIN], true)) {
                throw new InviteException('Choose the role new users get.');
            }
            $attributes['role'] = $role;
        } elseif ($type === Invite::TYPE_SERVER) {
            $server = $data['server'] ?? null;
            $presets = Invite::presets();
            $preset = $data['preset'] ?? null;
            if (!$server instanceof Server) {
                throw new InviteException('Choose the server to invite people to.');
            }
            if (!isset($presets[$preset])) {
                throw new InviteException('Choose what invited people may do (Viewer, Operator or Co-owner).');
            }
            $attributes['server_id'] = $server->id;
            $attributes['preset'] = $preset;
            $attributes['permissions'] = $presets[$preset];
        } else {
            throw new InviteException('Unknown invite type.');
        }

        $token = Str::random(40);
        $attributes['token_hash'] = Invite::hashToken($token);

        /** @var Invite $invite */
        $invite = Invite::query()->create($attributes);
        $invite->setRelation('server', $data['server'] ?? null);

        if ($email) {
            Notification::route('mail', $email)->notify(new InviteReceived($invite, self::url($token), $creator?->username));
        }

        Activity::event('user:invite.create')
            ->property(['invite' => $invite->uuid, 'type' => $invite->type, 'server' => $invite->server?->uuid, 'email' => $email])
            ->log();

        return [$invite, $token];
    }

    /**
     * The invite for a link token (whatever its status), or null.
     */
    public function find(string $token): ?Invite
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }

        return Invite::query()->with('server', 'creator')->where('token_hash', Invite::hashToken($token))->first();
    }

    public function revoke(Invite $invite): void
    {
        if (is_null($invite->revoked_at)) {
            $invite->update(['revoked_at' => Carbon::now()]);
            Activity::event('user:invite.revoke')->property(['invite' => $invite->uuid])->log();
        }
    }

    /**
     * A signed-in user accepts a server invite.
     */
    public function redeem(Invite $invite, User $user): Invite
    {
        if ($invite->type !== Invite::TYPE_SERVER) {
            throw new InviteException('This invite is for creating a new account, and you already have one.');
        }

        return $this->connection->transaction(function () use ($invite, $user) {
            $invite = $this->lockUsable($invite);
            $this->assertEmail($invite, $user->email);
            if ($invite->redemptions()->where('user_id', $user->id)->exists()) {
                throw new InviteException('You have already used this invite.');
            }

            $this->subusers->handle($invite->server, $user->email, $invite->permissions ?? []);
            $this->recordUse($invite, $user);

            return $invite;
        });
    }

    /**
     * Someone without an account signs up through an invite. Server invites also make the
     * new user a subuser.
     *
     * $data: username, email, name_first, name_last, password.
     */
    public function register(Invite $invite, array $data): User
    {
        return $this->connection->transaction(function () use ($invite, $data) {
            $invite = $this->lockUsable($invite);
            $email = Str::lower(trim($data['email']));
            $this->assertEmail($invite, $email);

            $user = $this->users->handle([
                'email' => $email,
                'username' => $data['username'],
                'name_first' => $data['name_first'],
                'name_last' => $data['name_last'],
                'password' => $data['password'],
                'root_admin' => $invite->type === Invite::TYPE_PANEL && $invite->role === Invite::ROLE_ADMIN,
            ]);

            if ($invite->type === Invite::TYPE_SERVER) {
                $this->subusers->handle($invite->server, $user->email, $invite->permissions ?? []);
            }
            $this->recordUse($invite, $user);

            return $user;
        });
    }

    /**
     * Locks the invite row (so concurrent uses cannot exceed max_uses) and checks it can
     * still be used.
     */
    private function lockUsable(Invite $invite): Invite
    {
        /** @var Invite|null $locked */
        $locked = Invite::query()->with('server')->whereKey($invite->id)->lockForUpdate()->first();
        if (is_null($locked)) {
            throw new InviteException('This invite does not exist.');
        }
        switch ($locked->status()) {
            case Invite::STATUS_REVOKED:
                throw new InviteException('This invite was revoked.');
            case Invite::STATUS_EXPIRED:
                throw new InviteException('This invite has expired.');
            case Invite::STATUS_USED:
                throw new InviteException('This invite has already been used.');
        }
        if ($locked->type === Invite::TYPE_SERVER && is_null($locked->server)) {
            throw new InviteException('The server of this invite no longer exists.');
        }

        return $locked;
    }

    private function assertEmail(Invite $invite, string $email): void
    {
        if (!is_null($invite->email) && Str::lower($email) !== $invite->email) {
            throw new InviteException('This invite was sent to a different email address.');
        }
    }

    private function recordUse(Invite $invite, User $user): void
    {
        InviteRedemption::query()->create(['invite_id' => $invite->id, 'user_id' => $user->id, 'created_at' => Carbon::now()]);
        $invite->increment('uses', 1, ['last_used_at' => Carbon::now()]);

        Activity::event('user:invite.use')
            ->actor($user)
            ->property(['invite' => $invite->uuid, 'type' => $invite->type, 'server' => $invite->server?->uuid])
            ->log();
    }
}
