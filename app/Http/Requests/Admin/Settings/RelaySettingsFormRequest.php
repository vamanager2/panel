<?php

namespace Pterodactyl\Http\Requests\Admin\Settings;

use Pterodactyl\Models\Node;
use Illuminate\Validation\Rule;
use Pterodactyl\Http\Requests\Admin\AdminFormRequest;

class RelaySettingsFormRequest extends AdminFormRequest
{
    public function rules(): array
    {
        return [
            'vamanager:relay:default_provider' => ['required', Rule::in(Node::RELAY_PROVIDERS)],
            'vamanager:relay:pangolin:url' => 'nullable|url:https,http|max:191',
            'vamanager:relay:pangolin:api_url' => 'nullable|url:https,http|max:191',
            'vamanager:relay:pangolin:api_key' => 'nullable|string|max:512',
            'vamanager:relay:pangolin:org_id' => 'nullable|string|max:191',
            'vamanager:relay:pangolin:public_host' => ['nullable', 'string', 'max:191', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'vamanager:relay:pangolin:port_range' => ['nullable', 'regex:/^\d{1,5}-\d{1,5}$/'],
            'vamanager:relay:dns:cloudflare_token' => 'nullable|string|max:512',
            'vamanager:relay:dns:zone_id' => 'nullable|alpha_num|max:64',
            'vamanager:relay:dns:domain' => ['nullable', 'string', 'max:191', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/i'],
        ];
    }

    public function attributes(): array
    {
        return [
            'vamanager:relay:default_provider' => 'Default provider',
            'vamanager:relay:pangolin:url' => 'Pangolin dashboard URL',
            'vamanager:relay:pangolin:api_url' => 'Pangolin API URL',
            'vamanager:relay:pangolin:api_key' => 'Pangolin API key',
            'vamanager:relay:pangolin:org_id' => 'Pangolin organization ID',
            'vamanager:relay:pangolin:public_host' => 'Pangolin public host',
            'vamanager:relay:pangolin:port_range' => 'Public port range',
            'vamanager:relay:dns:cloudflare_token' => 'Cloudflare API token',
            'vamanager:relay:dns:zone_id' => 'Cloudflare zone ID',
            'vamanager:relay:dns:domain' => 'Game domain',
        ];
    }
}
