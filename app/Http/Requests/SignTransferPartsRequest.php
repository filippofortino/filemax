<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** @ignoreSchema documented inline on its endpoint, not as a named model */
final class SignTransferPartsRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'parts' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'parts.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /** @return non-empty-list<int> */
    public function parts(): array
    {
        /** @var non-empty-list<int|string> $parts */
        $parts = $this->validated('parts');

        return array_map(intval(...), $parts);
    }
}
