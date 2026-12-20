<?php

namespace Kuper\NeroSpam\Service;

use Kuper\NeroSpam\LLM\Transport;
use XF\App;
use XF\Entity\Post;
use XF\Entity\Thread;
use XF\Service\AbstractService;

class AiResponder extends AbstractService
{
    protected $thread;
    protected $post;
    protected $modelOverride;

    public function __construct(App $app, Thread $thread, Post $post)
    {
        parent::__construct($app);
        $this->thread = $thread;
        $this->post = $post;
    }

    public function getResponse(): ?string
    {
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($this->app);
        if (!$monitor->isProcessingEnabled()) {
            return null;
        }

        try {
            $transport = $this->getTransport();
            if (!$transport) {
                return null;
            }

            $messages = $this->buildMessages();
            if (empty($messages)) {
                return null;
            }

            $activityId = $monitor->startActivity('ai_response', [
                'content_type' => 'post',
                'content_id' => $this->post->post_id,
                'user_id' => (int) $this->post->user_id,
                'user_name' => $this->post->User->username ?? '',
                'job_type' => 'Kuper\\NeroSpam:AiReply',
                'prompt' => json_encode($messages, JSON_UNESCAPED_UNICODE),
            ]);

            $startTime = microtime(true);
            $response = $transport->chat($messages, $this->modelOverride);
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);

            if (!$response || trim($response) === '') {
                $monitor->completeActivity($activityId, [
                    'success' => false,
                    'duration_ms' => $durationMs,
                    'model' => $this->modelOverride ?? \XF::app()->options()->nerospam_ollama_model,
                    'error' => 'empty_response',
                ]);
                return null;
            }

            $monitor->completeActivity($activityId, [
                'success' => true,
                'duration_ms' => $durationMs,
                'model' => $this->modelOverride ?? \XF::app()->options()->nerospam_ollama_model,
                'response' => $response,
                'tokens_out' => (int) ceil(mb_strlen($response) / 4),
            ]);

            return $response;
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam AI Responder error: ');

            if (isset($activityId) && isset($monitor)) {
                $monitor->completeActivity($activityId, [
                    'success' => false,
                    'duration_ms' => isset($startTime) ? (int) ((microtime(true) - $startTime) * 1000) : null,
                    'model' => $this->modelOverride ?? \XF::app()->options()->nerospam_ollama_model,
                    'error' => $e->getMessage(),
                ]);
            }

            return null;
        }
    }

    public function postResponse(string $message): bool
    {
        $botUserId = (int) $this->app->options()->nerospam_bot_user_id;
        if (!$botUserId) {
            return false;
        }

        $botUser = $this->app->em()->find('XF:User', $botUserId);
        if (!$botUser) {
            return false;
        }

        try {
            \XF::asVisitor($botUser, function () use ($message) {
                $replier = $this->service(\XF\Service\Thread\ReplierService::class, $this->thread);
                $replier->setMessage($message);
                $replier->setIsAutomated();
                $replier->save();
                $replier->sendNotifications();
            });

            return true;
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam AI post error: ');
            return false;
        }
    }

    protected function getTransport(): ?Transport
    {
        try {
            $entry = $this->app->container('neroSpamLlm');
            return $entry instanceof Transport ? $entry : null;
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    protected function buildMessages(): array
    {
        $thread = $this->thread;
        $post = $this->post;
        $options = $this->app->options();

        $config = $thread->nerospam_ai_config ?: [];
        $customContext = $config['ai_respond_context'] ?? '';
        $this->modelOverride = $config['ai_respond_model'] ?? null;

        $forumTitle = $thread->Forum->title ?? '';
        $threadTitle = $thread->title;

        $systemPrompt = "Вы — AI-помощник на форуме \"{$forumTitle}\".\n";
        $systemPrompt .= "Тема: \"{$threadTitle}\"\n";
        $systemPrompt .= "Отвечайте на языке автора сообщения. Будьте кратки и по делу.\n";
        $systemPrompt .= "Не придумывайте информацию которой нет в контексте.\n";
        $systemPrompt .= "Не отвечайте на свои собственные сообщения.";

        if ($customContext !== '') {
            $systemPrompt .= "\nДополнительный контекст: {$customContext}";
        }

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($this->getContextMessages($thread, $post) as $ctxMsg) {
            $messages[] = $ctxMsg;
        }

        $messages[] = [
            'role' => 'user',
            'content' => $post->message,
        ];

        return $messages;
    }

    protected function getContextMessages(Thread $thread, Post $currentPost): array
    {
        $db = $this->app->db();
        $botUserId = (int) $this->app->options()->nerospam_bot_user_id;
        $contextCount = 10;

        $posts = $db->fetchAll('
            SELECT user_id, username, message, position
            FROM xf_post
            WHERE thread_id = ? AND position > 0 AND position < ?
            ORDER BY position DESC
            LIMIT ?
        ', [$thread->thread_id, $currentPost->position, $contextCount]);

        $posts = array_reverse($posts);
        $messages = [];

        foreach ($posts as $p) {
            $role = ((int) $p['user_id'] === $botUserId) ? 'assistant' : 'user';
            $messages[] = [
                'role' => $role,
                'content' => $p['message'],
            ];
        }

        return $messages;
    }
}