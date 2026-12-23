# laravel-modules-inbox

Internal email-style messaging between the users of one Laravel app. Not SMTP: users compose to one or more users (to, cc, bcc), with a subject, a sanitised HTML or markdown body and attachments. Replies and forwards are grouped into conversations, and every participant has their own folders, read state, stars, labels and trash.

Part of the `ozankurt/laravel-modules-*` family. Headless by default, with an opt-in JSON API, opt-in broadcasting and notifications, and Filament 3/4/5 admin resources.

## Requirements

- PHP 8.4+ with `ext-dom` and `ext-fileinfo`
- Laravel 13
- `ozankurt/laravel-modules-core` ^2.0
- `spatie/laravel-medialibrary` ^11 (its `media` table must be migrated)
- Filament 3, 4 or 5 (optional, for the admin resources)

## Installation

```bash
composer require ozankurt/laravel-modules-inbox
php artisan vendor:publish --tag=laravel-modules-inbox-config
php artisan vendor:publish --tag=laravel-modules-inbox-migrations
php artisan migrate
```

Add the contract and trait to your user model:

```php
use Kurt\Modules\Inbox\Concerns\IsInboxParticipant;
use Kurt\Modules\Inbox\Contracts\InboxParticipant;

class User extends Authenticatable implements InboxParticipant
{
    use IsInboxParticipant;
}
```

The user model is resolved through Core's `UserResolver` (`kurtmodules.user_model`, falling back to `auth.providers.users.model`).

## Data model

| Table | Holds |
|---|---|
| `inbox_conversations` | A thread: subject, last message time. |
| `inbox_messages` | The message or draft (`sent_at` null). Sender, parent (reply), forwarded-from, subject, sanitised body, markdown source, preview, client token, `hidden_at` (moderation). |
| `inbox_recipients` | Addressees per message with type `to`, `cc` or `bcc`. Drafts have them too. |
| `inbox_entries` | One row per participant per message: the participant's own copy. Role (`sender` or `recipient`), folder, `read_at`, `starred`, `deleted_at` (trash), `purged_at`. |
| `inbox_labels`, `inbox_entry_label` | User-defined labels on top of the system folders. |
| `inbox_blocks` | A user's rule about another user: `junk` or `block`. |

Folders: inbox, sent, drafts, junk, archive, and trash. A trashed entry keeps its folder and is marked by `deleted_at`, so restoring needs no remembered origin. A message row and its files are deleted only once no participant holds a copy any more.

## Headless API

```php
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Facades\Inbox;

$message = Inbox::send($alice, [
    'to' => [$bob->id],
    'cc' => [$carol->id],
    'bcc' => [$dave->id],
    'subject' => 'Quarterly report',
    'body' => '<p>Numbers attached.</p>',
    'format' => 'html',              // or 'markdown'
    'client_token' => $uuid,         // repeat-safe: the same token never sends twice
    'attachments' => [$uploadedFile],
]);

$draft = Inbox::saveDraft($alice, ['subject' => 'WIP', 'body' => '...']);
$draft = Inbox::saveDraft($alice, ['to' => [$bob->id], 'subject' => 'WIP', 'body' => '...'], $draft);
Inbox::sendDraft($alice, $draft);

Inbox::reply($bob, $entry, ['body' => 'Thanks'], all: true);
Inbox::forward($bob, $entry, ['to' => [$erin->id], 'body' => 'FYI']);

Inbox::move($entry, Folder::Archive);
Inbox::markRead($entry);
Inbox::star($entry);
Inbox::trash($entry);
Inbox::restore($entry);
Inbox::purge($entry);

Inbox::markJunk($bob, $alice);   // later messages from Alice land in junk
Inbox::block($bob, $alice);      // later messages from Alice are not delivered
Inbox::unblock($bob, $alice);

Inbox::folder($bob, Folder::Inbox)->cursorPaginate(25);
Inbox::search($bob, 'invoice')->get();
Inbox::unreadCounts($bob);       // ['inbox' => 3, 'junk' => 1, ...]
```

Errors are domain exceptions under `Kurt\Modules\Inbox\Exceptions` (for example `NoRecipients`, `RecipientNotAllowed`, `TooManyMessages`, `AttachmentRejected`). Each carries an HTTP status and renders as JSON when it escapes a request.

## Who may write to whom

Bind your own `Kurt\Modules\Inbox\Contracts\MessagingPolicy` through `inbox.messaging_policy`, for example to keep messages inside a tenant:

```php
final class SameTenantMessaging implements MessagingPolicy
{
    public function canMessage(Model $from, Model $to): bool
    {
        return $from->tenant_id === $to->tenant_id;
    }
}
```

The policy also decides whom a user can see. Draft addressees are checked when the draft is saved, and a user may junk or block only someone they can write to or receive from. An unknown id and a forbidden id give the same 422, so the API cannot be used to look up names by id. A bcc recipient who replies all writes to the sender only.

## JSON API

Set `INBOX_HTTP_MODE=api`. Routes are registered under `api/inbox` (name prefix `inbox.api.`), all behind the auth middleware and the `inbox-api` throttle. Entries, drafts, labels and attachments of other users answer 404, the same as missing ids.

