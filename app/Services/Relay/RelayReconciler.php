<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Allocation;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Models\RelayMapping;

/**
 * Makes a node's relay mappings match its allocations: every allocation assigned to a
 * server gets a public address per protocol; addresses of unassigned or deleted
 * allocations, and of a provider the node no longer uses, are removed. Safe to run any
 * number of times; failures are kept on the mapping and retried on the next run.
 */
class RelayReconciler
{
    public function __construct(private RelayProviderFactory $providers, private RelayDnsService $dns)
    {
    }

    public function reconcile(Node $node): void
    {
        $desired = [];
        $allocations = Allocation::query()
            ->where('node_id', $node->id)
            ->whereNotNull('server_id')
            ->with('server.egg')
            ->get();
        foreach ($allocations as $allocation) {
            foreach (self::protocols($allocation) as $protocol) {
                $desired[$allocation->id . ':' . $protocol] = [$allocation, $protocol];
            }
        }

        foreach (RelayMapping::query()->where('node_id', $node->id)->get() as $mapping) {
            $mapping->setRelation('node', $node);
            $key = $mapping->allocation_id . ':' . $mapping->protocol;
            $wanted = $desired[$key] ?? null;
            if (is_null($mapping->allocation_id) || is_null($wanted) || $mapping->provider !== $node->relay_provider || $mapping->local_port !== $wanted[0]->port) {
                $this->remove($mapping);
                continue;
            }

            unset($desired[$key]);
            if ($mapping->status !== RelayMapping::STATUS_ACTIVE) {
                $mapping->setRelation('allocation', $wanted[0]);
                $this->ensure($mapping);
            }
        }

        foreach ($desired as [$allocation, $protocol]) {
            $mapping = new RelayMapping([
                'node_id' => $node->id,
                'allocation_id' => $allocation->id,
                'provider' => $node->relay_provider,
                'protocol' => $protocol,
                'local_ip' => $allocation->ip,
                'local_port' => $allocation->port,
                'status' => RelayMapping::STATUS_PENDING,
            ]);
            $mapping->setRelation('node', $node);
            $mapping->setRelation('allocation', $allocation);
            $this->ensure($mapping);
        }

        foreach (Server::query()->where('node_id', $node->id)->get() as $server) {
            try {
                $this->dns->sync($server);
            } catch (RelayException $exception) {
                Log::warning('relay: DNS update failed', ['server' => $server->uuid, 'error' => $exception->getMessage()]);
            }
        }
    }

    /**
     * Protocols an allocation is published with: the server's primary allocation is the
     * game port (TCP for Java; TCP and UDP for Bedrock, which takes players in over TCP and
     * plays over UDP); extra allocations are usually UDP (Geyser, Simple Voice Chat).
     * allocations.relay_protocol overrides this.
     *
     * @return string[]
     */
    public static function protocols(Allocation $allocation): array
    {
        return match ($allocation->relay_protocol) {
            'both' => [RelayMapping::TCP, RelayMapping::UDP],
            RelayMapping::TCP => [RelayMapping::TCP],
            RelayMapping::UDP => [RelayMapping::UDP],
            default => $allocation->server && $allocation->server->allocation_id === $allocation->id
                ? (self::isBedrock($allocation->server) ? [RelayMapping::TCP, RelayMapping::UDP] : [RelayMapping::TCP])
                : [RelayMapping::UDP],
        };
    }

    public static function isBedrock(Server $server): bool
    {
        return str_contains(strtolower($server->egg->name ?? ''), 'bedrock');
    }

    private function ensure(RelayMapping $mapping): void
    {
        try {
            $this->providers->for($mapping->provider)->ensure($mapping);
        } catch (RelayException $exception) {
            $mapping->status = RelayMapping::STATUS_ERROR;
            $mapping->error = $exception->getMessage();
        }
        $mapping->save();
    }

    private function remove(RelayMapping $mapping): void
    {
        try {
            $this->providers->for($mapping->provider)->remove($mapping);
            $mapping->delete();
        } catch (RelayException $exception) {
            // Keep it detached so a new mapping can take its place; removal is retried.
            $mapping->forceFill([
                'allocation_id' => null,
                'status' => RelayMapping::STATUS_ERROR,
                'error' => 'Could not remove: ' . $exception->getMessage(),
            ])->save();
        }
    }
}
