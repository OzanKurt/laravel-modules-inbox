<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Database\Factories\Kurt\Modules\Inbox\MessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Kurt\Modules\Core\Concerns\ResolvesUser;
use Kurt\Modules\Inbox\Enums\BodyFormat;
use Kurt\Modules\Inbox\Enums\RecipientType;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A message, or a draft while `sent_at` is null. Per-user state (folder, read,
 * star, trash) lives on {@see Entry}, never here.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int|null $sender_id
 * @property int|null $parent_id
 * @property int|null $forwarded_from_id
 * @property string $subject
 * @property string $body
 * @property string|null $body_source
 * @property BodyFormat $body_format
 * @property string $preview
 * @property string|null $client_token
 * @property Carbon|null $sent_at
 * @property Carbon|null $hidden_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property Conversation $conversation
 * @property Model|null $sender
 * @property Message|null $parent
 * @property Message|null $forwardedFrom
 * @property Collection<int, Recipient> $recipients
 * @property Collection<int, Entry> $entries
 */
class Message extends Model implements HasMedia
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    use InteractsWithMedia;
    use ResolvesUser;
    use SoftDeletes;

    protected $table = 'inbox_messages';

    /**
     * Only content fields are fillable; ownership, threading and state columns
     * are set explicitly by the Inbox service.
     *
     * @var list<string>
     */
    protected $fillable = ['subject', 'body', 'body_format'];

    /** @var array<string, string> */
    protected $casts = [
        'body_format' => BodyFormat::class,
        'sent_at' => 'datetime',
        'hidden_at' => 'datetime',
    ];

    /** @var list<string> */
    protected $hidden = ['client_token'];

    public static function attachmentCollection(): string
    {
        return (string) config('inbox.attachments.collection', 'inbox-attachments');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::attachmentCollection())
            ->useDisk((string) config('inbox.attachments.disk', 'local'));
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->userBelongsTo('sender_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function forwardedFrom(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'forwarded_from_id');
    }

    /**
     * Every addressee, bcc included. Never expose this relation to another
     * participant directly; use {@see recipientsVisibleTo()}.
     *
     * @return HasMany<Recipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(Recipient::class, 'message_id');
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'message_id');
    }

    public function isDraft(): bool
    {
        return $this->sent_at === null;
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * The recipients a viewer may see. The sender sees everyone; any other
     * viewer sees to and cc, plus their own bcc row and nobody else's.
     *
     * @return Collection<int, Recipient>
     */
    public function recipientsVisibleTo(int|string|null $viewerId): Collection
    {
        $all = $this->relationLoaded('recipients')
            ? $this->recipients
            : $this->recipients()->get();

        if ($viewerId !== null && (string) $this->sender_id === (string) $viewerId) {
            return $all;
        }

        return $all->filter(
            fn (Recipient $recipient): bool => $recipient->type !== RecipientType::Bcc
                || ($viewerId !== null && (string) $recipient->user_id === (string) $viewerId),
        )->values();
    }

    /**
     * @param  Builder<Message>  $query
     * @return Builder<Message>
     */
    public function scopeSent(Builder $query): Builder
    {
        return $query->whereNotNull('sent_at');
    }

    protected static function newFactory(): MessageFactory
    {
        return MessageFactory::new();
    }
}
