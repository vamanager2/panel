<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A code a node shows so that someone can pair it in the Panel.
 *
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $poll_token_hash
 * @property string $public_key
 * @property array|null $system
 * @property string|null $ip
 * @property \Carbon\Carbon $expires_at
 * @property \Carbon\Carbon|null $claimed_at
 * @property int|null $claimed_by
 * @property int|null $node_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property Node|null $node
 */
class NodePairingCode extends Model
{
    /** No 0/O, 1/I/L: codes are read off a screen and typed. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    protected $table = 'node_pairing_codes';

    protected $hidden = ['poll_token_hash', 'public_key'];

    protected $guarded = ['id'];

    protected $casts = [
        'system' => 'array',
        'expires_at' => 'datetime',
        'claimed_at' => 'datetime',
        'claimed_by' => 'integer',
        'node_id' => 'integer',
    ];

    public static array $validationRules = [
        'uuid' => 'required|string|size:36',
        'code' => 'required|string|size:9',
        'poll_token_hash' => 'required|string|size:64',
        'public_key' => 'required|string',
        'expires_at' => 'required',
    ];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isClaimed(): bool
    {
        return !is_null($this->claimed_at);
    }

    public function scopeClaimable(Builder $query): Builder
    {
        return $query->whereNull('claimed_at')->where('expires_at', '>', now());
    }

    /**
     * Upper-case a typed code, drop spaces and dashes, and format it as XXXX-XXXX.
     * Returns null when it cannot be a valid code.
     */
    public static function normalize(string $input): ?string
    {
        $raw = str_replace(['-', ' '], '', strtoupper(trim($input)));
        if (strlen($raw) !== 8 || strspn($raw, self::ALPHABET) !== 8) {
            return null;
        }

        return substr($raw, 0, 4) . '-' . substr($raw, 4);
    }

    public static function generateCode(): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 8; ++$i) {
            if ($i === 4) {
                $out .= '-';
            }
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
