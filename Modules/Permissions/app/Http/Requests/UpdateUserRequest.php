<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('user'));

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // route('user'), not $this->user: the magic property prefers a body field of that name.
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$this->route('user')->id],
            'active' => ['nullable', 'boolean'],
            'bio' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => Str::lower((string) $this->input('email'))]);
        }
    }
}
