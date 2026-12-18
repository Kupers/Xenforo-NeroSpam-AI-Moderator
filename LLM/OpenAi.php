<?php

namespace Kuper\NeroSpam\LLM;

class OpenAi extends Transport
{
    public function moderate(string $message, array $context = []): array
    {
        try {
            $messages = $this->getModerationMessages($message, $context);
            $response = $this->chat($messages, null, true);

            if (!$response) {
                return $this->defaultResult('empty_response');
            }

            return $this->normalize($response);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam OpenAI error: ');
            return $this->defaultResult('error');
        }
    }

    public function chat(array $messages, ?string $model = null, bool $jsonMode = false): ?string
    {
        $apiKey = $this->opt('nerospam_openai_key', '');
        if (!$apiKey) {
            return null;
        }

        $baseUrl = rtrim((string) $this->opt('nerospam_openai_url', 'https://api.openai.com/v1'), '/');
        $model = $model ?: $this->opt('nerospam_openai_model', 'gpt-4o-mini');
        $timeout = (int) $this->opt('nerospam_timeout', 60) ?: 60;

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $jsonMode ? 0.1 : 0.7,
        ];
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $client = $this->app->http()->client();
        $response = $client->post($baseUrl . '/chat/completions', [
            'json' => $payload,
            'timeout' => $timeout,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey,
            ],
        ]);

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $body = json_decode($response->getBody(), true);
        return $body['choices'][0]['message']['content'] ?? null;
    }

    public function testConnection(): array
    {
        try {
            $apiKey = $this->opt('nerospam_openai_key', '');
            if (!$apiKey) {
                return ['success' => false, 'message' => 'API key not configured', 'version' => ''];
            }

            $baseUrl = rtrim((string) $this->opt('nerospam_openai_url', 'https://api.openai.com/v1'), '/');
            $client = $this->app->http()->client();
            $response = $client->get($baseUrl . '/models', [
                'timeout' => max(10, (int) $this->opt('nerospam_timeout', 60) ?: 10),
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                ],
            ]);

            if ($response->getStatusCode() === 200) {
                $body = json_decode($response->getBody(), true);
                return [
                    'success' => true,
                    'message' => 'OpenAI API connected',
                    'version' => '',
                ];
            }

            return [
                'success' => false,
                'message' => 'API returned status: ' . $response->getStatusCode(),
                'version' => '',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Connection failed: ' . $e->getMessage(),
                'version' => '',
            ];
        }
    }

    public function listModels(): array
    {
        try {
            $apiKey = $this->opt('nerospam_openai_key', '');
            if (!$apiKey) {
                return [];
            }

            $baseUrl = rtrim((string) $this->opt('nerospam_openai_url', 'https://api.openai.com/v1'), '/');
            $client = $this->app->http()->client();
            $response = $client->get($baseUrl . '/models', [
                'timeout' => max(10, (int) $this->opt('nerospam_timeout', 60) ?: 10),
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                ],
            ]);

            if ($response->getStatusCode() !== 200) {
                return [];
            }

            $body = json_decode($response->getBody(), true);
            $models = [];
            foreach ($body['data'] ?? [] as $model) {
                if (!empty($model['id'])) {
                    $models[] = (string) $model['id'];
                }
            }
            sort($models);
            return $models;
        } catch (\Throwable $e) {
            return [];
        }
    }
}