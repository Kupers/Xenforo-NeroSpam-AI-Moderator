<?php

namespace Kuper\NeroSpam\XF\Controller;

use XF\Service\Thread\CreatorService;

class Forum extends XFCP_Forum
{
    protected function setupThreadCreate(\XF\Entity\Forum $forum): CreatorService
    {
        $creator = parent::setupThreadCreate($forum);

        $thread = $creator->getThread();

        $nerospamEnabled = $this->filter('nerospam_enabled', 'bool');
        $thread->nerospam_enabled = $nerospamEnabled;

        $aiRespondEnabled = $this->filter('nerospam_ai_respond', 'bool');
        if ($aiRespondEnabled) {
            $thread->nerospam_ai_config = $this->getAiConfigFromRequest();
        } elseif ($thread->nerospam_ai_config) {
            $thread->nerospam_ai_config = null;
        }

        return $creator;
    }

    protected function getAiConfigFromRequest(): array
    {
        $defaultContext = (string) $this->app->options()->nerospam_ai_respond_default_context;
        $defaultTrigger = (string) $this->app->options()->nerospam_ai_respond_default_trigger;
        $defaultMax = (int) $this->app->options()->nerospam_ai_respond_default_max;
        $defaultCooldown = (int) $this->app->options()->nerospam_ai_respond_default_cooldown;

        $context = $this->filter('nerospam_ai_context', 'str');
        $trigger = $this->filter('nerospam_ai_trigger', 'str');
        $maxReplies = $this->filter('nerospam_ai_max_replies', 'uint');
        $cooldown = $this->filter('nerospam_ai_cooldown', 'uint');

        return [
            'ai_respond_enabled' => 1,
            'ai_respond_trigger' => in_array($trigger, ['all_posts', 'quotes_only', 'first_reply']) ? $trigger : $defaultTrigger,
            'ai_respond_context' => $context !== '' ? $context : $defaultContext,
            'ai_respond_max_replies' => $maxReplies ?: $defaultMax,
            'ai_respond_cooldown' => $cooldown ?: $defaultCooldown,
        ];
    }
}