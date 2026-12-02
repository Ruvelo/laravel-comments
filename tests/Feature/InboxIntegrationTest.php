<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Ruvelo\Comments\CommentsServiceProvider;
use Ruvelo\Comments\Mentions\ColumnResolver;
use Ruvelo\Comments\Notifications\CommentPosted;
use Ruvelo\Comments\Notifications\MentionedInComment;
use Ruvelo\Comments\Tests\TestCase;
use Ruvelo\Inbox\Inbox;
use Ruvelo\Inbox\InboxServiceProvider;
use Ruvelo\Inbox\Models\Notification;

/**
 * Comment notifications as ruvelo/laravel-inbox shows them, with no
 * presenter or other setup. laravel-inbox is only a dev dependency here.
 */
class InboxIntegrationTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [CommentsServiceProvider::class, InboxServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Inbox::flush();
        config([
            'comments.notifications.enabled' => true,
            'comments.mentions.resolver' => ColumnResolver::class,
        ]);
    }

    protected function tearDown(): void
    {
        Inbox::flush(); // registered types are static

        parent::tearDown();
    }

    public function test_a_mention_shows_in_the_inbox_with_title_body_link_and_icon(): void
    {
        $tom = $this->user('Tom Reyes');
        $post = $this->newPost(attributes: ['title' => 'Usage-based billing']);

        $comment = $this->comment($post, $this->user(), 'What do you think, @tom? It ships **Friday**.');

        $message = Notification::query()->ownedBy($tom)->sole()->message();
        $this->assertSame('Ada Lovelace mentioned you on “Usage-based billing”', $message->title);
        $this->assertSame('What do you think, @tom? It ships Friday.', $message->body);
        $this->assertSame('http://localhost/comments/'.$comment->id, $message->url);
        $this->assertSame('@', $message->icon);
        $this->assertSame('Ada Lovelace', $message->actor);

        $this->actingAs($tom)->get('/inbox')
            ->assertOk()
            ->assertSee('Ada Lovelace mentioned you on “Usage-based billing”')
            ->assertSee('What do you think, @tom? It ships Friday.')
            ->assertSee('Mentioned in comment');

        $this->getJson('/api/inbox/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Ada Lovelace mentioned you on “Usage-based billing”')
            ->assertJsonPath('data.0.url', 'http://localhost/comments/'.$comment->id)
            ->assertJsonPath('data.0.icon', '@')
            ->assertJsonPath('data.0.actor', 'Ada Lovelace')
            ->assertJsonPath('data.0.type_label', 'Mentioned in comment');
    }

    public function test_a_reply_shows_in_the_parent_authors_inbox(): void
    {
        $ada = $this->user();
        $post = $this->newPost();
        $parent = $this->comment($post, $ada, 'Question?');

        $this->comment($post, $this->user('Bob Stone'), 'Answer.', $parent);

        $message = Notification::query()->ownedBy($ada)->sole()->message();
        $this->assertSame(['Bob Stone replied to your comment', 'Answer.', '↩️', 'Bob Stone'], [$message->title, $message->body, $message->icon, $message->actor]);
    }

    public function test_inbox_preferences_switch_comment_notifications_off(): void
    {
        Inbox::preferences([
            MentionedInComment::class => ['label' => 'Mentions', 'channels' => ['mail', 'database']],
            CommentPosted::class => ['label' => 'Comments and replies', 'channels' => ['mail', 'database']],
        ]);
        $tom = $this->user('Tom Reyes');
        Inbox::updatePreferences($tom, [MentionedInComment::class => ['database' => false]]);

        $this->comment($this->newPost(), $this->user(), 'Hey @tom');

        $this->assertSame(0, $tom->notifications()->count());

        $this->actingAs($tom)->get('/inbox/preferences')->assertOk()->assertSee('Mentions')->assertSee('Comments and replies');
    }
}
