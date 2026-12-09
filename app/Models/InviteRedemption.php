<?php

namespace Pterodactyl\Models;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $invite_id
 * @property int $user_id
 * @property Carbon $created_at
 */
class InviteRedemption extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'invite_redemptions';

    protected $guarded = ['id'];

    public function invite(): BelongsTo
    {
        return $this->belongsTo(Invite::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
