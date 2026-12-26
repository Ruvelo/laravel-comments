<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Ruvelo\Comments\Contracts\CommentAuthor;
use Ruvelo\Comments\Database\Factories\CommentFactory;
use Ruvelo\Comments\Support\Schema;

/**
 * One comment. Write through Ruvelo\Comments\Comments, which keeps the
 * rendered HTML, threading, moderation and events in step.
 *
 * @property int $id
 * @property string $commentable_type
 * @property int|string $commentable_id
 * @property string $author_type
 * @property int|string $author_id
 * @property int|null $parent_id
 * @property int|null $root_id
 * @property int $depth
 * @property string $body
 * @property string $html
 * @property Carbon|null $edited_at
 * @property Carbon|null $approved_at
 * @property string|null $status pending, approved or spam; null on rows from before 1.2 (go by approved_at)
 * @property string|null $status_reason Why a comment was held, e.g. "Akismet" or "Too many links"
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Model|null $author
 * @property-read Model|null $commentable
 * @property-read Collection<int, Comment> $replies
 * @property-read Collection<int, Reaction> $reactions
 * @property-read Collection<int, Mention> $mentions
 */
class Comment extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const SPAM = 'spam';

    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    use Prunable;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = ['depth' => 0, 'html' => ''];

    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'parent_id' => 'integer',
            'root_id' => 'integer',
            'edited_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The foreign key cascades too; this covers connections without
        // foreign key checks (SQLite unless they're turned on).
        static::forceDeleted(function (Comment $comment): void {
            if (Schema::hasMentions()) {
                Mention::query()->where('comment_id', $comment->id)->delete();
            }

            Reaction::query()->where('comment_id', $comment->id)->delete();
        });
    }

    /**
     * Spam and rejected (deleted) comments untouched for
     * `comments.prune.after_days`, when `model:prune` runs. Comments that
     * have replies are kept, so threads stay whole. Nothing while the
     * setting is null (the default).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $days = config('comments.prune.after_days');

        if (! is_numeric($days) || (int) $days < 1) {
            return self::query()->whereRaw('1 = 0');
        }

        $table = $this->getTable();

        return self::query()
            ->withTrashed()
            ->where(fn (Builder $query) => Schema::hasStatus()
                ? $query->where('status', self::SPAM)->orWhereNotNull('deleted_at')
                : $query->whereNotNull('deleted_at'))
            ->where('updated_at', '<', Carbon::now()->subDays((int) $days))
            ->whereNotExists(fn ($replies) => $replies->from($table, 'replies')->whereColumn('replies.parent_id', $table.'.id'));
    }

    protected static function newFactory(): CommentFactory
    {
        return CommentFactory::new();
    }

    public function getTable(): string
    {
        return config('comments.table_prefix', 'ruvelo_').'comments';
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Comment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    /**
     * Direct replies. When a thread is loaded for display, this holds only
     * the replies the viewer may see, oldest first.
     *
     * @return HasMany<Comment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->oldest('id');
    }

    /**
     * @return HasMany<Reaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class)->oldest('id');
    }

    /**
     * The people this comment @mentions.
     *
     * @return HasMany<Mention, $this>
     */
    public function mentions(): HasMany
    {
        return $this->hasMany(Mention::class)->oldest('id');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->whereNotNull('approved_at');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('approved_at'));

        if (! Schema::hasStatus()) {
            return;
        }

        $query->where(fn (Builder $status) => $status
            ->whereNull($query->qualifyColumn('status'))
            ->orWhere($query->qualifyColumn('status'), '!=', self::SPAM));
    }

    /**
     * Comments held as spam, by a spam checker or a moderator.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSpam(Builder $query): void
    {
        if (! Schema::hasStatus()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereNull($query->qualifyColumn('approved_at'))->where($query->qualifyColumn('status'), self::SPAM);
    }

    /**
     * Comments that mention this person.
     *
     * @param  Builder<static>  $query
     */
    public function scopeMentioning(Builder $query, Model $person): void
    {
        $query->whereHas('mentions', fn (Builder $mentions) => $mentions
            ->where('mentioned_type', $person->getMorphClass())
            ->where('mentioned_id', $person->getKey()));
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeOn(Builder $query, Model $commentable): void
    {
        $query->where('commentable_type', $commentable->getMorphClass())
            ->where('commentable_id', $commentable->getKey());
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeBy(Builder $query, Model $author): void
    {
        $query->where('author_type', $author->getMorphClass())
            ->where('author_id', $author->getKey());
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /**
     * Waiting for a moderator. Spam is held too, but isn't pending.
     */
    public function isPending(): bool
    {
        return $this->approved_at === null && ! $this->isSpam();
    }

    public function isSpam(): bool
    {
        return $this->approved_at === null && $this->status === self::SPAM;
    }

    /**
     * Not published: pending or spam.
     */
    public function isHeld(): bool
    {
        return $this->approved_at === null;
    }

    /**
     * pending, approved or spam, also for rows from before the status column.
     */
    public function moderationStatus(): string
    {
        return match (true) {
            $this->approved_at !== null => self::APPROVED,
            $this->status === self::SPAM => self::SPAM,
            default => self::PENDING,
        };
    }

    public function isEdited(): bool
    {
        return $this->edited_at !== null;
    }

    public function isDeleted(): bool
    {
        return $this->trashed();
    }

    public function isReply(): bool
    {
        return $this->parent_id !== null;
    }

    public function isAuthoredBy(?Model $person): bool
    {
        return $person !== null
            && $this->author_type === $person->getMorphClass()
            && (string) $this->author_id === (string) $person->getKey();
    }

    public function authorName(): string
    {
        return self::nameOf($this->author);
    }

    public function authorAvatarUrl(): ?string
    {
        return $this->author instanceof CommentAuthor ? $this->author->commentAuthorAvatarUrl() : null;
    }

    public function authorInitials(): string
    {
        return self::initialsOf($this->authorName());
    }

    /**
     * How a person is shown: their CommentAuthor name, else their name
     * attribute.
     */
    public static function nameOf(?Model $person): string
    {
        if ($person === null) {
            return __('comments::comments.comment.deleted_user');
        }

        if ($person instanceof CommentAuthor) {
            return $person->commentAuthorName();
        }

        $name = $person->getAttribute(config('comments.author_name_attribute', 'name'));

        return is_scalar($name) && (string) $name !== '' ? (string) $name : __('comments::comments.comment.someone');
    }

    public static function initialsOf(string $name): string
    {
        $words = preg_split('/[\s._-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return mb_strtoupper(implode('', array_map(
            fn (string $word): string => mb_substr($word, 0, 1),
            array_slice($words, 0, 2),
        )));
    }

    /**
     * The body as plain text, shortened: for notifications and listings.
     */
    public function excerpt(int $length = 140): string
    {
        $text = html_entity_decode(strip_tags($this->html), ENT_QUOTES | ENT_HTML5);

        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', $text)), $length);
    }

    /**
     * Reactions grouped by emoji, in the configured order.
     *
     * @return list<array{emoji: string, count: int, reacted: bool, names: list<string>}>
     */
    public function reactionSummary(?Model $viewer = null): array
    {
        $summary = [];

        foreach ($this->reactions->groupBy('emoji') as $emoji => $reactions) {
            $summary[(string) $emoji] = [
                'emoji' => (string) $emoji,
                'count' => $reactions->count(),
                'reacted' => $viewer !== null && $reactions->contains(fn (Reaction $reaction): bool => $reaction->isBy($viewer)),
                'names' => array_values($reactions->map(fn (Reaction $reaction): string => self::nameOf($reaction->reactor))->all()),
            ];
        }

        $order = array_flip(array_values(config('comments.reactions', [])));
        uksort($summary, fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return array_values($summary);
    }

    /**
     * The anchor this comment has on its page.
     */
    public function anchor(): string
    {
        return 'comment-'.$this->id;
    }
}
