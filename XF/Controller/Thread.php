<?php

namespace Kuper\NeroSpam\XF\Controller;

class Thread extends XFCP_Thread
{
    protected function setupThreadEdit(\XF\Entity\Thread $thread)
    {
        $result = parent::setupThreadEdit($thread);

        if ($this->isPost()) {
            $nerospamEnabled = $this->filter('nerospam_enabled', 'bool');
            $thread->nerospam_enabled = $nerospamEnabled;

            $aiRespondEnabled = $this->filter('nerospam_ai_respond', 'bool');
            if ($aiRespondEnabled) {
                $thread->nerospam_ai_config = $this->getAiConfigFromRequest($thread);
            } else {
                $thread->nerospam_ai_config = null;
            }
        }

        return $result;
    }

    protected function getAiConfigFromRequest(Thread $thread): array
    {
        $current = $thread->nerospam_ai_config ?: [];

        $context = $this->filter('nerospam_ai_context', 'str');
        $trigger = $this->filter('nerospam_ai_trigger', 'str');
        $maxReplies = $this->filter('nerospam_ai_max_replies', 'uint');
        $cooldown = $this->filter('nerospam_ai_cooldown', 'uint');

        return [
            'ai_respond_enabled' => 1,
            'ai_respond_trigger' => in_array($trigger, ['all_posts', 'quotes_only', 'first_reply'])
                ? $trigger
                : ($current['ai_respond_trigger'] ?? 'all_posts'),
            'ai_respond_context' => $context !== '' ? $context : ($current['ai_respond_context'] ?? ''),
            'ai_respond_max_replies' => $maxReplies ?: (int) ($current['ai_respond_max_replies'] ?? 10),
            'ai_respond_cooldown' => $cooldown ?: (int) ($current['ai_respond_cooldown'] ?? 60),
        ];
    }
}