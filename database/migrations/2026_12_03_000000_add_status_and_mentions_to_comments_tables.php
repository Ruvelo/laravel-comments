<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1.2: a moderation status for comments (pending, approved, spam) and a
 * table of who each comment mentions. Additive only: existing rows keep
 * working with a null status, which means "go by approved_at".
 */
return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('comments.table_prefix', 'ruvelo_');

        if (! Schema::hasColumn($prefix.'comments', 'status')) {
            Schema::table($prefix.'comments', function (Blueprint $table) use ($prefix) {
                $table->string('status', 16)->nullable()->index($prefix.'comments_status_index');
                $table->string('status_reason', 191)->nullable();
            });
        }

        if (! Schema::hasTable($prefix.'comment_mentions')) {
            Schema::create($prefix.'comment_mentions', function (Blueprint $table) use ($prefix) {
                $table->id();
                $table->foreignId('comment_id')->constrained($prefix.'comments')->cascadeOnDelete();
                $table->morphs('mentioned');
                $table->timestamp('created_at')->nullable();
                $table->unique(['comment_id', 'mentioned_type', 'mentioned_id'], $prefix.'comment_mentions_unique');
            });
        }
    }

    public function down(): void
    {
        $prefix = config('comments.table_prefix', 'ruvelo_');

        Schema::dropIfExists($prefix.'comment_mentions');

        if (Schema::hasColumn($prefix.'comments', 'status')) {
            Schema::table($prefix.'comments', function (Blueprint $table) use ($prefix) {
                $table->dropIndex($prefix.'comments_status_index');
                $table->dropColumn(['status', 'status_reason']);
            });
        }
    }
};
