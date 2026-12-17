<?php

namespace Kuper\NeroSpam\XF\Spam\Cleaner;

use XF\Entity\User;
use XF\Repository\BanningRepository;
use XF\Spam\Cleaner;

class NeroSpamCleaner extends XFCP_Cleaner
{
    public function banUser()
    {
        $options = $this->app->options();
        $botUserId = (int) $options->nerospam_bot_user_id;

        if ($botUserId) {
            $botUser = $this->app->em()->find(User::class, $botUserId);
            if ($botUser && $botUser->is_moderator) {
                $this->forceTransaction();
                $this->log('user', 'banned');

                $reason = \XF::phrase('spam_cleaner_ban_reason');
                $banningRepo = $this->app->repository(BanningRepository::class);
                $error = null;

                $banningRepo->banUser($this->user, 0, $reason, $error, $botUser);

                if ($error) {
                    $this->log('ban_error', $error);
                } else {
                    $this->log('user', 'banned');
                }

                $this->submitData();
                return;
            }
        }

        parent::banUser();
    }

    protected function writeLog()
    {
        $options = $this->app->options();
        $botUserId = (int) $options->nerospam_bot_user_id;

        if ($botUserId) {
            $botUser = $this->app->em()->find(User::class, $botUserId);
            if ($botUser && $botUser->is_moderator) {
                $db = $this->app->db();
                $user = $this->user;

                $db->insert('xf_spam_cleaner_log', [
                    'user_id' => $user->user_id,
                    'username' => $user->username,
                    'applying_user_id' => $botUser->user_id,
                    'applying_username' => $botUser->username,
                    'application_date' => time(),
                    'data' => count($this->log) ? json_encode($this->log) : '',
                ]);

                $this->app->logger()->logModeratorAction('user', $user, 'spam_clean');
                return;
            }
        }

        parent::writeLog();
    }
}
