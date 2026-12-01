<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests;

class ApiLoginRequest extends LoginRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
