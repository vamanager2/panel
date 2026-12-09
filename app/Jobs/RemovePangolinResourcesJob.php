<?php

namespace Pterodactyl\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Services\Relay\PangolinClient;

/**
 * Removes a deleted node's resources and site from the Pangolin server.
 */
class RemovePangolinResourcesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;
    public array $backoff = [30, 120, 600, 1800];

    /**
     * @param int[] $resourceIds
     */
    public function __construct(public array $resourceIds, public ?int $siteId)
    {
    }

    public function handle(PangolinClient $client): void
    {
        if (!PangolinClient::configured()) {
            return;
        }
        foreach ($this->resourceIds as $id) {
            $client->deleteResource($id);
        }
        // Retries start over; deleting what is already gone is a no-op (404).
        if ($this->siteId) {
            $client->deleteSite($this->siteId);
        }
    }
}
