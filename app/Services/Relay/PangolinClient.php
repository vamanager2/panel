<?php

namespace Pterodactyl\Services\Relay;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

/**
 * Pangolin Integration API (https://docs.pangolin.net/manage/integration-api), using
 * only documented routes from its OpenAPI description:
 *
 *   GET    /org/{orgId}/pick-site-defaults   credentials for a new site
 *   PUT    /org/{orgId}/site                 create a site (the node's connector)
 *   GET    /site/{siteId}                    site status (online)
 *   PUT    /org/{orgId}/resource             create a raw TCP/UDP resource (proxyPort)
 *   PUT    /resource/{resourceId}/target     point it at the node
 *   DELETE /resource/{resourceId}
 *   DELETE /site/{siteId}
 */
class PangolinClient
{
    public static function configured(): bool
    {
        $c = config('vamanager.relay.pangolin');

        return !empty($c['url']) && !empty($c['api_url']) && !empty($c['api_key']) && !empty($c['org_id']);
    }

    /**
     * The address players connect to (the Pangolin server).
     */
    public static function publicHost(): string
    {
        $c = config('vamanager.relay.pangolin');

        return $c['public_host'] ?: (string) parse_url((string) $c['url'], PHP_URL_HOST);
    }

    /**
     * Creates a site for a node; returns [siteId, connector id, connector secret].
     *
     * @return array{0: int, 1: string, 2: string}
     */
    public function createSite(string $name): array
    {
        $org = rawurlencode(config('vamanager.relay.pangolin.org_id'));
        $defaults = $this->call('GET', "/org/$org/pick-site-defaults");
        // Same fields Pangolin's own "create site" form sends.
        $site = $this->call('PUT', "/org/$org/site", array_filter([
            'name' => $name,
            'type' => 'newt',
            'exitNodeId' => (int) $defaults['exitNodeId'],
            'newtId' => $defaults['newtId'],
            'secret' => $defaults['newtSecret'],
            'address' => $defaults['clientAddress'] ?? null,
            'subnet' => $defaults['subnet'],
        ], fn ($v) => !is_null($v)));

        return [(int) $site['siteId'], (string) $defaults['newtId'], (string) $defaults['newtSecret']];
    }

    public function siteOnline(int $siteId): bool
    {
        return (bool) ($this->call('GET', "/site/$siteId")['online'] ?? false);
    }

    public function deleteSite(int $siteId): void
    {
        $this->call('DELETE', "/site/$siteId", null, true);
    }

    /**
     * Creates a raw resource on the Pangolin server's $port that forwards to the node;
     * returns the resource id.
     */
    public function createResource(string $name, string $protocol, int $port, int $siteId, string $targetIp, int $targetPort): int
    {
        $org = rawurlencode(config('vamanager.relay.pangolin.org_id'));
        $resource = $this->call('PUT', "/org/$org/resource", [
            'name' => $name,
            'mode' => $protocol,
            'proxyPort' => $port,
        ]);
        $id = (int) $resource['resourceId'];

        try {
            $this->call('PUT', "/resource/$id/target", [
                'siteId' => $siteId,
                'ip' => $targetIp,
                'port' => $targetPort,
                'mode' => $protocol,
                'enabled' => true,
            ]);
        } catch (RelayException $exception) {
            $this->deleteResource($id);
            throw $exception;
        }

        return $id;
    }

    public function deleteResource(int $resourceId): void
    {
        $this->call('DELETE', "/resource/$resourceId", null, true);
    }

    /**
     * @throws RelayException
     */
    private function call(string $method, string $path, ?array $body = null, bool $missingOk = false): array
    {
        $c = config('vamanager.relay.pangolin');
        try {
            /** @var Response $response */
            $response = Http::withToken((string) $c['api_key'])
                ->acceptJson()
                ->timeout(15)
                ->send($method, rtrim((string) $c['api_url'], '/') . $path, is_null($body) ? [] : ['json' => $body]);
        } catch (ConnectionException $exception) {
            throw new RelayException('Pangolin is not reachable: ' . $exception->getMessage(), 0, $exception);
        }

        if ($missingOk && $response->status() === 404) {
            return [];
        }
        if ($response->failed()) {
            $message = $response->json('message') ?: $response->reason();
            throw new RelayException("Pangolin refused the request ($method $path): $message");
        }

        return $response->json('data') ?? [];
    }
}
