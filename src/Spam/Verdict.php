<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Spam;

/**
 * What a spam check concluded about a new comment.
 */
enum Verdict: string
{
    /** Fine: publish it (or queue it, with comments.require_approval). */
    case Ham = 'ham';

    /** Hold it for a moderator, in the queue's Spam tab. */
    case Spam = 'spam';

    /** Certainly spam: don't store it. The poster still sees "Thanks." */
    case Discard = 'discard';

    public function isHam(): bool
    {
        return $this === self::Ham;
    }
}
