<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Exceptions;

/**
 * A comments-* gate refused the action.
 */
final class NotAllowed extends CommentsException
{
    public function __construct(public readonly string $ability, ?string $message = null)
    {
        parent::__construct($message ?? __('comments::comments.errors.not_allowed'));
    }

    public function status(): int
    {
        return 403;
    }
}
