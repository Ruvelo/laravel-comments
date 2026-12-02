<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Mentions\ColumnResolver;
use Ruvelo\Comments\Notifications\CommentPosted;
use Ruvelo\Comments\Notifications\MentionedInComment;
use Ruvelo\Comments\Tests\Fixtures\Post;
use Ruvelo\Comments\Tests\TestCase;

class NotificationTest extends TestCase
{
    public function test_notifications_are_off_by_default(): void
    {
        Notification::fake();
        $owner = $this->user('Owner');

        $this->comment($this->newPost($owner), $this->user(), 'Hi');

        Notification::assertNothingSent();
    }

    public function test_the_owner_hears_about_new_comments(): void
    {
        config(['comments.notifications.enabled' => true]);
        $owner = $this->user('Olivia Owner');
        $post = $this->newPost($owner, ['title' => 'Usage-based billing']);

        $comment = $this->comment($post, $this->user('Ada Lovelace'), 'Great **news**');

        $notification = $owner->notifications()->sole();
        $this->assertSame(CommentPosted::class, $notification->type);
        $this->assertSame([
            'title' => 'Ada Lovelace commented on “Usage-based billing”',
            'body' => 'Great news',
            'url' => 'http://localhost/comments/'.$comment->id,
            'icon' => '💬',
            'actor' => 'Ada Lovelace',
            'kind' => 'comment',
            'comment_id' => $comment->id,
            'commentable_type' => Post::class,
            'commentable_id' => $post->id,
        ], $notification->data);
    }

