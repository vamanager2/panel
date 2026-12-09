<?php

namespace Pterodactyl\Models;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invite link. Panel invites let someone create an account (open registration stays
 * off); server invites make the person who uses it a subuser of one server.
 *
 * @property int $id
 * @property string $uuid
 * @property string $token_hash
 * @property string $type
 * @property int|null $server_id
 * @property int|null $created_by
 * @property string|null $email
 * @property string|null $role
 * @property string|null $preset
 * @property array|null $permissions
 * @property int|null $max_uses
 * @property int $uses
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Server|null $server
 * @property User|null $creator
 */
class Invite extends Model
{
    public const RESOURCE_NAME = 'invite';

    public const TYPE_PANEL = 'panel';
    public const TYPE_SERVER = 'server';

    public const ROLE_USER = 'user';
    public const ROLE_ADMIN = 'admin';

    public const PRESET_VIEWER = 'viewer';
    public const PRESET_OPERATOR = 'operator';
    public const PRESET_COOWNER = 'coowner';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_USED = 'used';
    public const STATUS_REVOKED = 'revoked';

    protected $table = 'invites';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'permissions' => 'array',
        'max_uses' => 'integer',
        'uses' => 'integer',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The permissions each server preset grants.
     *
     * @return array<string, string[]>
     */
    public static function presets(): array
    {
        $viewer = [
            Permission::ACTION_WEBSOCKET_CONNECT,
            Permission::ACTION_FILE_READ,
            Permission::ACTION_FILE_READ_CONTENT,
            Permission::ACTION_BACKUP_READ,
            Permission::ACTION_ALLOCATION_READ,
            Permission::ACTION_STARTUP_READ,
            Permission::ACTION_DATABASE_READ,
            Permission::ACTION_SCHEDULE_READ,
            Permission::ACTION_ACTIVITY_READ,
        ];
        $operator = array_merge($viewer, [
            Permission::ACTION_CONTROL_CONSOLE,
            Permission::ACTION_CONTROL_START,
            Permission::ACTION_CONTROL_STOP,
            Permission::ACTION_CONTROL_RESTART,
            Permission::ACTION_FILE_CREATE,
            Permission::ACTION_FILE_UPDATE,
            Permission::ACTION_FILE_DELETE,
            Permission::ACTION_FILE_ARCHIVE,
            Permission::ACTION_FILE_SFTP,
            Permission::ACTION_BACKUP_CREATE,
            Permission::ACTION_BACKUP_DOWNLOAD,
            Permission::ACTION_SCHEDULE_CREATE,
            Permission::ACTION_SCHEDULE_UPDATE,
        ]);
        // Co-owners can do everything a subuser can, including managing other subusers.
        $all = [];
        foreach (Permission::permissions() as $group => $data) {
            foreach (array_keys($data['keys']) as $key) {
                $all[] = $group . '.' . $key;
            }
        }

        return [
            self::PRESET_VIEWER => $viewer,
            self::PRESET_OPERATOR => $operator,
            self::PRESET_COOWNER => $all,
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(InviteRedemption::class);
    }

    public function status(): string
    {
        return match (true) {
            !is_null($this->revoked_at) => self::STATUS_REVOKED,
            !is_null($this->max_uses) && $this->uses >= $this->max_uses => self::STATUS_USED,
            !is_null($this->expires_at) && $this->expires_at->isPast() => self::STATUS_EXPIRED,
            default => self::STATUS_ACTIVE,
        };
    }

    public function isUsable(): bool
    {
        return $this->status() === self::STATUS_ACTIVE;
    }
}
