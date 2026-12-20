<?php

namespace Kuper\NeroSpam\Spam\Checker;

use Kuper\NeroSpam\LLM\Transport;
use XF\App;
use XF\Entity\User;
use XF\Spam\Checker\AbstractProvider;
use XF\Spam\AbstractChecker;

use function is_array, mb_strlen, mb_strtolower, mb_strpos;

abstract class AbstractAiProvider extends AbstractProvider
{
    protected function isEnabled(): bool
    {
        return (bool) $this->app()->options()->nerospam_enabled;
    }

    protected function shouldSkipUser(User $user): bool
    {
        $options = $this->app()->options();

        if ($options->nerospam_skip_moderators && ($user->is_admin || $user->is_moderator)) {
            return true;
        }

        if ($user->hasPermission('general', 'bypassSpamCheck')) {
            return true;
        }

        $excludedGroups = $options->nerospam_group_excluded ?? [];
        if (!empty($excludedGroups) && is_array($excludedGroups) && $user->isMemberOf($excludedGroups)) {
            return true;
        }

        return false;
    }

    /**
     * Returns the per-group action ('none', 'log', 'moderate', 'delete') or null when no rule matches.
     */
    protected function getGroupAction(User $user): ?string
    {
        $groupActions = $this->app()->options()->nerospam_group_actions ?? [];
        if (empty($groupActions) || !is_array($groupActions)) {
            return null;
        }

        foreach ($groupActions as $groupId => $action) {
            if ($user->isMemberOf((int) $groupId)) {
                return (string) $action;
            }
        }

        return null;
    }

    protected function resolveAction(string $category, ?string $groupAction): string
    {
        $options = $this->app()->options()->getArrayCopy();

        $optionKey = "nerospam_action_{$category}";
        $categoryAction = array_key_exists($optionKey, $options) ? $options[$optionKey] : null;

        if ($categoryAction && $categoryAction !== 'none') {
            return (string) $categoryAction;
        }

        if ($groupAction && $groupAction !== 'none') {
            return $groupAction;
        }

        return 'moderate';
    }

    protected function runPrefilter(string $message): ?string
    {
        $options = $this->app()->options();

        if ($options->nerospam_flag_urls) {
            if (preg_match('/https?:\/\/|www\./i', $message)) {
                return 'URL detected in message';
            }
        }

        $blacklist = $options->nerospam_blacklist ?? '';
        if ($blacklist !== '') {
            $words = array_filter(array_map('trim', explode("\n", $blacklist)));
            $lowerMessage = mb_strtolower($message);
            foreach ($words as $word) {
                if ($word !== '' && mb_strpos($lowerMessage, mb_strtolower($word)) !== false) {
                    return "Blacklisted word: {$word}";
                }
            }
        }

        return null;
    }

    protected function runLlm(string $message, array $extraParams = []): ?array
    {
        try {
            $transport = $this->getTransport();
            if (!$transport) {
                return null;
            }

            $context = [];
            if (!empty($extraParams['thread_title'])) {
                $context['thread_title'] = $extraParams['thread_title'];
            }
            if (!empty($extraParams['forum_title'])) {
                $context['forum_title'] = $extraParams['forum_title'];
            }
            if (!empty($extraParams['content_type'])) {
                $context['content_type'] = $extraParams['content_type'];
            }
            if (!empty($extraParams['content_id'])) {
                $context['content_id'] = $extraParams['content_id'];
            }
            if (!empty($extraParams['user_id'])) {
                $context['user_id'] = $extraParams['user_id'];
            }
            if (!empty($extraParams['user_name'])) {
                $context['user_name'] = $extraParams['user_name'];
            }
            if (!empty($extraParams['job_type'])) {
                $context['job_type'] = $extraParams['job_type'];
            }

            return $transport->moderate($message, $context);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam LLM error: ');
            return null;
        }
    }

