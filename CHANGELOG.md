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
