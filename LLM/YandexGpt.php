<?php

namespace Kuper\NeroSpam\LLM;

class YandexGpt extends Transport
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
            \XF::logException($e, false, 'NeroSpam YandexGPT error: ');
            return $this->defaultResult('error');
        }
    }

    public function chat(array $messages, ?string $model = null, bool $jsonMode = false): ?string
    {
        $apiKey = $this->opt('nerospam_yandex_key', '');
        $folderId = $this->opt('nerospam_yandex_folder', '');
        if (!$apiKey || !$folderId) {
            return null;
        }

        $model = $model ?: $this->opt('nerospam_yandex_model', 'yandexgpt/latest');
        $modelUri = "gpt://{$folderId}/{$model}";
        $timeout = (int) $this->opt('nerospam_timeout', 60) ?: 60;

        $formattedMessages = [];
        foreach ($messages as $msg) {
            $formattedMessages[] = [
                'role' => $msg['role'] === 'system' ? 'system' : ($msg['role'] === 'assistant' ? 'assistant' : 'user'),
                'text' => $msg['content'],
            ];
        }

        $client = $this->app->http()->client();
        $response = $client->post('https://llm.api.cloud.yandex.net/foundationModels/v1/completion', [
            'json' => [
                'modelUri' => $modelUri,
                'completionOptions' => [
                    'stream' => false,
                    'temperature' => $jsonMode ? 0.1 : 0.7,
                    'maxTokens' => 2000,
                ],
                'messages' => $formattedMessages,
            ],
            'timeout' => $timeout,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => $this->yandexAuthHeader($apiKey),
                'x-folder-id' => $folderId,
            ],
        ]);

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $body = json_decode($response->getBody(), true);
        return $body['result']['alternatives'][0]['message']['text'] ?? null;
    }

    public function testConnection(): array
    {
        try {
            $apiKey = $this->opt('nerospam_yandex_key', '');
            $folderId = $this->opt('nerospam_yandex_folder', '');
            if (!$apiKey || !$folderId) {
                return ['success' => false, 'message' => 'API key or Folder ID not configured', 'version' => ''];
            }

            $model = $this->opt('nerospam_yandex_model', 'yandexgpt/latest');
            $modelUri = "gpt://{$folderId}/{$model}";

            $client = $this->app->http()->client();
            $response = $client->post('https://llm.api.cloud.yandex.net/foundationModels/v1/completion', [
                'json' => [
                    'modelUri' => $modelUri,
                    'completionOptions' => [
                        'stream' => false,
                        'temperature' => 0.1,
                        'maxTokens' => 10,
                    ],
                    'messages' => [
                        ['role' => 'user', 'text' => 'ping'],
                    ],
                ],
                'timeout' => max(15, (int) $this->opt('nerospam_timeout', 60) ?: 15),
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Authorization' => $this->yandexAuthHeader($apiKey),
                    'x-folder-id' => $folderId,
                ],
            ]);

            if ($response->getStatusCode() === 200) {
                return ['success' => true, 'message' => 'YandexGPT connected', 'version' => ''];
            }

            $body = json_decode($response->getBody(), true);
            $msg = $body['message'] ?? ('Status: ' . $response->getStatusCode());
            return ['success' => false, 'message' => (string) $msg, 'version' => ''];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection failed: ' . $e->getMessage(), 'version' => ''];
        }
    }

    public function listModels(): array
    {
        return [
            'yandexgpt/latest',
            'yandexgpt/rc',
            'yandexgpt/deprecated',
            'yandexgpt-lite/latest',
            'yandexgpt-lite/rc',
            'yandexgpt/32k',
            'yandexgpt/latest@synopsis',
            'yandexgpt/latest@summarization',
        ];
    }

    protected function yandexAuthHeader(string $key): string
    {
        $key = trim($key);

        if (stripos($key, 'Api-Key ') === 0 || stripos($key, 'Bearer ') === 0) {
            return $key;
        }

        if (stripos($key, 'eyJ') === 0 || stripos($key, 't1.') === 0) {
            return 'Bearer ' . $key;
        }

        return 'Api-Key ' . $key;
    }
}