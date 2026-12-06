<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Drop;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Drop */
#[SchemaName('DropLink')]
final class DropLinkResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Received is per organization, so a link moved to another one shows only what arrived there.
        $recent = $this->submissions()->whereBelongsTo($this->organization)->where('status', 'ready')->whereNull('revoked_at')
            ->where('created_at', '>=', now()->subDays(7))->withSum('files', 'size')->get();
        $latest = $this->submissions()->whereBelongsTo($this->organization)->where('status', 'ready')->whereNull('revoked_at')->latest('received_at')->first();

        return [
            'handle' => $this->handle,
            'url' => $this->linkUrl(),
            'title' => $this->title,
            'instructions' => $this->instructions,
            'organization' => ['id' => $this->organization->id, 'name' => $this->organization->name],
            'paused_at' => $this->paused_at?->toIso8601String(),
            'keep_days' => $this->keep_days,
            'max_file_size' => $this->max_file_size,
            'max_submission_size' => $this->max_submission_size,
            'file_types' => $this->file_types ?? [],
            'extensions' => $this->extensions ?? [],
            'require_email_code' => $this->require_email_code,
            'daily_limit' => $this->daily_limit,
            'sender_daily_limit' => $this->sender_daily_limit,
            'notify_each_upload' => $this->notify_each_upload,
            'today' => $this->submissionsToday(),
            'last_7_days' => ['count' => $recent->count(), 'size' => $recent->sum(fn (Transfer $transfer): int => (int) $transfer->files_sum_size)],
            'latest' => $latest instanceof Transfer ? [
                'id' => $latest->id,
                'sender_name' => $latest->sender_name,
                'sender_email' => $latest->sender_email,
                'received_at' => ($latest->received_at ?? $latest->created_at)->toIso8601String(),
            ] : null,
            'blocked' => $this->blockedSenders()->latest()->get()->map(fn ($sender): array => [
                'id' => $sender->id,
                'email' => $sender->email,
                'created_at' => $sender->created_at->toIso8601String(),
            ])->all(),
        ];
    }
}
