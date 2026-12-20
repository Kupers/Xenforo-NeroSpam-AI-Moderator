<?php

namespace Kuper\NeroSpam;

use Kuper\NeroSpam\LLM\Manager as LlmManager;
use Kuper\NeroSpam\Spam\Checker\AiModerator;
use XF\App;
use XF\Container;
use XF\Entity\Post;
use XF\Entity\Thread;
use XF\Mvc\Entity\Manager;
use XF\Mvc\Entity\Structure;
use XF\Spam\ContentChecker;
use XF\Spam\UserChecker;
use XF\SubContainer\Spam;

class Listener
{
    public static function appSetup(App $app)
    {
        $app->container()->set('neroSpamLlm', function () use ($app) {
            return LlmManager::get($app);
        });
    }

    public static function spamUserProviders(Spam $container, Container $parentContainer, array &$providers)
    {
        $options = $parentContainer['options'];
        if (!$options->nerospam_enabled) {
            return;
        }

        $providers[] = 'Kuper\NeroSpam:AiUserChecker';
    }

    public static function spamContentProviders(Spam $container, Container $parentContainer, array &$providers)
    {
        $options = $parentContainer['options'];
        if (!$options->nerospam_enabled) {
            return;
        }

        $providers[] = 'Kuper\NeroSpam:AiModerator';
    }

    public static function spamUserSubmitter(Spam $container, Container $parentContainer, UserChecker $checker)
    {
        $options = $parentContainer['options'];
        if (!$options->nerospam_sfs_submit) {
            return;
        }

        $provider = new \Kuper\NeroSpam\Spam\Checker\StopForumSpamSubmitter($checker, \XF::app());
        $checker->addProvider($provider);
    }

    public static function entityStructureThread(Manager $em, Structure $structure)
    {
        $structure->columns['nerospam_enabled'] = ['type' => Thread::BOOL, 'default' => 1];
        $structure->columns['nerospam_ai_config'] = ['type' => Thread::JSON_ARRAY, 'nullable' => true, 'default' => null];
    }

