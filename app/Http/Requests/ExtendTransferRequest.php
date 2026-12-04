<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Transfer;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** @ignoreSchema documented inline on its endpoint, not as a named model */
final class ExtendTransferRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $transfer = $this->route('transfer');

        // An inspected response keeps the policy's status, so an API token sees another organization's transfer as missing.
        return $transfer instanceof Transfer ? Gate::inspect('update', $transfer) : false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'expected_expires_at' => ['required', 'string', 'date'],
        ];
    }
}
