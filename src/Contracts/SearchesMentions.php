<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A MentionResolver that can also suggest people while someone types
 * `@ad…`, for the comment form's autocomplete. Optional: without it the
 * autocomplete endpoint returns nobody.
 */
interface SearchesMentions
{
    /**
     * People whose handle starts with $prefix (without the "@"), best
     * matches first, at most $limit of them.
     *
     * @return list<Model>
     */
    public function search(string $prefix, int $limit): array;

    /**
     * The handle that mentions this person, without the "@".
     */
    public function handle(Model $person): ?string;
}
