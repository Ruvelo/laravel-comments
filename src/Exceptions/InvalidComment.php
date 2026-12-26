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
        return new self(__('comments::comments.errors.required'));
    }

    public static function tooLong(int $max): self
    {
        return new self(__('comments::comments.errors.too_long', ['max' => number_format($max)]));
    }

    public static function tooManyLinks(int $max): self
    {
        return new self($max === 0
            ? __('comments::comments.errors.no_links')
            : trans_choice('comments::comments.errors.too_many_links', $max, ['max' => $max]));
    }
}
