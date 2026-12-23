<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\Participants;

/**
 * Optional notice to a recipient that a message arrived. Like the broadcast
 * event it carries a preview only, never the recipient list.
 */
final class NewInboxMessageNotification extends Notification
{
    public function __construct(public readonly Entry $entry) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        /** @var list<string> */
        return array_values(array_filter((array) config('inbox.notifications.channels', ['database']), 'is_string'));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $sender = is_array($data['sender']) ? (string) $data['sender']['name'] : '';
        $subject = __('inbox::inbox.notification.subject', ['sender' => $sender]);

        return (new MailMessage)
            ->subject(is_string($subject) ? $subject : 'New message')
            ->line((string) $data['subject'])
            ->line((string) $data['preview']);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $message = $this->entry->message;

        return [
            'entry_id' => $this->entry->id,
            'message_id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'subject' => $message->subject,
            'preview' => $message->preview,
            'sender' => Participants::present($message->sender),
        ];
    }
}