    public static function postPostSave(Post $post)
    {
        if (!$post->isInsert() || !$post->isVisible()) {
            return;
        }

        if ((int) $post->position === 0) {
            return;
        }

        $app = \XF::app();

        // Check if processing is enabled
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($app);
        if (!$monitor->isProcessingEnabled()) {
            return;
        }

        $thread = $post->Thread;
        if (!$thread || !$thread->nerospam_enabled) {
            return;
        }

        $config = $thread->nerospam_ai_config;
        if (!$config || empty($config['ai_respond_enabled'])) {
            return;
        }

        $db = $app->db();

        $botUserId = (int) $app->options()->nerospam_bot_user_id;
        if (!$botUserId) {
            return;
        }

        if ((int) $post->user_id === $botUserId) {
            return;
        }

        $trigger = $config['ai_respond_trigger'] ?? 'all_posts';
        if ($trigger === 'quotes_only') {
            $quotedUserIds = self::getQuotedMemberIds($post->message);
            if (!in_array($botUserId, $quotedUserIds)) {
                return;
            }
        } elseif ($trigger === 'first_reply') {
            $existingBotPosts = $db->fetchOne('
                SELECT COUNT(*) FROM xf_post
                WHERE thread_id = ? AND user_id = ? AND position > 0
            ', [$thread->thread_id, $botUserId]);
            if ($existingBotPosts > 0) {
                return;
            }
        }

        $maxReplies = (int) ($config['ai_respond_max_replies'] ?? 10);
        if ($maxReplies > 0) {
            $botPostCount = $db->fetchOne('
                SELECT COUNT(*) FROM xf_post
                WHERE thread_id = ? AND user_id = ? AND position > 0
            ', [$thread->thread_id, $botUserId]);
            if ($botPostCount >= $maxReplies) {
                return;
            }
        }

        $cooldown = (int) ($config['ai_respond_cooldown'] ?? 60);
        if ($cooldown > 0) {
            $lastBotPost = $db->fetchOne('
                SELECT MAX(post_date) FROM xf_post
                WHERE thread_id = ? AND user_id = ?
            ', [$thread->thread_id, $botUserId]);
            if ($lastBotPost && (time() - (int) $lastBotPost) < $cooldown) {
                return;
            }
        }

        $app->jobManager()->enqueue(
            'Kuper\NeroSpam:AiReply',
            [
                'thread_id' => $thread->thread_id,
                'post_id' => $post->post_id,
                'user_id' => (int) $post->user_id,
                'user_name' => $post->User->username ?? '',
            ]
        );
    }

    public static function postPreSave(Post $post)
    {
        if (!$post->isInsert() || !$post->isVisible() || $post->isFirstPost()) {
            return;
        }

        $app = \XF::app();
        if (!$app->options()->nerospam_enabled) {
            return;
        }

        // Check if processing is enabled
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($app);
        if (!$monitor->isProcessingEnabled()) {
            return;
        }

        if (($app->options()->nerospam_moderation_mode ?: 'pre') !== 'pre') {
            return;
        }

        $decision = self::getPostAICheckDecision($post);
        if ($decision === null) {
            return;
        }

        if ($decision === 'moderated') {
            $post->message_state = 'moderated';
        } elseif ($decision === 'denied') {
            $post->error(\XF::phrase('your_content_cannot_be_submitted_try_later'));
        }
    }

    public static function postPostModeration(Post $post)
    {
        if (!$post->isInsert() || !$post->isVisible() || $post->isFirstPost()) {
            return;
        }

        $app = \XF::app();
        if (!$app->options()->nerospam_enabled) {
            return;
        }

        // Check if processing is enabled
        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($app);
        if (!$monitor->isProcessingEnabled()) {
            return;
        }

        if (($app->options()->nerospam_moderation_mode ?: 'pre') !== 'post') {
            return;
        }

        $app->jobManager()->enqueue(
            'Kuper\NeroSpam:PostCheck',
            ['post_id' => $post->post_id]
        );
    }

    /**
     * Runs the NeroSpam AI content check for posts that bypass the stock
     * XenForo content spam check (trusted users). Returns a decision string
     * ('allowed', 'moderated', 'denied') or null when no check should run.
     */
    public static function getPostAICheckDecision(Post $post): ?string
    {
        $app = \XF::app();
        if (!$app->options()->nerospam_enabled) {
            return null;
        }

        $monitor = new \Kuper\NeroSpam\Service\OllamaMonitor($app);
        if (!$monitor->isProcessingEnabled()) {
            return null;
        }

        $mode = $app->options()->nerospam_moderation_mode ?: 'pre';

        $user = $post->User;
        if (!$user) {
            return null;
        }

        // In pre-moderation, XenForo's synchronous framework check already
        // covers users it considers spam-check-required, so they are skipped
        // here. In post-moderation the framework is bypassed for replies, so
        // every user must be checked by the async job instead.
        if ($mode === 'pre' && $user->isSpamCheckRequired()) {
            return null;
        }

        try {
            $checker = new ContentChecker($app);
            $checker->addProvider(new AiModerator($checker, $app));

            $thread = $post->Thread;
            $isFirst = $post->isFirstPost();

            $message = $post->message;
            if ($isFirst && $thread && $thread->thread_id) {
                $message = $thread->title . "\n" . $post->message;
            }

            $checker->check($user, $message, [
                'content_type' => $isFirst ? 'thread' : 'post',
                'content_id' => (int) $post->post_id,
                'nerospam_async' => true,
                'permalink' => $thread && $thread->thread_id
                    ? $app->router('public')->buildLink('canonical:threads', $thread)
                    : '',
                'user_id' => (int) $post->user_id,
                'user_name' => $user->username ?? '',
                'job_type' => \XF::app()->options()->nerospam_moderation_mode === 'post' ? 'Kuper\\NeroSpam:PostCheck' : null,
            ]);

            return $checker->getFinalDecision();
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam post moderation error: ');
            return null;
        }
    }

    protected static function getQuotedMemberIds(string $message): array
    {
        $userIds = [];
        if (preg_match_all('/\[QUOTE="[^"]*?,\s*post:\s*\d+,\s*member:\s*(\d+)"\]/i', $message, $matches)) {
            $userIds = array_map('intval', $matches[1]);
        }
        return $userIds;
    }
}