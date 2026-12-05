<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CheckDropHandle;
use App\Http\Requests\DropLinkRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DropHandleController
{
    public function __invoke(Request $request, CheckDropHandle $check): JsonResponse
    {
        $user = $request->user() ?? abort(403);
        $request->validate(['handle' => ['required', 'string', 'max:30']]);
        $handle = $request->string('handle')->value();
        $status = $check->handle($handle, $user);

        return response()->json([
            'status' => $status,
            'message' => DropLinkRequest::handleMessage($status, $handle),
            'suggestions' => in_array($status, ['taken', 'reserved'], true) ? $check->suggestions($handle, $user) : [],
        ]);
    }
}
