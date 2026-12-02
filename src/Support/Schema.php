<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Support;

use Illuminate\Support\Facades\Schema as LaravelSchema;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Models\Mention;

/**
 * Whether the 1.2 migration (status column, mentions table) has run. Apps
 * that publish migrations and haven't published the new one keep working
 * as before: no spam status, no stored mentions. Checked once per process.
 *
 * @internal
 */
final class Schema
{
    private static ?bool $hasStatus = null;

    private static ?bool $hasMentions = null;

    public static function hasStatus(): bool
    {
        return self::$hasStatus ??= LaravelSchema::hasColumn((new Comment)->getTable(), 'status');
    }

    public static function hasMentions(): bool
    {
        return self::$hasMentions ??= LaravelSchema::hasTable((new Mention)->getTable());
    }

    /**
     * Forget what was checked, e.g. after running migrations.
     */
    public static function flush(): void
    {
        self::$hasStatus = null;
        self::$hasMentions = null;
    }
}
