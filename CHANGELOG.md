# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.4.0] - 2026-12-28

### Added

- The thread takes your site's colours, font and radius from the `--ruvelo-*` CSS variables when you set them. Without them it looks as before.
- The moderation page can sit inside your own layout, in your colours, with no views to publish: `COMMENTS_LAYOUT` and `COMMENTS_SECTION` (or the shared `RUVELO_LAYOUT` and `RUVELO_SECTION`) name your layout and its section, and `COMMENTS_HEAD_SECTION` a `<head>` section for its styles. A layout that fails to render falls back to the page's own. Without them nothing changes.

### Changed

- `layout` in the config is now an array (`view`, `section`, `head_section`). A `layout` you set to a view name, with `layout_section`, still works. A `moderation.blade.php` you published before keeps working as it was; to use the new settings with it, change its first line to `@extends('comments::layout')` and its section to `@section('content')`.
- The last state classes without the `comments-` prefix are renamed (`is-pending`, `is-deleted`, `is-new` are now `comments-comment--pending`, `comments-comment--deleted`, `comments-item--new`), so your own styles for those names don't reach the thread. Published views keep working, minus the dimmed look of waiting comments until you rename the class in `partials/card.blade.php`.

## [1.3.0] - 2026-12-26

Run `php artisan migrate` after updating: one new migration, which only changes something on MySQL and MariaDB.

### Fixed

- On MySQL and MariaDB, different emoji counted as the same reaction (their usual `utf8mb4_unicode_ci` collation compares most emoji as equal), so reacting 👍 after 🎉 took the 🎉 back. A new migration makes the reactions' `emoji` column compare exactly (`utf8mb4_bin`); other databases are untouched.

### Added

- **Who may read a thread**: a `comments-view` gate (`$user, $commentable`), used when your app defines it, and a `commentsAreVisibleTo(?Authenticatable $user)` hook on the commentable (`true` by default). The routes check it before showing a thread, posting, reacting or following a permalink, and answer 404 when it fails. Nothing changes until you define one of them.
- Reactions are rate limited: `rate_limit.reactions`, 30 per author per minute through the routes (moderators skip it), answered with 429 like other rate limits. `null` turns it off.
- Opt-in pruning of spam and rejected comments: `prune.after_days` (null, off, by default) with Laravel's `model:prune`. Comments with replies are kept.
- Translations: every string shown by the thread, its script, the moderation page, messages, exceptions, notifications and the Filament resource is in `lang/en/comments.php`, publishable with `--tag=comments-lang`. English output is unchanged.
- The inline `<style>` and `<script>` tags carry the CSP nonce set with `Vite::useCspNonce()`.
- README: how to send notifications from the queue, by swapping in `ShouldQueue` classes through `notifications.classes`.

### Changed

- CI runs the suite on MySQL 8.4, MariaDB 11 and PostgreSQL 17 as well as SQLite.
- Force-deleting a comment also deletes its reactions on connections without foreign key checks.

## [1.2.0] - 2026-12-03

Run `php artisan migrate` after updating: one new, additive migration. See "Upgrading" in the README.

### Added

