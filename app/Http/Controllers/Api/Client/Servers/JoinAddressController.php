<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Pterodactyl\Models\Server;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\RelayMapping;
use Pterodactyl\Jobs\SyncNodeRelayJob;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Relay\RelayAddress;
use Pterodactyl\Services\Relay\PlayitProvider;
use Pterodactyl\Services\Relay\RelayDnsService;
use Pterodactyl\Services\Relay\RelayReconciler;
use Pterodactyl\Services\Relay\RelaySetupService;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\Network\UpdateJoinAddressRequest;

/**
 * The "Join address" box: the public addresses players use to reach the server.
 */
class JoinAddressController extends ClientApiController
{
    public function __construct(private RelaySetupService $setup)
    {
        parent::__construct();
    }

    /**
     * GET /api/client/servers/{server}/network/join.
     */
    public function index(ClientApiRequest $request, Server $server): array
    {
        $node = $server->node;
        $mappings = RelayMapping::query()
            ->whereIn('allocation_id', $server->allocations()->pluck('id'))
            ->with(['allocation', 'node'])
            ->get()
            ->sortBy(fn (RelayMapping $m) => [$m->allocation_id !== $server->allocation_id, $m->local_port, $m->protocol]);

        $status = $this->setup->status($node);
        $bedrock = RelayReconciler::isBedrock($server);

        return [
            'object' => 'join_address',
            'attributes' => [
                'provider' => $node->relay_provider,
                'relay_state' => $status['state'] ?? 'starting',
                'relay_error' => $status['error'] ?? null,
                'dns_name' => RelayDnsService::fqdn($server),
                'bedrock' => $bedrock,
                'addresses' => $mappings->values()->map(fn (RelayMapping $m) => [
                    'id' => $m->id,
                    'primary' => $m->allocation_id === $server->allocation_id,
                    'protocol' => $m->protocol,
                    'local_port' => $m->local_port,
                    'status' => $m->status,
                    'address' => $m->public_address,
                    'error' => $m->error,
                    'instructions' => $m->provider === 'playit' ? PlayitProvider::instructions($m, $bedrock) : null,
                ])->all(),
            ],
        ];
    }

    /**
     * PUT /api/client/servers/{server}/network/join/{mapping} {address}: the address playit
     * gave the tunnel the user created by hand.
     */
    public function update(UpdateJoinAddressRequest $request, Server $server, int $mapping): array
    {
        /** @var RelayMapping $model */
        $model = RelayMapping::query()
            ->whereKey($mapping)
            ->whereIn('allocation_id', $server->allocations()->pluck('id'))
            ->where('provider', 'playit')
            ->firstOrFail();

        $address = $request->input('address');
        if (!empty($address)) {
            $address = RelayAddress::normalize($address);
            if (is_null($address)) {
                throw new DisplayException('Paste the address with its port, as playit shows it, like 147.185.221.10:25565 or example.gl.at.ply.gg:25565.');
            }
        }
        $model->forceFill([
            'public_address' => $address ?: null,
            'status' => $address ? RelayMapping::STATUS_ACTIVE : RelayMapping::STATUS_MANUAL,
            'error' => null,
        ])->save();
        SyncNodeRelayJob::dispatchFor($server->node_id);

        Activity::event('server:relay.address')->property(['port' => $model->local_port, 'address' => $address])->log();

        return $this->index($request, $server);
    }
}
