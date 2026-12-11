<?php

namespace Pterodactyl\Models;

use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;
use Illuminate\Container\Container;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Encryption\Encrypter;
use Pterodactyl\Contracts\Models\Identifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pterodactyl\Models\Traits\HasRealtimeIdentifier;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property string $uuid
 * @property bool $public
 * @property string $name
 * @property string|null $description
 * @property int $location_id
 * @property string $fqdn
 * @property string $scheme
 * @property bool $behind_proxy
 * @property bool $maintenance_mode
 * @property int $memory
 * @property int $memory_overallocate
 * @property int $disk
 * @property int $disk_overallocate
 * @property int $upload_size
 * @property string $daemon_token_id
 * @property string $daemon_token
 * @property int $daemonListen
 * @property int $daemonSFTP
 * @property string $daemonBase
 * @property string $connection_mode
 * @property string|null $public_key
 * @property int|null $owner_id
 * @property string|null $edition
 * @property string|null $os
 * @property string|null $node_version
 * @property string|null $hostname
 * @property bool $connected
 * @property \Carbon\Carbon|null $last_seen_at
 * @property \Carbon\Carbon|null $revoked_at
 * @property User|null $owner
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property Location $location
 * @property \Pterodactyl\Models\Mount[]|\Illuminate\Database\Eloquent\Collection $mounts
 * @property \Pterodactyl\Models\Server[]|\Illuminate\Database\Eloquent\Collection $servers
 * @property \Pterodactyl\Models\Allocation[]|\Illuminate\Database\Eloquent\Collection $allocations
 */
#[Attributes\Identifiable('node')]
class Node extends Model implements Identifiable
{
    /** @use HasFactory<\Database\Factories\NodeFactory> */
    use HasFactory;
    use Notifiable;
    use HasRealtimeIdentifier;

    /**
     * The resource name for this model when it is transformed into an
     * API representation using fractal.
     */
    public const RESOURCE_NAME = 'node';

    public const DAEMON_TOKEN_ID_LENGTH = 16;
    public const DAEMON_TOKEN_LENGTH = 64;

    /** The node opens an outbound tunnel to the gateway (paired with a code). */
    public const MODE_TUNNEL = 'tunnel';
    /** The Panel connects to the node's FQDN and port (classic Wings). */
    public const MODE_DIRECT = 'direct';

    /**
     * How players reach game servers on the node (see docs/RELAY.md).
     */
    public const RELAY_PLAYIT = 'playit';
    public const RELAY_PANGOLIN = 'pangolin';
    public const RELAY_DIRECT = 'direct';
    public const RELAY_PROVIDERS = [self::RELAY_PLAYIT, self::RELAY_PANGOLIN, self::RELAY_DIRECT];

    /**
     * The operating system a paired node reports. A native Windows node runs servers
     * as Windows processes, without Docker, so only eggs with a native installer work.
     */
    public const OS_LINUX = 'linux';
    public const OS_WINDOWS_WSL2 = 'windows-wsl2';
    public const OS_WINDOWS = 'windows';
    public const OPERATING_SYSTEMS = [self::OS_LINUX, self::OS_WINDOWS_WSL2, self::OS_WINDOWS];

    /**
     * The table associated with the model.
     */
    protected $table = 'nodes';

    /**
     * The attributes excluded from the model's JSON form.
     */
    protected $hidden = ['daemon_token_id', 'daemon_token', 'public_key', 'relay_site_secret'];

    /**
     * Cast values to correct type.
     */
    protected $casts = [
        'location_id' => 'integer',
        'memory' => 'integer',
        'disk' => 'integer',
        'daemonListen' => 'integer',
        'daemonSFTP' => 'integer',
        'behind_proxy' => 'boolean',
        'public' => 'boolean',
        'maintenance_mode' => 'boolean',
        'owner_id' => 'integer',
        'connected' => 'boolean',
        'last_seen_at' => 'datetime',
        'revoked_at' => 'datetime',
        'relay_site_id' => 'integer',
        'relay_site_secret' => 'encrypted',
    ];

