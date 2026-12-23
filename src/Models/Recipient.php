<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Kurt\Modules\Core\Concerns\ResolvesUser;
use Kurt\Modules\Inbox\Enums\RecipientType;

/**
 * An addressee of a message (to, cc or bcc). Drafts have recipients too; only
 * sending creates the matching {@see Entry} rows.
 *
 * @property int $id
 * @property int $message_id
 * @property int $user_id
 * @property RecipientType $type
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Message $message
 * @property Model|null $user
 */
class Recipient extends Model
{
    use ResolvesUser;
    use SoftDeletes;

    protected $table = 'inbox_recipients';

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, string> */
    protected $casts = [
        'type' => RecipientType::class,
    ];

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->userBelongsTo('user_id');
    }
}
