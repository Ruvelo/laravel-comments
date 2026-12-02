<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Mentions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Contracts\MentionResolver;
use Ruvelo\Comments\Contracts\SearchesMentions;

/**
 * Matches `@handle` against one column of your user model
 * (comments.mentions.column, `username` by default), ignoring case. Links
 * to comments.mentions.route when it's set, else to the
 * comments.mentions.url pattern ({id}, {handle}).
 */
class ColumnResolver implements MentionResolver, SearchesMentions
{
    public function resolve(array $handles): array
    {
        if ($handles === []) {
            return [];
        }

        $column = $this->column();

        // whereLike() ignores case on every database; "_" is a wildcard in
        // LIKE, so the exact match is checked again below.
        $people = [];
        $this->query()
            ->where(function ($query) use ($column, $handles): void {
                foreach ($handles as $handle) {
                    $query->orWhereLike($column, $handle);
                }
            })
            ->limit(50)
            ->get()
            ->each(function (Model $person) use ($handles, &$people): void {
                $handle = $this->handle($person);
                if ($handle !== null && in_array(strtolower($handle), $handles, true)) {
                    $people[strtolower($handle)] = $person;
                }
            });

        return $people;
    }

    public function url(Model $person): ?string
    {
        $route = config('comments.mentions.route');

        if (is_string($route) && Route::has($route)) {
            return route($route, $person);
        }

        return self::fromPattern(config('comments.mentions.url'), $person, $this->handle($person));
    }

    public function search(string $prefix, int $limit): array
    {
        $column = $this->column();
        $prefix = strtolower($prefix);

        // Handles never contain "%", and a "_" wildcard only widens the
        // match: the prefix is checked again below, on every database.
        return array_values(array_slice(array_filter(
            $this->query()
                ->whereLike($column, $prefix.'%')
                ->orderBy($column)
                ->limit($limit * 2)
                ->get()
                ->all(),
            fn (Model $person): bool => str_starts_with(strtolower((string) $this->handle($person)), $prefix),
        ), 0, $limit));
    }

    public function handle(Model $person): ?string
    {
        $handle = $person->getAttribute($this->column());

        return is_string($handle) && $handle !== '' ? $handle : null;
    }

    /**
     * Fill a URL pattern like '/people/{handle}' or '/u/{id}'.
     */
    public static function fromPattern(mixed $pattern, Model $person, ?string $handle): ?string
    {
        if (! is_string($pattern) || $pattern === '') {
            return null;
        }

        if (str_contains($pattern, '{handle}') && $handle === null) {
            return null;
        }

        return strtr($pattern, [
            '{id}' => rawurlencode((string) $person->getKey()),
            '{handle}' => rawurlencode((string) $handle),
        ]);
    }

    protected function column(): string
    {
        return (string) config('comments.mentions.column', 'username');
    }

    /**
     * @return Builder<Model>
     */
    protected function query(): Builder
    {
        $class = config('comments.mentions.model') ?? Comments::userModel();

        /** @var Model $model */
        $model = new $class;

        return $model->newQuery();
    }
}
