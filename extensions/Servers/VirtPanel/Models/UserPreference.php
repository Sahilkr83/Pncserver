<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    protected $table = 'ext_virtpanel_user_preferences';

    protected $fillable = ['user_id', 'block_admin_console'];

    protected function casts(): array
    {
        return [
            'block_admin_console' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether the given user has blocked admin console/VNC access.
     */
    public static function blocksAdminConsole(User $user): bool
    {
        return static::where('user_id', $user->id)->value('block_admin_console') ?? false;
    }

    /**
     * Toggle the admin-console block for a user.
     */
    public static function setBlockAdminConsole(User $user, bool $block): void
    {
        static::updateOrCreate(['user_id' => $user->id], ['block_admin_console' => $block]);
    }
}
