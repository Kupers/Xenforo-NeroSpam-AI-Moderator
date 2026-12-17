<?php

namespace Kuper\NeroSpam\Spam\Checker;

use XF\Spam\Checker\ContentCheckerInterface;
use XF\Entity\User;

use function is_array;

class AiModerator extends AbstractAiProvider implements ContentCheckerInterface
{
    protected function getType()
    {
        return 'NeroSpam';
    }

    public function check(User $user, $message, array $extraParams = [])
    {
        if (!$this->isEnabled()) {
            return;
        }

        $message = (string) $message;

        $options = $this->app()->options();
        $contentType = isset($extraParams['content_type']) ? (string) $extraParams['content_type'] : 'post';
        $contentId = isset($extraParams['content_id']) ? (int) $extraParams['content_id'] : 0;

        // Post-moderation mode: let replies publish untouched by the synchronous
        // framework check; the async NeroSpam:PostCheck job decides afterwards.
        // Threads (first posts) and other content keep the sync check.
        if (($options->nerospam_moderation_mode ?: 'pre') === 'post'
            && $contentType === 'post'
            && empty($extraParams['nerospam_async']))
        {
            return;
        }

        if ($this->shouldSkipUser($user)) {
            return;
        }

        $groupAction = $this->getGroupAction($user);
        if ($groupAction === 'none') {
            return;
        }

        $this->logDecision('allowed');

        if (mb_strlen($message) < ($options->nerospam_min_length ?: 5)) {
            return;
        }

        $prefilterResult = $this->runPrefilter($message);
        if ($prefilterResult !== null) {
            $action = $groupAction ?: $this->resolveAction('spam', null);
            $decision = $action === 'delete' ? 'denied' : ($action === 'log' ? 'allowed' : 'moderated');
            $this->logDecision($decision);
            $this->logDetail('nerospam_prefilter', ['reason' => $prefilterResult]);
            $this->logResult($user, $contentType, $contentId, $message, $action, $prefilterResult, 'prefilter', 1.0, 'spam', (string) ($extraParams['permalink'] ?? ''));
            $this->applyUserAction($user, 'spam');
            return;
        }

        $llmResult = $this->runLlm($message, $extraParams);
        if ($llmResult === null || !is_array($llmResult)) {
            return;
        }

        $threshold = $options->nerospam_spam_threshold ?: 0.85;
        $isSpam = $llmResult['spam'] || (float) $llmResult['score'] >= $threshold;

        if (!$isSpam) {
            $this->logResult($user, $contentType, $contentId, $message, 'none', $llmResult['reason'], 'llm', (float) $llmResult['score'], $llmResult['category'], (string) ($extraParams['permalink'] ?? ''));
            return;
        }

        $category = $llmResult['category'];
        $action = $groupAction ?: $this->resolveAction($category, null);
        if ($action === 'none') {
            $this->logResult($user, $contentType, $contentId, $message, 'none', $llmResult['reason'], 'llm', (float) $llmResult['score'], $category, (string) ($extraParams['permalink'] ?? ''));
            $this->applyUserAction($user, $category);
            return;
        }

        $decision = $action === 'delete' ? 'denied' : ($action === 'log' ? 'allowed' : 'moderated');
        $this->logDecision($decision);
        $this->logDetail('nerospam_ai_detected', [
            'category' => $category,
            'score' => $llmResult['score'],
            'reason' => $llmResult['reason'],
        ]);

        $this->logResult($user, $contentType, $contentId, $message, $action, $llmResult['reason'], 'llm', (float) $llmResult['score'], $category, (string) ($extraParams['permalink'] ?? ''));
        $this->applyUserAction($user, $category);
    }

    public function submitSpam($contentType, $contentIds)
    {
    }

    public function submitHam($contentType, $contentIds)
    {
    }
}