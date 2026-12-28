<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\ViewException;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Http\Resources\CommentResource;
use Ruvelo\Comments\Models\Comment;
use Symfony\Component\HttpFoundation\Response;

/**
 * The moderation queue, for people who pass the comments-moderate gate:
 * approve, mark as spam, or reject (delete) comments.
 */
class ModerationController extends Controller
{
    public const STATUSES = ['pending' => 'Waiting', 'spam' => 'Spam', 'approved' => 'Approved', 'deleted' => 'Deleted'];

    public function index(Request $request, string $status = 'pending'): Response
    {
        Comments::authorize('comments-moderate', $request->user());

        $query = fn () => Comment::query();
        $counts = [
            'pending' => $query()->pending()->count(),
            'spam' => $query()->spam()->count(),
            'approved' => $query()->approved()->count(),
            'deleted' => Comment::onlyTrashed()->count(),
        ];

        $comments = match ($status) {
            'approved' => $query()->approved()->latest('id'),
            'spam' => $query()->spam()->latest('id'),
            'deleted' => Comment::onlyTrashed()->latest('deleted_at'),
            default => $query()->pending()->oldest('id'),
        };

        $comments = $comments->with(['author', 'commentable', 'parent.author'])
            ->paginate((int) config('comments.per_page', 20))
            ->withQueryString();

        if ($request->expectsJson()) {
            return CommentResource::collection($comments)
                ->additional(['meta' => ['counts' => $counts]])
                ->response();
        }

        $data = ['status' => $status, 'statuses' => self::STATUSES, 'counts' => $counts, 'comments' => $comments];

        self::keepPublishedViewWorking();

        if (! config('comments.layout.view') && ! is_string(config('comments.layout'))) {
            return response()->view('comments::moderation', $data);
        }

        // Inside your layout, a layout that fails to render shows the page on
        // its own instead, so the queue still opens. The failure is reported.
        try {
            return response(view('comments::moderation', $data)->render());
        } catch (ViewException $e) {
            report($e);
            config(['comments.layout' => null]);

            return response()->view('comments::moderation', $data);
        }
    }

    public function approve(Request $request, string $commentId): JsonResponse|RedirectResponse
    {
        Comments::authorize('comments-moderate', $request->user());

        $comment = Comments::approve(Comment::query()->findOrFail($commentId));

        if ($request->expectsJson()) {
            return (new CommentResource($comment->load(['author', 'commentable'])))->response();
        }

        return back()->with('comments.status', __('comments::comments.messages.approved'));
    }

    public function spam(Request $request, string $commentId): JsonResponse|RedirectResponse
    {
        Comments::authorize('comments-moderate', $request->user());

        $user = $request->user();
        $comment = Comments::markAsSpam(Comment::query()->findOrFail($commentId), $user instanceof Model ? $user : null);

        if ($request->expectsJson()) {
            return (new CommentResource($comment->load(['author', 'commentable'])))->response();
        }

        return back()->with('comments.status', __('comments::comments.messages.marked_spam'));
    }

    public function reject(Request $request, string $commentId): JsonResponse|RedirectResponse
    {
        Comments::authorize('comments-moderate', $request->user());

        $user = $request->user();
        $comment = Comment::query()->findOrFail($commentId);
        Comments::reject($comment, $user instanceof Model ? $user : null);

        if ($request->expectsJson()) {
            return (new CommentResource($comment->load(['author', 'commentable'])))->response();
        }

        return back()->with('comments.status', __('comments::comments.messages.rejected'));
    }

    /**
     * A moderation view published before `layout` became an array reads
     * config('comments.layout') as a view name. For such a view, hand it
     * that shape again, so it keeps working after an update.
     */
    private static function keepPublishedViewWorking(): void
    {
        $layout = config('comments.layout');
        $published = resource_path('views/vendor/comments/moderation.blade.php');

        if (is_array($layout) && is_file($published)
            && str_contains((string) file_get_contents($published), "config('comments.layout')")) {
            config(['comments.layout' => $layout['view'] ?? null, 'comments.layout_section' => $layout['section'] ?? 'content']);
        }
    }
}
