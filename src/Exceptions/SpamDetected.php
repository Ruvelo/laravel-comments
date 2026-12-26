<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Exceptions;

/**
 * A spam checker was sure (Verdict::Discard): the comment wasn't stored.
 * The routes answer as if it was accepted, so spammers learn nothing.
 */
final class SpamDetected extends CommentsException
{
    public function __construct(public readonly string $checker)
    {
        parent::__construct(__('comments::comments.errors.spam'));
    }
}
