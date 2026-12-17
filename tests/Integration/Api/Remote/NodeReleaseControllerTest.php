<?php

namespace Pterodactyl\Tests\Integration\Api\Remote;

use Pterodactyl\Models\Node;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class NodeReleaseControllerTest extends IntegrationTestCase
{
    private string $root;
    private Node $node;

    public function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/node-releases-' . bin2hex(random_bytes(4));
        mkdir("$this->root/2.1.1", 0o755, true);
        file_put_contents("$this->root/2.1.1/release.json", json_encode([
            'payload' => base64_encode(json_encode([
                'product' => 'vamanager2-node', 'platform' => 'windows-amd64', 'version' => '2.1.1',
                'files' => ['selfhosted' => ['name' => 'Setup-2.1.1.exe', 'sha256' => str_repeat('a', 64), 'size' => 7]],
            ])),
            'signature' => 'c2ln',
        ]));
        file_put_contents("$this->root/2.1.1/Setup-2.1.1.exe", 'MZ node');
        config()->set('vamanager.node_releases.path', $this->root);

        [, $server] = $this->generateTestAccount();
        $this->node = $server->node;
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    public function testNodeDownloadsAnInstallerTheReleaseNames(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->node->daemon_token_id . '.' . decrypt($this->node->daemon_token))
            ->get('/api/remote/node-releases/2.1.1/Setup-2.1.1.exe');

        $response->assertOk();
        $this->assertSame('MZ node', file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function testOtherFilesAreNotServed(): void
    {
        $this->withHeader('Authorization', 'Bearer ' . $this->node->daemon_token_id . '.' . decrypt($this->node->daemon_token))
            ->get('/api/remote/node-releases/2.1.1/release.json')
            ->assertNotFound();
    }

    public function testNeedsTheNodesToken(): void
    {
        $this->get('/api/remote/node-releases/2.1.1/Setup-2.1.1.exe')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer ' . $this->node->daemon_token_id . '.wrong')
            ->get('/api/remote/node-releases/2.1.1/Setup-2.1.1.exe')
            ->assertStatus(403);
    }
}
