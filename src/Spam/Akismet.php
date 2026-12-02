<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Spam;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Ruvelo\Comments\Contracts\SpamChecker;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Support\Commentables;

/**
 * Asks Akismet's comment-check API about each new comment. On when
 * comments.spam.akismet.enabled is true and a key is set.
 *
 * Akismet answers "true" (spam), "false" (ham), or "true" with an
 * `X-akismet-pro-tip: discard` header for blatant spam, which is dropped
 * without storing it. If Akismet can't be reached or rejects the key, the
 * comment goes through as usual and a warning is logged: an outage at
 * Akismet never stops people commenting.
 *
 * @see https://akismet.com/developers/detailed-docs/comment-check/
 */
class Akismet implements SpamChecker
{
    public const ENDPOINT = 'https://rest.akismet.com/1.1/comment-check';

    public static function configured(): bool
    {
        return (bool) config('comments.spam.akismet.enabled', false)
            && filled(config('comments.spam.akismet.key'));
    }

    public function check(Comment $comment, Request $request): Verdict
    {
        try {
            $response = Http::asForm()
                ->timeout((int) config('comments.spam.akismet.timeout', 5))
                ->withUserAgent('ruvelo/laravel-comments | Akismet/1.1')
                ->post(self::ENDPOINT, $this->payload($comment, $request));
        } catch (ConnectionException $e) {
            Log::warning('Akismet could not be reached; the comment was let through.', ['error' => $e->getMessage()]);

            return Verdict::Ham;
        }

        $body = trim($response->body());

        if (! $response->successful() || ! in_array($body, ['true', 'false'], true)) {
            Log::warning('Akismet did not give a verdict; the comment was let through.', [
                'status' => $response->status(),
                'body' => mb_substr($body, 0, 200),
                'debug' => $response->header('X-akismet-debug-help'),
            ]);

            return Verdict::Ham;
        }

        if ($body === 'false') {
            return Verdict::Ham;
        }

        return strtolower($response->header('X-akismet-pro-tip')) === 'discard' ? Verdict::Discard : Verdict::Spam;
    }

    /**
     * @return array<string, string>
     */
    public function payload(Comment $comment, Request $request): array
    {
        $author = $comment->author;
        $email = $author?->getAttribute('email');
        $permalink = Commentables::call($comment->commentable, 'commentUrl');

        return array_filter([
            'api_key' => (string) config('comments.spam.akismet.key'),
            'blog' => (string) (config('comments.spam.akismet.site') ?? config('app.url')),
            'user_ip' => (string) $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'referrer' => (string) $request->headers->get('referer'),
            'permalink' => is_string($permalink) ? $permalink : '',
            'comment_type' => $comment->parent_id === null ? 'comment' : 'reply',
            'comment_author' => Comment::nameOf($author),
            'comment_author_email' => is_string($email) ? $email : '',
            'comment_content' => $comment->body,
            'comment_date_gmt' => Carbon::now('UTC')->toIso8601String(),
            'blog_lang' => str_replace('_', '-', (string) config('app.locale', 'en')),
            'blog_charset' => 'UTF-8',
            'is_test' => config('comments.spam.akismet.test', false) ? '1' : '',
        ], fn (string $value): bool => $value !== '');
    }
}
