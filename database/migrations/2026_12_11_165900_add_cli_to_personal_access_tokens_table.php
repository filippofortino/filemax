<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tokens the CLI got through a browser sign-in, so the audit log can say "via CLI" rather than "via API".
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->boolean('cli')->default(false)->after('abilities');
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('cli');
        });
    }
};
