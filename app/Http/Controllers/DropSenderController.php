<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Drop;
use App\Notifications\DropSenderCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Confirms a sender's email on a Drop link before they may send files. */
final class DropSenderController
{
    private const int CODE_TTL = 600;

    private const int MAX_TRIES = 5;

    private const int LOCK_SECONDS = 900;

    public function store(Request $request, Drop $drop): JsonResponse
    {
        abort_unless($drop->personal, 404);
        $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']]);
        $email = Str::lower($request->string('email')->trim()->toString());

        $accepting = $drop->require_email_code && $drop->isOpen();
        if ($accepting && $drop->sender_daily_limit !== null && $drop->submissionsTodayFrom($email) >= $drop->sender_daily_limit) {
            return response()->json(['message' => 'You’ve already sent files from this email as many times as today allows. You can send more tomorrow.', 'reason' => 'sender_limit'], 429);
        }

        $deliverable = $accepting && ! $drop->blockedSenders()->where('email', $email)->exists();

        // A blocked, paused or code-off link does everything a normal request does except send, so verify can't tell them apart.
        $code = mb_str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->codeKey($drop, $email), Hash::make($code), self::CODE_TTL);
        $request->session()->put('drop_sender_pending.'.$drop->id, $email);
        if ($deliverable) {
            // After the response, not queued: a queued job would keep the plaintext code in the jobs table.
            dispatch(fn () => Notification::route('mail', $email)->notify(new DropSenderCode($drop, $code)))->afterResponse();
        }

        return $this->sent();
    }

    public function verify(Request $request, Drop $drop): JsonResponse
    {
        abort_unless($drop->personal, 404);
        $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $code = $request->string('code')->toString();

        $email = $request->session()->get('drop_sender_pending.'.$drop->id);
        $hash = is_string($email) ? Cache::get($this->codeKey($drop, $email)) : null;
        if (! is_string($email) || ! is_string($hash)) {
            return response()->json(['message' => 'This code has expired. Request a new one.', 'reason' => 'expired'], 422);
        }

        $tries = 'drop-code-tries:'.$drop->id.':'.sha1($email);
        // Count the try before the slow hash check, so parallel requests can't exceed the limit.
        $attempts = RateLimiter::hit($tries, self::LOCK_SECONDS);
        if ($attempts > self::MAX_TRIES) {
            return response()->json(['message' => 'Too many wrong codes. Try again in a few minutes.', 'reason' => 'too_many_tries'], 429);
        }
        if (! Hash::check($code, $hash)) {
            return response()->json(['message' => 'That code isn’t right.', 'reason' => 'wrong', 'tries_left' => self::MAX_TRIES - $attempts], 422);
        }

        Cache::forget($this->codeKey($drop, $email));
        RateLimiter::clear($tries);
        $request->session()->forget('drop_sender_pending.'.$drop->id);
        $request->session()->put('drop_senders.'.$drop->id, $email);

        return response()->json(['verified' => true]);
    }

    private function codeKey(Drop $drop, string $email): string
    {
        return 'drop-code:'.$drop->id.':'.sha1($email);
    }

    private function sent(): JsonResponse
    {
        return response()->json(['sent' => true, 'resend_in' => 60], 202);
    }
}