    /**
     * Fields that are mass assignable.
     */
    protected $fillable = [
        'public', 'name', 'location_id',
        'description', 'fqdn', 'scheme', 'behind_proxy',
        'memory', 'memory_overallocate', 'disk',
        'disk_overallocate', 'upload_size', 'daemonBase',
        'daemonSFTP', 'daemonListen',
        'description', 'maintenance_mode',
        'connection_mode', 'owner_id', 'edition', 'os', 'node_version', 'hostname',
        'relay_provider', 'relay_public_host',
    ];

    public static array $validationRules = [
        'name' => 'required|regex:/^([\w .-]{1,100})$/',
        'description' => 'string|nullable',
        'location_id' => 'required|exists:locations,id',
        'public' => 'boolean',
        'fqdn' => 'required|string',
        'scheme' => 'required',
        'behind_proxy' => 'boolean',
        'memory' => 'required|numeric|min:1',
        'memory_overallocate' => 'required|numeric|min:-1',
        'disk' => 'required|numeric|min:1',
        'disk_overallocate' => 'required|numeric|min:-1',
        'daemonBase' => 'sometimes|required|regex:/^([\/][\d\w.\-\/]+)$/',
        'daemonSFTP' => 'required|numeric|between:1,65535',
        'daemonListen' => 'required|numeric|between:1,65535',
        'maintenance_mode' => 'boolean',
        'upload_size' => 'int|min:1',
    ];

    /**
     * Default values for specific columns that are generally not changed on base installs.
     */
    protected $attributes = [
        'public' => true,
        'behind_proxy' => false,
        'memory_overallocate' => 0,
        'disk_overallocate' => 0,
        'daemonBase' => '/var/lib/vamanager2/volumes',
        'daemonSFTP' => 2022,
        'daemonListen' => 8080,
        'maintenance_mode' => false,
        'connection_mode' => self::MODE_DIRECT,
        'connected' => false,
        'relay_provider' => self::RELAY_DIRECT,
    ];

    /**
     * Get the connection address to use when making calls to this node.
     */
    public function getConnectionAddress(): string
    {
        if ($this->isTunnel()) {
            return rtrim(config('vamanager.gateway.internal_url'), '/') . $this->getConnectionPathPrefix();
        }

        return sprintf('%s://%s:%s', $this->scheme, $this->fqdn, $this->daemonListen);
    }

    /**
     * The address browsers (console websocket, uploads, downloads) and other nodes
     * (transfers) use. Tunnel nodes are reached through the Panel's own domain, where the
     * gateway only forwards the JWT-protected paths.
     */
    public function getPublicConnectionAddress(): string
    {
        if ($this->isTunnel()) {
            return rtrim(config('app.url'), '/') . '/api/node-proxy/' . $this->uuid;
        }

        return $this->getConnectionAddress();
    }

    /**
     * Extra headers for Panel -> node API calls.
     */
    public function getConnectionHeaders(): array
    {
        return $this->isTunnel() ? ['X-Gateway-Secret' => (string) config('vamanager.gateway.secret')] : [];
    }

    /**
     * Path prefix in front of every node API path ("" for direct nodes).
     */
    public function getConnectionPathPrefix(): string
    {
        return $this->isTunnel() ? '/internal/nodes/' . $this->uuid : '';
    }

    public function isTunnel(): bool
    {
        return $this->connection_mode === self::MODE_TUNNEL;
    }

    public function isRevoked(): bool
    {
        return !is_null($this->revoked_at);
    }

