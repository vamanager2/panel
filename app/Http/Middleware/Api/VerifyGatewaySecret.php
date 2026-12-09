<?php

namespace Pterodactyl\Http\Middleware\Api;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Only vamanager2-gateway (holding the shared secret) may call the internal gateway API.
 */
class VerifyGatewaySecret
{
    public function handle(Request $request, \Closure $next): mixed
    {
        $secret = (string) config('vamanager.gateway.secret');
        $given = (string) $request->header('X-Gateway-Secret');
        if (strlen($secret) < 32 || !hash_equals($secret, $given)) {
            throw new HttpException(401, 'Invalid gateway secret.');
        }

        return $next($request);
    }
}
