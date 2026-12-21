<?php

namespace App\Modules\Ai\Providers;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Exceptions\AiFailed;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Claude through Anthropic's PHP SDK, with M3een's own API key (never an
 * academy's). The system text is marked for prompt caching, and a request
 * the model declines for policy reasons is retried on Anthropic's default
 * fallback model (server-side fallback, beta).
 *
 * Docs: https://platform.claude.com/docs/en/build-with-claude/prompt-caching
 *       https://platform.claude.com/docs/en/build-with-claude/refusals-and-fallback
 */
class AnthropicProvider implements AiProvider
{
    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** @param  Client|null  $client  for tests; built from config otherwise */
    public function __construct(private ?Client $client = null) {}

    public function name(): string
    {
        return 'anthropic';
    }

    public function configured(): bool
    {
        return (string) config('m3een.ai.anthropic.api_key') !== '';
    }

    public function complete(AiPrompt $prompt): AiReply
    {
        if (! $this->configured()) {
            throw new AiFailed('auth');
        }

        try {
            $message = $this->client()->beta->messages->create(
                maxTokens: $prompt->maxTokens,
                messages: $prompt->messages,
                model: $prompt->model(),
                system: [['type' => 'text', 'text' => $prompt->system, 'cacheControl' => ['type' => 'ephemeral']]],
                outputConfig: $prompt->schema === null
                    ? ['effort' => $prompt->effort]
                    : ['effort' => $prompt->effort, 'format' => ['type' => 'json_schema', 'schema' => $prompt->schema]],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (AuthenticationException|PermissionDeniedException $e) {
            throw new AiFailed('auth', $e);
        } catch (RateLimitException $e) {
            throw new AiFailed('rate_limited', $e);
        } catch (OverloadedException $e) {
            throw new AiFailed('overloaded', $e);
        } catch (BadRequestException $e) {
            throw new AiFailed('invalid_request', $e);
        } catch (APIConnectionException $e) {
            throw new AiFailed('connection', $e);
        } catch (APIException $e) {
            throw new AiFailed('server', $e);
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return new AiReply(
            text: trim($text),
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadTokens: (int) $message->usage->cacheReadInputTokens,
            cacheWriteTokens: (int) $message->usage->cacheCreationInputTokens,
            refused: $message->stopReason === 'refusal',
            truncated: $message->stopReason === 'max_tokens',
        );
    }

    private function client(): Client
    {
        return $this->client ??= new Client(
            apiKey: (string) config('m3een.ai.anthropic.api_key'),
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => (float) config('m3een.ai.anthropic.timeout_seconds', 90)]),
                'maxRetries' => 2,
            ],
        );
    }
}
