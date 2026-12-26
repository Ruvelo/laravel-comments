<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1.3: MySQL and MariaDB's usual collations (utf8mb4_unicode_ci and the
 * like) treat most emoji as equal, so 👍 after 🎉 counted as the same
 * reaction and was taken back. Compare the emoji column byte for byte.
 * Other databases already do; this changes nothing there.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = config('comments.table_prefix', 'ruvelo_').'comment_reactions';

        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            $table->string('emoji', 32)->charset('utf8mb4')->collation('utf8mb4_bin')->change();
        });
    }
};
