<?php

namespace Pterodactyl\Services\Relay;

use Pterodactyl\Models\Node;
use Illuminate\Contracts\Container\Container;

class RelayProviderFactory
{
    public function __construct(private Container $container)
    {
    }

    public function for(string $provider): RelayProvider
    {
        return match ($provider) {
            Node::RELAY_PLAYIT => $this->container->make(PlayitProvider::class),
            Node::RELAY_PANGOLIN => $this->container->make(PangolinProvider::class),
            default => $this->container->make(DirectProvider::class),
        };
    }
}
