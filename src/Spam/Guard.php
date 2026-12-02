<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Spam;

use Illuminate\Http\Request;
use Ruvelo\Comments\Contracts\SpamChecker;
use Ruvelo\Comments\Exceptions\InvalidComment;
use Ruvelo\Comments\Models\Comment;

/**
 * Runs the content checks on a new comment before it's saved: the link
 * limit, then each spam checker in turn.
 *
 * @internal
 */
final class Guard
{
    /**
     * @return array{0: Verdict, 1: string|null} The verdict, and for a held comment the reason.
     *
     * @throws InvalidComment When the link limit's action is `reject`.
     */
    public static function inspect(Comment $comment, Request $request): array
    {
        $max = config('comments.max_links');

        if ($max !== null && self::links($comment->html) > (int) $max) {
            if (config('comments.links_action', 'hold') === 'reject') {
                throw InvalidComment::tooManyLinks((int) $max);
            }

            return [Verdict::Spam, 'Too many links'];
        }

        foreach (self::checkers() as $checker) {
            $verdict = $checker->check($comment, $request);

            if (! $verdict->isHam()) {
                return [$verdict, class_basename($checker)];
            }
        }

        return [Verdict::Ham, null];
    }

    /**
     * Links in rendered HTML, not counting @mentions.
     */
    public static function links(string $html): int
    {
        preg_match_all('/<a\s[^>]*>/i', $html, $matches);

        return count(array_filter($matches[0], fn (string $tag): bool => ! str_contains($tag, 'comments-mention')));
    }

    /**
     * @return list<SpamChecker>
     */
    public static function checkers(): array
    {
        $checkers = [];

        foreach ((array) config('comments.spam.checkers', []) as $checker) {
            $checker = is_string($checker) ? app($checker) : $checker;
            if ($checker instanceof SpamChecker) {
                $checkers[] = $checker;
            }
        }

        if (Akismet::configured() && ! in_array(Akismet::class, array_map(get_class(...), $checkers), true)) {
            $checkers[] = app(Akismet::class);
        }

        return $checkers;
    }
}
