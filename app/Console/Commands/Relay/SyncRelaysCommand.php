<?php

namespace Pterodactyl\Console\Commands\Relay;

use Pterodactyl\Models\Node;
use Illuminate\Console\Command;
use Pterodactyl\Jobs\SyncNodeRelayJob;

class SyncRelaysCommand extends Command
{
    protected $signature = 'p:relay:sync {--node= : Only this node id}';

    protected $description = 'Re-applies relay agents and public game addresses on all nodes.';

    public function handle(): int
    {
        Node::query()
            ->whereNull('revoked_at')
            ->when($this->option('node'), fn ($q, $id) => $q->where('id', $id))
            ->pluck('id')
            ->each(fn (int $id) => SyncNodeRelayJob::dispatch($id, true));

        return self::SUCCESS;
    }
}
