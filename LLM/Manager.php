<?php

namespace Kuper\NeroSpam\LLM;

use XF\App;

class Manager
{
    public static function get(App $app, ?string $backend = null)
    {
        $options = $app->options();
        $backend = $backend ?: ($options->nerospam_llm_backend ?? 'ollama');

        switch ($backend) {
            case 'openai':
                return new OpenAi($app);
            case 'yandexgpt':
                return new YandexGpt($app);
            case 'ollama':
            default:
                return new Ollama($app);
        }
    }
}