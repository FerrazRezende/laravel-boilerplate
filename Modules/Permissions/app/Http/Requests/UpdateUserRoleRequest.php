<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Models\User;

class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('assignAccess', User::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
        ];
    }
}
