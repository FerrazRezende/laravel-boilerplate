<?php

declare(strict_types=1);

namespace Modules\Ai\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Laravel\Ai\Messages\MessageRole;

/**
 * The body an AG-UI client sends: the whole conversation, ending on the user's
 * new message.
 */
class ChatRequest extends FormRequest
{
    private const NEW_MESSAGE_MAX_CHARACTERS = 2000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * The conversation is capped rather than trusted: it arrives from the
     * browser, and on the public chat there is no account behind it, so an
     * unbounded array would be a way to run up a bill one request at a time.
     * Only user and assistant turns pass; the SDK would drop `system` itself,
     * but it still accepts `tool`, and nothing here has tools to answer.
     * Anything else the client sends (such as AG-UI's `resume`) never reaches
     * `validated()`, so it cannot steer the agent.
     */
    public function rules(): array
    {
        return [
            'threadId' => ['sometimes', 'string', 'max:128'],
            'runId' => ['sometimes', 'string', 'max:128'],
            'messages' => ['required', 'array', 'min:1', 'max:21'],
            'messages.*.id' => ['sometimes', 'string', 'max:128'],
            'messages.*.role' => ['required', Rule::in([MessageRole::User->value, MessageRole::Assistant->value])],
            'messages.*.content' => ['required', 'string', 'max:8000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $messages = $this->input('messages');

            if (! is_array($messages) || $messages === []) {
                return;
            }

            $newest = end($messages);

            if (($newest['role'] ?? null) !== MessageRole::User->value) {
                $validator->errors()->add('messages', __('The conversation must end with a message from the user.'));

                return;
            }

            if (mb_strlen((string) ($newest['content'] ?? '')) > self::NEW_MESSAGE_MAX_CHARACTERS) {
                $validator->errors()->add('messages', __('The message is too long.'));
            }
        }];
    }
}
