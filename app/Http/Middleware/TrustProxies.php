<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Trusted proxies, plus Cloudflare's CF-Connecting-IP.
 *
 * TRUSTED_PROXIES accepts IPs/CIDRs and two keywords:
 *   "private"    loopback and private ranges (cloudflared/nginx/Docker on the same host)
 *   "cloudflare" Cloudflare's edge ranges (orange-cloud proxying without a tunnel)
 *
 * When TRUST_CLOUDFLARE_HEADER is on and the request comes from a trusted proxy, the
 * visitor IP is taken from CF-Connecting-IP. It must stay off when the Panel is not
 * behind Cloudflare, since anyone could send that header.
 */
class TrustProxies extends Middleware
{
    /**
     * Cloudflare edge ranges, from https://www.cloudflare.com/ips/.
     */
    public const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public const PRIVATE_RANGES = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7',
    ];

    public function handle(Request $request, \Closure $next)
    {
        if (config('vamanager.cloudflare.trust_header')) {
            $this->applyCloudflareIp($request);
        }

        return parent::handle($request, $next);
    }

    /**
     * Make CF-Connecting-IP the client address when the peer is a trusted proxy. The peer
     * stays trusted, so X-Forwarded-Proto (https at Cloudflare) is still honoured.
     */
    protected function applyCloudflareIp(Request $request): void
    {
        $visitor = trim((string) $request->headers->get('CF-Connecting-IP'));
        $peer = (string) $request->server->get('REMOTE_ADDR');
        if ($visitor === '' || !filter_var($visitor, FILTER_VALIDATE_IP) || !$this->isTrusted($peer)) {
            return;
        }

        $request->headers->set('X-Forwarded-For', $visitor);
        $request->headers->remove('X-Real-IP');
    }

    protected function isTrusted(string $ip): bool
    {
        $trusted = $this->expand(config('trustedproxy.proxies'));
        if ($trusted === ['*'] || $trusted === ['**']) {
            return true;
        }

        return $ip !== '' && IpUtils::checkIp($ip, $trusted);
    }

    protected function proxies()
    {
        $proxies = parent::proxies() ?: config('trustedproxy.proxies');

        if (is_string($proxies) && in_array(trim($proxies), ['*', '**'], true)) {
            return trim($proxies);
        }

        return $this->expand($proxies);
    }

    /**
     * Expand the "private" and "cloudflare" keywords.
     */
    protected function expand(mixed $proxies): array
    {
        if (is_string($proxies)) {
            $proxies = in_array($proxies, ['*', '**'], true) ? [$proxies] : explode(',', $proxies);
        }

        $out = [];
        foreach ((array) $proxies as $proxy) {
            $proxy = trim((string) $proxy);
            $out = array_merge($out, match (strtolower($proxy)) {
                '' => [],
                'cloudflare' => self::CLOUDFLARE_RANGES,
                'private' => self::PRIVATE_RANGES,
                default => [$proxy],
            });
        }

        return array_values(array_unique($out));
    }
}
