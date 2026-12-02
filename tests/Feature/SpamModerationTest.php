<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Events\CommentDeleted;
use Ruvelo\Comments\Events\CommentMarkedAsSpam;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Tests\TestCase;

class SpamModerationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->moderators('Mod');
    }

    public function test_the_spam_tab_lists_held_spam_apart_from_pending(): void
    {
        config(['comments.require_approval' => true]);
        $post = $this->newPost();
        $this->comment($post, $this->user(), 'Please approve me');
        Comment::factory()->on($post)->by($this->user('Bob Stone'))->body('Cheap pills')->spam('Akismet')->create();

        $mod = $this->user('Mod');
        $this->actingAs($mod)->get('/comments/moderation')
            ->assertOk()
            ->assertSee('Please approve me')
            ->assertDontSee('Cheap pills')
            ->assertSeeInOrder(['Waiting', '1', 'Spam', '1', 'Approved', '0', 'Deleted', '0']);

        $this->get('/comments/moderation/spam')
            ->assertOk()
            ->assertSee('Cheap pills')
            ->assertSee('Spam · Akismet')
            ->assertSee('Not spam: approve')
            ->assertDontSee('Please approve me');

        $this->getJson('/comments/moderation/spam')
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Cheap pills')
            ->assertJsonPath('meta.counts.spam', 1)
            ->assertJsonPath('meta.counts.pending', 1);
    }

    public function test_moderators_mark_published_comments_as_spam(): void
    {
        Event::fake([CommentMarkedAsSpam::class]);
        $post = $this->newPost();
        $comment = $this->comment($post, $this->user(), 'Sneaky link');
        $mod = $this->user('Mod');

        $this->actingAs($this->user('Bob Stone'))->post("/comments/{$comment->id}/spam")->assertForbidden();

        $this->actingAs($mod)->from('/comments/moderation/approved')->post("/comments/{$comment->id}/spam")
            ->assertRedirect('/comments/moderation/approved')
            ->assertSessionHas('comments.status', 'Comment marked as spam.');

        $comment->refresh();
        $this->assertTrue($comment->isSpam());
        $this->assertSame('Marked by a moderator', $comment->status_reason);
        $this->assertSame(0, Comments::countFor($post));
        Event::assertDispatched(CommentMarkedAsSpam::class, fn ($event) => $event->by?->is($mod) === true);

        $this->postJson("/comments/{$comment->id}/approve")->assertOk()->assertJsonPath('data.approved', true);
        $this->assertSame(1, Comments::countFor($post));
    }

    public function test_marking_as_spam_over_json(): void
    {
        $comment = $this->comment($this->newPost(), $this->user(), 'Spam?');

        $this->actingAs($this->user('Mod'))->postJson("/comments/{$comment->id}/spam")
            ->assertOk()
            ->assertJsonPath('data.approved', false);
    }

    public function test_rejecting_deletes_through_its_own_route(): void
    {
        Event::fake([CommentDeleted::class]);
        config(['comments.require_approval' => true]);
        $comment = $this->comment($this->newPost(), $this->user(), 'Nope');
        $mod = $this->user('Mod');

        $this->actingAs($this->user('Bob Stone'))->post("/comments/{$comment->id}/reject")->assertForbidden();
        $this->actingAs($mod)->from('/comments/moderation')->post("/comments/{$comment->id}/reject")
            ->assertRedirect('/comments/moderation')
            ->assertSessionHas('comments.status', 'Comment rejected.');

        $this->assertTrue($comment->fresh()->trashed());
        Event::assertDispatched(CommentDeleted::class, fn ($event) => $event->by?->is($mod) === true);

        $other = $this->comment($this->newPost(), $this->user('Cy Mori'), 'Also nope');
        $this->postJson("/comments/{$other->id}/reject")->assertOk()->assertJsonPath('data.deleted', true);
    }

    public function test_spam_cannot_be_replied_to(): void
    {
        $post = $this->newPost();
        $spam = Comment::factory()->on($post)->by($this->user('Bob Stone'))->spam()->create();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'Reply', 'parent_id' => $spam->id])
            ->assertUnprocessable();
    }

    public function test_rows_from_before_the_status_column_keep_their_meaning(): void
    {
        $post = $this->newPost();
        $ada = $this->user();
        $published = Comment::factory()->on($post)->by($ada)->create(['status' => null]);
        $waiting = Comment::factory()->on($post)->by($ada)->create(['status' => null, 'approved_at' => null]);

        $this->assertSame(Comment::APPROVED, $published->moderationStatus());
        $this->assertSame(Comment::PENDING, $waiting->moderationStatus());
        $this->assertTrue($waiting->isPending());
        $this->assertSame([$waiting->id], Comment::query()->pending()->pluck('id')->all());
        $this->assertSame([], Comment::query()->spam()->pluck('id')->all());
    }
}
