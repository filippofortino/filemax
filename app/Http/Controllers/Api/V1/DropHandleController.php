<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CheckDropHandle;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Drops', weight: 4)]
final class DropHandleController
{
    /**
     * Check a Drop link handle.
     *
     * Whether you can use a handle for your Drop link. `current` means it's yours already.
     * Suggests up to two free handles when it's taken or reserved.
     *
     * @response array{data: array{status: 'invalid'|'reserved'|'taken'|'current'|'available', message: string, suggestions: list<string>}}
     */
    public function __invoke(Request $request, CheckDropHandle $check): JsonResponse
    {
        $user = $request->user() ?? abort(403);
        $request->validate(['handle' => ['required', 'string', 'max:30']]);
        $handle = $request->string('handle')->value();
        $status = $check->handle($handle, $user);

        return response()->json(['data' => [
            'status' => $status,
            'message' => CheckDropHandle::message($status, $handle),
            'suggestions' => in_array($status, ['taken', 'reserved'], true) ? $check->suggestions($handle, $user) : [],
        ]]);
    }
}
