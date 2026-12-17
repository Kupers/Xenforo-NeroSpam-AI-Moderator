<?php

namespace Kuper\NeroSpam\XF\Spam\Checker;

use XF\Entity\User;

class StopForumSpam extends XFCP_StopForumSpam
{
    protected function getSfsSpamFlagCount(array $data, &$counts = []): int
    {
        $flagCount = parent::getSfsSpamFlagCount($data, $counts);

        if (!$this->app->options()->nerospam_sfs_submit) {
            return $flagCount;
        }

        return $flagCount;
    }
}
