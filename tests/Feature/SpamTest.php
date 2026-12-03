<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Contracts\SpamChecker;
use Ruvelo\Comments\Events\CommentMarkedAsSpam;
use Ruvelo\Comments\Exceptions\SpamDetected;
use Ruvelo\Comments\Mentions\ColumnResolver;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Notifications\CommentPosted;
use Ruvelo\Comments\Spam\Akismet;
use Ruvelo\Comments\Spam\Verdict;
use Ruvelo\Comments\Tests\TestCase;

class SpamTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        FakeChecker::$verdict = Verdict::Ham;
        FakeChecker::$seen = [];
    }

    // --- Time to submit ----------------------------------------------------

    public function test_the_form_carries_an_encrypted_timestamp(): void
    {
        $post = $this->newPost();

        $html = $this->actingAs($this->user())->get('/posts/'.$post->id)->getContent();

        $this->assertMatchesRegularExpression('/name="_comments_ts" value="([^"]+)"/', $html);
        preg_match('/name="_comments_ts" value="([^"]+)"/', $html, $match);
        $this->assertEqualsWithDelta(time(), (int) Crypt::decryptString(html_entity_decode($match[1])), 2);

        config(['comments.min_seconds' => 0]);
        $this->assertStringNotContainsString('name="_comments_ts"', $this->get('/posts/'.$post->id)->getContent());
    }

    public function test_posts_sent_too_quickly_are_refused(): void
    {
        $post = $this->newPost();
        $this->actingAs($this->user());

        $this->postJson("/comments/threads/post/{$post->id}", ['body' => 'Hi', '_comments_ts' => Crypt::encryptString((string) time())])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'That was quick! Give it a moment, then post again.');

        $this->from('/posts/'.$post->id)->post("/comments/threads/post/{$post->id}", ['body' => 'Hi', '_comments_ts' => 'forged'])
            ->assertRedirect('/posts/'.$post->id)
            ->assertSessionHasErrors(['body'], null, 'comments');

        $this->assertSame(0, Comment::query()->count());

        $this->postJson("/comments/threads/post/{$post->id}", ['body' => 'Hi', '_comments_ts' => Crypt::encryptString((string) (time() - 3))])
            ->assertCreated();
    }

    public function test_clients_without_the_timestamp_and_moderators_skip_the_timer(): void
    {
        $post = $this->newPost();
        $this->moderators('Mod');

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'From an SPA'])->assertCreated();
        $this->actingAs($this->user('Mod'))
            ->postJson("/comments/threads/post/{$post->id}", ['body' => 'Fast mod', '_comments_ts' => Crypt::encryptString((string) time())])
            ->assertCreated();
    }

    // --- Rate limits -------------------------------------------------------

    public function test_posting_is_rate_limited_per_ip_address(): void
    {
        config(['comments.rate_limit' => ['max' => 10, 'minutes' => 1, 'ip_max' => 2]]);
        $post = $this->newPost();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'One'])->assertCreated();
        $this->actingAs($this->user('Bob Stone'))->postJson("/comments/threads/post/{$post->id}", ['body' => 'Two'])->assertCreated();
        $this->actingAs($this->user('Cy Mori'))->postJson("/comments/threads/post/{$post->id}", ['body' => 'Three'])
            ->assertTooManyRequests();

        $this->actingAs($this->user('Dee Hart'))->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
            ->postJson("/comments/threads/post/{$post->id}", ['body' => 'Elsewhere'])->assertCreated();
    }

    public function test_the_ip_limit_can_be_turned_off_and_moderators_are_not_limited(): void
    {
        config(['comments.rate_limit' => ['max' => 1, 'minutes' => 1, 'ip_max' => null]]);
        $this->moderators('Mod');
        $post = $this->newPost();
        $mod = $this->user('Mod');

        foreach (['One', 'Two', 'Three'] as $body) {
            $this->actingAs($mod)->postJson("/comments/threads/post/{$post->id}", ['body' => $body])->assertCreated();
        }
        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'One'])->assertCreated();
    }

    // --- Links -------------------------------------------------------------

    public function test_too_many_links_are_held_for_moderation(): void
    {
        config(['comments.max_links' => 2]);
        $post = $this->newPost();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'See [a](https://a.test) and https://b.test'])
            ->assertCreated()->assertJsonPath('data.approved', true);

        $this->postJson("/comments/threads/post/{$post->id}", ['body' => 'Buy https://a.test https://b.test [c](https://c.test)'])
            ->assertCreated()
            ->assertJsonPath('data.approved', false)
            ->assertJsonPath('message', 'Thanks! Your comment will appear once a moderator approves it.');

        $held = Comment::query()->latest('id')->first();
        $this->assertTrue($held->isSpam());
        $this->assertSame('Too many links', $held->status_reason);
    }

    public function test_mentions_do_not_count_as_links(): void
    {
        config(['comments.max_links' => 0, 'comments.mentions.resolver' => ColumnResolver::class, 'comments.mentions.url' => '/people/{handle}']);
        $this->user('Tom Reyes');
        $post = $this->newPost();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'Hi @tom'])
            ->assertCreated()->assertJsonPath('data.approved', true);
    }

    public function test_too_many_links_can_be_rejected_instead(): void
    {
        config(['comments.max_links' => 1, 'comments.links_action' => 'reject']);
        $post = $this->newPost();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'https://a.test https://b.test'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Use at most 1 link in a comment.');

        config(['comments.max_links' => 0]);
        $this->postJson("/comments/threads/post/{$post->id}", ['body' => 'https://a.test'])
            ->assertJsonPath('message', 'Links aren’t allowed in comments.');

        $this->assertSame(0, Comment::query()->count());
    }

    public function test_the_php_api_only_runs_content_checks_when_given_a_request(): void
    {
        config(['comments.max_links' => 0]);
        $post = $this->newPost();

        $this->assertTrue(Comments::post($post, $this->user(), 'https://a.test')->isApproved());
        $this->assertTrue(Comments::post($post, $this->user('Bob Stone'), 'https://a.test', request: Request::create('/'))->isSpam());
    }

    // --- Spam checkers -----------------------------------------------------

    public function test_checkers_see_the_unsaved_comment_and_the_request(): void
    {
        config(['comments.spam.checkers' => [FakeChecker::class]]);
        $post = $this->newPost();
        $parent = $this->comment($post, $this->user('Bob Stone'), 'Question?');

        $this->actingAs($this->user())->withHeader('User-Agent', 'TestBrowser/1.0')
            ->postJson("/comments/threads/post/{$post->id}", ['body' => 'Hello there', 'parent_id' => $parent->id])
            ->assertCreated()->assertJsonPath('data.approved', true);

        [$comment, $request, $existed] = FakeChecker::$seen[0];
        $this->assertFalse($existed);
        $this->assertSame('Hello there', $comment->body);
        $this->assertSame('Ada Lovelace', $comment->authorName());
        $this->assertTrue($comment->parent->is($parent));
        $this->assertSame('TestBrowser/1.0', $request->userAgent());
    }

    public function test_spam_is_held_hidden_and_never_notifies(): void
    {
        Notification::fake();
        Event::fake([CommentMarkedAsSpam::class]);
        config(['comments.spam.checkers' => [FakeChecker::class], 'comments.notifications.enabled' => true]);
        FakeChecker::$verdict = Verdict::Spam;
        $owner = $this->user('Owner');
        $post = $this->newPost($owner);
        $ada = $this->user();

        $this->actingAs($ada)->postJson("/comments/threads/post/{$post->id}", ['body' => 'Cheap pills'])
            ->assertCreated()
            ->assertJsonPath('data.approved', false);

        $comment = Comment::query()->sole();
        $this->assertTrue($comment->isSpam());
        $this->assertFalse($comment->isPending());
        $this->assertSame(Comment::SPAM, $comment->moderationStatus());
        $this->assertSame('FakeChecker', $comment->status_reason);
        Notification::assertNothingSent();
        Event::assertDispatched(CommentMarkedAsSpam::class, fn ($event) => $event->comment->is($comment) && $event->by === null);

        // Readers don't see it; its author sees it waiting, like any held comment.
        $this->assertSame(0, Comments::countFor($post));
        $this->actingAs($this->user('Bob Stone'))->get('/posts/'.$post->id)->assertDontSee('Cheap pills');
        $this->actingAs($ada)->get('/posts/'.$post->id)->assertSee('Cheap pills')->assertSee('Waiting for approval');
    }

    public function test_certain_spam_is_discarded_quietly(): void
    {
        config(['comments.spam.checkers' => [FakeChecker::class]]);
        FakeChecker::$verdict = Verdict::Discard;
        $post = $this->newPost();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'Spam'])
            ->assertStatus(202)->assertJsonPath('message', 'Thanks.');
        $this->from('/posts/'.$post->id)->post("/comments/threads/post/{$post->id}", ['body' => 'Spam'])
            ->assertRedirect('/posts/'.$post->id);

        $this->assertSame(0, Comment::withTrashed()->count());

        $this->expectException(SpamDetected::class);
        Comments::post($post, $this->user('Bob Stone'), 'Spam', request: Request::create('/'));
    }

    public function test_moderators_skip_the_checkers(): void
    {
        config(['comments.spam.checkers' => [FakeChecker::class]]);
        FakeChecker::$verdict = Verdict::Spam;
        $this->moderators('Mod');
        $post = $this->newPost();

        $this->actingAs($this->user('Mod'))->postJson("/comments/threads/post/{$post->id}", ['body' => 'Official'])
            ->assertCreated()->assertJsonPath('data.approved', true);
        $this->assertSame([], FakeChecker::$seen);
    }

    public function test_approving_spam_publishes_and_notifies(): void
    {
        Notification::fake();
        config(['comments.spam.checkers' => [FakeChecker::class], 'comments.notifications.enabled' => true]);
        FakeChecker::$verdict = Verdict::Spam;
        $owner = $this->user('Owner');
        $comment = Comments::post($this->newPost($owner), $this->user(), 'Not spam', request: Request::create('/'));

        Comments::approve($comment);

        $this->assertTrue($comment->fresh()->isApproved());
        $this->assertSame(Comment::APPROVED, $comment->fresh()->status);
        $this->assertNull($comment->fresh()->status_reason);
        Notification::assertSentTo($owner, CommentPosted::class);
    }

    // --- Akismet -----------------------------------------------------------

    public function test_akismet_is_off_by_default(): void
    {
        Http::fake();
        config(['comments.spam.akismet.key' => 'abc123']);

        $this->actingAs($this->user())->postJson('/comments/threads/post/'.$this->newPost()->id, ['body' => 'Hi'])->assertCreated();

        Http::assertNothingSent();
    }

    public function test_akismet_checks_each_comment_with_the_documented_fields(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->enableAkismet();
        Http::fake([Akismet::ENDPOINT => Http::response('false')]);
        $post = $this->newPost(attributes: ['title' => 'Release notes']);

        $this->actingAs($this->user())
            ->withHeaders(['User-Agent' => 'TestBrowser/1.0', 'Referer' => 'https://app.test/posts/'.$post->id])
            ->postJson("/comments/threads/post/{$post->id}", ['body' => 'Lovely release'])
            ->assertCreated()->assertJsonPath('data.approved', true);

        Http::assertSent(function (HttpRequest $request) use ($post) {
            return $request->url() === 'https://rest.akismet.com/1.1/comment-check'
                && $request->method() === 'POST'
                && $request->isForm()
                && $request->data() === [
                    'api_key' => 'abc123',
                    'blog' => 'https://app.test',
                    'user_ip' => '127.0.0.1',
                    'user_agent' => 'TestBrowser/1.0',
                    'referrer' => 'https://app.test/posts/'.$post->id,
                    'permalink' => 'http://localhost/posts/'.$post->id,
                    'comment_type' => 'comment',
                    'comment_author' => 'Ada Lovelace',
                    'comment_author_email' => 'ada@example.com',
                    'comment_content' => 'Lovely release',
                    'comment_date_gmt' => '2026-12-03T10:00:00+00:00',
                    'blog_lang' => 'en',
                    'blog_charset' => 'UTF-8',
                ];
        });
    }

    public function test_akismet_spam_is_held_and_replies_say_so(): void
    {
        $this->enableAkismet(['test' => true]);
        Http::fake([Akismet::ENDPOINT => Http::response('true')]);
        $post = $this->newPost();
        $parent = $this->comment($post, $this->user('Bob Stone'), 'Question?');

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'viagra', 'parent_id' => $parent->id])
            ->assertCreated()->assertJsonPath('data.approved', false);

        $this->assertSame('Akismet', Comment::query()->latest('id')->first()->status_reason);
        Http::assertSent(fn (HttpRequest $request) => $request['comment_type'] === 'reply' && $request['is_test'] === '1');
    }

    public function test_akismet_discard_drops_the_comment(): void
    {
        $this->enableAkismet();
        Http::fake([Akismet::ENDPOINT => Http::response('true', 200, ['X-akismet-pro-tip' => 'discard'])]);
        $post = $this->newPost();

        $this->actingAs($this->user())->postJson("/comments/threads/post/{$post->id}", ['body' => 'viagra'])->assertStatus(202);

        $this->assertSame(0, Comment::query()->count());
    }

    public function test_akismet_failures_let_comments_through_and_log(): void
    {
        $this->enableAkismet();
        // Listen rather than Log::spy(): a spy would also swallow the
        // deprecation logging older Laravel/Guzzle releases do on PHP 8.4.
        $warnings = [];
        Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$warnings) {
            if ($log->level === 'warning' && str_starts_with($log->message, 'Akismet')) {
                $warnings[] = $log->message;
            }
        });
        Http::fake([Akismet::ENDPOINT => Http::sequence()
            ->push('invalid', 200, ['X-akismet-debug-help' => 'Empty "api_key" value'])
            ->push('Server error', 500)
            ->pushFailedConnection()]);
        $post = $this->newPost();

        foreach (['One', 'Two', 'Three'] as $i => $body) {
            $this->actingAs($this->user('User '.$i, ['username' => 'u'.$i, 'email' => "u{$i}@example.com"]))
                ->postJson("/comments/threads/post/{$post->id}", ['body' => $body])
                ->assertCreated()->assertJsonPath('data.approved', true);
        }

        $this->assertSame([
            'Akismet did not give a verdict; the comment was let through.',
            'Akismet did not give a verdict; the comment was let through.',
            'Akismet could not be reached; the comment was let through.',
        ], $warnings);
    }

    public function test_akismet_runs_after_your_own_checkers(): void
    {
        $this->enableAkismet();
        config(['comments.spam.checkers' => [FakeChecker::class]]);
        FakeChecker::$verdict = Verdict::Spam;
        Http::fake();

        Comments::post($this->newPost(), $this->user(), 'Hi', request: Request::create('/'));

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function enableAkismet(array $overrides = []): void
    {
        config(['comments.spam.akismet' => [
            'enabled' => true,
            'key' => 'abc123',
            'site' => 'https://app.test',
            'test' => false,
            'timeout' => 5,
            ...$overrides,
        ]]);
    }
}

class FakeChecker implements SpamChecker
{
    public static Verdict $verdict = Verdict::Ham;

    /** @var list<array{0: Comment, 1: Request, 2: bool}> */
    public static array $seen = [];

    public function check(Comment $comment, Request $request): Verdict
    {
        self::$seen[] = [$comment, $request, $comment->exists];

        return self::$verdict;
    }
}
