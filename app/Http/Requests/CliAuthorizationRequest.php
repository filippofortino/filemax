<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** What the CLI put in the sign-in link, plus, on approval, what the user chose to grant. */
final class CliAuthorizationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        if (! $this->isMethod('POST')) {
            return $this->linkRules();
        }

        return [
            ...$this->linkRules(),
            'organization_ids' => ['required', 'array', 'min:1'],
            'organization_ids.*' => ['distinct', 'uuid', Rule::exists('organization_user', 'organization_id')->where('user_id', $this->user()?->id)],
            'access' => ['required', Rule::in(['read', 'full'])],
            'expires_in_days' => ['required', Rule::in(['30', '90', '365', 'never'])],
        ];
    }

    public function validateResolved(): void
    {
        // A broken link has nothing the user can fix in the form: the CLI has to start over.
        if (Validator::make($this->all(), $this->linkRules())->fails()) {
            throw new HttpResponseException(Inertia::render('cli/status', ['reason' => 'broken'])->toResponse($this)->setStatusCode(400));
        }

        parent::validateResolved();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'organization_ids.required' => __('Choose at least one organization.'),
            'organization_ids.*.exists' => __('Choose organizations you belong to.'),
        ];
    }

    public function callbackUrl(): string
    {
        return "http://127.0.0.1:{$this->integer('port')}/callback";
    }

    /** @return array<string, array<int, mixed>> */
    private function linkRules(): array
    {
        return [
            // base64url of the SHA-256 of the CLI's code verifier (PKCE S256).
            'challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            // The CLI listens on 127.0.0.1 only, so the code can't be sent anywhere else.
            'port' => ['required', 'integer', 'between:1024,65535'],
            'state' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/'],
            'name' => ['required', 'string', 'max:100'],
        ];
    }
}
