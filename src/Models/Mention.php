<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One person a comment @mentions. Kept in step with the comment's text by
 * Comments::post() and Comments::update().
 *
 * @property int $id
 * @property int $comment_id
 * @property string $mentioned_type
 * @property int|string $mentioned_id
 * @property Carbon|null $created_at
 * @property-read Model|null $mentioned
 * @property-read Comment $comment
 */
class Mention extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function getTable(): string
    {
        return config('comments.table_prefix', 'ruvelo_').'comment_mentions';
    }

    /**
     * @return BelongsTo<Comment, $this>
     */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class)->withTrashed();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function mentioned(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOf(Model $person): bool
    {
        return $this->mentioned_type === $person->getMorphClass()
            && (string) $this->mentioned_id === (string) $person->getKey();
    }
}
