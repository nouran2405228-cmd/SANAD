<?php

declare(strict_types=1);

namespace Sanad\Models;

interface LLMProviderInterface
{
    /** @param list<array{role:string,content:string}> $history */
    public function generateReply(string $systemPrompt, array $history, string $userMessage): string;
}
