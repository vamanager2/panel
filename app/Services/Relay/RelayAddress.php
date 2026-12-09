<?php

namespace Pterodactyl\Services\Relay;

class RelayAddress
{
    public static function join(string $host, int $port): string
    {
        return (str_contains($host, ':') ? "[$host]" : $host) . ':' . $port;
    }

    /**
     * @return array{0: string, 1: int}
     */
    public static function split(string $address): array
    {
        if (preg_match('/^\[(.+)\]:(\d+)$/', $address, $m) || preg_match('/^([^:]+):(\d+)$/', $address, $m)) {
            return [$m[1], (int) $m[2]];
        }

        return [$address, 0];
    }

    public static function port(string $address): int
    {
        return self::split($address)[1];
    }

    /**
     * Accepts "host:port" as pasted from playit (with or without a scheme).
     */
    public static function normalize(string $input): ?string
    {
        $input = trim(preg_replace('#^[a-z]+://#i', '', trim($input)), '/ ');
        [$host, $port] = self::split($input);
        if ($port < 1 || $port > 65535) {
            return null;
        }
        $isIp = filter_var($host, FILTER_VALIDATE_IP);
        $isHost = preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $host);
        if (!$isIp && !$isHost) {
            return null;
        }

        return self::join(strtolower($host), $port);
    }
}
