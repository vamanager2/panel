<?php

namespace Pterodactyl\Tests\Integration\Api\Node;

use Mockery\MockInterface;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\NodePairingCode;
use Pterodactyl\Services\Nodes\Pairing\GatewayClient;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class NodePairingTest extends IntegrationTestCase
{
    private const SECRET = 'test-gateway-secret-0123456789abcdef';

    private string $keypair;

    public function setUp(): void
    {
        parent::setUp();

        config()->set('vamanager.gateway.secret', self::SECRET);
        config()->set('vamanager.edition', 'selfhosted');
        $this->keypair = sodium_crypto_sign_keypair();

        // Never call a real gateway from tests.
        $this->mock(GatewayClient::class, function (MockInterface $mock) {
            $mock->shouldReceive('disconnect')->andReturn(true);
        });
    }

    /**
     * The exception handler rolls back open transactions, so clean up by hand like the
     * other API tests do.
     */
    protected function tearDown(): void
    {
        NodePairingCode::query()->delete();
        Node::query()->forceDelete();
        Location::query()->forceDelete();
        User::query()->forceDelete();

        parent::tearDown();
    }

    private function publicKey(?string $keypair = null): string
    {
        return base64_encode(sodium_crypto_sign_publickey($keypair ?? $this->keypair));
    }

    private function sign(string $kind, string $subject, int $ts, ?string $keypair = null): string
    {
        $secret = sodium_crypto_sign_secretkey($keypair ?? $this->keypair);

        return base64_encode(sodium_crypto_sign_detached("vamanager2-{$kind}-v1\n{$subject}\n{$ts}", $secret));
    }

    private function requestCode(?string $keypair = null, ?int $ts = null): \Illuminate\Testing\TestResponse
    {
        $ts ??= time();
        $pub = $this->publicKey($keypair);

        return $this->postJson('/api/node/pairing', [
            'public_key' => $pub,
            'timestamp' => $ts,
            'signature' => $this->sign('pair', $pub, $ts, $keypair),
            'system' => ['hostname' => 'mc-box', 'os' => 'linux', 'version' => '1.13.6', 'edition' => 'selfhosted', 'memory_mb' => 8192, 'disk_mb' => 100000],
        ]);
    }

    private function poll(array $code): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/node/pairing/' . $code['id'] . '?wait=0', ['Authorization' => 'Bearer ' . $code['poll_token']]);
    }

    public function testHello(): void
    {
        $this->getJson('/api/node/hello')
            ->assertOk()
            ->assertJsonPath('product', 'vamanager2')
            ->assertJsonPath('pairing', true);
    }

    public function testNodeGetsACodeInTheExpectedFormat(): void
    {
        $response = $this->requestCode()->assertCreated();

        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}$/', $response->json('code'));
        $this->assertNotEmpty($response->json('poll_token'));
        $this->poll($response->json())->assertOk()->assertJsonPath('status', 'pending');
    }

    public function testBadOrStaleSignaturesAreRejected(): void
    {
        $pub = $this->publicKey();
        $this->postJson('/api/node/pairing', ['public_key' => $pub, 'timestamp' => time(), 'signature' => base64_encode(str_repeat('x', 64))])
            ->assertUnauthorized();

        $this->requestCode(null, time() - 3600)->assertUnauthorized();
    }

    public function testPollNeedsTheRightToken(): void
    {
        $code = $this->requestCode()->json();
        $this->getJson('/api/node/pairing/' . $code['id'], ['Authorization' => 'Bearer nope'])->assertNotFound();
    }

    public function testAdminClaimsCodeAndNodeReceivesConfiguration(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        Location::factory()->create();
        $code = $this->requestCode()->json();

        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => strtolower($code['code']), 'name' => 'Basement PC'])
            ->assertOk()
            ->assertJsonPath('attributes.name', 'Basement PC')
            ->assertJsonPath('attributes.status', 'offline');

        /** @var Node $node */
        $node = Node::query()->where('name', 'Basement PC')->firstOrFail();
        $this->assertTrue($node->isTunnel());
        $this->assertSame($this->publicKey(), $node->public_key);
        $this->assertSame(8192, $node->memory);

        $poll = $this->poll($code)->assertOk()->assertJsonPath('status', 'claimed')->assertJsonPath('node_uuid', $node->uuid);
        $config = \Symfony\Component\Yaml\Yaml::parse($poll->json('configuration'));
        $this->assertTrue($config['tunnel']['enabled']);
        $this->assertFalse($config['system']['sftp']['enabled']);
        $this->assertFalse($config['api']['ssl']['enabled']);
        $this->assertSame($node->uuid, $config['uuid']);
    }

    public function testCodesAreSingleUse(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        Location::factory()->create();
        $code = $this->requestCode()->json();

        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'one'])->assertOk();
        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'two'])->assertNotFound();
        $this->assertSame(1, Node::query()->count());
    }

    public function testExpiredCodesCannotBeClaimed(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        Location::factory()->create();
        $code = $this->requestCode()->json();

        $this->travel(16)->minutes();

        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'late'])->assertNotFound();
        $this->poll($code)->assertOk()->assertJsonPath('status', 'expired');
    }

    public function testRequestingAgainReplacesTheOldCode(): void
    {
        $first = $this->requestCode()->json();
        $second = $this->requestCode()->json();

        $this->assertNotSame($first['code'], $second['code']);
        $this->assertSame(1, NodePairingCode::query()->count());
        $this->poll($first)->assertNotFound();
    }

    public function testInvalidCodeInputIsRejected(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => 'OOOO-1111', 'name' => 'x'])
            ->assertUnprocessable();
    }

    public function testSelfHostedOnlyAdminsCanPair(): void
    {
        $user = User::factory()->create();
        $code = $this->requestCode()->json();

        $this->actingAs($user)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'mine'])->assertForbidden();
        $this->actingAs($user)->getJson('/api/client/nodes')->assertOk()->assertJsonPath('meta.can_pair', false);
    }

    public function testCloudUsersCanPairUpToTheLimitAndOnlySeeTheirNodes(): void
    {
        config()->set('vamanager.edition', 'cloud');
        config()->set('vamanager.nodes.max_per_user', 1);
        Location::factory()->create();
        $user = User::factory()->create();
        $other = User::factory()->create();

        $code = $this->requestCode()->json();
        $this->actingAs($user)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'mine'])->assertOk();
        $this->assertSame($user->id, Node::query()->firstOrFail()->owner_id);

        $second = $this->requestCode(sodium_crypto_sign_keypair())->json();
        $this->actingAs($user)->postJson('/api/client/nodes', ['code' => $second['code'], 'name' => 'another'])->assertForbidden();

        $this->actingAs($user)->getJson('/api/client/nodes')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($other)->getJson('/api/client/nodes')->assertOk()->assertJsonCount(0, 'data');
    }

    public function testRevokedNodeIsRefusedByTheGatewayAndCanPairAgain(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        Location::factory()->create();
        $code = $this->requestCode()->json();
        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'node'])->assertOk();
        $node = Node::query()->firstOrFail();

        $headers = ['X-Gateway-Secret' => self::SECRET];
        $this->getJson("/api/internal/gateway/nodes/{$node->uuid}", $headers)->assertOk()->assertJsonPath('public_key', $this->publicKey());

        // The same key cannot pair twice while the node is active.
        $this->requestCode()->assertStatus(409);

        $this->actingAs($admin)->deleteJson("/api/client/nodes/{$node->uuid}")->assertNoContent();
        $this->assertNotNull($node->refresh()->revoked_at);
        $this->getJson("/api/internal/gateway/nodes/{$node->uuid}", $headers)->assertStatus(410);
        $this->poll($code)->assertOk()->assertJsonPath('status', 'expired');

        $this->requestCode()->assertCreated();
    }

    public function testUsersCannotRevokeOthersNodes(): void
    {
        config()->set('vamanager.edition', 'cloud');
        Location::factory()->create();
        $owner = User::factory()->create();
        $code = $this->requestCode()->json();
        $this->actingAs($owner)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'node'])->assertOk();
        $node = Node::query()->firstOrFail();

        $this->actingAs(User::factory()->create())->deleteJson("/api/client/nodes/{$node->uuid}")->assertNotFound();
        $this->assertNull($node->refresh()->revoked_at);
    }

    public function testUnpairNeedsTheNodeSignature(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        Location::factory()->create();
        $code = $this->requestCode()->json();
        $this->actingAs($admin)->postJson('/api/client/nodes', ['code' => $code['code'], 'name' => 'node'])->assertOk();
        $node = Node::query()->firstOrFail();
        $ts = time();

        $this->postJson('/api/node/unpair', ['node_uuid' => $node->uuid, 'timestamp' => $ts, 'signature' => $this->sign('unpair', $node->uuid, $ts, sodium_crypto_sign_keypair())])
            ->assertForbidden();
        $this->postJson('/api/node/unpair', ['node_uuid' => $node->uuid, 'timestamp' => $ts, 'signature' => $this->sign('unpair', $node->uuid, $ts)])
            ->assertNoContent();
        $this->assertTrue($node->refresh()->isRevoked());
    }

    public function testGatewayApiNeedsTheSecret(): void
    {
        $this->getJson('/api/internal/gateway/nodes/' . str_repeat('a', 8) . '-aaaa-4aaa-8aaa-' . str_repeat('a', 12))->assertUnauthorized();
        $this->postJson('/api/internal/gateway/heartbeat', ['nodes' => []], ['X-Gateway-Secret' => 'wrong'])->assertUnauthorized();
    }

    public function testGatewayEventsAndHeartbeatUpdateNodeState(): void
    {
        $a = Node::factory()->create(['connection_mode' => Node::MODE_TUNNEL, 'location_id' => Location::factory()->create()->id]);
        $b = Node::factory()->create(['connection_mode' => Node::MODE_TUNNEL, 'location_id' => $a->location_id, 'connected' => true]);
        $headers = ['X-Gateway-Secret' => self::SECRET];

        $this->postJson('/api/internal/gateway/events', ['type' => 'connected', 'node' => ['uuid' => $a->uuid, 'version' => '2.0.1']], $headers)
            ->assertNoContent();
        $this->assertTrue($a->refresh()->connected);
        $this->assertSame('2.0.1', $a->node_version);

        // A node upgraded from WSL reports that it now runs natively on Windows.
        $this->postJson('/api/internal/gateway/events', ['type' => 'connected', 'node' => ['uuid' => $a->uuid, 'version' => '2.1.0', 'os' => 'windows']], $headers)
            ->assertNoContent();
        $this->assertSame('windows', $a->refresh()->os);
        $this->postJson('/api/internal/gateway/events', ['type' => 'connected', 'node' => ['uuid' => $a->uuid, 'os' => 'plan9']], $headers)
            ->assertNoContent();
        $this->assertSame('windows', $a->refresh()->os);

        $this->postJson('/api/internal/gateway/heartbeat', ['nodes' => [['uuid' => $a->uuid]]], $headers)->assertNoContent();
        $this->assertTrue($a->refresh()->connected);
        $this->assertFalse($b->refresh()->connected);
    }
}