    public function test_replies_notify_the_parent_author_but_never_the_replier(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true]);
        $owner = $this->user('Owner');
        $ada = $this->user();
        $post = $this->newPost($owner);
        $parent = $this->comment($post, $ada, 'Question?');

        $this->comment($post, $owner, 'Answer.', $parent);

        Notification::assertSentTo($ada, CommentPosted::class, function (CommentPosted $notification) use ($ada) {
            return $notification->toArray($ada)['title'] === 'Owner replied to your comment';
        });
        Notification::assertSentTimes(CommentPosted::class, 2); // the owner on Ada's comment, Ada on the reply
        Notification::assertSentToTimes($owner, CommentPosted::class, 1);
    }

    public function test_mentions_notify_once_and_replace_the_generic_notification(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true, 'comments.mentions.resolver' => ColumnResolver::class]);
        $owner = $this->user('Olivia Owner');
        $tom = $this->user('Tom Reyes');
        $ada = $this->user();

        $comment = $this->comment($this->newPost($owner), $ada, 'Hey @olivia and @tom and @ada and @tom');

        Notification::assertSentToTimes($owner, MentionedInComment::class, 1);
        Notification::assertSentToTimes($tom, MentionedInComment::class, 1);
        Notification::assertNotSentTo($owner, CommentPosted::class);
        Notification::assertNotSentTo($ada, MentionedInComment::class);
        Notification::assertSentTo($tom, MentionedInComment::class, fn (MentionedInComment $n) => $n->toArray($tom)['title'] === 'Ada Lovelace mentioned you on “Release notes”');

        // Editing in a new mention tells only the new person.
        $cy = $this->user('Cy Mori');
        Comments::update($comment, 'Hey @olivia and @tom and @cy');
        Notification::assertSentToTimes($tom, MentionedInComment::class, 1);
        Notification::assertSentToTimes($cy, MentionedInComment::class, 1);
    }

    public function test_pending_comments_notify_when_approved(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true, 'comments.require_approval' => true]);
        $owner = $this->user('Owner');

        $comment = $this->comment($this->newPost($owner), $this->user(), 'Hi');
        Notification::assertNothingSent();

        Comments::approve($comment);
        Notification::assertSentTo($owner, CommentPosted::class);
    }

    public function test_mail_is_available_as_a_channel(): void
    {
        $owner = $this->user('Owner');
        $comment = $this->comment($this->newPost($owner), $this->user(), 'Hi');

        $mail = (new CommentPosted($comment))->toMail($owner);

        $this->assertSame('Ada Lovelace commented on “Release notes”', $mail->subject);
        $this->assertSame('http://localhost/comments/'.$comment->id, $mail->actionUrl);
    }

    public function test_mentions_have_their_own_inbox_shape_and_mail(): void
    {
        config(['comments.notifications.enabled' => true, 'comments.mentions.resolver' => ColumnResolver::class]);
        $tom = $this->user('Tom Reyes');
        $post = $this->newPost(attributes: ['title' => 'Usage-based billing']);

        $comment = $this->comment($post, $this->user(), 'Thoughts, @tom?');

        $notification = $tom->notifications()->sole();
        $this->assertSame(MentionedInComment::class, $notification->type);
        $this->assertSame('Ada Lovelace mentioned you on “Usage-based billing”', $notification->data['title']);
        $this->assertSame('Thoughts, @tom?', $notification->data['body']);
        $this->assertSame('@', $notification->data['icon']);
        $this->assertSame('Ada Lovelace', $notification->data['actor']);
        $this->assertSame('mention', $notification->data['kind']);

        $mail = (new MentionedInComment($comment))->toMail($tom);
        $this->assertSame('Ada Lovelace mentioned you on “Usage-based billing”', $mail->subject);
        $this->assertSame('http://localhost/comments/'.$comment->id, $mail->actionUrl);
    }

    public function test_replies_have_the_reply_icon_and_can_be_turned_off(): void
    {
        config(['comments.notifications.enabled' => true]);
        $ada = $this->user();
        $post = $this->newPost();
        $parent = $this->comment($post, $ada, 'Question?');

        $this->comment($post, $this->user('Bob Stone'), 'Answer.', $parent);
        $data = $ada->notifications()->sole()->data;
        $this->assertSame(['Bob Stone replied to your comment', '↩️', 'reply'], [$data['title'], $data['icon'], $data['kind']]);

        config(['comments.notifications.replies' => false]);
        $this->comment($post, $this->user('Cy Mori'), 'Another answer.', $parent);
        $this->assertSame(1, $ada->notifications()->count());
    }

    public function test_icons_are_configurable_and_null_falls_back_to_initials(): void
    {
        config(['comments.notifications.enabled' => true, 'comments.notifications.icons' => ['comment' => null]]);
        $owner = $this->user('Owner');

        $this->comment($this->newPost($owner), $this->user(), 'Hi');

        $this->assertNull($owner->notifications()->sole()->data['icon']);
    }

    public function test_mail_and_database_channels_are_configurable(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true, 'comments.notifications.channels' => ['mail', 'database']]);
        $owner = $this->user('Owner');

        $this->comment($this->newPost($owner), $this->user(), 'Hi');

        Notification::assertSentTo($owner, CommentPosted::class, fn (CommentPosted $n, array $channels) => $channels === ['mail', 'database']);
    }

    public function test_people_can_opt_out_with_a_method_on_their_model(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true, 'comments.mentions.resolver' => ColumnResolver::class]);
        $quiet = $this->user('Quinn Quiet'); // see Fixtures\User::wantsCommentNotification()
        $tom = $this->user('Tom Reyes');
        $post = $this->newPost();

        $this->comment($post, $this->user(), 'Hey @quinn and @tom');

        Notification::assertNotSentTo($quiet, MentionedInComment::class);
        Notification::assertNotSentTo($quiet, CommentPosted::class);
        Notification::assertSentTo($tom, MentionedInComment::class);

        // Mentions only: Quinn still hears about replies.
        $parent = $this->comment($post, $quiet, 'Question?');
        $this->comment($post, $tom, 'Answer, @quinn.', $parent);
        Notification::assertNotSentTo($quiet, MentionedInComment::class);
        Notification::assertSentTo($quiet, CommentPosted::class);
    }

    public function test_an_app_wide_check_can_skip_people(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true]);
        $owner = $this->user('Owner');
        $seen = [];
        Comments::notifyUsing(function ($person, $notification) use (&$seen) {
            $seen[] = $notification::class;

            return $person->name !== 'Owner';
        });

        $this->comment($this->newPost($owner), $this->user(), 'Hi');

        Notification::assertNothingSent();
        $this->assertSame([CommentPosted::class], $seen);

        Comments::notifyUsing(null);
        $this->comment($this->newPost($owner), $this->user('Bob Stone'), 'Hi');
        Notification::assertSentTo($owner, CommentPosted::class);
    }

    public function test_notification_classes_can_be_swapped(): void
    {
        Notification::fake();
        config([
            'comments.notifications.enabled' => true,
            'comments.mentions.resolver' => ColumnResolver::class,
            'comments.notifications.classes.mention' => CustomMention::class,
        ]);
        $tom = $this->user('Tom Reyes');

        $this->comment($this->newPost(), $this->user(), 'Hey @tom');

        Notification::assertSentTo($tom, CustomMention::class, fn (CustomMention $n) => $n->toArray($tom)['title'] === 'Psst');
    }

    public function test_published_configs_without_the_new_keys_keep_working(): void
    {
        Notification::fake();
        config(['comments.notifications' => ['enabled' => true, 'channels' => ['database']]]);
        $ada = $this->user();
        $post = $this->newPost();
        $parent = $this->comment($post, $ada, 'Question?');

        $this->comment($post, $this->user('Bob Stone'), 'Answer.', $parent);

        Notification::assertSentTo($ada, CommentPosted::class, fn (CommentPosted $n) => $n->toArray($ada)['icon'] === '↩️');
    }
}

class CustomMention extends MentionedInComment
{
    protected function title(object $notifiable): string
    {
        return 'Psst';
    }
}
