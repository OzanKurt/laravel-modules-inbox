<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Kurt\Modules\Inbox\Exceptions\AttachmentRejected;
use Kurt\Modules\Inbox\Models\Message;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\Mime\MimeTypes;

/**
 * Validates and stores attachments. Callers run it outside any database
 * transaction, so a slow disk never holds a row lock.
 */
final class AttachmentStore
{
    public function add(Message $message, UploadedFile $file, Model $owner): Media
    {
        $this->assertEnabled();

        $size = (int) $file->getSize();
        // Detected from the file content (finfo), never the client's claim.
        $mime = $this->detectMime($file);

        $this->assertSize($size);
        $this->assertMime($mime);
        $this->assertRoom($message, $owner, $size);

        // Extension from the detected type, so a stored name never carries a client-chosen one.
        $extension = MimeTypes::getDefault()->getExtensions($mime)[0] ?? 'bin';
        $name = $this->displayName($file->getClientOriginalName(), $extension);

        return $message->addMedia($file)
            ->usingName($name)
            ->usingFileName(Str::random(40).'.'.$extension)
            ->withCustomProperties(['original_name' => $name])
            ->toMediaCollection(Message::attachmentCollection(), (string) config('inbox.attachments.disk', 'local'));
    }

    /**
     * Copy an existing attachment onto another message (used by forward). The
     * copy counts against the forwarding user's quota.
     */
    public function copy(Media $media, Message $target, Model $owner): Media
    {
        $this->assertEnabled();
        $this->assertRoom($target, $owner, (int) $media->size);

        return $media->copy($target, Message::attachmentCollection(), (string) config('inbox.attachments.disk', 'local'));
    }

    /** Bytes of attachments on every message the user has written. */
    public function usedBytes(int|string $userId): int
    {
        return (int) $this->mediaQuery()
            ->where('model_type', (new Message)->getMorphClass())
            ->where('collection_name', Message::attachmentCollection())
            ->whereIn('model_id', Message::withTrashed()->where('sender_id', $userId)->select('id'))
            ->sum('size');
    }

    public function find(int|string $mediaId): ?Media
    {
        /** @var Media|null */
        return $this->mediaQuery()
            ->whereKey($mediaId)
            ->where('model_type', (new Message)->getMorphClass())
            ->where('collection_name', Message::attachmentCollection())
            ->first();
    }

    /**
     * @return Builder<Media>
     */
    private function mediaQuery(): Builder
    {
        /** @var class-string<Media> $class */
        $class = config('media-library.media_model', Media::class);

        return $class::query();
    }

    private function assertEnabled(): void
    {
        if (! (bool) config('inbox.attachments.enabled', true)) {
            throw AttachmentRejected::make('Attachments are disabled.');
        }
    }

    private function assertSize(int $size): void
    {
        $max = (int) config('inbox.attachments.max_size_kb', 5_120) * 1024;

        if ($size <= 0 || $size > $max) {
            throw AttachmentRejected::make('File size is not allowed.');
        }
    }

    private function assertMime(string $mime): void
    {
        $allowed = array_filter((array) config('inbox.attachments.allowed_mimes', []), 'is_string');

        foreach ($allowed as $pattern) {
            if ($pattern === $mime || (str_ends_with($pattern, '/*') && str_starts_with($mime, substr($pattern, 0, -1)))) {
                return;
            }
        }

        throw AttachmentRejected::make('File type is not allowed.');
    }

    private function assertRoom(Message $message, Model $owner, int $size): void
    {
        $count = $message->media()->where('collection_name', Message::attachmentCollection())->count();

        if ($count >= (int) config('inbox.attachments.max_count', 5)) {
            throw AttachmentRejected::make('Too many attachments.');
        }

        /** @var int|string $ownerId */
        $ownerId = $owner->getKey();
        $quota = (int) config('inbox.attachments.quota_kb', 102_400) * 1024;

        if ($this->usedBytes($ownerId) + $size > $quota) {
            throw AttachmentRejected::make('Attachment quota exceeded.');
        }
    }

    private function detectMime(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $mime = $path !== false ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : false;

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    private function displayName(string $original, string $extension): string
    {
        $base = pathinfo($original, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '_', $base), ' ._');

        return Str::limit($base !== '' ? $base : 'attachment', 100, '').'.'.$extension;
    }
}
