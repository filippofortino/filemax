<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A browser sign-in the user approved, waiting for the CLI to swap its one-time code for tokens.
        Schema::create('cli_authorizations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            $table->string('code_challenge', 43);
            $table->string('name', 100);
            $table->json('organization_ids');
            $table->json('abilities');
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cli_authorizations');
    }
};
