<?php

namespace Kuper\NeroSpam\Spam\Checker;

use XF\Entity\User;
use XF\Spam\Checker\AbstractProvider;
use XF\Spam\Checker\UserCheckerInterface;

class StopForumSpamSubmitter extends AbstractProvider implements UserCheckerInterface
{
    protected function getType()
    {
        return 'NeroSpamSfs';
    }

    public function check(User $user, array $extraParams = [])
    {
    }

    public function submit(User $user, array $extraParams = [])
    {
        $options = $this->app()->options();

        if (empty($options->nerospam_sfs_api_key)) {
            return;
        }

        $apiKey = $options->nerospam_sfs_api_key;
        $username = $user->username;
        $email = $user->email;

        $ip = $user->getIp('register');
        $ipString = $ip ? \XF\Util\Ip::binaryToString($ip) : '';

        $params = [
            'api_key' => $apiKey,
            'username' => $username,
            'email' => $email,
            'reason' => 'NeroSpam AI detection',
        ];
        if ($ipString) {
            $params['ip'] = $ipString;
        }

        try {
            $client = $this->app()->http()->client();
            $url = 'https://www.stopforumspam.com/add.php?' . http_build_query($params);
            $response = $client->get($url, [
                'timeout' => 15,
            ]);

            if ($response->getStatusCode() === 200) {
                \XF::log('NeroSpam: Submitted spam data for user ' . $username . ' to StopForumSpam');
            }
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'NeroSpam SFS submit error: ');
        }
    }
}