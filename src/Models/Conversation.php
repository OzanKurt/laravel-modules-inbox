<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Database\Factories\Kurt\Modules\Inbox\ConversationFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A thread: an original message and every reply to it.
 *
 * @property int $id
 * @property string $subject
 * @property Carbon|null $last_message_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property Collection<int, Message> $messages
 * @property Collection<int, Entry> $entries
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'inbox_conversations';

    /** @var list<string> */
    protected $fillable = ['subject'];

    /** @var array<string, string> */
    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'conversation_id');
    }

    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }
}
