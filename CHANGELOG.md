# Changelog

All notable changes to `ozankurt/laravel-modules-inbox` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Messages, conversations, recipients (to, cc, bcc) and per-participant mailbox entries with folders, read state, stars, labels, trash and purge.
- Drafts owned by their author, editable until sent; idempotent sending with a client token.
- Replies, reply all and forwards; bcc never included in replies.
- Junk and block rules, both switchable.
- Database search with an optional Scout driver.
- Attachments through spatie/laravel-medialibrary with size, count, quota and MIME limits, stored outside transactions and served through an authorised download route with range support.
- Allowlist HTML sanitiser and markdown body format.
- Cached unread counts per folder with observer-driven invalidation.
- Per-sender rate limit and a configurable messaging policy hook.
- Opt-in JSON API, broadcasting on `inbox.user.{id}` and notifications.
- `inbox:purge-trash` command, scheduled daily.
- Filament 3, 4 and 5 resources for message moderation and user blocks.
- English and Turkish translations.
- `Inbox::forgetUser()`, run when a user is deleted, and the daily `inbox:prune-orphans` command.
- `BlockPolicy` and the Filament abilities on `MessagePolicy`; a deny-all default `moderateInbox` gate.

### Security

- Filament moderation resources and actions now require the `moderateInbox` gate.
- Deleting a user no longer leaves their drafts, unheld messages and files behind.
- Draft addressees and junk or block targets pass the messaging policy; unknown and forbidden ids answer alike.
- Other users' entries, drafts, labels and attachments answer 404.
- Search escapes `%` and `_` and no longer matches email addresses by default.
- A bcc recipient's reply all goes to the sender only; message payloads no longer carry `parent_id` and `forwarded_from_id`.
- Mail notification lines escape Markdown; junk mail sends no notification.
- The send rate limit counts with one atomic increment; a refused send leaves no draft.
