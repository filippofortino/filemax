<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreApiTokenRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'organization_id' => ['required', 'uuid', Rule::exists('organization_user', 'organization_id')->where('user_id', $this->user()?->id)],
            'access' => ['required', Rule::in(['read', 'full'])],
            'expires_in_days' => ['required', Rule::in(['30', '90', '365', 'never'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['organization_id.exists' => __('Choose an organization you belong to.')];
    }
}
