<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Console;

use Illuminate\Console\Command;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Support\Commentables;

/**
 * The moderation queue from the terminal:
 *
 *     php artisan comments:moderate                  # list what's waiting
 *     php artisan comments:moderate --status=spam    # list held spam
 *     php artisan comments:moderate --approve=12 --approve=14
 *     php artisan comments:moderate --spam=15 --reject=16
 */
class ModerateCommand extends Command
{
    protected $signature = 'comments:moderate
        {--status=pending : What to list: pending, spam, approved or deleted}
        {--limit=20 : How many to list}
        {--approve=* : Approve (publish) these comment ids}
        {--spam=* : Hold these comment ids as spam}
        {--reject=* : Reject (delete) these comment ids}';

    protected $description = 'List the comment moderation queue, or approve, mark as spam and reject comments';

    public function handle(): int
    {
        $actions = [
            'approve' => $this->ids('approve'),
            'spam' => $this->ids('spam'),
            'reject' => $this->ids('reject'),
        ];

        if (array_merge(...array_values($actions)) === []) {
            return $this->list();
        }

        $failed = false;
        foreach ($actions as $action => $ids) {
            foreach ($ids as $id) {
                $comment = Comment::query()->find($id);

                if ($comment === null) {
                    $this->components->error("Comment {$id} doesn’t exist (or is already deleted).");
                    $failed = true;

                    continue;
                }

                match ($action) {
                    'approve' => Comments::approve($comment),
                    'spam' => Comments::markAsSpam($comment, reason: 'Marked from the console'),
                    'reject' => Comments::reject($comment),
                };

                $this->components->info(match ($action) {
                    'approve' => "Approved comment {$id}.",
                    'spam' => "Marked comment {$id} as spam.",
                    'reject' => "Rejected comment {$id}.",
                });
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function list(): int
    {
        $status = (string) $this->option('status');

        $query = match ($status) {
            'pending' => Comment::query()->pending()->oldest('id'),
            'spam' => Comment::query()->spam()->latest('id'),
            'approved' => Comment::query()->approved()->latest('id'),
            'deleted' => Comment::onlyTrashed()->latest('deleted_at'),
            default => null,
        };

        if ($query === null) {
            $this->components->error('--status must be pending, spam, approved or deleted.');

            return self::INVALID;
        }

        $total = (clone $query)->count();
        $comments = $query->with(['author', 'commentable'])->limit(max(1, (int) $this->option('limit')))->get();

        if ($comments->isEmpty()) {
            $this->components->info($status === 'pending' ? 'Nothing is waiting for approval.' : "No {$status} comments.");

            return self::SUCCESS;
        }

        $this->table(['ID', 'Author', 'On', 'Posted', $status === 'spam' ? 'Why' : 'Status', 'Comment'], $comments->map(function (Comment $comment) use ($status): array {
            $title = Commentables::call($comment->commentable, 'commentTitle');

            return [
                $comment->id,
                $comment->authorName(),
                is_string($title) ? $title : class_basename($comment->commentable_type).' #'.$comment->commentable_id,
                $comment->created_at->diffForHumans(),
                $status === 'spam' ? ($comment->status_reason ?? 'Spam') : ($comment->trashed() ? 'deleted' : $comment->moderationStatus()),
                $comment->excerpt(60),
            ];
        })->all());

        if ($total > $comments->count()) {
            $this->line("  Showing {$comments->count()} of {$total}.");
        }

        if (in_array($status, ['pending', 'spam'], true)) {
            $this->line('  Approve with --approve=ID, hold as spam with --spam=ID, reject with --reject=ID.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function ids(string $option): array
    {
        $ids = [];
        foreach ((array) $this->option($option) as $value) {
            foreach (explode(',', (string) $value) as $id) {
                if (ctype_digit(trim($id))) {
                    $ids[] = (int) trim($id);
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
