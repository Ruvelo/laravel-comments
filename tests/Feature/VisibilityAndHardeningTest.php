<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Models\Reaction;
use Ruvelo\Comments\Tests\TestCase;

class VisibilityAndHardeningTest extends TestCase
{
    public function test_threads_are_readable_by_default(): void
    {
        $post = $this->newPost();
        $this->comment($post, $this->user(), 'Public');

        $this->getJson("/comments/threads/post/{$post->id}")->assertOk()->assertJsonPath('data.0.body', 'Public');
    }

    public function test_the_commentable_can_hide_its_thread(): void
    {
        $post = $this->newPost(attributes: ['members_only' => true]);
        $ada = $this->user();
        $this->comment($post, $ada, 'Members only');

        $this->getJson("/comments/threads/post/{$post->id}")->assertNotFound()->assertDontSee('Members only');
        $this->actingAs($ada)->getJson("/comments/threads/post/{$post->id}")->assertOk()->assertJsonPath('data.0.body', 'Members only');
    }

    public function test_a_comments_view_gate_decides_when_defined(): void
    {
        $post = $this->newPost();
        $ada = $this->user();
        $bob = $this->user('Bob Reyes');
        $comment = $this->comment($post, $ada, 'Secret');
        Gate::define('comments-view', fn ($user, $commentable) => $user?->is($ada) ?? false);

        $this->actingAs($bob)->getJson("/comments/threads/post/{$post->id}")->assertNotFound();
        $this->actingAs($bob)->postJson("/comments/threads/post/{$post->id}", ['body' => 'Hi'])->assertNotFound();
        $this->actingAs($bob)->postJson("/comments/{$comment->id}/reactions", ['emoji' => '👍'])->assertNotFound();
        $this->actingAs($bob)->get("/comments/{$comment->id}")->assertNotFound();
        $this->actingAs($ada)->getJson("/comments/threads/post/{$post->id}")->assertOk();
        $this->assertSame(1, Comment::query()->count());
    }

    public function test_reactions_are_throttled(): void
    {
        config(['comments.rate_limit.reactions' => 2]);
        $post = $this->newPost();
        $comment = $this->comment($post, $this->user());
        $bob = $this->user('Bob Reyes');

        $this->actingAs($bob)->postJson("/comments/{$comment->id}/reactions", ['emoji' => '👍'])->assertOk();
        $this->actingAs($bob)->postJson("/comments/{$comment->id}/reactions", ['emoji' => '👍'])->assertOk();
        $this->actingAs($bob)->postJson("/comments/{$comment->id}/reactions", ['emoji' => '👍'])->assertStatus(429);
    }

    public function test_the_reaction_limit_can_be_turned_off(): void
    {
        config(['comments.rate_limit.reactions' => null]);
        $post = $this->newPost();
        $comment = $this->comment($post, $this->user());
        $bob = $this->user('Bob Reyes');

        foreach (range(1, 35) as $i) {
            $this->actingAs($bob)->postJson("/comments/{$comment->id}/reactions", ['emoji' => '👍'])->assertOk();
        }
    }

    public function test_pruning_does_nothing_unless_configured(): void
    {
        $post = $this->newPost();
        $spam = $this->comment($post, $this->user());
        Comments::markAsSpam($spam);
        Carbon::setTestNow(now()->addYear());

        Artisan::call('model:prune', ['--model' => [Comment::class]]);

        $this->assertSame(1, Comment::withTrashed()->count());
    }

    public function test_pruning_deletes_old_spam_and_rejected_comments_without_replies(): void
    {
        config(['comments.prune.after_days' => 30]);
        $post = $this->newPost();
        $ada = $this->user();
        $kept = $this->comment($post, $ada, 'Fine');
        $spam = $this->comment($post, $ada, 'Spam');
        Comments::markAsSpam($spam);
        $rejected = $this->comment($post, $ada, 'Rejected');
        Reaction::query()->create(['comment_id' => $rejected->id, 'reactor_type' => $ada->getMorphClass(), 'reactor_id' => $ada->id, 'emoji' => '👍']);
        Comments::reject($rejected);
        $parent = $this->comment($post, $ada, 'Rejected with replies');
        $this->comment($post, $this->user('Bob Reyes'), 'A reply', $parent);
        Comments::reject($parent);
        $recent = $this->comment($post, $ada, 'Recent spam');

        Carbon::setTestNow(now()->addDays(31));
        Comments::markAsSpam($recent);

        Artisan::call('model:prune', ['--model' => [Comment::class]]);

        $left = Comment::withTrashed()->pluck('id')->all();
        $this->assertContains($kept->id, $left);
        $this->assertContains($parent->id, $left);
        $this->assertContains($recent->id, $left);
        $this->assertNotContains($spam->id, $left);
        $this->assertNotContains($rejected->id, $left);
        $this->assertSame(0, Reaction::query()->where('comment_id', $rejected->id)->count());
    }

    public function test_strings_come_from_the_translation_files(): void
    {
        $post = $this->newPost();
        app('translator')->addLines(['comments.thread.count' => '{0} Pas encore de commentaire|[1,*] :count commentaires'], 'fr', 'comments');
        app()->setLocale('fr');

        $this->assertStringContainsString('Pas encore de commentaire', Blade::render('<x-comments::thread :for="$post" />', ['post' => $post]));
    }

    public function test_inline_scripts_and_styles_carry_the_csp_nonce(): void
    {
        $post = $this->newPost();
        Vite::useCspNonce('n0nce');

        $html = Blade::render('<x-comments::thread :for="$post" />', ['post' => $post]);

        $this->assertSame(2, substr_count($html, 'nonce="n0nce"'));
    }
}
