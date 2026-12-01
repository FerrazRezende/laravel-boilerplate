<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SyncRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('role'));

        return true;
    }

    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ];
    }
}
