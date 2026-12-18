<?php

declare(strict_types=1);

namespace Sanad\Models;

use RuntimeException;
use Throwable;

final class FallbackLLMProvider implements LLMProviderInterface
{
    /** @var non-empty-list<LLMProviderInterface> */
    private array $providers;

    public function __construct(LLMProviderInterface ...$providers)
    {
        if ($providers === []) {
            throw new RuntimeException('At least one chat provider is required.');
        }

        $this->providers = $providers;
    }

    public function generateReply(string $systemPrompt, array $history, string $userMessage): string
    {
        foreach ($this->providers as $provider) {
            try {
                return $provider->generateReply($systemPrompt, $history, $userMessage);
            } catch (Throwable $exception) {
                $message = $exception->getMessage();
                foreach (['SANAD_GEMINI_API_KEY', 'SANAD_GROQ_API_KEY', 'GEMINI_API_KEY', 'GROQ_API_KEY'] as $name) {
                    $key = getenv($name);
                    if (is_string($key) && $key !== '') {
                        $message = str_replace($key, '[REDACTED]', $message);
                    }
                }
                $message = preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/=-]+/i', '$1[REDACTED]', $message) ?? '[diagnostic redaction failed]';
                error_log(sprintf(
                    '[SANAD chatbot upstream] provider=%s exception=%s detail=%s',
                    get_class($provider),
                    get_class($exception),
                    $message
                ));
                continue;
            }
        }

        throw new ChatProviderException('All configured chat providers failed.');
    }
}
