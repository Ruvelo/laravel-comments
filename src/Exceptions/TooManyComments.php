<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Exceptions;

/**
 * The author hit comments.rate_limit.
 */
final class TooManyComments extends CommentsException
{
    public function __construct(public readonly int $retryAfter)
    {
        $wait = $retryAfter < 60
            ? __('comments::comments.errors.seconds', ['count' => $retryAfter])
            : __('comments::comments.errors.minutes', ['count' => (int) ceil($retryAfter / 60)]);

        parent::__construct(__('comments::comments.errors.too_many', ['wait' => $wait]));
    }

    public function status(): int
    {
        return 429;
    }
}
