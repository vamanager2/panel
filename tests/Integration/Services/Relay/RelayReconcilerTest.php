<?php

namespace Pterodactyl\Tests\Integration\Services\Relay;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\RelayMapping;
use Pterodactyl\Jobs\SyncNodeRelayJob;
use Pterodactyl\Jobs\RemoveRelayDnsJob;
use Pterodactyl\Services\Relay\RelayReconciler;
use Pterodactyl\Services\Relay\RelaySetupService;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Repositories\Wings\DaemonRelayRepository;

class RelayReconcilerTest extends IntegrationTestCase
{
    private const PANGOLIN_API = 'https://api.pangolin.test/v1';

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

    private function reconcile(Node $node): void
    {
        $this->app->make(RelayReconciler::class)->reconcile($node->fresh());
    }

    private function pangolinConfig(): void
    {
        config()->set('vamanager.relay.pangolin', [
            'url' => 'https://pangolin.test',
            'api_url' => self::PANGOLIN_API,
            'api_key' => 'test-key',
            'org_id' => 'org1',
            'public_host' => 'relay.example.com',
            'port_range' => null,
        ]);
    }

    public function testDirectModeUsesTheNodePublicHost(): void
    {
        $server = $this->createServerModel();
        $node = $server->node;
        $node->forceFill(['relay_provider' => Node::RELAY_DIRECT, 'relay_public_host' => 'home.example.com'])->save();
        $extra = Allocation::factory()->create(['node_id' => $node->id, 'server_id' => $server->id, 'port' => 24454]);

        $this->reconcile($node);

        $primary = RelayMapping::query()->where('allocation_id', $server->allocation_id)->sole();
        $this->assertSame('tcp', $primary->protocol);
        $this->assertSame(RelayMapping::STATUS_ACTIVE, $primary->status);
        $this->assertSame('home.example.com:' . $server->allocation->port, $primary->public_address);

        // Extra allocations (voice chat, Geyser) are UDP by default.
        $voice = RelayMapping::query()->where('allocation_id', $extra->id)->sole();
        $this->assertSame('udp', $voice->protocol);
        $this->assertSame('home.example.com:24454', $voice->public_address);
    }

    public function testDirectModeWithoutPublicAddressExplainsWhatToDo(): void
    {
        $server = $this->createServerModel();
        Allocation::query()->whereKey($server->allocation_id)->update(['ip' => '192.168.1.20']);
        $server->node->forceFill(['relay_provider' => Node::RELAY_DIRECT, 'relay_public_host' => null])->save();

        $this->reconcile($server->node);

        $mapping = RelayMapping::query()->where('allocation_id', $server->allocation_id)->sole();
        $this->assertSame(RelayMapping::STATUS_ERROR, $mapping->status);
        $this->assertStringContainsString('public address', $mapping->error);
    }

    public function testPangolinCreatesAndDeletesResourcesPerAllocation(): void
    {
        $this->pangolinConfig();
        Http::fake([
            self::PANGOLIN_API . '/org/org1/resource' => Http::response(['data' => ['resourceId' => 41]], 201),
            self::PANGOLIN_API . '/resource/41/target' => Http::response(['data' => ['targetId' => 7]], 201),
            self::PANGOLIN_API . '/resource/41' => Http::response(['data' => null, 'success' => true]),
        ]);

        $server = $this->createServerModel();
        $node = $server->node;
        $node->forceFill(['relay_provider' => Node::RELAY_PANGOLIN, 'relay_site_id' => 5])->save();
        $port = $server->allocation->port;

        $this->reconcile($node);

        $mapping = RelayMapping::query()->where('allocation_id', $server->allocation_id)->sole();
        $this->assertSame(RelayMapping::STATUS_ACTIVE, $mapping->status, (string) $mapping->error);
        $this->assertSame('41', $mapping->remote_ref);
        $this->assertSame("relay.example.com:$port", $mapping->public_address);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::PANGOLIN_API . '/org/org1/resource'
            && $r['mode'] === 'tcp' && $r['proxyPort'] === $port && $r->hasHeader('Authorization', 'Bearer test-key'));
        Http::assertSent(fn (Request $r) => $r->url() === self::PANGOLIN_API . '/resource/41/target'
            && $r['siteId'] === 5 && $r['port'] === $port && $r['mode'] === 'tcp');

