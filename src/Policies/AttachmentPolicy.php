<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Message;

/**
 * Attachments. Registered as gate abilities (`inbox.attachment.*`) instead of
 * a policy on the media model, so the app's own media stays untouched.
 */
class AttachmentPolicy
{
    /** Anyone who may read the message may download its files. */
    public function download(Authenticatable $user, Message $message): bool
    {
        return (new MessagePolicy)->view($user, $message);
    }

    public function upload(Authenticatable $user, Draft $draft): bool
    {
        return (new DraftPolicy)->update($user, $draft);
    }

    public function delete(Authenticatable $user, Draft $draft): bool
    {
        return (new DraftPolicy)->update($user, $draft);
    }
}
