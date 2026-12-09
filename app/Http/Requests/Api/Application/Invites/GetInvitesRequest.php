<?php

namespace Pterodactyl\Http\Requests\Api\Application\Invites;

use Pterodactyl\Services\Acl\Api\AdminAcl;
use Pterodactyl\Http\Requests\Api\Application\ApplicationApiRequest;

/**
 * Invites create users, so they use the API key's "users" permission.
 */
class GetInvitesRequest extends ApplicationApiRequest
{
    protected ?string $resource = AdminAcl::RESOURCE_USERS;

    protected int $permission = AdminAcl::READ;
}