- Mentions are stored in a new `ruvelo_comment_mentions` table and kept in step on edit: `$comment->mentions`, the `Comment::mentioning($user)` scope.
- Mentions link through a URL pattern (`mentions.url`, with `{id}` and `{handle}`) as well as a route.
- `Comments::resolveMentionsUsing()`: resolve mentions with closures instead of a class.
- @mention autocomplete in the thread's form, backed by `GET /comments/mentions?q=` (`mentions.autocomplete`), for resolvers implementing the new `SearchesMentions` contract. `ColumnResolver` does.
- Notification payloads carry `icon`, `actor`, `kind`, `commentable_type` and `commentable_id`, so comments, replies and mentions look distinct in ruvelo/laravel-inbox. Icons are configurable (`notifications.icons`).
- Opting out of comment notifications: a `wantsCommentNotification()` method on the notifiable, or `Comments::notifyUsing()`. With ruvelo/laravel-inbox installed, its per-type preferences apply too.
- `notifications.replies` to stop telling authors about replies, and `notifications.classes` to swap in your own notification classes.
- Spam protection: a minimum time-to-submit (`min_seconds`, 3 by default) through an encrypted form timestamp, a per-IP rate limit (`rate_limit.ip_max`, 20 a minute), and a link limit (`max_links`, off) that holds or rejects.
- Pluggable spam checkers (`spam.checkers`, the `SpamChecker` contract and `Verdict` enum), and a bundled Akismet checker using its comment-check API (`spam.akismet`, off by default).
- A spam status: flagged comments are held in a new Spam tab of the moderation page, with their reason. New `status` and `status_reason` columns; `Comment::spam()` scope, `isSpam()`, `isHeld()`, `moderationStatus()`; `status` in the JSON API.
- `Comments::markAsSpam()` and `Comments::reject()`, `POST /comments/{id}/spam` and `POST /comments/{id}/reject`, and Spam buttons on the moderation page.
- `php artisan comments:moderate` to list the queue and approve, mark as spam or reject from the terminal.
- An optional Filament (4 or 5) resource for the moderation queue: `Ruvelo\Comments\Filament\CommentsPlugin`.
- `CommentMarkedAsSpam` event; `PostedTooQuickly` and `SpamDetected` exceptions; `Comment::factory()->spam()`.
- `Comments::post()` takes an optional `request:` to run the link limit and spam checkers from your own code.
- ruvelo/laravel-inbox and filament/filament as suggested packages.

### Changed

- Moderators skip the honeypot and rate limits.
- Replying to a comment held as spam is refused, as for pending comments.
- CI tests PHP 8.5 too, and runs weekly; Dependabot opens one grouped pull request per ecosystem a month. A new CI job tests the Filament integration against Filament 4 and 5.

## [1.1.0] - 2026-10-08

### Added

- Laravel Boost guidelines in `resources/boost/guidelines/core.blade.php`: `php artisan boost:install` offers them to apps that use Laravel Boost, so AI coding agents use the package the intended way.

## [1.0.0] - 2026-10-08

First release.

### Added

- Comments on any Eloquent model through the `HasComments` trait, by any model as the author. An optional `CommentAuthor` contract (and `IsCommentAuthor` trait) for names and avatars; initials otherwise.
- Threaded replies with a configurable `max_depth`; deeper replies join the deepest allowed level.
- Safe Markdown: raw HTML escaped, unsafe links dropped, outside links `nofollow`, images shown as links.
- Optional `@mentions` through a `MentionResolver`, with a bundled `ColumnResolver`.
- Reactions from a configurable emoji set, one of each per person, with who reacted on hover.
- Edit markers, an optional edit window, and soft deletes that keep replies under a "This comment was deleted" placeholder.
- Optional approval queue and a moderation page with waiting, approved and deleted tabs.
- Gates with sensible defaults: `comments-create`, `comments-update`, `comments-delete`, `comments-react` and `comments-moderate`.
- Per-author rate limiting, a honeypot field and a length limit.
- Opt-in `CommentPosted` and `MentionedInComment` notifications, with `title`, `body` and `url` for ruvelo/laravel-inbox.
- `<x-comments::thread :for="$post" />`: works as plain HTML forms, enhanced by a small inline script (posting, editing, deleting, reactions and previews in place).
- JSON answers on every route for SPAs and Inertia, with an allow-list of commentable types.
- PHP API: `Comments::post()`, `update()`, `delete()`, `react()`, `approve()`, `for()`, `thread()`, `countFor()`, `render()` and `allows()`; a `withCommentsCount()` scope.
- `CommentPosted`, `CommentUpdated`, `CommentDeleted`, `CommentApproved` and `ReactionToggled` events; typed exceptions extending `CommentsException`.
- `Comment::factory()` for tests in host apps.
- Ruvelo house style UI: light and dark, scoped styles, themable through CSS variables.

[Unreleased]: https://github.com/Ruvelo/laravel-comments/compare/v1.4.0...HEAD
[1.4.0]: https://github.com/Ruvelo/laravel-comments/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/Ruvelo/laravel-comments/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/Ruvelo/laravel-comments/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/Ruvelo/laravel-comments/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/Ruvelo/laravel-comments/releases/tag/v1.0.0