| Method | Path | Action |
|---|---|---|
| GET | `unread-counts` | Unread counts per folder |
| GET | `folders/{folder}` | Entries, cursor paginated; `q`, `label`, `starred`, `unread`, `per_page` |
| GET | `entries/{entry}` | One entry with its full message |
| PATCH | `entries/{entry}` | `folder`, `read`, `starred`, `labels` |
| DELETE | `entries/{entry}` | Move to trash (discards a draft) |
| POST | `entries/{entry}/restore` | Restore from trash |
| DELETE | `entries/{entry}/purge` | Delete the user's copy for good |
| POST | `entries/{entry}/reply` | `body`, `all`, `client_token` |
| POST | `entries/{entry}/forward` | `to`, `cc`, `bcc`, `body`, `client_token` |
| GET | `conversations/{conversation}` | The user's copies in a thread |
| POST | `messages` | Compose and send |
| POST, GET, PATCH, DELETE | `drafts`, `drafts/{draft}` | Draft autosave and discard |
| POST | `drafts/{draft}/send` | Send a draft |
| POST, DELETE | `drafts/{draft}/attachments[/{media}]` | Upload or remove a file |
| GET | `attachments/{media}` | Authorised download, with HTTP range support on local disks |
| GET, POST, DELETE | `blocks`, `blocks/{user}` | Junk and block rules |
| GET, POST, DELETE | `labels`, `labels/{label}` | Labels |

Responses never contain another user's bcc: the sender sees all recipients, any other viewer sees to and cc plus their own bcc row.

## Broadcasting

Opt-in with `INBOX_BROADCASTING=true`. The module registers the `inbox.user.{id}` private channel (each user may join only their own) and broadcasts `NewInboxMessage` (as `inbox.message`) to each recipient. The payload holds the entry id, message id, conversation id, folder, subject, a plain-text preview and the sender; no body and no recipient list. Your app must enable broadcasting routes itself (`withBroadcasting()`); unlike laravel-modules-chat, the module does not call `Broadcast::routes()`, so the app keeps control of the auth endpoint's middleware.

## Notifications

Opt-in with `INBOX_NOTIFICATIONS=true`; channels from `inbox.notifications.channels` (default `database`). The user model must use `Notifiable`. Messages that land in junk send no notification. Mail lines escape Markdown, so a subject cannot render as a link.

## Attachments

Stored with medialibrary on the disk in `inbox.attachments.disk` (default `local`, which is private; this deliberately differs from the modules' usual `{slug}.media.disk` key with a `public` default, because inbox files must never be publicly reachable) and served only through the authorised download route, always as an attachment with `nosniff` and a sandbox CSP. The MIME type is detected from the file content. Defaults: 5 MiB per file, 5 files per message, 100 MiB per user, images, PDF and plain text only. Files are written outside any database transaction.

## Trash retention

`inbox:purge-trash` purges entries trashed more than `inbox.trash.retention_days` (default 30) ago. It is scheduled daily when `inbox.trash.schedule` is true.

## Deleted users

When a user model is deleted (force-deleted, for soft-deleting models), the module calls `Inbox::forgetUser($user)`: it discards the user's drafts and purges their entries, so every message nobody else holds is deleted with its files. Copies other users hold stay, with a null sender. Turn this off with `inbox.cleanup.on_user_delete`.

Deletes that fire no model events (query-builder deletes, deletes in another app) leave orphans behind. `inbox:prune-orphans` deletes messages no user holds and drafts without an author, files included. The module schedules it daily together with `inbox:purge-trash`; if you turn `inbox.trash.schedule` off, schedule both yourself:

```php
Schedule::command('inbox:purge-trash')->daily();
Schedule::command('inbox:prune-orphans')->daily();
```

## Search

The default driver runs LIKE queries over subject, body and participant names (`inbox.search.user_columns`, default `['name']`). `%` and `_` in the term match literally. Adding `email` lets users find out correspondents' addresses by searching prefixes, so leave it out unless addresses are public in your app. For Scout, set `inbox.search.driver` to `Kurt\Modules\Inbox\Support\ScoutSearch` and `inbox.search.scout_model` to a subclass of `Kurt\Modules\Inbox\Models\Message` that uses `Laravel\Scout\Searchable`. Keep recipients out of its `toSearchableArray()`: a match applies to every holder of the message, so an indexed bcc name would let other recipients find it. The driver reads at most 1000 matching keys.

## Filament

```php
$panel->plugin(\Kurt\Modules\Inbox\Filament\InboxPlugin::make());
```

Adds a message moderation resource (hide, unhide, purge; drafts are never listed) and a user block resource.

Both resources and every action are closed by default. The module defines a `moderateInbox` gate that denies everyone unless your app defines its own, for example in `AppServiceProvider::boot()`:

```php
Gate::define('moderateInbox', fn (User $user) => $user->is_admin);
```

`MessagePolicy` and `BlockPolicy` implement every ability Filament checks, so the resources work with `->strictAuthorization()`. The same gate grants the `moderate`, `hide`, `unhide` and `purge` abilities on messages outside Filament.

## Events

Every state change dispatches an event under `Kurt\Modules\Inbox\Events`: `MessageSent`, `MessageDeleted`, `MessageHidden`, `MessageUnhidden`, `DraftSaved`, `DraftDiscarded`, `EntryMoved`, `EntryMarkedRead`, `EntryMarkedUnread`, `EntryStarred`, `EntryUnstarred`, `EntryTrashed`, `EntryRestored`, `EntryPurged`, `EntryLabelsChanged`, `LabelCreated`, `LabelDeleted`, `AttachmentAdded`, `AttachmentRemoved`, `UserMarkedJunk`, `UserBlocked`, `BlockRemoved`, and the broadcast `NewInboxMessage`. `MessageSent` is server-side only: it carries the full message, bcc included, so never forward its payload to a participant.

## Testing

```bash
composer test
composer lint
composer stan
```

## License

MIT. See [LICENSE.md](LICENSE.md).
