<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Notifications;

use Ruvelo\Comments\Support\Commentables;

/**
 * Someone @mentioned you in a comment. Same shape as CommentPosted, with
 * `kind` "mention".
 */
class MentionedInComment extends CommentPosted
{
    public function kind(object $notifiable): string
    {
        return 'mention';
    }

    protected function title(object $notifiable): string
    {
        $who = $this->comment->authorName();
        $title = Commentables::call($this->comment->commentable, 'commentTitle');

        return is_string($title) ? __('comments::comments.notifications.mentioned_on', ['who' => $who, 'title' => $title]) : __('comments::comments.notifications.mentioned', ['who' => $who]);
    }
}
