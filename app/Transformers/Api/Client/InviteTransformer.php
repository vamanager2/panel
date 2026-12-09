<?php

namespace Pterodactyl\Transformers\Api\Client;

use Pterodactyl\Models\Invite;

class InviteTransformer extends BaseClientTransformer
{
    public function getResourceName(): string
    {
        return Invite::RESOURCE_NAME;
    }

    public function transform(Invite $invite): array
    {
        return [
            'uuid' => $invite->uuid,
            'type' => $invite->type,
            'status' => $invite->status(),
            'server' => $invite->server ? [
                'identifier' => $invite->server->uuidShort,
                'name' => $invite->server->name,
            ] : null,
            'email' => $invite->email,
            'role' => $invite->role,
            'preset' => $invite->preset,
            'max_uses' => $invite->max_uses,
            'uses' => $invite->uses,
            'created_by' => $invite->creator?->username,
            'expires_at' => $invite->expires_at?->toAtomString(),
            'revoked_at' => $invite->revoked_at?->toAtomString(),
            'last_used_at' => $invite->last_used_at?->toAtomString(),
            'created_at' => $invite->created_at->toAtomString(),
        ];
    }
}
