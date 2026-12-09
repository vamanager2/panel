<?php

namespace Pterodactyl\Repositories\Wings;

use GuzzleHttp\Exception\TransferException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * The node's relay agent (GET/PUT /api/relay).
 *
 * @method \Pterodactyl\Repositories\Wings\DaemonRelayRepository setNode(\Pterodactyl\Models\Node $node)
 */
class DaemonRelayRepository extends DaemonRepository
{
    /**
     * @throws DaemonConnectionException
     */
    public function status(): array
    {
        return $this->send('GET', '/api/relay');
    }

    /**
     * @param array{endpoint: string, site_id: string, secret: string}|null $pangolin
     *
     * @throws DaemonConnectionException
     */
    public function configure(string $provider, ?array $pangolin = null): array
    {
        return $this->send('PUT', '/api/relay', array_filter(['provider' => $provider, 'pangolin' => $pangolin]));
    }

    /**
     * Starts linking a playit account; returns the claim URL the user opens.
     *
     * @throws DaemonConnectionException
     */
    public function linkPlayit(): string
    {
        return $this->send('POST', '/api/relay/playit/link')['claim_url'] ?? '';
    }

    /**
     * @throws DaemonConnectionException
     */
    public function unlinkPlayit(): void
    {
        $this->send('DELETE', '/api/relay/playit');
    }

    private function send(string $method, string $path, ?array $json = null): array
    {
        try {
            $response = $this->getHttpClient()->request($method, $path, is_null($json) ? [] : ['json' => $json]);
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }

        return json_decode($response->getBody()->__toString(), true) ?? [];
    }
}
