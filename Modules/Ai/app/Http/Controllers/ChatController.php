<?php

declare(strict_types=1);

namespace Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Ai\AgentUserInteraction\AgentUserInteraction;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Modules\Ai\Agents\Assistant;
use Modules\Ai\Http\Requests\ChatRequest;

class ChatController extends Controller
{
    /**
     * Signed-in chat: the full history the browser is holding goes through.
     */
    public function chat(ChatRequest $request): StreamableAgentResponse|JsonResponse
    {
        if (! $this->configured()) {
            return $this->notConfigured();
        }

        $chat = AgentUserInteraction::chat($request->validated());

        return (new Assistant($chat->history()))
            ->stream($chat)
            ->usingProtocol($chat->protocol());
    }

    /**
     * Landing-page chat. Open to anyone, so it is throttled by IP at the route,
     * capped site-wide per day here, and given a short history and a smaller
     * answer budget — the SDK ships no protection of its own for a public
     * agent, and every request costs real money.
     */
    public function publicChat(ChatRequest $request): StreamableAgentResponse|JsonResponse
    {
        if (! $this->configured()) {
            return $this->notConfigured();
        }

        $budget = 'ai:public-chat:daily';

        if (RateLimiter::tooManyAttempts($budget, (int) config('ai.assistant.public_daily_limit', 500))) {
            return response()->json([
                'message' => __('The assistant has answered all it can for today. Please try again tomorrow.'),
            ], 429);
        }

        RateLimiter::hit($budget, 86400);

        $chat = AgentUserInteraction::chat($request->validated());

        $history = $this->recentHistory(
            array_slice($chat->history(), -6),
            (int) config('ai.assistant.public_history_characters', 6000),
        );

        return (new Assistant($history, (int) config('ai.assistant.public_max_tokens', 512)))
            ->stream($chat)
            ->usingProtocol($chat->protocol());
    }

    /**
     * The newest turns that fit in the character budget. The history arrives
     * from the browser, so its size is the caller's choice unless cut here.
     *
     * @param  Message[]  $history
     * @return Message[]
     */
    private function recentHistory(array $history, int $characters): array
    {
        $kept = [];

        foreach (array_reverse($history) as $turn) {
            $characters -= mb_strlen((string) $turn->content);

            if ($characters < 0) {
                break;
            }

            array_unshift($kept, $turn);
        }

        return $kept;
    }

    /**
     * A project created without credentials should say so, not return a 500
     * from somewhere inside the provider client. Not every provider is keyed:
     * Ollama and OpenAI-compatible servers are reached by URL, and Bedrock can
     * use AWS access keys instead of a bearer token.
     */
    private function configured(): bool
    {
        $provider = config('ai.providers.'.config('ai.default'), []);

        if (filled($provider['key'] ?? null) || filled($provider['access_key_id'] ?? null)) {
            return true;
        }

        return in_array($provider['driver'] ?? null, ['ollama', 'openai-compatible'], true)
            && filled($provider['url'] ?? null);
    }

    private function notConfigured(): JsonResponse
    {
        return response()->json([
            'message' => __('No AI provider key is configured. Add one to your .env to enable the assistant.'),
        ], 503);
    }
}
