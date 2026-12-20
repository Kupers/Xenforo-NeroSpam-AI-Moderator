<?php

namespace Kuper\NeroSpam\Job;

use XF\Job\AbstractJob;

class AiReply extends AbstractJob
{
    public function run($maxRunTime)
    {
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor(\XF::app());
        if (!$monitor->isProcessingEnabled()) {
            return $this->complete();
        }

        $em = \XF::em();
        $thread = $em->find('XF:Thread', $this->data['thread_id'], ['Forum', 'FirstPost']);
        $post = $em->find('XF:Post', $this->data['post_id']);

        if (!$thread || !$post) {
            return $this->complete();
        }

        $botUserId = (int) \XF::app()->options()->nerospam_bot_user_id;
        if (!$botUserId) {
            return $this->complete();
        }

        if ((int) $post->user_id === $botUserId) {
            return $this->complete();
        }

        $responder = \XF::service('Kuper\NeroSpam:AiResponder', $thread, $post);
        $response = $responder->getResponse();

        if ($response) {
            $responder->postResponse($response);
        }

        return $this->complete();
    }

    public function getStatusMessage()
    {
        return 'Processing AI response...';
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
