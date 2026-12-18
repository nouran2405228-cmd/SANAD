<?php

declare(strict_types=1);

namespace Sanad\Models;

final class GeminiAdapter implements LLMProviderInterface
{
    private const MODEL = 'gemini-3.6-flash';
    private const API_URL = 'https://generativelanguage.googleapis.com/v1beta/models/' . self::MODEL . ':generateContent';

    public function generateReply(string $systemPrompt, array $history, string $userMessage): string
    {
        $credentials = $this->environmentKey();
        if ($credentials === null) {
            throw new ChatProviderException('Gemini model ' . self::MODEL . ' is not configured; SANAD_GEMINI_API_KEY and GEMINI_API_KEY are unset or empty.');
        }
        [$keyName, $apiKey] = $credentials;
        if (!function_exists('curl_init')) {
            throw new ChatProviderException('Gemini model ' . self::MODEL . ' cannot run because the PHP cURL extension is unavailable.');
        }

        $contents = [];
        foreach ($history as $turn) {
            if (!isset($turn['role'], $turn['content']) || !in_array($turn['role'], ['user', 'assistant'], true)) {
                continue;
            }
            $contents[] = [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $turn['content']]],
            ];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $userMessage]]];

        $body = json_encode([
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => ['maxOutputTokens' => 700],
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($body)) {
            throw new ChatProviderException('Could not encode the Gemini request.');
        }

        $curl = curl_init(self::API_URL);
        if ($curl === false) {
            throw new ChatProviderException('Gemini model ' . self::MODEL . ' could not initialize cURL.');
        }

        $caInfo = ini_get('curl.cainfo');
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if (is_string($caInfo) && trim($caInfo) !== '') {
            $options[CURLOPT_CAINFO] = trim($caInfo);
        }
        if (!curl_setopt_array($curl, $options)) {
            $error = curl_error($curl);
            $errno = curl_errno($curl);
            curl_close($curl);
            throw new ChatProviderException(sprintf(
                'Gemini model %s using credential_source=%s could not configure cURL (errno=%d): %s',
                self::MODEL,
                $keyName,
                $errno,
                $this->safeDiagnostic($error, $apiKey)
            ));
        }
        $response = curl_exec($curl);
        $curlError = curl_error($curl);
        $curlErrno = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if (!is_string($response)) {
            $caDetails = is_string($caInfo) && trim($caInfo) !== '' ? 'CAINFO=' . trim($caInfo) : 'CAINFO=libcurl default';
            throw new ChatProviderException(sprintf(
                'Gemini model %s using credential_source=%s cURL request failed (errno=%d, HTTP=%d, SSL_VERIFYPEER=true, SSL_VERIFYHOST=2, %s): %s',
                self::MODEL,
                $keyName,
                $curlErrno,
                $status,
                $caDetails,
                $this->safeDiagnostic($curlError, $apiKey)
            ));
        }
        if ($status < 200 || $status >= 300) {
            throw new ChatProviderException(sprintf(
                'Gemini model %s using credential_source=%s returned HTTP %d (SSL_VERIFYPEER=true, SSL_VERIFYHOST=2, CAINFO=%s): %s',
                self::MODEL,
                $keyName,
                $status,
                is_string($caInfo) && trim($caInfo) !== '' ? trim($caInfo) : 'libcurl default',
                $this->upstreamError($response, $apiKey)
            ));
        }

        $decoded = json_decode($response, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            throw new ChatProviderException('Gemini model ' . self::MODEL . ' returned HTTP ' . $status . ' with invalid or empty response JSON.');
        }

        return trim($text);
    }

    /** @return ?array{string,string} */
    private function environmentKey(): ?array
    {
        foreach (['SANAD_GEMINI_API_KEY', 'GEMINI_API_KEY'] as $name) {
            $value = getenv($name);
            if (is_string($value) && trim($value) !== '') {
                return [$name, trim($value)];
            }
        }
        return null;
    }

    private function upstreamError(string $response, string $apiKey): string
    {
        $decoded = json_decode($response, true);
        $message = is_array($decoded) && is_array($decoded['error'] ?? null)
            ? ($decoded['error']['message'] ?? $decoded['error']['status'] ?? null)
            : null;
        if (!is_string($message) || trim($message) === '') {
            return 'upstream error payload did not contain a readable error message.';
        }
        return $this->safeDiagnostic($message, $apiKey);
    }

    private function safeDiagnostic(string $detail, string $apiKey): string
    {
        if ($apiKey !== '') {
            $detail = str_replace($apiKey, '[REDACTED]', $detail);
        }
        $detail = preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/=-]+/i', '$1[REDACTED]', $detail) ?? '[diagnostic redaction failed]';
        $detail = preg_replace('/AIza[0-9A-Za-z_-]{20,}/', '[REDACTED]', $detail) ?? '[diagnostic redaction failed]';
        $detail = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $detail) ?? '[diagnostic redaction failed]';
        return function_exists('mb_substr') ? mb_substr($detail, 0, 800, 'UTF-8') : substr($detail, 0, 800);
    }
}
