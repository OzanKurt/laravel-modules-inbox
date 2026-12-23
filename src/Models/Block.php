<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Kurt\Modules\Core\Concerns\ResolvesUser;
use Kurt\Modules\Inbox\Enums\BlockType;

/**
 * A user's rule about another user: junk their messages, or block them.
 *
 * @property int $id
 * @property int $user_id
 * @property int $blocked_user_id
 * @property BlockType $type
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property Model|null $user
 * @property Model|null $blockedUser
 */
class Block extends Model
{
    use ResolvesUser;
    use SoftDeletes;

    protected $table = 'inbox_blocks';

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, string> */
    protected $casts = [
        'type' => BlockType::class,
    ];

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->userBelongsTo('user_id');
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function blockedUser(): BelongsTo
    {
        return $this->userBelongsTo('blocked_user_id');
    }
}
