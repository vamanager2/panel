<?php

namespace Pterodactyl\Services\Servers;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Allocation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;

/**
 * The "Quick create" wizard: pick a type, a version and the memory, and get a
 * Minecraft server with everything else chosen for you.
 */
class QuickCreateService
{
    /**
     * The server types, by the native installer of their egg. Every one of them
     * also works on Windows nodes.
     */
    public const TYPES = [
        'paper' => [
            'name' => 'Paper',
            'description' => 'Fast, and runs Bukkit and Spigot plugins. The best start for most servers.',
            'version_variable' => 'MINECRAFT_VERSION',
            'port' => 25565,
            'edition' => 'java',
        ],
        'purpur' => [
            'name' => 'Purpur',
            'description' => 'Paper with many more gameplay settings.',
            'version_variable' => 'MINECRAFT_VERSION',
            'port' => 25565,
            'edition' => 'java',
        ],
        'fabric' => [
            'name' => 'Fabric',
            'description' => 'Lightweight mod loader, for Fabric mods.',
            'version_variable' => 'MC_VERSION',
            'port' => 25565,
            'edition' => 'java',
        ],
        'neoforge' => [
            'name' => 'NeoForge',
            'description' => 'Modern mod loader, for NeoForge mods (Minecraft 1.20.2 and later).',
            'version_variable' => 'MC_VERSION',
            'port' => 25565,
            'edition' => 'java',
        ],
        'forge' => [
            'name' => 'Forge',
            'description' => 'The classic mod loader, for Forge mods and older modpacks.',
            'version_variable' => 'MC_VERSION',
            'port' => 25565,
            'edition' => 'java',
        ],
        'vanilla' => [
            'name' => 'Vanilla',
            'description' => 'Minecraft exactly as Mojang makes it.',
            'version_variable' => 'VANILLA_VERSION',
            'port' => 25565,
            'edition' => 'java',
        ],
        'bedrock' => [
            'name' => 'Bedrock',
            'description' => 'For players on consoles, phones and Windows (Bedrock Edition).',
            'version_variable' => 'BEDROCK_VERSION',
            'port' => 19132,
            'edition' => 'bedrock',
        ],
        'velocity' => [
            'name' => 'Velocity',
            'description' => 'A proxy that joins several of your servers into one network.',
            'version_variable' => 'VELOCITY_VERSION',
            'port' => 25577,
            'edition' => 'proxy',
        ],
    ];

    public const MANIFEST_URL = 'https://piston-meta.mojang.com/mc/game/version_manifest_v2.json';

    public const MIN_MEMORY = 512;
    public const DEFAULT_DISK = 10240;
    public const MIN_DISK = 1024;

    public function __construct(
        private ConnectionInterface $connection,
        private ServerCreationService $creationService,
    ) {
    }

    /**
     * The types that have an egg on this Panel.
     */
    public function types(): array
    {
        $installers = Egg::query()->whereIn('native_installer', array_keys(self::TYPES))
            ->pluck('native_installer')->unique()->all();

        $types = [];
        foreach (self::TYPES as $key => $type) {
            if (in_array($key, $installers, true)) {
                $types[] = [
                    'key' => $key,
                    'name' => $type['name'],
                    'description' => $type['description'],
                    'edition' => $type['edition'],
                    'versions' => $this->versions($key),
                ];
            }
        }

        return $types;
    }

    /**
     * The versions offered for a type: "latest" first, then Minecraft releases.
     */
    public function versions(string $type): array
    {
        if (!in_array(self::TYPES[$type]['edition'] ?? null, ['java'], true)) {
            return ['latest'];
        }

        return array_merge(['latest'], array_slice($this->minecraft()['releases'], 0, 40));
    }

    /**
     * Mojang's Minecraft releases, newest first, cached for six hours.
     *
     * @return array{latest: ?string, releases: string[]}
     */
    public function minecraft(): array
    {
        $cached = Cache::get('vamanager:minecraft-releases');
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $manifest = Http::timeout(5)->acceptJson()->get(self::MANIFEST_URL)->throw()->json();
        } catch (\Throwable) {
            return ['latest' => null, 'releases' => []];
        }
        $releases = collect($manifest['versions'] ?? [])
            ->where('type', 'release')
            ->pluck('id')
            ->filter(fn ($v) => is_string($v) && preg_match('/^[0-9][0-9A-Za-z._-]{0,31}$/', $v))
            ->values()
            ->all();
        $data = ['latest' => $manifest['latest']['release'] ?? ($releases[0] ?? null), 'releases' => $releases];
        Cache::put('vamanager:minecraft-releases', $data, now()->addHours(6));

