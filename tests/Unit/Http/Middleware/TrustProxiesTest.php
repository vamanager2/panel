<?php

namespace Pterodactyl\Tests\Unit\Http\Middleware;

use Illuminate\Http\Request;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Http\Middleware\TrustProxies;

class TrustProxiesTest extends TestCase
{
    private function ipFor(string $peer, array $headers, string $proxies, bool $trustCloudflare): array
    {
        config()->set('trustedproxy.proxies', $proxies);
        config()->set('vamanager.cloudflare.trust_header', $trustCloudflare);

        $server = ['REMOTE_ADDR' => $peer];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $request = Request::create('http://manager.example.com/auth/login', 'POST', [], [], [], $server);

        return (new TrustProxies())->handle($request, fn (Request $r) => [$r->ip(), $r->isSecure()]);
    }

    public function testCloudflareVisitorIpIsUsedBehindATrustedProxy(): void
    {
        [$ip, $secure] = $this->ipFor('172.20.0.3', ['CF-Connecting-IP' => '203.0.113.9', 'X-Forwarded-For' => '203.0.113.9, 172.20.0.1', 'X-Forwarded-Proto' => 'https'], 'private', true);

        $this->assertSame('203.0.113.9', $ip);
        $this->assertTrue($secure, 'X-Forwarded-Proto from the trusted hop must still count');
    }

    public function testCloudflareHeaderIsIgnoredWhenNotEnabled(): void
    {
        [$ip] = $this->ipFor('172.20.0.3', ['CF-Connecting-IP' => '203.0.113.9'], 'private', false);

        $this->assertSame('172.20.0.3', $ip);
    }

    public function testCloudflareHeaderFromAnUntrustedPeerIsIgnored(): void
    {
        // Someone on the internet sending the header directly.
        [$ip] = $this->ipFor('198.51.100.7', ['CF-Connecting-IP' => '1.2.3.4'], 'private', true);

        $this->assertSame('198.51.100.7', $ip);
    }

    public function testInvalidCloudflareHeaderIsIgnored(): void
    {
        [$ip] = $this->ipFor('127.0.0.1', ['CF-Connecting-IP' => 'not-an-ip'], 'private', true);

        $this->assertSame('127.0.0.1', $ip);
    }

    public function testCloudflareKeywordTrustsEdgeRanges(): void
    {
        // Orange-cloud proxying straight to the Panel: the peer is a Cloudflare edge.
        [$ip] = $this->ipFor('104.16.1.1', ['CF-Connecting-IP' => '203.0.113.50'], 'cloudflare', true);
        $this->assertSame('203.0.113.50', $ip);

        [$ip] = $this->ipFor('104.16.1.1', ['X-Forwarded-For' => '203.0.113.51'], 'cloudflare', false);
        $this->assertSame('203.0.113.51', $ip);
    }

    public function testPlainTrustedProxiesStillWork(): void
    {
        [$ip] = $this->ipFor('10.0.0.2', ['X-Forwarded-For' => '198.51.100.20'], '10.0.0.2', false);
        $this->assertSame('198.51.100.20', $ip);

        [$ip] = $this->ipFor('10.0.0.2', ['X-Forwarded-For' => '198.51.100.20'], '', false);
        $this->assertSame('10.0.0.2', $ip, 'nothing is trusted by default');
    }
}
