<?php

namespace Pterodactyl\Http\Requests\Api\Application\Invites;

use Pterodactyl\Models\Invite;
use Illuminate\Validation\Rule;
use Pterodactyl\Services\Acl\Api\AdminAcl;
use Pterodactyl\Http\Requests\Api\Application\ApplicationApiRequest;

class StoreInviteRequest extends ApplicationApiRequest
{
    protected ?string $resource = AdminAcl::RESOURCE_USERS;

    protected int $permission = AdminAcl::WRITE;

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Invite::TYPE_PANEL, Invite::TYPE_SERVER])],
            'server_id' => 'required_if:type,server|nullable|integer|exists:servers,id',
            'preset' => ['required_if:type,server', 'nullable', Rule::in(array_keys(Invite::presets()))],
            'role' => ['nullable', Rule::in([Invite::ROLE_USER, Invite::ROLE_ADMIN])],
            'email' => 'nullable|email|max:191',
            'max_uses' => 'nullable|integer|min:1|max:1000',
            'expires_at' => 'nullable|date|after:now',
        ];
    }
}