    protected function getTransport(): ?Transport
    {
        try {
            $entry = $this->app()->container('neroSpamLlm');
            return $entry instanceof Transport ? $entry : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Applies the configured user-level action (ban) for the given content category.
     */
    protected function applyUserAction(User $user, string $category): void
    {
        if ($user->isInsert() || !$user->user_id || $user->is_banned) {
            return;
        }

        $options = $this->app()->options();

        $optionKey = "nerospam_user_action_{$category}";
        $optionsArray = $options->getArrayCopy();
        $action = isset($optionsArray[$optionKey]) ? (string) $optionsArray[$optionKey] : 'none';
        if ($action !== 'ban_permanent' && $action !== 'ban_temp') {
            return;
        }

        $endDate = 0;
        if ($action === 'ban_temp') {
            $days = (int) $options->nerospam_ban_days;
            if ($days > 0) {
                $endDate = time() + $days * 86400;
            }
        }

        $categoryLabel = \XF::phrase('nerospam_category_' . $category)->render('raw');
        $reason = \XF::phrase('nerospam_ban_reason', ['category' => $categoryLabel])->render('raw');

        try {
            if ($options->nerospam_ban_delete_content) {
                $cleaner = new \XF\Spam\Cleaner($this->app(), $user);
                $cleaner->cleanUpContent(['delete_messages' => true]);
                $cleaner->finalize();
            }

            $banningRepo = $this->app()->repository(\XF\Repository\BanningRepository::class);
            $error = null;
            $success = $banningRepo->banUser($user, $endDate, $reason, $error, $this->getBanInitiator());

            if (!$success) {
                \XF::logError('NeroSpam ban error: ' . ($error ?: 'unknown error'));
                return;
            }

            $this->logResult($user, 'user', (int) $user->user_id, '', 'banned', $reason, 'ban', 1.0, $category);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam user action error: ');
        }
    }

    protected function getBanInitiator(): ?User
    {
        $app = $this->app();

        $botUserId = (int) $app->options()->nerospam_bot_user_id;
        if ($botUserId) {
            $botUser = $app->em()->find(User::class, $botUserId);
            if ($botUser) {
                return $botUser;
            }
        }

        $visitor = \XF::visitor();
        return $visitor->user_id ? $visitor : null;
    }

    protected function buildContentUrl(string $contentType, int $contentId): string
    {
        if ($contentId <= 0) {
            return '';
        }

        try {
            $router = $this->app()->router('public');
            switch ($contentType) {
                case 'post':
                    return $router->buildLink('canonical:posts', ['post_id' => $contentId]);
                case 'thread':
                    return $router->buildLink('canonical:threads', ['thread_id' => $contentId]);
                case 'profile_post':
                    return $router->buildLink('canonical:profile-posts', ['profile_post_id' => $contentId]);
                case 'profile_post_comment':
                    return $router->buildLink('canonical:profile-posts/comments', ['profile_post_comment_id' => $contentId]);
            }
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam content url error: ');
        }

        return '';
    }

    protected function logResult(User $user, string $contentType, int $contentId, string $message, string $action, string $reason, string $source, float $score, string $category, string $contentUrl = ''): void
    {
        try {
            $db = $this->app()->db();

            $usernameContext = [
                'username' => $user->username,
                'email' => $user->email,
            ];
            $reason = strtr($reason, $usernameContext);

            $builtUrl = $this->buildContentUrl($contentType, $contentId);
            if ($builtUrl !== '') {
                $contentUrl = $builtUrl;
            }

            $excerpt = '';
            if ($contentType !== 'user' && $message !== '') {
                $excerpt = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
                if (mb_strlen($excerpt) > 255) {
                    $excerpt = mb_substr($excerpt, 0, 254) . '…';
                }
            }

            $db->insert('xf_nero_spam_log', [
                'content_type' => $contentType,
                'content_id' => $contentId,
                'user_id' => $user->user_id,
                'action' => $action,
                'score' => $score,
                'category' => $category,
                'username' => mb_substr((string) $user->username, 0, 50),
                'content_url' => $contentUrl !== '' ? mb_substr($contentUrl, 0, 255) : null,
                'content_excerpt' => $excerpt !== '' ? $excerpt : null,
                'reason' => mb_substr($reason, 0, 500),
                'llm_raw' => null,
                'source' => $source,
                'sfs_submitted' => 0,
                'ip' => \XF\Util\Ip::stringToBinary($this->app()->request()->getIp()),
                'log_date' => time(),
            ]);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam log error: ');
        }
    }
}