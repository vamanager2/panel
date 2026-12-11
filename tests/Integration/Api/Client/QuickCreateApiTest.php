<?php

namespace Pterodactyl\Tests\Integration\Api\Client;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Allocation;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Services\Servers\QuickCreateService;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

class QuickCreateApiTest extends ClientApiIntegrationTestCase
{
    private DaemonServerRepository|\Mockery\MockInterface $daemon;

    public function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Cache::forget('vamanager:minecraft-releases');
        Http::fake([
            'piston-meta.mojang.com/*' => Http::response([
                'latest' => ['release' => '1.21.4', 'snapshot' => '25w01a'],
                'versions' => [
                    ['id' => '25w01a', 'type' => 'snapshot'],
                    ['id' => '1.21.4', 'type' => 'release'],
                    ['id' => '1.20.1', 'type' => 'release'],
                    ['id' => '1.12.2', 'type' => 'release'],
                ],
            ]),
        ]);
        $this->daemon = \Mockery::mock(DaemonServerRepository::class);
        $this->daemon->allows('setServer')->andReturnSelf();
        $this->app->instance(DaemonServerRepository::class, $this->daemon);
    }

    private function ownedNode(User $user, array $attributes = []): Node
    {
        [, $server] = $this->generateTestAccount();
        $server->node->forceFill(array_merge(['owner_id' => $user->id, 'memory' => 8192, 'memory_overallocate' => 0, 'disk' => 102400, 'disk_overallocate' => 0], $attributes))->save();

        return $server->node->refresh();
    }

    public function testOwnerSeesTypesVersionsAndMemory(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user);
        $used = Server::query()->where('node_id', $node->id)->sum('memory');

        $response = $this->actingAs($user)->getJson("/api/client/nodes/$node->uuid/quick-create")->assertOk();

        $types = collect($response->json('types'))->keyBy('key');
        foreach (['paper', 'purpur', 'fabric', 'neoforge', 'forge', 'vanilla', 'bedrock', 'velocity'] as $type) {
            $this->assertTrue($types->has($type), "$type is offered");
        }
        $this->assertSame(['latest', '1.21.4', '1.20.1', '1.12.2'], $types['paper']['versions']);
        $this->assertSame(['latest'], $types['bedrock']['versions']);
        $response->assertJsonPath('memory.max', 8192 - (int) $used);
    }

    public function testOtherUsersCannotUseTheNode(): void
    {
        $node = $this->ownedNode(User::factory()->create());

        $this->actingAs(User::factory()->create())->getJson("/api/client/nodes/$node->uuid/quick-create")->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson("/api/client/nodes/$node->uuid/servers", [
            'type' => 'paper', 'version' => 'latest', 'memory' => 1024, 'name' => 'nope',
        ])->assertNotFound();
    }

    public function testQuickCreateMakesAStartingServer(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user);
        $this->daemon->expects('create')->with(true);

        $response = $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/servers", [
            'type' => 'forge', 'version' => '1.20.1', 'memory' => 3072, 'name' => "Sam's modpack",
        ])->assertOk();

        /** @var Server $server */
        $server = Server::query()->where('uuid', $response->json('uuid'))->firstOrFail();
        $this->assertSame($user->id, $server->owner_id);
        $this->assertSame($node->id, $server->node_id);
        $this->assertSame('forge', $server->egg->native_installer);
        $this->assertSame(3072, $server->memory);
        $this->assertSame(QuickCreateService::DEFAULT_DISK, $server->disk);
        // Minecraft 1.20.1 runs on Java 17.
        $this->assertSame('ghcr.io/pterodactyl/yolks:java_17', $server->image);
        $this->assertSame('1.20.1', $server->variables->firstWhere('env_variable', 'MC_VERSION')->server_value);
        $this->assertSame(25565, $server->allocation->port);
    }

    public function testBedrockGetsItsOwnPort(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user);
        Allocation::query()->where('node_id', $node->id)->whereNull('server_id')->delete();
        $this->daemon->expects('create');

        $response = $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/servers", [
            'type' => 'bedrock', 'version' => 'latest', 'memory' => 1024, 'name' => 'Bedrock',
        ])->assertOk();

        $server = Server::query()->where('uuid', $response->json('uuid'))->firstOrFail();
        $this->assertSame(19132, $server->allocation->port);
        $this->assertSame('ghcr.io/pterodactyl/yolks:debian', $server->image);
    }

    public function testMemoryMustFitOnTheNode(): void
    {
        $user = User::factory()->create();
        $node = $this->ownedNode($user, ['memory' => 2048]);

        $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/servers", [
            'type' => 'paper', 'version' => 'latest', 'memory' => 4096, 'name' => 'too big',
        ])->assertStatus(400);
        $this->actingAs($user)->postJson("/api/client/nodes/$node->uuid/servers", [
            'type' => 'paper', 'version' => '../../etc', 'memory' => 1024, 'name' => 'bad version',
        ])->assertUnprocessable();
    }

    public function testJavaVersions(): void
    {
        $this->assertSame(8, QuickCreateService::javaFor('1.12.2'));
        $this->assertSame(16, QuickCreateService::javaFor('1.17.1'));
        $this->assertSame(17, QuickCreateService::javaFor('1.20.4'));
        $this->assertSame(21, QuickCreateService::javaFor('1.20.6'));
        $this->assertSame(25, QuickCreateService::javaFor('26.1'));

        $egg = new Egg(['docker_images' => ['Java 21' => 'ghcr.io/pterodactyl/yolks:java_21', 'Java 8' => 'ghcr.io/pterodactyl/yolks:java_8']]);
        $this->assertSame('ghcr.io/pterodactyl/yolks:java_21', QuickCreateService::imageFor($egg, 17));
        $this->assertSame('ghcr.io/pterodactyl/yolks:java_8', QuickCreateService::imageFor($egg, 8));
    }
}
