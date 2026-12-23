<?php

declare(strict_types=1);

use Kurt\Modules\Inbox\Support\AllowAllMessaging;
use Kurt\Modules\Inbox\Support\DatabaseSearch;

return [
    /*
    |--------------------------------------------------------------------------
    | Message body
    |--------------------------------------------------------------------------
    |
    | `format` is the default body format: `html` (sanitised against an
    | allowlist on every write) or `markdown` (rendered to HTML, then run
    | through the same sanitiser). `allowed_formats` limits what a caller may
    | pick per message.
    |
    */
    'body' => [
        'format' => env('INBOX_BODY_FORMAT', 'html'),
        'allowed_formats' => ['html', 'markdown'],
        'max_length' => 100_000,
        'preview_length' => 140,
    ],

    'subject_max_length' => 255,

    /*
    |--------------------------------------------------------------------------
    | Sending limits
    |--------------------------------------------------------------------------
    |
    | Enforced by the Inbox service, so they hold for the headless API and the
    | HTTP API alike. `per_minute` counts send attempts per sender.
    |
    */
    'sending' => [
        'max_recipients' => 50,
        'rate_limit' => [
            'per_minute' => (int) env('INBOX_SENDS_PER_MINUTE', 20),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Messaging policy
    |--------------------------------------------------------------------------
    |
    | Class implementing Kurt\Modules\Inbox\Contracts\MessagingPolicy. Its
    | canMessage($from, $to) decides who may write to whom (multi-tenant apps
    | restrict it to the same tenant). The default allows every pair.
    |
    */
    'messaging_policy' => AllowAllMessaging::class,

    /*
    |--------------------------------------------------------------------------
    | Junk and blocks
    |--------------------------------------------------------------------------
    |
    | Junk: a recipient marks a sender, and that sender's later messages land
    | in the recipient's junk folder. Block: the sender's later messages are
    | not delivered to the recipient at all (the sender is not told).
    |
    */
    'junk' => ['enabled' => true],
    'blocks' => ['enabled' => true],

    /*
    |--------------------------------------------------------------------------
    | Trash
    |--------------------------------------------------------------------------
    |
    | Entries in the trash longer than `retention_days` are purged by the
    | `inbox:purge-trash` command, scheduled daily when `schedule` is true. A
    | message row (and its files) is deleted once no participant holds it.
    |
    */
    'trash' => [
        'retention_days' => (int) env('INBOX_TRASH_RETENTION_DAYS', 30),
        'schedule' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Deleted users
    |--------------------------------------------------------------------------
    |
    | When a user model is deleted (force-deleted for soft-deleting models), the
    | module removes their drafts and every message nobody else still holds,
    | files included. `inbox:prune-orphans` catches deletes that fired no model
    | events; it runs daily with the trash purge when `trash.schedule` is on.
    |
    */

    'cleanup' => [
        'on_user_delete' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    |
    | Stored with spatie/laravel-medialibrary on a private disk and served only
    | through the authorised download route. Sizes are in kilobytes. The MIME
    | type is detected from the file content, never taken from the client.
    |
    */
    'attachments' => [
        'enabled' => true,
        'disk' => env('INBOX_MEDIA_DISK', 'local'),
        'collection' => 'inbox-attachments',
        'max_size_kb' => 5_120,
        'max_count' => 5,
        'quota_kb' => 102_400,
        'allowed_mimes' => [
            'image/png',
            'image/jpeg',
            'image/gif',
            'image/webp',
            'application/pdf',
            'text/plain',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | Class implementing Kurt\Modules\Inbox\Contracts\SearchDriver. The default
    | runs LIKE queries over subject, body and participant names. Set it to
    | Kurt\Modules\Inbox\Support\ScoutSearch and `scout_model` to a subclass of
    | the Message model that uses Laravel\Scout\Searchable to use Scout.
    |
    */
    'search' => [
        'driver' => DatabaseSearch::class,
        // User model columns matched when searching by participant. Adding
        // `email` lets a user probe correspondents' addresses by prefix.
        'user_columns' => ['name'],
        'scout_model' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Broadcasting
    |--------------------------------------------------------------------------
    |
    | Opt-in. When enabled, the module registers the `inbox.user.{id}` private
    | channel and each delivered message broadcasts a NewInboxMessage event to
    | its recipient, carrying only a preview.
    |
    */
    'broadcasting' => [
        'enabled' => (bool) env('INBOX_BROADCASTING', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Opt-in Laravel notification to each recipient (the user model must use
    | the Notifiable trait).
    |
    */
    'notifications' => [
        'enabled' => (bool) env('INBOX_NOTIFICATIONS', false),
        'channels' => ['database'],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP / JSON API
    |--------------------------------------------------------------------------
    |
    | Safe by default: `headless` registers no routes. Set INBOX_HTTP_MODE=api
    | to expose the JSON API. Every route requires an authenticated user.
    |
    */
    'http' => [
        'mode' => env('INBOX_HTTP_MODE', 'headless'),
        'prefix' => 'api/inbox',
        'middleware' => ['api'],
        'auth_middleware' => ['auth'],
        'rate_limit' => '120,1',
        'per_page' => 25,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Unread counts per user are cached and forgotten whenever one of the
    | user's mailbox entries changes.
    |
    */
    'cache' => [
        'enabled' => (bool) env('INBOX_CACHE_ENABLED', true),
        'store' => env('INBOX_CACHE_STORE'),
        'prefix' => 'inbox',
        'ttl' => (int) env('INBOX_CACHE_TTL', 3600),
    ],
];
