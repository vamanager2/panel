<?php

namespace Pterodactyl\Services\Relay;

use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\RelayMapping;
use Illuminate\Http\Client\ConnectionException;

/**
 * Optional friendly names in Cloudflare DNS: <name>.<domain> points at the server's relay
 * address (CNAME, or A/AAAA for an IP) and, for Java servers, an SRV record
 * _minecraft._tcp.<name>.<domain> carries the port, so players type only the name.
 */
class RelayDnsService
{
    private const API = 'https://api.cloudflare.com/client/v4';

    public static function configured(): bool
    {
        $c = config('vamanager.relay.dns');

        return !empty($c['cloudflare_token']) && !empty($c['zone_id']) && !empty($c['domain']);
    }

    public static function domain(): string
    {
        return strtolower(trim((string) config('vamanager.relay.dns.domain'), '. '));
    }

    /**
     * Creates, updates or removes the server's records to match its relay address.
     *
     * @throws RelayException
     */
    public function sync(Server $server): void
    {
        if (!self::configured()) {
            return;
        }

        $mapping = RelayMapping::query()
            ->where('allocation_id', $server->allocation_id)
            ->where('status', RelayMapping::STATUS_ACTIVE)
            ->whereNotNull('public_address')
            ->orderByRaw("protocol = 'tcp' desc")
            ->first();
        if (is_null($mapping)) {
            $this->removeFor($server);

            return;
        }

        $name = $server->dns_name ?: $this->uniqueName($server);
        $fqdn = $name . '.' . self::domain();
        [$host, $port] = RelayAddress::split($mapping->public_address);

        $wanted = [
            'host' => [
                'type' => filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 'AAAA' : (filter_var($host, FILTER_VALIDATE_IP) ? 'A' : 'CNAME'),
                'name' => $fqdn,
                'content' => $host,
                'ttl' => 60,
                'proxied' => false,
            ],
        ];
        // Bedrock does not look up SRV records: its players type the port.
        if ($mapping->protocol === RelayMapping::TCP && !RelayReconciler::isBedrock($server)) {
            $wanted['srv'] = [
                'type' => 'SRV',
                'name' => '_minecraft._tcp.' . $fqdn,
                'data' => ['priority' => 0, 'weight' => 5, 'port' => $port, 'target' => $fqdn],
                'ttl' => 60,
            ];
        }

        $records = $server->dns_records ?? [];
        foreach ($records as $key => $record) {
            if (!isset($wanted[$key])) {
                $this->deleteRecord($record['id']);
                unset($records[$key]);
            }
        }
        foreach ($wanted as $key => $body) {
            $hash = md5(json_encode($body));
            $existing = $records[$key] ?? null;
            if ($existing && $existing['hash'] === $hash) {
                continue;
            }
            $id = $existing
                ? $this->call('PUT', '/dns_records/' . $existing['id'], $body)['id'] ?? $existing['id']
                : $this->call('POST', '/dns_records', $body)['id'];
            $records[$key] = ['id' => $id, 'hash' => $hash, 'name' => $body['name'], 'type' => $body['type']];
        }

        $server->forceFill(['dns_name' => $name, 'dns_records' => $records])->saveQuietly();
    }

    /**
     * Removes the server's records (server deleted or no relay address any more).
     *
     * @throws RelayException
     */
    public function removeFor(Server $server): void
    {
        if (empty($server->dns_records)) {
            return;
        }
        $this->removeRecords($server->dns_records);
        if ($server->exists) {
            $server->forceFill(['dns_records' => null])->saveQuietly();
        }
    }

    /**
     * @throws RelayException
     */
    public function removeRecords(array $records): void
    {
        if (!self::configured()) {
            return;
        }
        foreach ($records as $record) {
            $this->deleteRecord($record['id']);
        }
    }

    public static function fqdn(Server $server): ?string
    {
        return self::configured() && $server->dns_name && !empty($server->dns_records)
            ? $server->dns_name . '.' . self::domain()
            : null;
    }

    private function uniqueName(Server $server): string
    {
        $base = Str::limit(Str::slug($server->name), 40, '') ?: 'server';
        $name = $base;
        if (Server::query()->where('dns_name', $name)->where('id', '!=', $server->id)->exists()) {
            $name = $base . '-' . substr($server->uuidShort, 0, 4);
        }

        return $name;
    }

    private function deleteRecord(string $id): void
    {
        $this->call('DELETE', '/dns_records/' . $id, null, true);
    }

    /**
     * @throws RelayException
     */
    private function call(string $method, string $path, ?array $body = null, bool $missingOk = false): array
    {
        $c = config('vamanager.relay.dns');
        try {
            $response = Http::withToken((string) $c['cloudflare_token'])
                ->acceptJson()
                ->timeout(15)
                ->send($method, self::API . '/zones/' . rawurlencode((string) $c['zone_id']) . $path, is_null($body) ? [] : ['json' => $body]);
        } catch (ConnectionException $exception) {
            throw new RelayException('Cloudflare is not reachable: ' . $exception->getMessage(), 0, $exception);
        }
        if ($missingOk && $response->status() === 404) {
            return [];
        }
        if ($response->failed() || $response->json('success') === false) {
            $error = $response->json('errors.0.message') ?: $response->reason();
            throw new RelayException("Cloudflare refused the DNS change: $error");
        }

        return $response->json('result') ?? [];
    }
}
