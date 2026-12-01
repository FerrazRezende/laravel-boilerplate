<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\FeatureFlags\Enums\RolloutStrategyEnum;
use Modules\FeatureFlags\Models\FeatureSetting;

class ActivateFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', FeatureSetting::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'strategy' => ['required', Rule::enum(RolloutStrategyEnum::class)->except([RolloutStrategyEnum::INACTIVE])],
            'percentage' => [
                'nullable',
                'integer',
                'min:0',
                'max:100',
                Rule::requiredIf($this->input('strategy') === RolloutStrategyEnum::PERCENTAGE->value),
            ],
            'user_ids' => [
                'nullable',
                'array',
                Rule::requiredIf($this->input('strategy') === RolloutStrategyEnum::USERS->value),
            ],
            'user_ids.*' => ['string', 'exists:users,id'],
        ];
    }
}
