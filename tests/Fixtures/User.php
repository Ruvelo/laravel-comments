<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Ruvelo\Comments\Concerns\IsCommentAuthor;
use Ruvelo\Comments\Contracts\CommentAuthor;
use Ruvelo\Comments\Notifications\CommentPosted;
use Ruvelo\Comments\Notifications\MentionedInComment;

class User extends Authenticatable implements CommentAuthor
{
    use IsCommentAuthor;
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    /**
     * Quinn has turned off mention notifications.
     */
    public function wantsCommentNotification(CommentPosted $notification): bool
    {
        return ! ($this->getAttribute('name') === 'Quinn Quiet' && $notification instanceof MentionedInComment);
    }

    public function commentAuthorAvatarUrl(): ?string
    {
        $avatar = $this->getAttribute('avatar');

        return is_string($avatar) ? $avatar : null;
    }
}
