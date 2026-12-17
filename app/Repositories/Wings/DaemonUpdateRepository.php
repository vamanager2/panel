<?php

namespace Pterodactyl\Repositories\Wings;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\TransferException;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * A Windows node updating itself (GET/POST /api/system/update), and what it runs.
 *
 * @method \Pterodactyl\Repositories\Wings\DaemonUpdateRepository setNode(\Pterodactyl\Models\Node $node)
 */
class DaemonUpdateRepository extends DaemonRepository
{
    public const TOO_OLD = 'This node runs a version that cannot update itself from the Panel. '
        . 'Run the new installer on that computer once; later updates can come from here.';

    /**
     * {state: idle|downloading|waiting|installing|failed|unsupported, version, error,
     * downloaded, size, install_at}.
     *
     * @throws DaemonConnectionException
     */
    public function status(): array
    {
        return $this->send('GET', '/api/system/update');
    }

    /**
     * Sends a signed release. The node checks it before it answers, and refuses one that
     * is not signed, not newer or not for it, with a reason that is shown as is.
     *
     * @throws DaemonConnectionException
     * @throws DisplayException
     */
    public function start(array $signed, int $warnSeconds): array
    {
        try {
            return $this->send('POST', '/api/system/update', ['release' => $signed, 'warn_seconds' => $warnSeconds], true);
        } catch (ClientException $exception) {
            if ($exception->getResponse()->getStatusCode() === 404) {
                throw new DisplayException(self::TOO_OLD);
            }
            $body = json_decode($exception->getResponse()->getBody()->__toString(), true);
            throw new DisplayException('The node refused the update: ' . ($body['error'] ?? $exception->getMessage()));
        }
    }

    /**
     * The servers on the node: [{uuid, state}].
     *
     * @throws DaemonConnectionException
     */
    public function servers(): array
    {
        return array_map(fn ($s) => [
            'uuid' => $s['configuration']['uuid'] ?? null,
            'state' => $s['state'] ?? 'offline',
        ], $this->send('GET', '/api/servers'));
    }

    /**
     * @throws DaemonConnectionException
     * @throws ClientException when $rethrowClientErrors
     */
    private function send(string $method, string $path, ?array $json = null, bool $rethrowClientErrors = false): array
    {
        try {
            $response = $this->getHttpClient()->request($method, $path, is_null($json) ? [] : ['json' => $json]);
        } catch (ClientException $exception) {
            if ($rethrowClientErrors) {
                throw $exception;
            }
            throw new DaemonConnectionException($exception);
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }

        return json_decode($response->getBody()->__toString(), true) ?? [];
    }
}
