<?php

declare(strict_types=1);
use Ruvelo\Comments\Notifications\CommentPosted;
use Ruvelo\Comments\Notifications\MentionedInComment;

return [

    /*
    |--------------------------------------------------------------------------
    | Commentable models
    |--------------------------------------------------------------------------
    |
    | The models people can comment on, keyed by the short name used in URLs
    | and the JSON API (`/comments/threads/post/42`). Aliases in your
    | Relation::morphMap() work too. Requests naming any other type get a
    | 404: class names are never taken from the client.
    |
    */

    'commentables' => [
        // 'post' => App\Models\Post::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routing
    |--------------------------------------------------------------------------
    |
    | Every route lives under `path`: the form and JSON endpoints, the
    | moderation page and the permalinks used in notifications. Each one
    | answers JSON when the request asks for it, so the same routes serve
    | Blade forms, Livewire, Inertia and SPAs. The default `web` middleware
    | means the signed-in user is the session's. Set `routes` to false to
    | register your own (copy routes/web.php).
    |
    */

    'routes' => true,

    'path' => env('COMMENTS_PATH', 'comments'),

    'domain' => null,

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Threads
    |--------------------------------------------------------------------------
    |
    | `max_depth` is how many levels a thread shows: 1 is flat, 2 is comments
    | and replies. A reply to the deepest level joins that level instead of
    | nesting further. `per_page` counts top-level comments; their replies
    | always come along. `sort` is the default order: oldest or newest.
    |
    */

    'max_depth' => 2,

    'per_page' => 20,

    'sort' => 'oldest',

    /*
    |--------------------------------------------------------------------------
    | Writing
    |--------------------------------------------------------------------------
    |
    | `max_length` caps a comment in characters. `edit_window` is how many
    | minutes authors may edit their comment after posting; null means
    | always.
    |
    */

    'max_length' => 5000,

    'edit_window' => null,

    /*
    |--------------------------------------------------------------------------
    | Moderation
    |--------------------------------------------------------------------------
    |
    | With `require_approval`, new comments wait in the moderation queue
    | until someone who passes the `comments-moderate` gate approves them.
    | Their author still sees them, marked as waiting. Moderators' own
    | comments are approved straight away. Comments flagged as spam (see
    | below) wait in the same queue, under Spam, whatever this says.
    | `php artisan comments:moderate` works the queue from the terminal.
    |
    */

    'require_approval' => false,

    /*
    |--------------------------------------------------------------------------
    | Spam and abuse
    |--------------------------------------------------------------------------
    |
    | These guard the routes (the PHP API is only checked when you pass it
    | a request). Moderators skip all of them.
    |
    | - `rate_limit`: each author may post `max` comments every `minutes`,
    |   and each IP address `ip_max`; and add or remove `reactions`
    |   reactions a minute. Null turns any of them off.
    | - `honeypot` names a hidden field people never fill in; posts that
    |   fill it are quietly dropped. Null turns it off.
    | - `min_seconds`: the form carries an encrypted timestamp, and a post
    |   sent faster than this after the form loaded is refused with a
    |   "try again". Clients that don't send the field (SPAs, the JSON
    |   API) skip the check. 0 turns it off.
    | - `max_links`: a comment with more links than this is `hold` (sent
    |   to the moderation queue) or `reject` (refused). Null turns it off.
    | - `checkers`: classes implementing Ruvelo\Comments\Contracts\SpamChecker,
    |   asked in order. Comments they call spam are held in the queue's
    |   Spam tab, or dropped when the checker is sure (Verdict::Discard).
    | - `akismet`: the bundled checker, off until you set a key. Get one at
    |   https://akismet.com. `test` sends is_test=1 while you try it out.
    |
    */

    'rate_limit' => [
        'max' => 5,
        'minutes' => 1,
        'ip_max' => 20,
        'reactions' => 30,
    ],

    'honeypot' => 'website',

    'min_seconds' => 3,

    'max_links' => null,

    'links_action' => 'hold', // hold | reject

    'spam' => [
        'checkers' => [],

        'akismet' => [
            'enabled' => (bool) env('COMMENTS_AKISMET', false),
            'key' => env('AKISMET_KEY'),
            'site' => env('AKISMET_SITE', env('APP_URL')),
            'test' => (bool) env('AKISMET_TEST', false),
            'timeout' => 5,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reactions
    |--------------------------------------------------------------------------
    |
    | The emoji people can react with, one of each per person. An empty list
    | turns reactions off.
    |
    */

    'reactions' => ['👍', '❤️', '🎉', '😄', '😮', '😢'],

    /*
    |--------------------------------------------------------------------------
    | Mentions
    |--------------------------------------------------------------------------
    |
    | Set a resolver to turn `@handle` into a link to that person. The
    | bundled ColumnResolver looks handles up in `column` of `model` (your
    | `users` auth provider's model by default), ignoring case. Mentions
    | link to `route` (a route taking the person) or else `url`, a pattern
    | with {id} and {handle} in it; with neither they show as plain text.
    | Implement Ruvelo\Comments\Contracts\MentionResolver for anything
    | else, or call Comments::resolveMentionsUsing() with closures. Null
    | turns mentions off.
    |
    | `autocomplete` suggests people as you type `@` in the comment form,
    | through GET {path}/mentions?q=…, for resolvers that can search (the
    | ColumnResolver can). Only signed-in people who may comment can ask.
    |
    */

    'mentions' => [
        'resolver' => null, // Ruvelo\Comments\Mentions\ColumnResolver::class
        'model' => null, // defaults to your `users` auth provider's model
        'column' => 'username',
        'route' => null, // a route taking the user, e.g. 'profile.show'
        'url' => null, // or a pattern, e.g. '/people/{handle}'
        'autocomplete' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Off by default. When on, new comments notify the commentable's owners
    | (through an optional commentNotifiables() method on the model) and,
    | with `replies`, the parent comment's author. Mentioned people get
    | their own notification instead. Each is a regular Laravel
    | notification sent through `channels` (`database`, `mail`, or any
    | other channel you use). Their database payload has the `title`,
    | `body`, `url`, `icon` and `actor` keys ruvelo/laravel-inbox shows.
    |
    | People can opt out: give your user model a
    | wantsCommentNotification($notification) method returning false, or
    | register a check with Comments::notifyUsing(). With laravel-inbox
    | installed, its per-type preferences apply as well.
    |
    | `icons` are what the inbox shows beside each kind (null shows the
    | author's initials). `classes` swaps in your own notification
    | classes; extend the package's ones to change only what you need.
    |
    */

    'notifications' => [
        'enabled' => (bool) env('COMMENTS_NOTIFICATIONS', false),
        'channels' => ['database'],
        'replies' => true,
        'icons' => ['comment' => '💬', 'reply' => '↩️', 'mention' => '@'],
        'classes' => [
            'comment' => CommentPosted::class,
            'mention' => MentionedInComment::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authors
    |--------------------------------------------------------------------------
    |
    | Authors that implement Ruvelo\Comments\Contracts\CommentAuthor choose
    | their own name and avatar. Others show this attribute and initials.
    |
    */

    'author_name_attribute' => 'name',

    /*
    |--------------------------------------------------------------------------
    | Markdown
    |--------------------------------------------------------------------------
    |
    | Extra CommonMark extensions (class names or instances) and options
    | merged over the defaults. Raw HTML is always escaped and unsafe links
    | are always dropped: comments come from anyone.
    |
    */

    'markdown' => [
        'extensions' => [],
        'options' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Your layout
    |--------------------------------------------------------------------------
    |
    | By default the moderation page is a page of its own. Name one of your
    | layouts (e.g. `layouts.app`) and it sits inside that layout's
    | `section`, under your header and above your footer. Its styles go in
    | `head_section` if you name one, else at the top of the page. It takes
    | your colours from the --ruvelo-* CSS variables, like the thread (see
    | the README). The RUVELO_* settings are shared by every Ruvelo package
    | with pages.
    |
    */

    'layout' => [
        'view' => env('COMMENTS_LAYOUT', env('RUVELO_LAYOUT')),
        'section' => env('COMMENTS_SECTION', env('RUVELO_SECTION', 'content')),
        'head_section' => env('COMMENTS_HEAD_SECTION', env('RUVELO_HEAD_SECTION')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Three tables: {prefix}comments, {prefix}comment_reactions and
    | {prefix}comment_mentions. The default
    | prefix keeps clear of the `comments` table many apps already have. Set
    | `run_migrations` to false if you publish the migration and run it
    | yourself.
    |
    */

    'table_prefix' => 'ruvelo_',

    /*
    | Delete spam and rejected (deleted) comments untouched for this many
    | days when `model:prune` runs, with their reactions and mentions.
    | Comments that have replies are kept. Null keeps everything. Schedule:
    | Schedule::command('model:prune', ['--model' => [Comment::class]])->daily();
    */

    'prune' => [
        'after_days' => null,
    ],

    'run_migrations' => true,

];
