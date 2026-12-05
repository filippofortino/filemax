<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\CheckDropHandle;
use App\Models\Drop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** @ignoreSchema documented inline on its endpoint, not as a named model */
final class DropLinkRequest extends FormRequest
{
    public static function handleMessage(string $status, string $handle): string
    {
        $domain = Config::string('filemax.drop_domain');

        return match ($status) {
            'available' => "{$domain}/{$handle} is available.",
            'current' => 'This is your link now.',
            'taken' => "Someone already uses {$handle}.",
            'reserved' => "{$handle} is reserved. Pick another name.",
            default => 'Use 3 to 30 lowercase letters, numbers or hyphens, starting with a letter.',
        };
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'handle' => ['required', 'string', 'regex:'.Drop::HANDLE_PATTERN, 'not_regex:/--/'],
            'organization_id' => ['required', 'string', Rule::exists('organization_user', 'organization_id')->where('user_id', $this->user()?->id)],
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'keep_days' => ['required', 'integer', Rule::in([7, 14, 30])],
            'max_file_size' => ['nullable', 'integer', 'min:1', 'max:'.Drop::MAX_FILE_SIZE],
            'max_submission_size' => ['nullable', 'integer', 'min:1', Rule::when($this->filled('max_file_size'), ['gte:max_file_size'])],
            'file_types' => ['nullable', 'array', 'list'],
            'file_types.*' => ['required', 'string', 'distinct', Rule::in(array_keys(Drop::FILE_TYPES))],
            'extensions' => ['nullable', 'array', 'list', 'max:20'],
            'extensions.*' => ['required', 'string', 'distinct', 'regex:/^[a-z0-9]{1,16}$/'],
            'require_email_code' => ['required', 'boolean'],
            'daily_limit' => ['required', 'integer', 'min:5', 'max:100'],
            'sender_daily_limit' => ['required', 'integer', 'min:1', 'max:20'],
            'notify_each_upload' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'handle.regex' => self::handleMessage('invalid', ''),
            'handle.not_regex' => self::handleMessage('invalid', ''),
            'title.required' => 'Add a title so people know what to send.',
            'max_file_size.max' => 'Filemax accepts files up to 100 GB. Enter 100 GB or less.',
            'max_submission_size.gte' => 'Make the total at least the size per file.',
            'extensions.*.regex' => 'Use letters and numbers only for extensions, like .indd or .zip.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('handle') || ! $this->user()) {
                return;
            }

            $handle = $this->string('handle')->value();
            $status = resolve(CheckDropHandle::class)->handle($handle, $this->user());

            if ($status !== 'available' && $status !== 'current') {
                $validator->errors()->add('handle', self::handleMessage($status, $handle));
            }
        }];
    }

    public function prepareForValidation(): void
    {
        $extensions = $this->input('extensions');

        if (is_array($extensions)) {
            $normalised = array_map(fn (mixed $extension): mixed => is_string($extension) ? mb_strtolower(mb_ltrim(mb_trim($extension), '.')) : $extension, $extensions);
            $this->merge(['extensions' => array_values(array_unique(array_filter($normalised, fn (mixed $extension): bool => $extension !== ''), SORT_REGULAR))]);
        }
    }
}
