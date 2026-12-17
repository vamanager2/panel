<?php

namespace Pterodactyl\Tests\Unit\Services\Nodes;

use Pterodactyl\Tests\TestCase;
use Pterodactyl\Services\Nodes\Updates\NodeReleaseRepository;

class NodeReleaseRepositoryTest extends TestCase
{
    private string $root;

    public function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/node-releases-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    private function release(string $dir, array $manifest, array $files = []): void
    {
        mkdir("$this->root/$dir");
        file_put_contents("$this->root/$dir/release.json", json_encode([
            'payload' => base64_encode(json_encode($manifest)),
            'signature' => base64_encode('sig'),
        ]));
        foreach ($files as $name) {
            file_put_contents("$this->root/$dir/$name", 'MZ');
        }
    }

    private function manifest(string $version, string $platform = 'windows-amd64'): array
    {
        return [
            'product' => 'vamanager2-node', 'platform' => $platform, 'version' => $version,
            'files' => ['selfhosted' => ['name' => "Setup-$version.exe", 'sha256' => str_repeat('a', 64), 'size' => 2]],
        ];
    }

    public function testNewer(): void
    {
        $this->assertTrue(NodeReleaseRepository::newer('2.1.1', '2.1.0'));
        $this->assertTrue(NodeReleaseRepository::newer('2.10.0', '2.9.0'));
        $this->assertTrue(NodeReleaseRepository::newer('2.1.0', '2.1.0-rc.1'));
        $this->assertTrue(NodeReleaseRepository::newer('2.1.0', null));
        $this->assertTrue(NodeReleaseRepository::newer('2.1.0', 'canary'));
        $this->assertFalse(NodeReleaseRepository::newer('2.1.0', '2.1.0'));
        $this->assertFalse(NodeReleaseRepository::newer('2.1.0-rc.1', '2.1.0'));
        $this->assertFalse(NodeReleaseRepository::newer('develop', '2.1.0'));
    }

    public function testLatestPicksTheNewestValidRelease(): void
    {
        $this->release('2.1.1', $this->manifest('2.1.1'), ['Setup-2.1.1.exe']);
        $this->release('2.2.0', $this->manifest('2.2.0'), ['Setup-2.2.0.exe']);
        $this->release('2.3.0', $this->manifest('2.3.0', 'linux-amd64'));
        $this->release('2.4.0', $this->manifest('2.1.0')); // folder and manifest disagree
        $this->release('not-a-version', $this->manifest('9.0.0'));

        $latest = (new NodeReleaseRepository($this->root))->latest();
        $this->assertSame('2.2.0', $latest['version']);
        $this->assertSame('Setup-2.2.0.exe', $latest['files']['selfhosted']['name']);
        $this->assertSame(base64_encode('sig'), $latest['signed']['signature']);
        $this->assertNull((new NodeReleaseRepository($this->root . '/missing'))->latest());
    }

    public function testOnlyFilesTheReleaseNamesAreServed(): void
    {
        $this->release('2.1.1', $this->manifest('2.1.1'), ['Setup-2.1.1.exe', 'other.exe']);
        file_put_contents("$this->root/secret.exe", 'x');
        $repo = new NodeReleaseRepository($this->root);

        $this->assertSame("$this->root/2.1.1/Setup-2.1.1.exe", $repo->file('2.1.1', 'Setup-2.1.1.exe'));
        $this->assertNull($repo->file('2.1.1', 'other.exe'));
        $this->assertNull($repo->file('2.1.1', '../secret.exe'));
        $this->assertNull($repo->file('..', 'secret.exe'));
        $this->assertNull($repo->file('2.1.2', 'Setup-2.1.1.exe'));
    }
}
