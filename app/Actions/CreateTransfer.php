<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\User;
use App\Services\TransferStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final readonly class CreateTransfer
{
    public function __construct(private TransferStorage $storage) {}

    /**
     * A draft in the user's current organization, waiting for its files to upload.
     *
     * @param  array{title?: ?string, message?: ?string, visibility: string, expires_in_days: int, files: list<array{name: string, size: int, type?: ?string, folder?: ?string}>}  $data
     */
    public function handle(User $user, array $data, ?string $password): Transfer
    {
        $passwordHash = $password !== null ? Hash::make($password) : null;

        return DB::transaction(function () use ($user, $data, $passwordHash): Transfer {
            $transfer = Transfer::query()->create([
                'user_id' => $user->id,
                'organization_id' => $user->currentOrganization()->id,
                'title' => $data['title'] ?? null,
                'message' => $data['message'] ?? null,
                'visibility' => $data['visibility'],
                'password_hash' => $passwordHash,
                'expires_in_days' => $data['expires_in_days'],
            ]);
            foreach ($data['files'] as $position => $file) {
                $transfer->files()->create([
                    'original_name' => $file['name'],
                    'folder' => TransferFile::normaliseFolder($file['folder'] ?? null),
                    'path' => 'transfers/'.$transfer->id.'/'.Str::uuid(),
                    'size' => $file['size'],
                    'position' => $position,
                    'part_size' => $this->storage->partSize((int) $file['size']),
                ]);
            }

            return $transfer->load(['files', 'organization']);
        });
    }
}
