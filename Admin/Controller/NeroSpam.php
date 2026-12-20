<?php

namespace Kuper\NeroSpam\Admin\Controller;

use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;
use Kuper\NeroSpam\LLM\Manager;

class NeroSpam extends AbstractController
{
    protected static $categoryPhrases = [
        'normal' => 'nerospam_category_normal',
        'spam' => 'nerospam_category_spam',
        'ad' => 'nerospam_category_ad',
        'insult' => 'nerospam_category_insult',
        'malicious' => 'nerospam_category_malicious',
        'hate' => 'nerospam_category_hate',
        'extremism' => 'nerospam_category_extremism',
        'political' => 'nerospam_category_political',
    ];

    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertAdminPermission('nerospam');
    }

    public function actionIndex()
    {
        $repo = $this->repository('Kuper\NeroSpam:NeroSpamRepository');
        $stats = $repo->getStats();

        $byCategoryRows = [];
        if (!empty($stats['by_category'])) {
            foreach ($stats['by_category'] as $category => $count) {
                $byCategoryRows[] = [
                    'category' => $category,
                    'label' => $this->translateCategory((string) $category),
                    'count' => $count,
                ];
            }
        }

        $viewParams = [
            'stats' => $stats,
            'by_category_rows' => $byCategoryRows,
        ];

        return $this->view('Kuper\NeroSpam:Admin\Index', 'nerospam_index', $viewParams);
    }

    protected function translateCategory(string $category)
    {
        if (!isset(self::$categoryPhrases[$category])) {
            return $category;
        }

        try {
            return \XF::phrase(self::$categoryPhrases[$category]);
        } catch (\Throwable $e) {
            return $category;
        }
    }

    public function actionLogs()
    {
        $page = max(1, $this->filter('page', 'uint'));
        $filters = [
            'action' => $this->filter('action', 'str'),
            'category' => $this->filter('category', 'str'),
            'content_type' => $this->filter('content_type', 'str'),
            'user_id' => $this->filter('user_id', 'uint'),
        ];

        $repo = $this->repository('Kuper\NeroSpam:NeroSpamRepository');
        $result = $repo->getLogs($page, 30, $filters);
        $this->hydrateLegacyExcerpts($result['logs']);

        $viewParams = [
            'logs' => $result['logs'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
        ];

        return $this->view('Kuper\NeroSpam:Admin\Logs', 'nerospam_logs', $viewParams);
    }

    /**
     * Fills the message excerpt for older log rows that were written before the
     * excerpt column existed by loading the live content where possible.
     */
    protected function hydrateLegacyExcerpts($logs): void
    {
        $ids = [
            'post' => [],
            'thread' => [],
            'profile_post' => [],
            'profile_post_comment' => [],
        ];

        foreach ($logs as $log) {
            $type = (string) $log->content_type;
            $id = (int) $log->content_id;
            if ($id <= 0 || !isset($ids[$type])) {
                continue;
            }
            if ((string) $log->content_excerpt !== '') {
                continue;
            }
            $ids[$type][] = $id;
        }

        $messages = [];

        if ($ids['post']) {
            foreach ($this->finder('XF:Post')->where('post_id', $ids['post'])->fetch() as $post) {
                $messages['post'][(int) $post->post_id] = (string) $post->message;
            }
        }

        if ($ids['thread']) {
            $threads = $this->finder('XF:Thread')
                ->where('thread_id', $ids['thread'])
                ->with('FirstPost')
                ->fetch();
            foreach ($threads as $thread) {
                $message = $thread->FirstPost ? (string) $thread->FirstPost->message : '';
                $messages['thread'][(int) $thread->thread_id] = trim((string) $thread->title . "\n" . $message);
            }
        }

        if ($ids['profile_post']) {
            foreach ($this->finder('XF:ProfilePost')->where('profile_post_id', $ids['profile_post'])->fetch() as $profilePost) {
                $messages['profile_post'][(int) $profilePost->profile_post_id] = (string) $profilePost->message;
            }
        }

        if ($ids['profile_post_comment']) {
            foreach ($this->finder('XF:ProfilePostComment')->where('profile_post_comment_id', $ids['profile_post_comment'])->fetch() as $comment) {
                $messages['profile_post_comment'][(int) $comment->profile_post_comment_id] = (string) $comment->message;
            }
        }

        foreach ($logs as $log) {
            if ((string) $log->content_excerpt !== '') {
                continue;
            }
            $type = (string) $log->content_type;
            $id = (int) $log->content_id;
            if (!isset($messages[$type][$id])) {
                continue;
            }
            $excerpt = $this->buildExcerpt($messages[$type][$id]);
            if ($excerpt !== '') {
                $log->content_excerpt = $excerpt;
            }
        }
    }

    protected function buildExcerpt(string $message): string
    {
        $excerpt = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
        if (mb_strlen($excerpt) > 255) {
            $excerpt = mb_substr($excerpt, 0, 254) . '…';
        }
        return $excerpt;
    }

    public function actionLogsClear()
    {
        $repo = $this->repository('Kuper\NeroSpam:NeroSpamRepository');
        $count = $repo->clearLogs();

        $message = \XF::phrase('nerospam_logs_cleared_x_entries', ['count' => $count]);
        return $this->redirect($this->buildLink('nerospam/logs'), $message);
    }

    public function actionTest()
    {
        $viewParams = [];

        return $this->view('Kuper\NeroSpam:Admin\Test', 'nerospam_test', $viewParams);
    }

    public function actionTestCheck()
    {
        $message = $this->filter('message', 'str');

        $transport = Manager::get($this->app);
        $result = $transport->moderate($message);
        if (isset($result['category']) && is_string($result['category'])) {
            $result['category_label'] = $this->translateCategory($result['category']);
        }

        $viewParams = [
            'message' => $message,
            'result' => $result,
        ];

        return $this->view('Kuper\NeroSpam:Admin\Test', 'nerospam_test', $viewParams);
    }

    public function actionTestConnection()
    {
        $this->setResponseType('json');

        $overrides = $this->filter('options', 'array');
        $backend = $overrides['nerospam_llm_backend'] ?? null;

        $transport = Manager::get($this->app, $backend ?: null);
        if ($overrides) {
            $transport->setOptionOverrides($overrides);
        }

        $test = $transport->testConnection();
        $ok = !empty($test['success']);

        $models = [];
        $isYandex = ($backend ?: (string) $this->app->options()->nerospam_llm_backend) === 'yandexgpt';
        if ($ok || $isYandex) {
            $models = $transport->listModels();
        }

        return $this->view('Kuper\NeroSpam:LlmResult', '', [
            'ok' => $ok,
            'message' => $test['message'] ?? '',
            'version' => $test['version'] ?? '',
            'models' => $models,
        ]);
    }

    public function actionTestModels()
    {
        $this->setResponseType('json');

        $overrides = $this->filter('options', 'array');
        $backend = $overrides['nerospam_llm_backend'] ?? null;

        $transport = Manager::get($this->app, $backend ?: null);
        if ($overrides) {
            $transport->setOptionOverrides($overrides);
        }

        return $this->view('Kuper\NeroSpam:LlmResult', '', [
            'ok' => true,
            'message' => '',
            'version' => '',
            'models' => $transport->listModels(),
        ]);
    }

    public function actionMonitor()
    {
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($this->app);
        $stats = $monitor->getActivityStats();
        $current = $monitor->getCurrentActivity();
        $pauseUntil = $monitor->getPauseUntil();

        $viewParams = [
            'stats' => $stats,
            'current_activity' => $current,
            'processing_enabled' => $monitor->isProcessingEnabled(),
            'pause_until' => $pauseUntil ? date('Y-m-d H:i:s', $pauseUntil) : null,
        ];

        return $this->view('Kuper\NeroSpam:Admin\Monitor', 'nerospam_monitor', $viewParams);
    }

    public function actionMonitorToggle()
    {
        $this->assertPostOnly();

        $enable = $this->filter('enable', 'bool');
        $this->app->repository('XF:Option')->updateOptionSkipVerify('nerospam_processing_enabled', $enable ? 1 : 0);

        return $this->redirect($this->buildLink('nerospam/monitor'), \XF::phrase('nerospam_processing_' . ($enable ? 'enabled' : 'disabled')));
    }

    public function actionMonitorPause()
    {
        $this->assertPostOnly();

        $minutes = max(1, min(1440, (int) $this->filter('minutes', 'uint')));
        $pauseUntil = time() + ($minutes * 60);

        $this->app->repository('XF:Option')->updateOptionSkipVerify('nerospam_pause_until', $pauseUntil);

        return $this->redirect($this->buildLink('nerospam/monitor'), \XF::phrase('nerospam_paused_x_minutes', ['minutes' => $minutes]));
    }

    public function actionMonitorResume()
    {
        $this->assertPostOnly();

        $this->app->repository('XF:Option')->updateOptionSkipVerify('nerospam_pause_until', 0);

        return $this->redirect($this->buildLink('nerospam/monitor'), \XF::phrase('nerospam_resumed'));
    }

    public function actionMonitorCancelAll()
    {
        $this->assertPostOnly();

        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($this->app);
        $count = $monitor->cancelAllProcessing();

        return $this->redirect($this->buildLink('nerospam/monitor'), \XF::phrase('nerospam_cancelled_x_operations', ['count' => $count]));
    }
}