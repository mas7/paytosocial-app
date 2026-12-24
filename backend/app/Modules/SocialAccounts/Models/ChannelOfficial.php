<?php

namespace App\Modules\SocialAccounts\Models;

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The login side of a channel reached through OAuth: which connection reaches
 * it, its id on the platform, and its own token where the platform issues one
 * per destination (Facebook Pages, and Instagram accounts reached through a Page).
 */
#[Fillable(['channel_id', 'connection_id', 'workspace_id', 'platform', 'external_id', 'access_token', 'token_expires_at'])]
#[Hidden(['access_token'])]
class ChannelOfficial extends Model
{
    protected $table = 'channel_official';

    protected $primaryKey = 'channel_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @return BelongsTo<Channel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class)->withTrashed();
    }

    /** @return BelongsTo<SocialConnection, $this> */
    public function socialConnection(): BelongsTo
    {
        return $this->belongsTo(SocialConnection::class, 'connection_id');
    }

    public function hasOwnToken(): bool
    {
        return is_string($this->access_token) && $this->access_token !== '';
    }

    /** @return array{platform: SocialPlatform::class, access_token: 'encrypted', token_expires_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'access_token' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
        ];
    }
}
