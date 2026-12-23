<?php

declare(strict_types=1);

return [
    'folders' => [
        'inbox' => 'Inbox',
        'sent' => 'Sent',
        'drafts' => 'Drafts',
        'trash' => 'Trash',
        'junk' => 'Junk',
        'archive' => 'Archive',
    ],
    'recipient_types' => [
        'to' => 'To',
        'cc' => 'Cc',
        'bcc' => 'Bcc',
    ],
    'block_types' => [
        'junk' => 'Junk',
        'block' => 'Blocked',
    ],
    'errors' => [
        'no_recipients' => 'Add at least one recipient.',
        'invalid_recipients' => 'One or more recipients are not valid.',
        'recipient_not_allowed' => 'You cannot send messages to one or more of these recipients.',
        'attachment_rejected' => 'The attachment was rejected.',
        'invalid_move' => 'This message cannot be moved there.',
        'not_a_participant' => 'You do not have access to this message.',
        'content_rejected' => 'The message content was rejected.',
        'too_many_messages' => 'You are sending messages too quickly. Try again shortly.',
    ],
    'notification' => [
        'subject' => 'New message from :sender',
    ],
    'admin' => [
        'navigation_group' => 'Inbox',
        'messages' => 'Messages',
        'blocks' => 'User blocks',
        'subject' => 'Subject',
        'sender' => 'Sender',
        'recipients' => 'Recipients',
        'sent_at' => 'Sent',
        'hidden' => 'Hidden',
        'deleted_at' => 'Deleted',
        'hide' => 'Hide',
        'unhide' => 'Unhide',
        'purge' => 'Purge',
        'purge_confirm' => 'This deletes the message and its files for every participant. It cannot be undone.',
        'user' => 'User',
        'blocked_user' => 'Blocked user',
        'type' => 'Type',
        'created_at' => 'Created',
        'remove' => 'Remove',
    ],
];
