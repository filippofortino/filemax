<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Transfer;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** @ignoreSchema documented inline on its endpoint, not as a named model */
final class StoreTransferRecipientsRequest extends FormRequest
{
    public const int MAX_EMAILS = 10;

    public function authorize(): bool|Response
    {
        $transfer = $this->route('transfer');

        // An inspected response keeps the policy's status, so an API token sees another organization's transfer as missing.
        return $transfer instanceof Transfer ? Gate::inspect('update', $transfer) : false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'emails' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_EMAILS],
            'emails.*' => ['required', 'string', 'email:filter', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'emails.required' => __('Enter at least one email address.'),
            'emails.max' => __('Send to up to :count people at a time.', ['count' => self::MAX_EMAILS]),
            'emails.*.email' => __('“:input” isn’t a valid email address.'),
        ];
    }

    /** The dialog sends what was typed: addresses separated by commas, semicolons, spaces or new lines. */
    public function prepareForValidation(): void
    {
        $emails = $this->input('emails');
        if (is_string($emails)) {
            $emails = preg_split('/[\s,;]+/', $emails, flags: PREG_SPLIT_NO_EMPTY);
        }

        if (is_array($emails)) {
            $this->merge(['emails' => array_values(array_unique(array_map(
                fn (mixed $email): mixed => is_string($email) ? Str::lower(mb_trim($email)) : $email,
                $emails,
            ), SORT_REGULAR))]);
        }
    }
}
