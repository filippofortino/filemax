<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Length of video and audio, and the levels audio tiles draw. Existing files get them from filemax:regenerate-media-previews. */
    public function up(): void
    {
        Schema::table('transfer_files', function (Blueprint $table): void {
            $table->float('duration')->nullable();
            $table->json('waveform')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transfer_files', function (Blueprint $table): void {
            $table->dropColumn(['duration', 'waveform']);
        });
    }
};
