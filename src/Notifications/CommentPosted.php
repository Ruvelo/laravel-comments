<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Support\Commentables;
use Ruvelo\Inbox\Inbox;

/**
 * Someone commented on your model, or replied to your comment.
 *
 * toArray() returns `title`, `body`, `url`, `icon` and `actor`: the shape
 * ruvelo/laravel-inbox shows without any setup. With laravel-inbox
 * installed, via() also respects the person's inbox preferences for this
 * notification's class.
 */
class CommentPosted extends Notification
{
    use Queueable;

    public function __construct(public readonly Comment $comment) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = array_values(array_filter((array) config('comments.notifications.channels', ['database']), is_string(...)));

        if ($notifiable instanceof Model && class_exists(Inbox::class)) {
            return Inbox::filterChannels($notifiable, static::class, $channels);
        }

        return $channels;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string|null, actor: string, kind: string, comment_id: int, commentable_type: string, commentable_id: int|string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => $this->comment->excerpt(),
            'url' => Comments::url($this->comment),
            'icon' => $this->icon($notifiable),
            'actor' => $this->comment->authorName(),
            'kind' => $this->kind($notifiable),
            'comment_id' => $this->comment->id,
            'commentable_type' => $this->comment->commentable_type,
            'commentable_id' => $this->comment->commentable_id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title($notifiable))
            ->line($this->comment->excerpt(500));

        $url = Comments::url($this->comment);

        return $url === null ? $mail : $mail->action(__('comments::comments.notifications.view'), $url);
    }

    /**
     * comment, reply or mention: why this person is being told.
     */
    public function kind(object $notifiable): string
    {
        $parent = $this->comment->parent;

        return $parent !== null && $notifiable instanceof Model && $parent->isAuthoredBy($notifiable) ? 'reply' : 'comment';
    }

    protected function title(object $notifiable): string
    {
        $who = $this->comment->authorName();

        if ($this->kind($notifiable) === 'reply') {
            return __('comments::comments.notifications.replied', ['who' => $who]);
        }

        $title = Commentables::call($this->comment->commentable, 'commentTitle');

        return is_string($title) ? __('comments::comments.notifications.commented_on', ['who' => $who, 'title' => $title]) : __('comments::comments.notifications.commented', ['who' => $who]);
    }

    /**
     * The inbox icon, from comments.notifications.icons. Null shows the
     * author's initials instead.
     */
    protected function icon(object $notifiable): ?string
    {
        $icons = (array) config('comments.notifications.icons', ['comment' => '💬', 'reply' => '↩️', 'mention' => '@']);
        $icon = $icons[$this->kind($notifiable)] ?? null;

        return is_string($icon) && $icon !== '' ? $icon : null;
    }
}
