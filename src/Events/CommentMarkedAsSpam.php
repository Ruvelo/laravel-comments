<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Ruvelo\Comments\Models\Comment;

/**
 * A comment was held as spam: by a spam check when it was posted ($by is
 * null), or by a moderator.
 */
final class CommentMarkedAsSpam
{
    use Dispatchable;

    public function __construct(
        public readonly Comment $comment,
        public readonly ?Model $by = null,
    ) {}
}