        // Running again changes nothing.
        $this->reconcile($node);
        Http::assertSentCount(2);

        // Server deleted: its allocation is free again, so the resource goes away.
        Allocation::query()->whereKey($server->allocation_id)->update(['server_id' => null]);
        $this->reconcile($node);

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::PANGOLIN_API . '/resource/41');
        $this->assertSame(0, RelayMapping::query()->count());
    }

    public function testFailedRemovalIsRetried(): void
    {
        $this->pangolinConfig();
        $server = $this->createServerModel();
        $node = $server->node;
        $node->forceFill(['relay_provider' => Node::RELAY_PANGOLIN, 'relay_site_id' => 5])->save();
        RelayMapping::query()->create([
            'node_id' => $node->id, 'allocation_id' => $server->allocation_id, 'provider' => 'pangolin', 'protocol' => 'tcp',
            'local_ip' => '0.0.0.0', 'local_port' => $server->allocation->port, 'remote_ref' => '99',
            'public_address' => 'relay.example.com:1', 'status' => 'active',
        ]);
        Allocation::query()->whereKey($server->allocation_id)->update(['server_id' => null]);

        Http::fakeSequence(self::PANGOLIN_API . '/*')->push(['message' => 'down'], 503)->push(['success' => true]);

        $this->reconcile($node);
        $stuck = RelayMapping::query()->sole();
        $this->assertNull($stuck->allocation_id);
        $this->assertSame(RelayMapping::STATUS_ERROR, $stuck->status);

        $this->reconcile($node);
        $this->assertSame(0, RelayMapping::query()->count());
    }

    public function testSwitchingProviderReplacesAddresses(): void
    {
        $server = $this->createServerModel();
        $node = $server->node;
        $node->forceFill(['relay_provider' => Node::RELAY_DIRECT, 'relay_public_host' => 'home.example.com'])->save();
        $this->reconcile($node);
        $this->assertSame('direct', RelayMapping::query()->sole()->provider);

        $node->forceFill(['relay_provider' => Node::RELAY_PLAYIT])->save();
        $this->reconcile($node);

        $mapping = RelayMapping::query()->sole();
        $this->assertSame('playit', $mapping->provider);
        $this->assertSame(RelayMapping::STATUS_MANUAL, $mapping->status);
        $this->assertNull($mapping->public_address);
    }

    public function testReconnectReappliesAgentConfiguration(): void
    {
        $this->pangolinConfig();
        $server = $this->createServerModel();
        $node = $server->node;
        $node->forceFill([
            'relay_provider' => Node::RELAY_PANGOLIN, 'relay_site_id' => 5,
            'relay_site_identifier' => 'newt-id', 'relay_site_secret' => 'newt-secret',
        ])->save();

        // The node was reinstalled and runs without relay configuration.
        $daemon = \Mockery::mock(DaemonRelayRepository::class);
        $daemon->allows('setNode')->andReturnSelf();
        $daemon->expects('status')->andReturn(['provider' => 'direct', 'state' => 'ok']);
        $daemon->expects('configure')->with('pangolin', [
            'endpoint' => 'https://pangolin.test', 'site_id' => 'newt-id', 'secret' => 'newt-secret',
        ])->andReturn(['provider' => 'pangolin', 'state' => 'starting']);
        $this->app->instance(DaemonRelayRepository::class, $daemon);
        Http::fake(['*' => Http::response(['data' => ['resourceId' => 3]], 201)]);

        (new SyncNodeRelayJob($node->id, true))->handle($this->app->make(RelaySetupService::class), $this->app->make(RelayReconciler::class));

        $this->assertSame(RelayMapping::STATUS_ACTIVE, RelayMapping::query()->sole()->status);
    }

    public function testDnsRecordsFollowTheServer(): void
    {
        config()->set('vamanager.relay.dns', ['cloudflare_token' => 'cf', 'zone_id' => 'zone1', 'domain' => 'play.example.com']);
        $cf = 'https://api.cloudflare.com/client/v4/zones/zone1/dns_records';
        $ids = 0;
        Http::fake([
            $cf => function () use (&$ids) {
                return Http::response(['success' => true, 'result' => ['id' => 'rec' . ++$ids]]);
            },
            // Cloudflare answers updates with the record, same id.
            $cf . '/*' => fn (Request $r) => Http::response(['success' => true, 'result' => ['id' => basename(parse_url($r->url(), PHP_URL_PATH))]]),
        ]);

        $server = $this->createServerModel(['name' => 'Survival World']);
        $node = $server->node;
        $node->forceFill(['relay_provider' => Node::RELAY_DIRECT, 'relay_public_host' => 'home.example.com'])->save();
        $port = $server->allocation->port;

        $this->reconcile($node);

        $server->refresh();
        $this->assertSame('survival-world', $server->dns_name);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['type'] === 'CNAME'
            && $r['name'] === 'survival-world.play.example.com' && $r['content'] === 'home.example.com' && $r['proxied'] === false);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['type'] === 'SRV'
            && $r['name'] === '_minecraft._tcp.survival-world.play.example.com'
            && $r['data'] === ['priority' => 0, 'weight' => 5, 'port' => $port, 'target' => 'survival-world.play.example.com']);

        // Unchanged address: no API calls.
        $this->reconcile($node);
        Http::assertSentCount(2);

        // New address: records are updated in place.
        $node->forceFill(['relay_public_host' => '203.0.113.9'])->save();
        RelayMapping::query()->update(['status' => 'pending', 'public_address' => null]);
        $this->reconcile($node);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/rec1') && $r['type'] === 'A' && $r['content'] === '203.0.113.9');

        // Deleting the server removes both records.
        $records = $server->fresh()->dns_records;
        (new RemoveRelayDnsJob($records))->handle($this->app->make(\Pterodactyl\Services\Relay\RelayDnsService::class));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rec1'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/rec2'));
    }

    public function testProtocolDefaults(): void
    {
        $egg = new \Pterodactyl\Models\Egg(['name' => 'Paper']);
        $server = (new Server())->forceFill(['allocation_id' => 1]);
        $server->setRelation('egg', $egg);
        $primary = (new Allocation())->forceFill(['id' => 1]);
        $primary->setRelation('server', $server);
        $extra = (new Allocation())->forceFill(['id' => 2]);
        $extra->setRelation('server', $server);

        $this->assertSame(['tcp'], RelayReconciler::protocols($primary));
        $this->assertSame(['udp'], RelayReconciler::protocols($extra));

        // Bedrock takes players in over TCP and plays over UDP.
        $egg->name = 'Bedrock Dedicated Server';
        $this->assertSame(['tcp', 'udp'], RelayReconciler::protocols($primary));
        $this->assertSame(['udp'], RelayReconciler::protocols($extra));

        $primary->relay_protocol = 'both';
        $this->assertSame(['tcp', 'udp'], RelayReconciler::protocols($primary));
    }

    public function testDeletingANodeRemovesItsPangolinResources(): void
    {
        $this->pangolinConfig();
        Http::fake(['*' => Http::response(['success' => true])]);
        $location = Location::factory()->create();
        $node = Node::factory()->create(['location_id' => $location->id]);
        $node->forceFill(['relay_provider' => Node::RELAY_PANGOLIN, 'relay_site_id' => 12])->save();
        RelayMapping::query()->create([
            'node_id' => $node->id, 'allocation_id' => null, 'provider' => 'pangolin', 'protocol' => 'tcp',
            'local_ip' => '0.0.0.0', 'local_port' => 25565, 'remote_ref' => '77', 'status' => 'active',
        ]);

        $node->delete();

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::PANGOLIN_API . '/resource/77');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::PANGOLIN_API . '/site/12');
        $this->assertSame(0, RelayMapping::query()->count());
    }
}
