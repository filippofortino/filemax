<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** @ignoreSchema documented inline on its endpoint, not as a named model */
final class ExchangeCliCodeRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            // The one-time code Filemax sent to the CLI's callback.
            'code' => ['required', 'string', 'size:40'],
            // The PKCE verifier whose S256 challenge the sign-in link carried (RFC 7636).
            'code_verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9._~-]{43,128}$/'],
        ];
    }
}
