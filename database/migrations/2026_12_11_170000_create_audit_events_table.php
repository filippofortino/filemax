<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The audit log, written through spatie/laravel-activitylog. Who did what is copied into each row, so an event
        // still reads right after the person leaves or the transfer, Drop or Secret it was about is gone.
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('log_name', 32);
            $table->string('event', 64);
            $table->text('description');
            $table->string('subject_type')->nullable();
            $table->string('subject_id', 36)->nullable();
            $table->string('subject_label')->nullable();
            // No foreign key: its check would lock the owner's row from inside other locks (a Drop, a transfer) and can
            // deadlock with code that locks the user first. An id left by a deleted account matches no one.
            $table->uuid('owner_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->string('causer_id', 36)->nullable();
            $table->string('actor_type', 16);
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('actor_role', 16)->nullable();
            $table->string('via', 16);
            $table->unsignedBigInteger('token_id')->nullable();
            $table->string('token_name')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('device')->nullable();
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['causer_type', 'causer_id', 'created_at']);
            $table->index(['owner_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
