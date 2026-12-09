<?php

namespace Pterodactyl\Services\Files;

use Ramsey\Uuid\Uuid;
use Pterodactyl\Models\Server;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Tracks file operations that run as queued jobs (compress, decompress), so no browser
 * request has to stay open while a node archives a large world. Proxies such as
 * Cloudflare end requests after 100 seconds.
 */
class FileOperationTracker
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    private const TTL = 6 * 3600;

    public function __construct(private Cache $cache)
    {
    }

    public function start(Server $server, string $type): string
    {
        $id = Uuid::uuid4()->toString();
        $this->put($id, ['server_id' => $server->id, 'type' => $type, 'status' => self::STATUS_RUNNING]);

        return $id;
    }

    public function complete(string $id, ?array $result = null): void
    {
        $this->update($id, ['status' => self::STATUS_COMPLETED, 'result' => $result]);
    }

    public function fail(string $id, string $error): void
    {
        $this->update($id, ['status' => self::STATUS_FAILED, 'error' => $error]);
    }

    /**
     * The operation, if it exists and belongs to the server.
     */
    public function find(Server $server, string $id): ?array
    {
        $op = $this->cache->get($this->key($id));

        return is_array($op) && ($op['server_id'] ?? null) === $server->id ? $op + ['id' => $id] : null;
    }

    private function update(string $id, array $values): void
    {
        $op = $this->cache->get($this->key($id));
        if (is_array($op)) {
            $this->put($id, array_merge($op, $values));
        }
    }

    private function put(string $id, array $op): void
    {
        $this->cache->put($this->key($id), $op, self::TTL);
    }

    private function key(string $id): string
    {
        return 'file-operation:' . $id;
    }
}
