<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Notifications;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Support\Commentables;

/**
 * Decides who hears about a published comment. Off unless
 * comments.notifications.enabled is true.
 *
 * Mentioned people get the `mention` notification (MentionedInComment);
 * the commentable's commentNotifiables() and, for replies, the parent's
 * author get the `comment` one (CommentPosted). Nobody is told twice,
 * nobody is told about their own comment, and people who opt out (a
 * wantsCommentNotification() method, or Comments::notifyUsing()) are
 * skipped.
 *
 * @internal
 */
final class Notifier
{
    /** @var (Closure(Model, BaseNotification): bool)|null */
    public static ?Closure $filter = null;

    /**
     * @param  list<Model>  $mentions
     */
    public static function published(Comment $comment, array $mentions): void
    {
        if (! self::enabled()) {
            return;
        }

        $mentioned = self::mentioned($comment, $mentions);

        $recipients = [];
        foreach (Commentables::call($comment->commentable, 'commentNotifiables', []) as $notifiable) {
            $recipients[] = $notifiable;
        }

        if ($comment->parent_id !== null && config('comments.notifications.replies', true)) {
            $recipients[] = $comment->parent?->author;
        }

        self::send(self::make('comment', CommentPosted::class, $comment), self::unique($recipients, $comment, $mentioned));
    }

    /**
     * Tell the people a comment mentions. Returns the keys of those told,
     * so they don't also get the generic one. Someone who turned mention
     * notifications off can still hear about a reply to their comment.
     *
     * @param  list<Model>  $mentions
     * @return list<string>
     */
    public static function mentioned(Comment $comment, array $mentions): array
    {
        if (! self::enabled()) {
            return [];
        }

        return array_map(self::key(...), self::send(
            self::make('mention', MentionedInComment::class, $comment),
            self::unique($mentions, $comment),
        ));
    }

    private static function enabled(): bool
    {
        return (bool) config('comments.notifications.enabled', false);
    }

    /**
     * @param  class-string<CommentPosted>  $default
     */
    private static function make(string $kind, string $default, Comment $comment): CommentPosted
    {
        $class = config('comments.notifications.classes.'.$kind) ?: $default;
        $notification = new $class($comment);

        return $notification instanceof CommentPosted ? $notification : new $default($comment);
    }

    /**
     * Send to everyone who hasn't opted out. Returns who that was.
     *
     * @param  list<Model>  $people
     * @return list<Model>
     */
    private static function send(CommentPosted $notification, array $people): array
    {
        $people = array_values(array_filter($people, fn (Model $person): bool => self::wants($person, $notification)));

        if ($people !== []) {
            Notification::send($people, $notification);
        }

        return $people;
    }

    /**
     * The per-person opt-out hooks.
     */
    private static function wants(Model $person, CommentPosted $notification): bool
    {
        if (method_exists($person, 'wantsCommentNotification') && $person->wantsCommentNotification($notification) === false) {
            return false;
        }

        return self::$filter === null || (self::$filter)($person, $notification) !== false;
    }

    /**
     * Notifiable models only, without duplicates, the comment's author, or
     * anyone in $skip.
     *
     * @param  iterable<int, mixed>  $people
     * @param  list<string>  $skip
     * @return list<Model>
     */
    private static function unique(iterable $people, Comment $comment, array $skip = []): array
    {
        $unique = [];

        foreach ($people as $person) {
            if (! $person instanceof Model || ! method_exists($person, 'routeNotificationFor') || $comment->isAuthoredBy($person)) {
                continue;
            }

            $key = self::key($person);
            if (! in_array($key, $skip, true)) {
                $unique[$key] = $person;
            }
        }

        return array_values($unique);
    }

    private static function key(Model $person): string
    {
        return $person->getMorphClass().':'.$person->getKey();
    }
}
