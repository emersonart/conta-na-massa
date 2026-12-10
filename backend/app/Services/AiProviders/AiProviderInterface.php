<?php

namespace App\Services\AiProviders;

use Generator;

interface AiProviderInterface
{
    /**
     * Provider identification name.
     */
    public function getName(): string;

    /**
     * Active model identifier used by this provider instance.
     */
    public function getModel(): string;

    /**
     * Send synchronous prompt to the AI provider.
     *
     * @return array Array containing 'reply', 'tool_calls', 'usage'
     */
    public function generateResponse(string $systemPrompt, array $messages, array $tools = []): array;

    /**
     * Stream response from the AI provider.
     * Yields items like:
     * - ['type' => 'text', 'content' => string]
     * - ['type' => 'tool_call', 'name' => string, 'arguments' => array]
     */
    public function streamResponse(string $systemPrompt, array $messages, array $tools = []): Generator;
}
