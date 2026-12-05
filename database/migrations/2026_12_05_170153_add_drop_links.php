<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drops', function (Blueprint $table): void {
            $table->timestamp('closes_at')->nullable()->change();
            $table->boolean('personal')->default(false);
            $table->string('handle', 30)->nullable()->unique();
            $table->timestamp('paused_at')->nullable();
            $table->boolean('require_email_code')->default(true);
            $table->unsignedSmallInteger('daily_limit')->nullable();
            $table->unsignedTinyInteger('sender_daily_limit')->nullable();
            $table->boolean('notify_each_upload')->default(false);
        });

        Schema::table('transfers', function (Blueprint $table): void {
            $table->string('sender_email', 254)->nullable();
        });

        Schema::create('drop_handle_holds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('handle', 30)->unique();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('drop_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('drop_blocked_senders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('drop_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254);
            $table->timestamps();
            $table->unique(['drop_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drop_blocked_senders');
        Schema::dropIfExists('drop_handle_holds');

        Schema::table('transfers', function (Blueprint $table): void {
            $table->dropColumn('sender_email');
        });

        Schema::table('drops', function (Blueprint $table): void {
            $table->dropUnique(['handle']);
        });

        Schema::table('drops', function (Blueprint $table): void {
            $table->dropColumn(['personal', 'handle', 'paused_at', 'require_email_code', 'daily_limit', 'sender_daily_limit', 'notify_each_upload']);
        });
    }
};
