<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TransferFile;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TransferFile */
#[SchemaName('TransferFile')]
final class TransferFileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'original_name' => $this->original_name, 'folder' => $this->folder, 'size' => $this->size, 'mime_type' => $this->mime_type, 'status' => $this->status, 'position' => $this->position, 'download_count' => $this->download_count, 'preview_count' => $this->preview_count, 'part_size' => $this->part_size];
    }
}
