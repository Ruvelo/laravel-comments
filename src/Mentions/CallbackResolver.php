<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Mentions;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Ruvelo\Comments\Contracts\MentionResolver;
use Ruvelo\Comments\Contracts\SearchesMentions;

/**
 * A resolver made of closures, from Comments::resolveMentionsUsing().
 *
 * @internal
 */
final class CallbackResolver implements MentionResolver, SearchesMentions
{
    /**
     * @param  Closure(list<string>): iterable<array-key, Model>  $resolve
     * @param  (Closure(Model): ?string)|null  $url
     * @param  (Closure(string, int): iterable<array-key, Model>)|null  $search
     * @param  (Closure(Model): ?string)|null  $handle
     */
    public function __construct(
        private readonly Closure $resolve,
        private readonly ?Closure $url = null,
        private readonly ?Closure $search = null,
        private readonly ?Closure $handle = null,
    ) {}

    public function resolve(array $handles): array
    {
        if ($handles === []) {
            return [];
        }

        $people = [];
        foreach (($this->resolve)($handles) as $key => $person) {
            if (! $person instanceof Model) {
                continue;
            }
            $handle = is_string($key) ? $key : $this->handle($person);
            if ($handle !== null) {
                $people[strtolower($handle)] = $person;
            }
        }

        return $people;
    }

    public function url(Model $person): ?string
    {
        if ($this->url !== null) {
            return ($this->url)($person);
        }

        return ColumnResolver::fromPattern(config('comments.mentions.url'), $person, $this->handle($person));
    }

    public function search(string $prefix, int $limit): array
    {
        if ($this->search === null) {
            return [];
        }

        $people = [];
        foreach (($this->search)($prefix, $limit) as $person) {
            if ($person instanceof Model && count($people) < $limit) {
                $people[] = $person;
            }
        }

        return $people;
    }

    public function handle(Model $person): ?string
    {
        if ($this->handle !== null) {
            return ($this->handle)($person);
        }

        $handle = $person->getAttribute((string) config('comments.mentions.column', 'username'));

        return is_string($handle) && $handle !== '' ? $handle : null;
    }
}
