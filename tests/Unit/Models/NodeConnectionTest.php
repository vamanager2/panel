<?php

namespace Pterodactyl\Tests\Unit\Models;

use Pterodactyl\Models\Node;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Models\NodePairingCode;

class NodeConnectionTest extends TestCase
{
    public function testDirectNodeAddresses(): void
    {
        $node = new Node(['scheme' => 'https', 'fqdn' => 'node.example.com', 'daemonListen' => 8080]);

        $this->assertSame('https://node.example.com:8080', $node->getConnectionAddress());
        $this->assertSame($node->getConnectionAddress(), $node->getPublicConnectionAddress());
        $this->assertSame('', $node->getConnectionPathPrefix());
        $this->assertSame([], $node->getConnectionHeaders());
    }

    public function testTunnelNodeAddresses(): void
    {
        config()->set('vamanager.gateway.internal_url', 'http://gateway:8081/');
        config()->set('vamanager.gateway.secret', 'secret');
        config()->set('app.url', 'https://manager.example.com');

        $node = new Node(['connection_mode' => Node::MODE_TUNNEL]);
        $node->uuid = '9a1f2c4e-0000-4000-8000-000000000001';

        $this->assertSame('http://gateway:8081/internal/nodes/' . $node->uuid, $node->getConnectionAddress());
        $this->assertSame('https://manager.example.com/api/node-proxy/' . $node->uuid, $node->getPublicConnectionAddress());
        $this->assertSame(['X-Gateway-Secret' => 'secret'], $node->getConnectionHeaders());
    }

    public function testPairingCodeNormalization(): void
    {
        $this->assertSame('BXKS-7Q4M', NodePairingCode::normalize(' bxks 7q4m '));
        $this->assertSame('BXKS-7Q4M', NodePairingCode::normalize('BXKS7Q4M'));
        $this->assertNull(NodePairingCode::normalize('BLKS-7Q4M'), 'L is not in the alphabet');
        $this->assertNull(NodePairingCode::normalize('BXKS-7Q4'));

        for ($i = 0; $i < 200; ++$i) {
            $code = NodePairingCode::generateCode();
            $this->assertSame($code, NodePairingCode::normalize($code));
            $this->assertDoesNotMatchRegularExpression('/[0O1IL]/', $code);
        }
    }
}
