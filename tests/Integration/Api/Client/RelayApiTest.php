<?php

namespace Pterodactyl\Tests\Integration\Api\Client;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\RelayMapping;
use Pterodactyl\Repositories\Wings\DaemonRelayRepository;

class RelayApiTest extends ClientApiIntegrationTestCase
{
    private DaemonRelayRepository|\Mockery\MockInterface $daemon;

    public function setUp(): void
    {
        parent::setUp();
        $this->daemon = \Mockery::mock(DaemonRelayRepository::class);
        $this->daemon->allows('setNode')->andReturnSelf();
        $this->app->instance(DaemonRelayRepository::class, $this->daemon);
    }

    protected function tearDown(): void
    {
        RelayMapping::query()->delete();
        parent::tearDown();
    }

    private function ownedNode(User $user, array $attributes = []): Node
    {
        [, $server] = $this->generateTestAccount();
        $server->node->forceFill(array_merge(['owner_id' => $user->id], $attributes))->save();

        return $server->node;
    }

    public function testOwnerSeesRelayStatus(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user, ['relay_provider' => 'playit']);
        $this->daemon->expects('status')->andReturn([
            'provider' => 'playit', 'state' => 'not_linked',
            'playit' => ['linked' => false, 'claim' => 'waiting', 'claim_url' => 'https://playit.gg/claim/abc'],
        ]);

        $this->actingAs($user)->getJson("/api/client/nodes/$node->uuid/relay")
            ->assertOk()
            ->assertJsonPath('attributes.provider', 'playit')
            ->assertJsonPath('attributes.state', 'not_linked')
            ->assertJsonPath('attributes.playit.claim_url', 'https://playit.gg/claim/abc')
            ->assertJsonPath('attributes.available.pangolin', false);
    }

    public function testOtherUsersCannotSeeTheNode(): void
    {
        $node = $this->ownedNode(User::factory()->create());

        $this->actingAs(User::factory()->create())->getJson("/api/client/nodes/$node->uuid/relay")->assertNotFound();
    }

    public function testSwitchingToDirectConfiguresTheNode(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user, ['relay_provider' => 'playit']);
        $this->daemon->expects('configure')->with('direct', null)->andReturn(['provider' => 'direct', 'state' => 'ok']);
        $this->daemon->allows('status')->andReturn(['provider' => 'direct', 'state' => 'ok']);

        $this->actingAs($user)->putJson("/api/client/nodes/$node->uuid/relay", ['provider' => 'direct', 'public_host' => 'home.example.com'])
            ->assertOk()
            ->assertJsonPath('attributes.provider', 'direct')
            ->assertJsonPath('attributes.public_host', 'home.example.com');

        $this->assertSame('home.example.com', $node->fresh()->relay_public_host);
    }

    public function testPangolinNeedsAdminSetup(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user);

        $this->actingAs($user)->putJson("/api/client/nodes/$node->uuid/relay", ['provider' => 'pangolin'])
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', 'Pangolin is not set up on this Panel.');
        $this->assertSame('direct', $node->fresh()->relay_provider);
    }

    public function testLinkPlayitReturnsClaimUrl(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user, ['relay_provider' => 'playit']);
        $this->daemon->expects('linkPlayit')->andReturn('https://playit.gg/claim/abc123');

        $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/relay/playit/link")
            ->assertOk()
            ->assertJsonPath('claim_url', 'https://playit.gg/claim/abc123');
    }

    public function testJoinAddressWithManualPlayitStep(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $server->node->forceFill(['relay_provider' => 'playit'])->save();
        $server->allocation->forceFill(['port' => 25565])->saveQuietly();
        $this->daemon->allows('status')->andReturn(['provider' => 'playit', 'state' => 'ok', 'playit' => ['linked' => true]]);
        $mapping = RelayMapping::query()->create([
            'node_id' => $server->node_id, 'allocation_id' => $server->allocation_id, 'provider' => 'playit',
            'protocol' => 'tcp', 'local_ip' => '0.0.0.0', 'local_port' => 25565, 'status' => 'manual',
        ]);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/network/join")
            ->assertOk()
            ->assertJsonPath('attributes.relay_state', 'ok')
            ->assertJsonPath('attributes.addresses.0.status', 'manual')
            ->assertJsonPath('attributes.addresses.0.primary', true)
            ->assertJsonPath('attributes.addresses.0.instructions.tunnel_type', 'Minecraft Java (game)')
            ->assertJsonPath('attributes.addresses.0.instructions.local_address', '127.0.0.1')
            ->assertJsonPath('attributes.addresses.0.instructions.local_port', 25565);

        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/network/join/$mapping->id", ['address' => 'not an address'])
            ->assertStatus(400);

        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/network/join/$mapping->id", ['address' => 'https://Example.gl.at.ply.gg:41234/'])
            ->assertOk()
            ->assertJsonPath('attributes.addresses.0.status', 'active')
            ->assertJsonPath('attributes.addresses.0.address', 'example.gl.at.ply.gg:41234');
    }

    public function testSubuserNeedsAllocationPermissionToSetAddress(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_WEBSOCKET_CONNECT]);
        $this->daemon->allows('status')->andReturn(['provider' => 'playit', 'state' => 'ok']);
        $mapping = RelayMapping::query()->create([
            'node_id' => $server->node_id, 'allocation_id' => $server->allocation_id, 'provider' => 'playit',
            'protocol' => 'tcp', 'local_ip' => '0.0.0.0', 'local_port' => 25565, 'status' => 'manual',
        ]);

        // Anyone with access to the server sees how to join it...
        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/network/join")->assertOk();
        // ...but changing it needs allocation.update.
        $this->actingAs($user)->putJson("/api/client/servers/$server->uuid/network/join/$mapping->id", ['address' => '1.2.3.4:5'])
            ->assertForbidden();
    }
}
