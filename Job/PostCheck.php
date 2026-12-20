<?php

namespace Kuper\NeroSpam\Job;

use Kuper\NeroSpam\Listener;
use XF\Job\AbstractJob;

class PostCheck extends AbstractJob
{
    public function run($maxRunTime)
    {
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor(\XF::app());
        if (!$monitor->isProcessingEnabled()) {
            return $this->complete();
        }

        $post = \XF::em()->find('XF:Post', $this->data['post_id']);
        if (!$post || !$post->isVisible()) {
            return $this->complete();
        }

        $decision = Listener::getPostAICheckDecision($post);
        if ($decision === 'moderated' || $decision === 'denied') {
            $post->message_state = 'moderated';
            $post->save();
        }

        return $this->complete();
    }

    public function getStatusMessage()
    {
        return 'Checking post with NeroSpam AI...';
    }

    public function canCancel(): bool
    {
        return true;
    }

    public function canTriggerByChoice(): bool
    {
        return false;
    }
}