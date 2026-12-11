<?php

namespace Pterodactyl\Tests\Integration\Services\Relay;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\RelayMapping;
use Pterodactyl\Services\Relay\PlayitProvider;
use Pterodactyl\Services\Relay\RelayReconciler;
use Pterodactyl\Services\Servers\EnvironmentService;
use Pterodactyl\Services\Eggs\EggConfigurationService;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

/**
 * Bedrock is told the public address of its UDP game port, so players behind a relay or
 * a router can connect.
 */
class RelayEnvironmentTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        RelayMapping::query()->delete();
        Server::query()->forceDelete();
        Allocation::query()->forceDelete();
        Node::query()->forceDelete();
        Location::query()->forceDelete();
        User::query()->forceDelete();

        parent::tearDown();
    }

    private function bedrockServer(string $provider): Server
    {
        $egg = Egg::query()->where('name', 'Bedrock Dedicated Server')->firstOrFail();
        $server = $this->createServerModel(['egg_id' => $egg->id]);
        $server->node->forceFill(['relay_provider' => $provider])->save();

        return $server->fresh(['node', 'egg', 'allocation']);
    }

    private function udpMapping(Server $server, string $provider, ?string $address): RelayMapping
    {
        return RelayMapping::query()->create([
            'node_id' => $server->node_id,
            'allocation_id' => $server->allocation_id,
            'provider' => $provider,
            'protocol' => RelayMapping::UDP,
            'local_ip' => '0.0.0.0',
            'local_port' => $server->allocation->port,
            'public_address' => $address,
            'status' => $address ? RelayMapping::STATUS_ACTIVE : RelayMapping::STATUS_MANUAL,
        ]);
    }

    private function environment(Server $server): array
    {
        return $this->app->make(EnvironmentService::class)->handle($server);
    }

    public function testBedrockIsPublishedOverTcpAndUdp(): void
    {
        $server = $this->bedrockServer(Node::RELAY_DIRECT);
        $server->node->forceFill(['relay_public_host' => 'home.example.com'])->save();

        $this->app->make(RelayReconciler::class)->reconcile($server->node->fresh());

        $mappings = RelayMapping::query()->where('allocation_id', $server->allocation_id)->orderBy('protocol')->get();
        $this->assertSame(['tcp', 'udp'], $mappings->pluck('protocol')->all());

        // playit: plain tunnels; its "Minecraft Bedrock" type is for the older RakNet protocol.
        $this->assertSame('TCP (protocol)', PlayitProvider::instructions($mappings[0], true)['tunnel_type']);
        $this->assertSame('UDP (protocol)', PlayitProvider::instructions($mappings[1], true)['tunnel_type']);
        $this->assertSame('Minecraft Java (game)', PlayitProvider::instructions($mappings[0])['tunnel_type']);
    }

    public function testBedrockGetsNoSrvRecord(): void
    {
        config()->set('vamanager.relay.dns', ['cloudflare_token' => 'cf', 'zone_id' => 'zone1', 'domain' => 'play.example.com']);
        Http::fake(['*' => Http::response(['success' => true, 'result' => ['id' => 'rec1']])]);
        $server = $this->bedrockServer(Node::RELAY_DIRECT);
        $server->node->forceFill(['relay_public_host' => 'home.example.com'])->save();

        $this->app->make(RelayReconciler::class)->reconcile($server->node->fresh());

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['type'] === 'CNAME');
        Http::assertNotSent(fn (Request $r) => $r['type'] === 'SRV');
    }

    public function testRelayWithADifferentPublicPort(): void
    {
        $server = $this->bedrockServer(Node::RELAY_PLAYIT);
        $port = $server->allocation->port;
        $this->udpMapping($server, 'playit', '203.0.113.10:29489');

        $env = $this->environment($server);

        $this->assertSame('203.0.113.10', $env['RELAY_PUBLIC_IP']);
        $this->assertSame("29489:$port", $env['RELAY_UDP_PORTS']);

        // The Bedrock egg as shipped writes them to server.properties.
        $seed = json_decode(file_get_contents(base_path('database/Seeders/eggs/minecraft/egg-bedrock.json')), true);
        $server->egg->config_files = $seed['config']['files'];
        $find = $this->app->make(EggConfigurationService::class)->handle($server)['configs'];
        $find = collect($find)->firstWhere('file', 'server.properties')['replace'];
        $values = collect($find)->pluck('replace_with', 'match');
        $this->assertSame('203.0.113.10', $values['server-public-ip']);
        $this->assertSame("29489:$port", $values['server-udp-ports']);
        $this->assertSame((string) $port, (string) $values['server-port']);
    }

    public function testSamePortOnlySetsTheAddress(): void
    {
        $server = $this->bedrockServer(Node::RELAY_DIRECT);
        $this->udpMapping($server, 'direct', '[2001:db8::5]:' . $server->allocation->port);

        $env = $this->environment($server);

        $this->assertSame('2001:db8::5', $env['RELAY_PUBLIC_IP']);
        $this->assertSame('', $env['RELAY_UDP_PORTS']);
    }

    public function testNothingUntilTheRelayHasAnAddress(): void
    {
        $server = $this->bedrockServer(Node::RELAY_PLAYIT);
        $this->udpMapping($server, 'playit', null);

        $env = $this->environment($server);
        $this->assertSame('', $env['RELAY_PUBLIC_IP']);
        $this->assertSame('', $env['RELAY_UDP_PORTS']);

        // An address left over from a provider the node no longer uses is ignored.
        RelayMapping::query()->update(['public_address' => '203.0.113.10:29489', 'status' => 'active', 'provider' => 'pangolin']);
        $this->assertSame('', $this->environment($server)['RELAY_PUBLIC_IP']);
    }

    public function testUnresolvableHostIsLeftOut(): void
    {
        $server = $this->bedrockServer(Node::RELAY_PLAYIT);
        $this->udpMapping($server, 'playit', 'does-not-exist.invalid:29489');

        $this->assertSame('', $this->environment($server)['RELAY_PUBLIC_IP']);
    }
}
