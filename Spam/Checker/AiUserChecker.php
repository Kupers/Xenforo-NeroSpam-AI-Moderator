<?php

namespace Kuper\NeroSpam\Spam\Checker;

use XF\Entity\User;
use XF\Spam\Checker\UserCheckerInterface;

class AiUserChecker extends AbstractAiProvider implements UserCheckerInterface
{
    protected function getType()
    {
        return 'NeroSpamUser';
    }

    public function check(User $user, array $extraParams = [])
    {
        if (!$this->isEnabled()) {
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

        $identity = $user->username . "\n" . $user->email;

        $prefilterResult = $this->runPrefilter($identity);
        if ($prefilterResult !== null) {
            $action = $groupAction ?: $this->resolveAction('spam', null);
            $decision = $action === 'delete' ? 'denied' : ($action === 'log' ? 'allowed' : 'moderated');
            $this->logDecision($decision);
            $this->logDetail('nerospam_prefilter', ['reason' => $prefilterResult]);
            $this->logResult($user, 'user', (int) $user->user_id, $identity, $action, $prefilterResult, 'prefilter', 1.0, 'spam');
            $this->applyUserAction($user, 'spam');
            return;
        }

        $llmResult = $this->runLlm($identity, $extraParams);
        if ($llmResult === null) {
            return;
        }

        $threshold = $this->app()->options()->nerospam_spam_threshold ?: 0.85;
        $isSpam = $llmResult['spam'] || (float) $llmResult['score'] >= $threshold;

        if (!$isSpam) {
            return;
        }

        $category = $llmResult['category'];
        $action = $groupAction ?: $this->resolveAction($category, null);
        if ($action === 'none') {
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

        $this->logResult($user, 'user', (int) $user->user_id, $identity, $action, $llmResult['reason'], 'llm', (float) $llmResult['score'], $category);
        $this->applyUserAction($user, $category);
    }

    public function submit(User $user, array $extraParams = [])
    {
    }
}