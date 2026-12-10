<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server;

use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Permission;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Repositories\Wings\DaemonMinecraftRepository;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class MinecraftControllerTest extends ClientApiIntegrationTestCase
{
    public function testPlayersAreReturnedFromTheNode(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_WEBSOCKET_CONNECT]);

        $mock = $this->mock(DaemonMinecraftRepository::class);
        $mock->expects('setServer')->with(\Mockery::on(fn (Server $s) => $s->is($server)))->andReturnSelf();
        $mock->expects('players')->andReturn([
            'reachable' => true,
            'version' => 'Paper 1.21.4',
            'motd' => 'Hello',
            'online' => 2,
            'max' => 20,
            'players' => [['name' => 'alice', 'uuid' => 'u-1'], ['name' => 'bob']],
            'complete' => true,
            'source' => 'rcon',
            'latency_ms' => 3,
            'unexpected' => 'dropped',
        ]);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/players")
            ->assertOk()
            ->assertExactJson([
                'reachable' => true,
                'version' => 'Paper 1.21.4',
                'motd' => 'Hello',
                'online' => 2,
                'max' => 20,
                'players' => [['name' => 'alice', 'uuid' => 'u-1'], ['name' => 'bob', 'uuid' => null]],
                'complete' => true,
                'source' => 'rcon',
                'latency_ms' => 3,
                'error' => null,
            ]);
    }

    public function testPlayersNeedConsoleAccess(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/players")
            ->assertForbidden();
    }

    public function testOnlineProfileLookup(): void
    {
        Cache::forget('minecraft:profile:notch');
        Http::fake([
            'api.mojang.com/users/profiles/minecraft/Notch' => Http::response(['id' => '069a79f444e94726a5befca90e38aaf5', 'name' => 'Notch']),
            'api.mojang.com/*' => Http::response(null, 404),
        ]);
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_UPDATE]);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/profile?name=Notch")
            ->assertOk()
            ->assertExactJson(['name' => 'Notch', 'uuid' => '069a79f4-44e9-4726-a5be-fca90e38aaf5']);

        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/profile?name=NoSuchPlayer1")
            ->assertNotFound()
            ->assertJsonPath('errors.0.detail', 'There is no Minecraft account named "NoSuchPlayer1".');

        // The first answer is cached, so Mojang is asked once per name.
        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/profile?name=notch")->assertOk();
        Http::assertSentCount(2);
        Cache::forget('minecraft:profile:notch');
    }

    public function testOfflineProfileNeedsNoLookup(): void
    {
        Http::fake();
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_UPDATE]);

        // Java: UUID.nameUUIDFromBytes("OfflinePlayer:Notch")
        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/profile?name=Notch&offline=1")
            ->assertOk()
            ->assertExactJson(['name' => 'Notch', 'uuid' => 'b50ad385-829d-3141-a216-7e7d7539ba7f']);
        Http::assertNothingSent();
    }

    public function testProfileLookupValidatesAndNeedsFileUpdate(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_UPDATE]);
        $this->actingAs($user)->getJson("/api/client/servers/$server->uuid/minecraft/profile?name=" . urlencode('bad name!'))
            ->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);

        [$viewer, $other] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);
        $this->actingAs($viewer)->getJson("/api/client/servers/$other->uuid/minecraft/profile?name=Notch")
            ->assertForbidden();
    }
}
