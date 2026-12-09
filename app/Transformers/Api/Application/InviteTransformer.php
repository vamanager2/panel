<?php

namespace Pterodactyl\Transformers\Api\Application;

use Pterodactyl\Models\Invite;

class InviteTransformer extends BaseTransformer
{
    public function getResourceName(): string
    {
        return Invite::RESOURCE_NAME;
    }

    private static function time(?\DateTimeInterface $t): ?string
    {
        return $t ? \Carbon\CarbonImmutable::instance($t)->setTimezone(self::RESPONSE_TIMEZONE)->toAtomString() : null;
    }

    public function transform(Invite $invite): array
    {
        return [
            'id' => $invite->id,
            'uuid' => $invite->uuid,
            'type' => $invite->type,
            'status' => $invite->status(),
            'server_id' => $invite->server_id,
            'email' => $invite->email,
            'role' => $invite->role,
            'preset' => $invite->preset,
            'permissions' => $invite->permissions ?? [],
            'max_uses' => $invite->max_uses,
            'uses' => $invite->uses,
            'created_by' => $invite->created_by,
            'expires_at' => self::time($invite->expires_at),
            'revoked_at' => self::time($invite->revoked_at),
            'last_used_at' => self::time($invite->last_used_at),
            'created_at' => self::time($invite->created_at),
            'updated_at' => self::time($invite->updated_at),
        ];
    }
}
