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
use Illuminate\Support\Str;

/** Sends a sender the code that confirms their email on a Drop link. */
final class DropSenderController
{
    private const int CODE_TTL = 600;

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
        Cache::put($drop->senderCodeKey($email), Hash::make($code), self::CODE_TTL);
        $request->session()->put('drop_sender_pending.'.$drop->id, $email);
        if ($deliverable) {
            // After the response, not queued: a queued job would keep the plaintext code in the jobs table.
            dispatch(fn () => Notification::route('mail', $email)->notify(new DropSenderCode($drop, $code)))->afterResponse();
        }

        return $this->sent();
    }

    private function sent(): JsonResponse
    {
        return response()->json(['sent' => true, 'resend_in' => 60], 202);
    }
}
