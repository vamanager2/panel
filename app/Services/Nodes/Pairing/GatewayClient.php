<?php

namespace Pterodactyl\Services\Nodes\Pairing;

use GuzzleHttp\Client;
use Psr\Log\LoggerInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Talks to vamanager2-gateway's control endpoints.
 */
class GatewayClient
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    protected function client(): Client
    {
        return new Client([
            'base_uri' => rtrim(config('vamanager.gateway.internal_url'), '/') . '/',
            'timeout' => 5,
            'connect_timeout' => 3,
            'headers' => ['X-Gateway-Secret' => (string) config('vamanager.gateway.secret'), 'Accept' => 'application/json'],
        ]);
    }

    /**
     * Drop a node's tunnel now (best effort: a revoked node is refused on reconnect anyway).
     */
    public function disconnect(string $nodeUuid): bool
    {
        try {
            $this->client()->post('internal/control/nodes/' . $nodeUuid . '/disconnect');

            return true;
        } catch (GuzzleException $exception) {
            $this->logger->warning('could not reach the gateway to disconnect node ' . $nodeUuid . ': ' . $exception->getMessage());

            return false;
        }
    }
}
