<?php

namespace Pterodactyl\Services\Minecraft;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\ConnectionException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Finds the UUID of a Minecraft: Java Edition player, which whitelist.json and ops.json
 * need when they are edited while the server is stopped.
 */
class ProfileLookupService
{
    public const NAME_PATTERN = '/^[A-Za-z0-9_]{1,16}$/';

    private const MOJANG_URL = 'https://api.mojang.com/users/profiles/minecraft/';

    /**
     * Looks the name up with Mojang (online-mode servers). Results are cached for a day.
     *
     * @return array{name: string, uuid: string}
     *
     * @throws HttpException
     */
    public function online(string $name): array
    {
        $key = 'minecraft:profile:' . strtolower($name);
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        try {
            $response = Http::timeout(5)->acceptJson()->get(self::MOJANG_URL . rawurlencode($name));
        } catch (ConnectionException) {
            throw new HttpException(502, 'Could not reach Mojang to look up that player. Try again in a moment.');
        }

        if ($response->status() === 404 || $response->status() === 204) {
            throw new NotFoundHttpException(sprintf('There is no Minecraft account named "%s".', $name));
        }
        if ($response->status() === 429) {
            throw new HttpException(429, 'Mojang is rate limiting lookups. Try again in a minute.');
        }
        if (!$response->successful() || !is_string($response->json('id'))) {
            throw new HttpException(502, 'Mojang could not look up that player right now.');
        }

        $profile = [
            'name' => (string) $response->json('name', $name),
            'uuid' => self::dashed($response->json('id')),
        ];
        Cache::put($key, $profile, now()->addDay());

        return $profile;
    }

    /**
     * The UUID an offline-mode server gives a player: Java's
     * UUID.nameUUIDFromBytes("OfflinePlayer:" + name), a version 3 UUID.
     *
     * @return array{name: string, uuid: string}
     */
    public function offline(string $name): array
    {
        $hash = md5('OfflinePlayer:' . $name, true);
        $hash[6] = chr((ord($hash[6]) & 0x0F) | 0x30);
        $hash[8] = chr((ord($hash[8]) & 0x3F) | 0x80);

        return ['name' => $name, 'uuid' => self::dashed(bin2hex($hash))];
    }

    private static function dashed(string $hex): string
    {
        $hex = strtolower(str_replace('-', '', $hex));

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
