<?php

namespace Kuper\NeroSpam\LLM;

use XF\App;

abstract class Transport
{
    const CAT_NORMAL = 'normal';
    const CAT_SPAM = 'spam';
    const CAT_AD = 'ad';
    const CAT_INSULT = 'insult';
    const CAT_MALICIOUS = 'malicious';
    const CAT_HATE = 'hate';
    const CAT_EXTREMISM = 'extremism';
    const CAT_POLITICAL = 'political';

    const VALID_CATEGORIES = [
        self::CAT_NORMAL,
        self::CAT_SPAM,
        self::CAT_AD,
        self::CAT_INSULT,
        self::CAT_MALICIOUS,
        self::CAT_HATE,
        self::CAT_EXTREMISM,
        self::CAT_POLITICAL,
    ];

    protected $app;
    protected $options;
    protected $optionOverrides = [];

    public function __construct(App $app)
    {
        $this->app = $app;
        $this->options = $app->options();
    }

    public function setOptionOverrides(array $overrides)
    {
        $this->optionOverrides = $overrides;
        return $this;
    }

    protected function opt($name, $default = null)
    {
        if (array_key_exists($name, $this->optionOverrides)) {
            return $this->optionOverrides[$name];
        }
        if (isset($this->options[$name])) {
            return $this->options[$name];
        }
        return $default;
    }

    abstract public function moderate(string $message, array $context = []): array;

    abstract public function chat(array $messages, ?string $model = null, bool $jsonMode = false): ?string;

    abstract public function testConnection(): array;

    abstract public function listModels(): array;

    protected function getSystemPrompt(): string
    {
        return 'Ты — модератор форума. Классифицируй сообщение по категориям и верни JSON.
Ответ ТОЛЬКО в формате JSON:
{"spam": true/false, "score": 0.0-1.0, "category": "normal|spam|ad|insult|malicious|hate|extremism|political", "reason": "краткое объяснение"}

Категории:
- normal: нормальное сообщение
- spam: спам
- ad: реклама
- insult: оскорбления
- malicious: вредоносный контент
- hate: ненависть
- extremism: экстремизм
- political: политический спам

Temperature: 0.1. Только JSON, без markdown.';
    }

    protected function getModerationMessages(string $message, array $context = []): array
    {
        $messages = [
            ['role' => 'system', 'content' => $this->getSystemPrompt()],
        ];

        if (!empty($context['thread_title'])) {
            $contextMsg = "Тема: {$context['thread_title']}";
            if (!empty($context['forum_title'])) {
                $contextMsg .= "\nРаздел: {$context['forum_title']}";
            }
            $messages[] = ['role' => 'system', 'content' => $contextMsg];
        }

        $messages[] = ['role' => 'user', 'content' => $message];

        return $messages;
    }

    public function normalize(string $response): array
    {
        $response = trim($response);
        $response = preg_replace('/```json\s*/i', '', $response);
        $response = preg_replace('/```\s*/i', '', $response);

        if (preg_match('/\{.*\}/s', $response, $matches)) {
            $response = $matches[0];
        }

        $data = json_decode($response, true);

        if (!is_array($data)) {
            return $this->defaultResult('parse_error');
        }

        $score = isset($data['score']) ? max(0, min(1, (float) $data['score'])) : 0;
        $category = isset($data['category']) && in_array($data['category'], self::VALID_CATEGORIES)
            ? $data['category']
            : self::CAT_NORMAL;
        $spam = !empty($data['spam']);
        $reason = isset($data['reason']) ? (string) $data['reason'] : '';

        return [
            'spam' => $spam,
            'score' => $score,
            'category' => $category,
            'reason' => $reason,
            'raw' => $response,
        ];
    }

    protected function defaultResult(string $source = 'error'): array
    {
        return [
            'spam' => false,
            'score' => 0,
            'category' => self::CAT_NORMAL,
            'reason' => '',
            'raw' => '',
            'source' => $source,
        ];
    }
}