        return $data;
    }

    /**
     * How much memory and disk is left on a node, in MB.
     *
     * @return array{memory: int, disk: int}
     */
    public function capacity(Node $node): array
    {
        $used = Server::query()->where('node_id', $node->id)->selectRaw('COALESCE(SUM(memory), 0) as memory, COALESCE(SUM(disk), 0) as disk')->first();
        $free = function (int $total, int $overallocate, int $used): int {
            if ($overallocate < 0) {
                return $total;
            }

            return max(0, (int) floor($total * (1 + $overallocate / 100)) - $used);
        };

        return [
            'memory' => $free($node->memory, $node->memory_overallocate, (int) $used->memory),
            'disk' => $free($node->disk, $node->disk_overallocate, (int) $used->disk),
        ];
    }

    /**
     * The Java version a Minecraft version runs on.
     */
    public static function javaFor(string $version): int
    {
        if (!preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?/', $version, $m)) {
            return 25;
        }
        [$major, $minor, $patch] = [(int) $m[1], (int) $m[2], (int) ($m[3] ?? 0)];
        if ($major >= 26) {
            return 25;
        }

        return match (true) {
            $minor <= 16 => 8,
            $minor === 17 => 16,
            $minor < 20 || ($minor === 20 && $patch < 5) => 17,
            default => 21,
        };
    }

    /**
     * The egg's image for a Java version: that version if the egg has it, otherwise
     * the next newer one.
     */
    public static function imageFor(Egg $egg, int $java): string
    {
        $images = array_values($egg->docker_images ?? []);
        $best = null;
        $bestVersion = PHP_INT_MAX;
        foreach ($images as $image) {
            if (preg_match('/java_(\d+)$/', $image, $m) && (int) $m[1] >= $java && (int) $m[1] < $bestVersion) {
                $best = $image;
                $bestVersion = (int) $m[1];
            }
        }

        return $best ?? ($images[0] ?? '');
    }

    /**
     * Create the server and start it once it is installed.
     *
     * @throws DisplayException
     * @throws \Throwable
     */
    public function handle(User $user, Node $node, string $type, string $version, int $memory, string $name): Server
    {
        $spec = self::TYPES[$type] ?? null;
        /** @var Egg|null $egg */
        $egg = Egg::query()->with('variables')->where('native_installer', $type)->orderBy('id')->first();
        if (is_null($spec) || is_null($egg)) {
            throw new DisplayException('This Panel has no egg for that server type.');
        }
        if (!$node->supportsEgg($egg)) {
            throw new DisplayException('That server type cannot run on this node.');
        }

        $capacity = $this->capacity($node);
        if ($memory < self::MIN_MEMORY || $memory > $capacity['memory']) {
            throw new DisplayException(sprintf('Choose between %d MB and %d MB of memory: that is what is left on this node.', self::MIN_MEMORY, $capacity['memory']));
        }
        $disk = min(self::DEFAULT_DISK, $capacity['disk']);
        if ($disk < self::MIN_DISK) {
            throw new DisplayException('There is not enough disk space left on this node for another server.');
        }

        $environment = [];
        foreach ($egg->variables as $variable) {
            $environment[$variable->env_variable] = $variable->default_value;
        }
        $environment[$spec['version_variable']] = $version;

        $java = self::javaFor($version === 'latest' ? ($this->minecraft()['latest'] ?? '26') : $version);
        if ($type === 'velocity') {
            $java = 21;
        }

        $allocation = $this->allocation($node, $spec['port']);

        return $this->creationService->handle([
            'name' => $name,
            'description' => sprintf('%s %s, made with Quick create.', $spec['name'], $version),
            'owner_id' => $user->id,
            'node_id' => $node->id,
            'allocation_id' => $allocation->id,
            'egg_id' => $egg->id,
            'memory' => $memory,
            'swap' => 0,
            'disk' => $disk,
            'io' => 500,
            'cpu' => 0,
            'threads' => null,
            'startup' => $egg->startup,
            'image' => self::imageFor($egg, $java),
            'environment' => $environment,
            'start_on_completion' => true,
            'database_limit' => 0,
            'allocation_limit' => 0,
            'backup_limit' => 3,
        ]);
    }

    /**
     * A free port on the node, the type's usual one if possible. The relay gives it
     * a public address, so the number only matters in direct mode.
     */
    private function allocation(Node $node, int $preferred): Allocation
    {
        return $this->connection->transaction(function () use ($node, $preferred) {
            /** @var Allocation|null $free */
            $free = Allocation::query()
                ->where('node_id', $node->id)
                ->whereNull('server_id')
                ->orderByRaw('port = ? desc', [$preferred])
                ->orderBy('port')
                ->lockForUpdate()
                ->first();
            if (!is_null($free)) {
                return $free;
            }

            $used = Allocation::query()->where('node_id', $node->id)->pluck('port')->flip();
            for ($port = $preferred; $port < 65536; ++$port) {
                if (!$used->has($port)) {
                    return Allocation::query()->create(['node_id' => $node->id, 'ip' => '0.0.0.0', 'port' => $port]);
                }
            }

            throw new DisplayException('This node has no free port left.');
        });
    }
}