    /**
     * Returns the configuration as an array.
     */
    public function getConfiguration(): array
    {
        $config = [
            'debug' => false,
            'uuid' => $this->uuid,
            'token_id' => $this->daemon_token_id,
            'token' => Container::getInstance()->make(Encrypter::class)->decrypt($this->daemon_token),
            'api' => [
                'host' => '0.0.0.0',
                'port' => $this->daemonListen,
                'ssl' => [
                    'enabled' => (!$this->behind_proxy && $this->scheme === 'https'),
                    'cert' => '/etc/letsencrypt/live/' . Str::lower($this->fqdn) . '/fullchain.pem',
                    'key' => '/etc/letsencrypt/live/' . Str::lower($this->fqdn) . '/privkey.pem',
                ],
                'upload_limit' => $this->upload_size,
            ],
            'system' => [
                'data' => $this->daemonBase,
                'sftp' => [
                    'bind_port' => $this->daemonSFTP,
                ],
            ],
            'allowed_mounts' => $this->mounts->pluck('source')->toArray(),
            'remote' => route('index'),
        ];

        if ($this->isTunnel()) {
            // No inbound port: the API is served over the tunnel, so neither TLS nor a
            // public bind address apply, and SFTP is off (nothing can reach it).
            $config['api']['host'] = '127.0.0.1';
            $config['api']['ssl'] = ['enabled' => false, 'cert' => '', 'key' => ''];
            $config['system']['sftp']['enabled'] = false;
            $config['tunnel'] = [
                'enabled' => true,
                'url' => (string) config('vamanager.gateway.public_url'),
            ];
        }

        return $config;
    }

    /**
     * Returns the configuration in Yaml format.
     */
    public function getYamlConfiguration(): string
    {
        return Yaml::dump($this->getConfiguration(), 4, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /**
     * Returns the configuration in JSON format.
     */
    public function getJsonConfiguration(bool $pretty = false): string
    {
        return json_encode($this->getConfiguration(), $pretty ? JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT : JSON_UNESCAPED_SLASHES);
    }

    /**
     * Helper function to return the decrypted key for a node.
     */
    public function getDecryptedKey(): string
    {
        return (string) Container::getInstance()->make(Encrypter::class)->decrypt(
            $this->daemon_token
        );
    }

    public function isUnderMaintenance(): bool
    {
        return $this->maintenance_mode;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasManyThrough<\Pterodactyl\Models\Mount, \Pterodactyl\Models\MountNode, $this>
     */
    public function mounts(): HasManyThrough
    {
        return $this->hasManyThrough(Mount::class, MountNode::class, 'node_id', 'id', 'id', 'mount_id');
    }

    /**
     * The user who paired the node (cloud edition). Null for administrator nodes.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\User, $this>
     */
    /**
     * Relay mappings are removed with the node (foreign key); clean up what they created
     * on the Pangolin server first.
     */
    protected static function booted(): void
    {
        static::deleting(function (Node $node) {
            $resources = $node->relayMappings()->where('provider', self::RELAY_PANGOLIN)->whereNotNull('remote_ref')
                ->pluck('remote_ref')->map(fn ($ref) => (int) $ref)->all();
            if (!empty($resources) || !empty($node->relay_site_id)) {
                \Pterodactyl\Jobs\RemovePangolinResourcesJob::dispatch($resources, $node->relay_site_id)->afterCommit();
            }
        });
    }

    public function relayMappings(): HasMany
    {
        return $this->hasMany(RelayMapping::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Gets the location associated with a node.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\Pterodactyl\Models\Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Gets the servers associated with a node.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\Pterodactyl\Models\Server, $this>
     */
    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    /**
     * Gets the allocations associated with a node.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\Pterodactyl\Models\Allocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    /**
     * Returns a boolean if the node is viable for an additional server to be placed on it.
     */
    public function isViable(int $memory, int $disk): bool
    {
        $memoryLimit = $this->memory * (1 + ($this->memory_overallocate / 100));
        $diskLimit = $this->disk * (1 + ($this->disk_overallocate / 100));

        // @phpstan-ignore-next-line property.notFound, property.notFound
        return ($this->sum_memory + $memory) <= $memoryLimit && ($this->sum_disk + $disk) <= $diskLimit;
    }

    /**
     * Whether servers on this node run natively on Windows, without Docker.
     */
    public function isNativeWindows(): bool
    {
        return $this->os === self::OS_WINDOWS;
    }

    /**
     * Whether an egg can be installed and run on this node.
     */
    public function supportsEgg(Egg $egg): bool
    {
        return !$this->isNativeWindows() || !empty($egg->native_installer);
    }
}
