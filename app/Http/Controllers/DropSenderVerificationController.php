<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Drop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Checks the code that confirms a sender's email on a Drop link before they may send files. */
final class DropSenderVerificationController
{
    private const int MAX_TRIES = 5;

    private const int LOCK_SECONDS = 900;

    public function store(Request $request, Drop $drop): JsonResponse
    {
        abort_unless($drop->personal, 404);
        $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $code = $request->string('code')->toString();

        $email = $request->session()->get('drop_sender_pending.'.$drop->id);
        $hash = is_string($email) ? Cache::get($drop->senderCodeKey($email)) : null;
        if (! is_string($email) || ! is_string($hash)) {
            return response()->json(['message' => __('This code has expired. Request a new one.'), 'reason' => 'expired'], 422);
        }

        $tries = 'drop-code-tries:'.$drop->id.':'.hash('sha256', $email);
        // Count the try before the slow hash check, so parallel requests can't exceed the limit.
        $attempts = RateLimiter::hit($tries, self::LOCK_SECONDS);
        if ($attempts > self::MAX_TRIES) {
            return response()->json(['message' => __('Too many wrong codes. Try again in a few minutes.'), 'reason' => 'too_many_tries'], 429);
        }
        if (! Hash::check($code, $hash)) {
            return response()->json(['message' => __('That code isn’t right.'), 'reason' => 'wrong', 'tries_left' => self::MAX_TRIES - $attempts], 422);
        }

        Cache::forget($drop->senderCodeKey($email));
        RateLimiter::clear($tries);
        $request->session()->forget('drop_sender_pending.'.$drop->id);
        $request->session()->put('drop_senders.'.$drop->id, $email);

        return response()->json(['verified' => true]);
    }
}
