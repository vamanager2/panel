<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Minecraft;

use Pterodactyl\Models\Permission;
use Pterodactyl\Services\Minecraft\ProfileLookupService;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class LookupProfileRequest extends ClientApiRequest
{
    /**
     * Lookups are only needed to edit whitelist.json and ops.json.
     */
    public function permission(): string
    {
        return Permission::ACTION_FILE_UPDATE;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:' . ProfileLookupService::NAME_PATTERN],
            'offline' => 'sometimes|boolean',
        ];
    }
}
