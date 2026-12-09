<?php

namespace Pterodactyl\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Services\Relay\RelayDnsService;

/**
 * Removes the DNS records of a deleted server.
 */
class RemoveRelayDnsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public array $records)
    {
    }

    public function handle(RelayDnsService $dns): void
    {
        $dns->removeRecords($this->records);
    }
}
