<?php

namespace Pterodactyl\Tests\Integration\Api\Client;

use GuzzleHttp\Psr7\Request;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Exception\ClientException;
use Pterodactyl\Repositories\Wings\DaemonUpdateRepository;
use Pterodactyl\Repositories\Wings\DaemonMinecraftRepository;

class NodeUpdateApiTest extends ClientApiIntegrationTestCase
{
    private DaemonUpdateRepository|\Mockery\MockInterface $daemon;
    private DaemonMinecraftRepository|\Mockery\MockInterface $minecraft;
    private string $root;

    public function setUp(): void
    {
        parent::setUp();
        $this->daemon = \Mockery::mock(DaemonUpdateRepository::class);
        $this->daemon->allows('setNode')->andReturnSelf();
        $this->app->instance(DaemonUpdateRepository::class, $this->daemon);
        $this->minecraft = \Mockery::mock(DaemonMinecraftRepository::class);
        $this->minecraft->allows('setNode')->andReturnSelf();
        $this->minecraft->allows('setServer')->andReturnSelf();
        $this->app->instance(DaemonMinecraftRepository::class, $this->minecraft);

        $this->root = sys_get_temp_dir() . '/node-releases-' . bin2hex(random_bytes(4));
        mkdir("$this->root/2.1.1", 0o755, true);
        file_put_contents("$this->root/2.1.1/Setup-2.1.1.exe", 'MZ node');
        file_put_contents("$this->root/2.1.1/release.json", json_encode([
            'payload' => base64_encode(json_encode([
                'product' => 'vamanager2-node', 'platform' => 'windows-amd64', 'version' => '2.1.1',
                'files' => ['selfhosted' => ['name' => 'Setup-2.1.1.exe', 'sha256' => str_repeat('a', 64), 'size' => 7]],
            ])),
            'signature' => 'c2ln',
        ]));
        config()->set('vamanager.node_releases.path', $this->root);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    private function windowsNode(User $owner, string $version = '2.1.0'): array
    {
        [, $server] = $this->generateTestAccount();
        $server->node->forceFill([
            'owner_id' => $owner->id, 'connection_mode' => Node::MODE_TUNNEL, 'os' => 'windows',
            'node_version' => $version, 'connected' => true,
        ])->save();

        return [$server->node, $server];
    }

    public function testOwnerSeesTheUpdateWithRunningServersAndPlayers(): void
    {
        $user = User::factory()->create();
        [$node, $server] = $this->windowsNode($user);
        $this->daemon->expects('status')->andReturn(['state' => 'idle']);
        $this->daemon->expects('servers')->andReturn([['uuid' => $server->uuid, 'state' => 'running']]);
        $this->minecraft->expects('players')->andReturn(['reachable' => true, 'online' => 2]);

        $this->actingAs($user)->getJson("/api/client/nodes/$node->uuid/update?servers=1")
            ->assertOk()
            ->assertJsonPath('attributes.current', '2.1.0')
            ->assertJsonPath('attributes.latest', '2.1.1')
            ->assertJsonPath('attributes.available', true)
            ->assertJsonPath('attributes.supported', true)
            ->assertJsonPath('attributes.status.state', 'idle')
            ->assertJsonPath('attributes.servers.0.name', $server->name)
            ->assertJsonPath('attributes.servers.0.players', 2);

        $this->actingAs($user)->getJson('/api/client/nodes')->assertJsonPath('meta.node_release', '2.1.1');
    }

    public function testOtherUsersCannotUpdateTheNode(): void
    {
        [$node] = $this->windowsNode(User::factory()->create());

        $this->actingAs(User::factory()->create())->getJson("/api/client/nodes/$node->uuid/update")->assertNotFound();
        $this->actingAs(User::factory()->create())
            ->postJson("/api/client/nodes/$node->uuid/update", ['version' => '2.1.1', 'warn_seconds' => 60])
            ->assertNotFound();
    }

    public function testStartSendsTheSignedRelease(): void
    {
        $user = User::factory()->create();
        [$node] = $this->windowsNode($user);
        $this->daemon->expects('start')
            ->with(['payload' => json_decode(file_get_contents("$this->root/2.1.1/release.json"), true)['payload'], 'signature' => 'c2ln'], 60)
            ->andReturn(['version' => '2.1.1']);
        $this->daemon->allows('status')->andReturn(['state' => 'downloading']);

        $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/update", ['version' => '2.1.1', 'warn_seconds' => 60])
            ->assertOk()
            ->assertJsonPath('attributes.status.state', 'downloading');

        $log = \Pterodactyl\Models\ActivityLog::query()->where('event', 'user:node.update')->sole();
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame(['node' => $node->uuid, 'name' => $node->name, 'from' => '2.1.0', 'to' => '2.1.1'], $log->properties->all());
    }

    public function testNoUpdateForNodesThatAreCurrentOrNotWindows(): void
    {
        $user = User::factory()->create();
        [$current] = $this->windowsNode($user, '2.1.1');
        [$linux] = $this->windowsNode($user);
        $linux->forceFill(['os' => 'linux'])->save();
        $this->daemon->shouldNotReceive('start');

        foreach ([$current, $linux] as $node) {
            $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/update", ['version' => '2.1.1', 'warn_seconds' => 0])
                ->assertStatus(400);
        }
    }

    public function testTheNodesRefusalIsShown(): void
    {
        $user = User::factory()->create();
        [$node] = $this->windowsNode($user);
        $this->daemon->expects('start')->andThrow(new \Pterodactyl\Exceptions\DisplayException(
            'The node refused the update: the release is not signed with the VAManager release key'
        ));

        $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/update", ['version' => '2.1.1', 'warn_seconds' => 0])
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', 'The node refused the update: the release is not signed with the VAManager release key');
    }

    public function testRepositoryTurnsNodeRefusalsIntoMessages(): void
    {
        [, $server] = $this->generateTestAccount();
        $repo = \Mockery::mock(DaemonUpdateRepository::class)->makePartial();
        $client = \Mockery::mock(\GuzzleHttp\Client::class);
        $client->expects('request')->andThrow(new ClientException(
            'unprocessable',
            new Request('POST', '/api/system/update'),
            new Response(422, [], json_encode(['error' => 'the node already runs 2.1.1; the release is 2.1.1']))
        ));
        $repo->allows('getHttpClient')->andReturn($client);

        $this->expectExceptionMessage('The node refused the update: the node already runs 2.1.1; the release is 2.1.1');
        $repo->setNode($server->node)->start(['payload' => 'x', 'signature' => 'y'], 0);
    }

    public function testOldNodesAreToldToUseTheInstallerOnce(): void
    {
        $user = User::factory()->create();
        [$node] = $this->windowsNode($user);
        $notFound = new ClientException('not found', new Request('GET', '/api/system/update'), new Response(404));
        $this->daemon->expects('status')->andThrow(new \Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException($notFound));

        $this->actingAs($user)->getJson("/api/client/nodes/$node->uuid/update")
            ->assertOk()
            ->assertJsonPath('attributes.available', true)
            ->assertJsonPath('attributes.supported', false);
    }

    public function testOwnerDownloadsTheInstallerForTheNodesEdition(): void
    {
        $user = User::factory()->create();
        [$node] = $this->windowsNode($user);
        $node->forceFill(['edition' => 'selfhosted'])->save();

        $response = $this->actingAs($user)->get("/api/client/nodes/$node->uuid/update/installer");
        $response->assertOk();
        $this->assertSame('Setup-2.1.1.exe', $response->baseResponse->getFile()->getFilename());

        $node->forceFill(['edition' => 'cloud'])->save();
        $this->actingAs($user)->get("/api/client/nodes/$node->uuid/update/installer")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/api/client/nodes/$node->uuid/update/installer")->assertNotFound();
    }
}
