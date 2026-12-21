<?php

namespace Tests\Feature\Ai;

use Anthropic\Client;
use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Providers\AnthropicProvider;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

/**
 * The Anthropic adapter against recorded HTTP responses (no network): the
 * request it sends (model, cached system text, effort, default fallback)
 * and how it reads text, usage, refusals and errors.
 */
class AnthropicProviderTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function test_it_sends_a_cached_system_prompt_and_reads_the_reply(): void
    {
        $provider = $this->provider(new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => ' مرحبًا ']],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 12, 'output_tokens' => 7, 'cache_read_input_tokens' => 3000, 'cache_creation_input_tokens' => 0],
        ])));

        $reply = $provider->complete(AiPrompt::ask('You are a tutor.', 'Hello', maxTokens: 300));

        $this->assertSame('مرحبًا', $reply->text);
        $this->assertSame('claude-sonnet-5-5', $reply->model);
        $this->assertSame(12, $reply->inputTokens);
        $this->assertSame(7, $reply->outputTokens);
        $this->assertSame(3000, $reply->cacheReadTokens);
        $this->assertFalse($reply->refused);

        $request = $this->history[0]['request'];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('https://api.anthropic.com/v1/messages', (string) $request->getUri());
        $this->assertSame('Bearer test-key', $request->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('claude-sonnet-5-5', $body['model']);
        $this->assertSame(300, $body['max_tokens']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame(['effort' => 'medium'], $body['output_config']);
        $this->assertSame([['type' => 'text', 'text' => 'You are a tutor.', 'cache_control' => ['type' => 'ephemeral']]], $body['system']);
        $this->assertSame([['role' => 'user', 'content' => 'Hello']], $body['messages']);
    }

    public function test_a_schema_asks_for_structured_output(): void
    {
        $provider = $this->provider(new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_3', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => '{"ok":true}']], 'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 5, 'output_tokens' => 3],
        ])));
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]];

        $reply = $provider->complete(new AiPrompt('System', [['role' => 'user', 'content' => 'Hi']], schema: $schema));

        $this->assertSame('{"ok":true}', $reply->text);
        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]], $body['output_config']);
    }

    public function test_refusals_and_errors(): void
    {
        $refused = $this->provider(new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_2', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [], 'stop_reason' => 'refusal', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 5, 'output_tokens' => 0],
        ])))->complete(AiPrompt::ask('System', 'Bad'));
        $this->assertTrue($refused->refused);
        $this->assertSame('', $refused->text);

        $error = fn (int $status, string $type) => new Response($status, ['Content-Type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'x']]));
        foreach ([[401, 'authentication_error', 'auth'], [400, 'invalid_request_error', 'invalid_request']] as [$status, $type, $reason]) {
            try {
                $this->provider($error($status, $type))->complete(AiPrompt::ask('System', 'Hi'));
                $this->fail("Expected {$reason}");
            } catch (AiFailed $e) {
                $this->assertSame($reason, $e->reason);
            }
        }
    }

    private function provider(Response ...$responses): AnthropicProvider
    {
        config(['m3een.ai.anthropic.api_key' => 'test-key']);
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new AnthropicProvider(new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0],
        ));
    }
}
