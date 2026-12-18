<?php

namespace Kuper\NeroSpam\LLM;

class Ollama extends Transport
{
    public function moderate(string $message, array $context = []): array
    {
        try {
            $messages = $this->getModerationMessages($message, $context);
            $model = $this->opt('nerospam_ollama_model', 'qwen2.5:3b');

            $response = $this->chat($messages, $model, true);
            if (!$response) {
                return $this->defaultResult('empty_response');
            }

            return $this->normalize($response);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam Ollama error: ');
            return $this->defaultResult('error');
        }
    }

    public function chat(array $messages, ?string $model = null, bool $jsonMode = false): ?string
    {
        $url = rtrim((string) $this->opt('nerospam_ollama_url', 'http://localhost:11434'), '/');
        $model = $model ?: $this->opt('nerospam_ollama_model', 'qwen2.5:3b');
        $timeout = (int) $this->opt('nerospam_timeout', 60) ?: 60;

        $client = $this->app->http()->client();
        $response = $client->post($url . '/api/chat', [
            'json' => [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
                'options' => [
                    'temperature' => $jsonMode ? 0.1 : 0.7,
                ],
            ],
            'timeout' => $timeout,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $body = json_decode($response->getBody(), true);
        return $body['message']['content'] ?? null;
    }

    public function testConnection(): array
    {
        try {
            $url = rtrim((string) $this->opt('nerospam_ollama_url', 'http://localhost:11434'), '/');
            $client = $this->app->http()->client();
            $response = $client->get($url . '/api/version', [
                'timeout' => max(10, (int) $this->opt('nerospam_timeout', 60) ?: 10),
            ]);

            if ($response->getStatusCode() === 200) {
                $body = json_decode($response->getBody(), true);
                return [
                    'success' => true,
                    'message' => 'Ollama connected',
                    'version' => (string) ($body['version'] ?? ''),
                ];
            }

            return [
                'success' => false,
                'message' => 'Ollama returned status: ' . $response->getStatusCode(),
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
            $url = rtrim((string) $this->opt('nerospam_ollama_url', 'http://localhost:11434'), '/');
            $client = $this->app->http()->client();
            $response = $client->get($url . '/api/tags', [
                'timeout' => max(10, (int) $this->opt('nerospam_timeout', 60) ?: 10),
            ]);

            if ($response->getStatusCode() !== 200) {
                return [];
            }

            $body = json_decode($response->getBody(), true);
            $models = [];
            foreach ($body['models'] ?? [] as $model) {
                if (!empty($model['name'])) {
                    $models[] = (string) $model['name'];
                }
            }
            sort($models);
            return $models;
        } catch (\Throwable $e) {
            return [];
        }
    }
}