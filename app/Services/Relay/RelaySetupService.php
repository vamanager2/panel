<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\Node;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Repositories\Wings\DaemonRelayRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Configures the relay agent on a node and reports its status.
 */
class RelaySetupService
{
    public function __construct(private DaemonRelayRepository $daemon, private PangolinClient $pangolin)
    {
    }

    /**
     * Pushes the node's provider (and Pangolin credentials) to the node. Creates the
     * node's Pangolin site the first time.
     *
     * @throws RelayException
     * @throws DaemonConnectionException
     */
    public function apply(Node $node): array
    {
        $pangolin = null;
        if ($node->relay_provider === Node::RELAY_PANGOLIN) {
            if (!PangolinClient::configured()) {
                throw new RelayException('Pangolin is not set up on this Panel. An admin can add it under Settings > Relay.');
            }
            if (empty($node->relay_site_id)) {
                [$siteId, $identifier, $secret] = $this->pangolin->createSite('vamanager2-' . $node->name);
                $node->forceFill([
                    'relay_site_id' => $siteId,
                    'relay_site_identifier' => $identifier,
                    'relay_site_secret' => $secret,
                ])->save();
            }
            $pangolin = [
                'endpoint' => rtrim(config('vamanager.relay.pangolin.url'), '/'),
                'site_id' => $node->relay_site_identifier,
                'secret' => $node->relay_site_secret,
            ];
        }

        $status = $this->daemon->setNode($node)->configure($node->relay_provider, $pangolin);
        Cache::forget($this->cacheKey($node));

        return $status;
    }

    /**
     * Re-applies the configuration when the node lost it or runs another provider (e.g.
     * after it was reinstalled). Called whenever the node connects.
     *
     * @throws RelayException
     * @throws DaemonConnectionException
     */
    public function syncAgent(Node $node): void
    {
        $status = $this->daemon->setNode($node)->status();
        $mismatch = ($status['provider'] ?? null) !== $node->relay_provider;
        $unconfigured = $node->relay_provider === Node::RELAY_PANGOLIN && empty($status['pangolin']['configured']);
        if ($mismatch || $unconfigured) {
            $this->apply($node);
        }
    }

    /**
     * The relay state shown in the Panel: the node's agent and, for Pangolin, whether
     * the site is online on the Pangolin server. Cached briefly; pages poll it.
     */
    public function status(Node $node, bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget($this->cacheKey($node));
        }

        return Cache::remember($this->cacheKey($node), 10, function () use ($node) {
            if ($node->isTunnel() && !$node->connected) {
                return ['state' => 'offline', 'error' => 'The node is offline.'];
            }
            try {
                $status = $this->daemon->setNode($node)->status();
            } catch (DaemonConnectionException) {
                return ['state' => 'offline', 'error' => 'The node did not answer.'];
            }
            if ($node->relay_provider === Node::RELAY_PANGOLIN && ($status['state'] ?? '') === 'ok' && $node->relay_site_id && PangolinClient::configured()) {
                try {
                    if (!$this->pangolin->siteOnline($node->relay_site_id)) {
                        $status['state'] = 'starting';
                        $status['error'] = 'The connector runs but has not reached the Pangolin server yet.';
                    }
                } catch (RelayException $exception) {
                    $status['error'] = $exception->getMessage();
                }
            }
            if (($status['provider'] ?? $node->relay_provider) !== $node->relay_provider) {
                $status['state'] = 'starting';
            }

            return $status;
        });
    }

    private function cacheKey(Node $node): string
    {
        return 'relay:status:' . $node->id;
    }
}
