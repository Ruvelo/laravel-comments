<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Exceptions;

/**
 * The form came back sooner than comments.min_seconds after it was shown,
 * or with a timestamp that isn't ours. People see "try again"; bots that
 * fill forms instantly get nowhere.
 */
final class PostedTooQuickly extends CommentsException
{
    public function __construct()
    {
        parent::__construct('That was quick! Give it a moment, then post again.');
    }
}
