<?php

namespace Kuper\NeroSpam\LLM;

use Kuper\NeroSpam\Service\OllamaMonitor;

class Ollama extends Transport
{
    protected ?OllamaMonitor $monitor = null;

    public function moderate(string $message, array $context = []): array
    {
        try {
            $monitor = $this->getMonitor();
            if (!$monitor || !$monitor->isProcessingEnabled()) {
                return $this->defaultResult('disabled');
            }

            $activityId = $monitor->startActivity('moderation', [
                'content_type' => $context['content_type'] ?? 'post',
                'content_id' => $context['content_id'] ?? 0,
                'user_id' => $context['user_id'] ?? 0,
                'user_name' => $context['user_name'] ?? '',
                'job_id' => $context['job_id'] ?? null,
                'job_type' => $context['job_type'] ?? null,
                'prompt' => $message,
            ]);

            $startTime = microtime(true);
            $messages = $this->getModerationMessages($message, $context);
            $model = $this->opt('nerospam_ollama_model', 'qwen2.5:3b');

            $response = $this->chat($messages, $model, true);
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);

            if (!$response) {
                $monitor->completeActivity($activityId, [
                    'success' => false,
                    'duration_ms' => $durationMs,
                    'model' => $model,
                    'error' => 'empty_response',
                ]);
                return $this->defaultResult('empty_response');
            }

            $result = $this->normalize($response);

            $monitor->completeActivity($activityId, [
                'success' => true,
                'duration_ms' => $durationMs,
                'model' => $model,
                'response' => $response,
                'tokens_out' => $this->estimateTokens($response),
            ]);

            return $result;
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam Ollama error: ');

            $monitor = $this->getMonitor();
            if ($monitor && isset($activityId)) {
                $monitor->completeActivity($activityId, [
                    'success' => false,
                    'duration_ms' => isset($startTime) ? (int) ((microtime(true) - $startTime) * 1000) : null,
                    'model' => $model ?? null,
                    'error' => $e->getMessage(),
                ]);
            }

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

    public function chatWithMonitoring(array $messages, ?string $model = null, bool $jsonMode = false, array $context = []): ?string
    {
        $monitor = $this->getMonitor();
        if (!$monitor || !$monitor->isProcessingEnabled()) {
            return null;
        }

        $activityId = $monitor->startActivity($jsonMode ? 'moderation' : 'ai_response', [
            'content_type' => $context['content_type'] ?? 'post',
            'content_id' => $context['content_id'] ?? 0,
            'user_id' => $context['user_id'] ?? 0,
            'user_name' => $context['user_name'] ?? '',
            'job_id' => $context['job_id'] ?? null,
            'job_type' => $context['job_type'] ?? null,
            'prompt' => json_encode($messages, JSON_UNESCAPED_UNICODE),
        ]);

        $startTime = microtime(true);
        $model = $model ?: $this->opt('nerospam_ollama_model', 'qwen2.5:3b');

        try {
            $response = $this->chat($messages, $model, $jsonMode);
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);

            $monitor->completeActivity($activityId, [
                'success' => $response !== null,
                'duration_ms' => $durationMs,
                'model' => $model,
                'response' => $response ?? '',
                'tokens_out' => $response ? $this->estimateTokens($response) : 0,
                'error' => $response === null ? 'empty_response' : null,
            ]);

            return $response;
        } catch (\Throwable $e) {
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);
            $monitor->completeActivity($activityId, [
                'success' => false,
                'duration_ms' => $durationMs,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    protected function getMonitor(): ?OllamaMonitor
    {
        if ($this->monitor === null) {
            try {
                $this->monitor = new OllamaMonitor($this->app);
            } catch (\Throwable $e) {
                $this->monitor = null;
            }
        }
        return $this->monitor;
    }

    protected function estimateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 4);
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

    public function getStatus(): array
    {
        try {
            $url = rtrim((string) $this->opt('nerospam_ollama_url', 'http://localhost:11434'), '/');
            $client = $this->app->http()->client();
            $response = $client->get($url . '/api/ps', [
                'timeout' => 10,
            ]);

            if ($response->getStatusCode() !== 200) {
                return ['running' => false, 'models' => []];
            }

            $body = json_decode($response->getBody(), true);
            return [
                'running' => !empty($body['models']),
                'models' => $body['models'] ?? [],
            ];
        } catch (\Throwable $e) {
            return ['running' => false, 'models' => [], 'error' => $e->getMessage()];
        }
    }
}
