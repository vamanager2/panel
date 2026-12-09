<?php

namespace Pterodactyl\Jobs;

use Pterodactyl\Models\Node;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Pterodactyl\Services\Relay\RelayException;
use Pterodactyl\Services\Relay\RelayReconciler;
use Pterodactyl\Services\Relay\RelaySetupService;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Brings a node's relay up to date: re-applies the agent configuration if the node lost
 * it (reinstall, new disk) and reconciles the public addresses of its allocations.
 * Dispatched when servers or allocations change, when the node connects, and every few
 * minutes as a safety net.
 */
class SyncNodeRelayJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;
    public int $uniqueFor = 120;

    public function __construct(public int $nodeId, public bool $syncAgent = false)
    {
    }

    public function uniqueId(): string
    {
        return $this->nodeId . ($this->syncAgent ? ':agent' : '');
    }

    /**
     * Queues a sync for the node once the current transaction (if any) commits.
     */
    public static function dispatchFor(?int $nodeId, bool $syncAgent = false): void
    {
        if (!empty($nodeId)) {
            self::dispatch($nodeId, $syncAgent)->afterCommit();
        }
    }

    public function handle(RelaySetupService $setup, RelayReconciler $reconciler): void
    {
        $node = Node::query()->find($this->nodeId);
        if (is_null($node) || $node->isRevoked()) {
            return;
        }

        if ($this->syncAgent && (!$node->isTunnel() || $node->connected)) {
            try {
                $setup->syncAgent($node);
            } catch (DaemonConnectionException|RelayException $exception) {
                Log::info('relay: could not configure the node agent', ['node' => $node->uuid, 'error' => $exception->getMessage()]);
            }
        }

        $reconciler->reconcile($node);
    }
}
