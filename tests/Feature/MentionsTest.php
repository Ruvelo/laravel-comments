<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Mentions\ColumnResolver;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Models\Mention;
use Ruvelo\Comments\Notifications\MentionedInComment;
use Ruvelo\Comments\Support\Schema;
use Ruvelo\Comments\Tests\Fixtures\User;
use Ruvelo\Comments\Tests\TestCase;

class MentionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['comments.mentions.resolver' => ColumnResolver::class]);
    }

    public function test_mentions_are_stored_once_per_person(): void
    {
        $tom = $this->user('Tom Reyes');
        $maya = $this->user('Maya Chen');

        $comment = $this->comment($this->newPost(), $this->user(), 'Hey @tom, @maya and @TOM, and @nobody');

        $this->assertSame(
            [$tom->id, $maya->id],
            $comment->mentions()->pluck('mentioned_id')->map(fn ($id) => (int) $id)->all(),
        );
        $this->assertTrue($comment->mentions->first()->isOf($tom));
        $this->assertTrue($comment->mentions->first()->mentioned->is($tom));
        $this->assertTrue($comment->mentions->first()->comment->is($comment));
    }

    public function test_editing_keeps_stored_mentions_in_step(): void
    {
        $tom = $this->user('Tom Reyes');
        $maya = $this->user('Maya Chen');
        $comment = $this->comment($this->newPost(), $this->user(), 'Hey @tom');
        $firstRow = $comment->mentions()->sole()->id;

        Comments::update($comment, 'Hey @tom and @maya');
        $this->assertSame($firstRow, $comment->mentions()->where('mentioned_id', $tom->id)->sole()->id);
        $this->assertSame(2, $comment->mentions()->count());

        Comments::update($comment, 'Never mind, @maya');
        $this->assertSame([$maya->id], $comment->mentions()->pluck('mentioned_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_the_mentioning_scope_finds_comments_about_someone(): void
    {
        $tom = $this->user('Tom Reyes');
        $post = $this->newPost();
        $about = $this->comment($post, $this->user(), 'Ask @tom');
        $this->comment($post, $this->user('Bob Stone'), 'Unrelated');

        $this->assertSame([$about->id], Comment::query()->mentioning($tom)->pluck('id')->all());
    }

    public function test_deleting_a_comment_for_good_removes_its_mentions(): void
    {
        $this->user('Tom Reyes');
        $comment = $this->comment($this->newPost(), $this->user(), 'Ask @tom');

        $comment->forceDelete();

        $this->assertSame(0, Mention::query()->count());
    }

    public function test_mentions_can_link_through_a_url_pattern(): void
    {
        $maya = $this->user('Maya Chen');
        config(['comments.mentions.url' => '/people/{handle}?id={id}']);

        $html = Comments::render('Thanks @maya');

        $this->assertStringContainsString('<a class="comments-mention" href="/people/maya?id='.$maya->id.'">@maya</a>', $html);
    }

    public function test_the_route_wins_over_the_url_pattern(): void
    {
        $maya = $this->user('Maya Chen');
        app('router')->get('/u/{user}', fn () => 'profile')->name('people.show');
        app('router')->getRoutes()->refreshNameLookups();
        config(['comments.mentions.route' => 'people.show', 'comments.mentions.url' => '/people/{handle}']);

        $this->assertStringContainsString('href="http://localhost/u/'.$maya->id.'"', Comments::render('@maya'));
    }

    public function test_a_handle_column_other_than_username_works(): void
    {
        $maya = $this->user('Maya', ['username' => null]);
        config(['comments.mentions.column' => 'name', 'comments.mentions.url' => '/people/{id}']);

        $this->assertStringContainsString('<a class="comments-mention" href="/people/'.$maya->id.'">@maya</a>', Comments::render('cc @maya'));
    }

    public function test_closures_can_resolve_mentions(): void
    {
        $maya = $this->user('Maya Chen', ['username' => 'mchen']);
        Comments::resolveMentionsUsing(
            fn (array $handles) => User::query()->get()->filter(fn (User $user) => in_array(strtolower(explode(' ', $user->name)[0]), $handles, true)),
            url: fn (User $user) => '/team/'.$user->id,
            handle: fn (User $user) => strtolower(explode(' ', $user->name)[0]),
        );

        $comment = $this->comment($this->newPost(), $this->user(), 'Ping @Maya');

        $this->assertStringContainsString('<a class="comments-mention" href="/team/'.$maya->id.'">@Maya</a>', $comment->html);
        $this->assertSame(1, $comment->mentions()->count());

        Comments::resolveMentionsUsing(null);
        $this->assertStringNotContainsString('comments-mention', Comments::render('@Maya'), 'Back to the configured ColumnResolver, which uses usernames');
    }

    public function test_mention_notifications_are_never_sent_for_handles_nobody_has(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true]);

        $this->comment($this->newPost(), $this->user(), 'Hi @ghost');

        Notification::assertNothingSent();
    }

    public function test_autocomplete_suggests_people_by_handle_prefix(): void
    {
        $this->user('Maya Chen', ['avatar' => 'https://cdn.test/maya.png']);
        $this->user('Max Power');
        $this->user('Tom Reyes');
        $this->user('Ma_x Weird', ['username' => 'ma_x', 'email' => 'weird@example.com']);

        $this->actingAs($this->user())->getJson('/comments/mentions?q=@ma')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['handle' => 'ma_x', 'name' => 'Ma_x Weird', 'avatar_url' => null],
                ['handle' => 'max', 'name' => 'Max Power', 'avatar_url' => null],
                ['handle' => 'maya', 'name' => 'Maya Chen', 'avatar_url' => 'https://cdn.test/maya.png'],
            ]]);

        // "_" is a LIKE wildcard: it must not match "max".
        $this->getJson('/comments/mentions?q=ma_')->assertExactJson(['data' => [
            ['handle' => 'ma_x', 'name' => 'Ma_x Weird', 'avatar_url' => null],
        ]]);
        $this->getJson('/comments/mentions?q=')->assertExactJson(['data' => []]);
        $this->getJson('/comments/mentions?q=%25')->assertExactJson(['data' => []]);
    }

    public function test_autocomplete_is_for_signed_in_people_and_can_be_turned_off(): void
    {
        $this->getJson('/comments/mentions?q=ma')->assertUnauthorized();

        config(['comments.mentions.autocomplete' => false]);
        $this->actingAs($this->user())->getJson('/comments/mentions?q=ma')->assertNotFound();
    }

    public function test_autocomplete_is_empty_without_a_searchable_resolver(): void
    {
        $this->user('Maya Chen');
        config(['comments.mentions.resolver' => null]);

        $this->actingAs($this->user())->getJson('/comments/mentions?q=ma')->assertExactJson(['data' => []]);
    }

    public function test_the_thread_turns_autocomplete_on_for_people_who_can_comment(): void
    {
        $post = $this->newPost();

        $this->get('/posts/'.$post->id)->assertDontSee('data-comments-mentions="', false);
        $this->actingAs($this->user())->get('/posts/'.$post->id)
            ->assertSee('data-comments-mentions="http://localhost/comments/mentions"', false);

        config(['comments.mentions.resolver' => null]);
        $this->get('/posts/'.$post->id)->assertDontSee('data-comments-mentions="', false);
    }

    public function test_mentions_still_work_before_the_new_migration_runs(): void
    {
        Notification::fake();
        config(['comments.notifications.enabled' => true]);
        $tom = $this->user('Tom Reyes');
        $this->dropNewSchema();

        $comment = $this->comment($this->newPost(), $this->user(), 'Hey @tom');
        Notification::assertSentToTimes($tom, MentionedInComment::class, 1);

        $cy = $this->user('Cy Mori');
        Comments::update($comment, 'Hey @tom and @cy');
        Notification::assertSentToTimes($tom, MentionedInComment::class, 1);
        Notification::assertSentToTimes($cy, MentionedInComment::class, 1);
        $this->assertNull($comment->fresh()?->getAttribute('status'));
    }

    private function dropNewSchema(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_12_03_000000_add_status_and_mentions_to_comments_tables.php';
        $migration->down();
        Schema::flush();
        $this->beforeApplicationDestroyed(fn () => Schema::flush());
    }
}
