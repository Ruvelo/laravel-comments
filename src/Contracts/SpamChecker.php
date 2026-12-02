<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Contracts;

use Illuminate\Http\Request;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Spam\Verdict;

/**
 * Decides whether a new comment is spam. List your class in
 * comments.spam.checkers; checkers are asked in order until one says
 * something other than Verdict::Ham.
 *
 * The comment isn't saved yet: it has its body, html, author,
 * commentable and parent, but no id. The request is the one that posted
 * it, for the IP address, user agent and referrer.
 */
interface SpamChecker
{
    public function check(Comment $comment, Request $request): Verdict;
}
