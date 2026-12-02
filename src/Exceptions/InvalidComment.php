<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Exceptions;

/**
 * The body is empty, longer than comments.max_length, or has more links
 * than comments.max_links allows.
 */
final class InvalidComment extends CommentsException
{
    public static function empty(): self
    {
        return new self('Write something before posting.');
    }

    public static function tooLong(int $max): self
    {
        return new self('Keep comments under '.number_format($max).' characters.');
    }

    public static function tooManyLinks(int $max): self
    {
        return new self($max === 0
            ? 'Links aren’t allowed in comments.'
            : 'Use at most '.$max.' '.($max === 1 ? 'link' : 'links').' in a comment.');
    }
}
