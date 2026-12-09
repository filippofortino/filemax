<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The bytes of a finished zip, for storage usage. Existing zips get theirs from filemax:backfill-archive-sizes. */
    public function up(): void
    {
        foreach (['transfers', 'transfer_archives'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('archive_size')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['transfers', 'transfer_archives'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('archive_size');
            });
        }
    }
};
