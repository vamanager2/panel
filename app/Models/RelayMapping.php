<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A public address for one allocation and protocol, provided by the node's relay.
 *
 * @property int $id
 * @property int $node_id
 * @property int|null $allocation_id
 * @property string $provider
 * @property string $protocol
 * @property string $local_ip
 * @property int $local_port
 * @property string|null $remote_ref
 * @property string|null $public_address
 * @property string $status
 * @property string|null $error
 * @property Node $node
 * @property Allocation|null $allocation
 */
class RelayMapping extends Model
{
    public const RESOURCE_NAME = 'relay_mapping';

    /** Created on the provider and reachable. */
    public const STATUS_ACTIVE = 'active';
    /** Waiting to be created. */
    public const STATUS_PENDING = 'pending';
    /** The user has to create the tunnel by hand (playit). */
    public const STATUS_MANUAL = 'manual';
    public const STATUS_ERROR = 'error';

    public const TCP = 'tcp';
    public const UDP = 'udp';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'node_id' => 'integer',
        'allocation_id' => 'integer',
        'local_port' => 'integer',
    ];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(Allocation::class);
    }

    /**
     * The address the game server listens on, as seen from the relay agent on the node.
     */
    public function targetIp(): string
    {
        return in_array($this->local_ip, ['0.0.0.0', '::', ''], true) ? '127.0.0.1' : $this->local_ip;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE && !empty($this->public_address);
    }
}
