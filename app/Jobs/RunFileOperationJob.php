<?php

namespace Pterodactyl\Jobs;

use Pterodactyl\Models\Server;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\WithoutRelations;
use Pterodactyl\Services\Files\FileOperationTracker;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Runs a long file operation (compress, decompress) on the node outside of the browser's
 * request, so a large archive cannot hit a proxy's request timeout.
 */
class RunFileOperationJob implements ShouldQueue
{
    use Queueable;

    public const COMPRESS = 'compress';
    public const DECOMPRESS = 'decompress';

    public int $tries = 1;

    // The node call itself may take up to 15 minutes.
    public int $timeout = 16 * 60;

    public function __construct(
        #[WithoutRelations]
        public readonly Server $server,
        public readonly string $operationId,
        public readonly string $type,
        public readonly string $root,
        public readonly array $files,
    ) {
    }

    public function handle(DaemonFileRepository $repository, FileOperationTracker $tracker): void
    {
        try {
            if ($this->type === self::COMPRESS) {
                $file = $repository->setServer($this->server)->compressFiles($this->root, $this->files);
                $tracker->complete($this->operationId, $file);
            } else {
                $repository->setServer($this->server)->decompressFile($this->root, $this->files[0]);
                $tracker->complete($this->operationId);
            }
        } catch (DaemonConnectionException $exception) {
            $tracker->fail($this->operationId, $exception->getMessage());
        } catch (\Throwable $exception) {
            $tracker->fail($this->operationId, 'The node could not complete the operation.');

            throw $exception;
        }
    }
}
