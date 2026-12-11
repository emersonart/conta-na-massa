<?php

namespace Tests\Unit;

use App\Services\AiProviders\OpenAiProvider;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use OpenAI;
use Tests\TestCase;

class OpenAiProviderSseFallbackTest extends TestCase
{
    public function test_generate_response_falls_back_to_stream_when_proxy_returns_sse_for_sync_request(): void
    {
        $sseBody = implode('', [
            "data: {\"id\":\"chatcmpl-1\",\"object\":\"chat.completion.chunk\",\"created\":1700000000,\"model\":\"test-model\",\"choices\":[{\"index\":0,\"delta\":{\"role\":\"assistant\",\"content\":\"Olá \"},\"finish_reason\":null}]}\n\n",
            "data: {\"id\":\"chatcmpl-1\",\"object\":\"chat.completion.chunk\",\"created\":1700000000,\"model\":\"test-model\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"Chef!\",\"tool_calls\":[{\"index\":0,\"id\":\"call_1\",\"type\":\"function\",\"function\":{\"name\":\"create_ingredient\",\"arguments\":\"{\\\"name\\\":\\\"Acucar\\\"}\"}}]},\"finish_reason\":\"tool_calls\"}],\"usage\":{\"prompt_tokens\":12,\"completion_tokens\":8,\"total_tokens\":20}}\n\n",
            "data: [DONE]\n\n",
        ]);

        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'text/event-stream'], $sseBody),
            new Response(200, ['Content-Type' => 'text/event-stream'], $sseBody),
        ]);

        $httpClient = new GuzzleClient(['handler' => HandlerStack::create($mock)]);
        $sdkClient = OpenAI::factory()
            ->withApiKey('sk-test-12345678')
            ->withHttpClient($httpClient)
            ->make();

        $provider = new class('sk-test-12345678', 'https://api.openai.com/v1', 'test-model') extends OpenAiProvider
        {
            public function setSdkClient($client): void
            {
                $this->client = $client;
            }
        };
        $provider->setSdkClient($sdkClient);

        $result = $provider->generateResponse('Sistema', [
            ['role' => 'user', 'content' => 'oi'],
        ]);

        $this->assertSame('Olá Chef!', $result['reply']);
        $this->assertCount(1, $result['tool_calls']);
        $this->assertSame('create_ingredient', $result['tool_calls'][0]['name']);
        $this->assertSame(['name' => 'Acucar'], $result['tool_calls'][0]['arguments']);
        $this->assertSame(12, $result['usage']['prompt_tokens']);
        $this->assertSame(8, $result['usage']['completion_tokens']);
    }
}
