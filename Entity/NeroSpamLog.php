<?php

namespace Kuper\NeroSpam\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

class NeroSpamLog extends Entity
{
    public static function getStructure(Structure $structure): Structure
    {
        $structure->table = 'xf_nero_spam_log';
        $structure->shortName = 'Kuper\NeroSpam:NeroSpamLog';
        $structure->primaryKey = 'log_id';
        $structure->columns = [
            'log_id' => ['type' => self::UINT, 'auto' => true],
            'content_type' => ['type' => self::STR, 'max' => 50, 'required' => true],
            'content_id' => ['type' => self::UINT, 'required' => true],
            'user_id' => ['type' => self::UINT, 'default' => 0],
            'action' => ['type' => self::STR, 'max' => 20, 'required' => true],
            'score' => ['type' => self::FLOAT, 'default' => 0],
            'category' => ['type' => self::STR, 'max' => 50, 'required' => true],
            'username' => ['type' => self::STR, 'max' => 50, 'default' => ''],
            'reason' => ['type' => self::STR, 'nullable' => true],
            'llm_raw' => ['type' => self::STR, 'nullable' => true],
            'content_url' => ['type' => self::STR, 'max' => 255, 'nullable' => true],
            'content_excerpt' => ['type' => self::STR, 'max' => 255, 'nullable' => true],
            'source' => ['type' => self::STR, 'max' => 20, 'required' => true],
            'sfs_submitted' => ['type' => self::UINT, 'default' => 0],
            'ip' => ['type' => self::BINARY, 'maxLength' => 16, 'required' => true],
            'log_date' => ['type' => self::UINT, 'required' => true],
            'duration_ms' => ['type' => self::UINT, 'nullable' => true],
            'tokens_in' => ['type' => self::UINT, 'nullable' => true],
            'tokens_out' => ['type' => self::UINT, 'nullable' => true],
            'model' => ['type' => self::STR, 'max' => 100, 'nullable' => true],
            'session_id' => ['type' => self::STR, 'max' => 64, 'nullable' => true],
        ];
        $structure->relations = [
            'User' => [
                'type' => self::TO_ONE,
                'entity' => 'XF:User',
                'conditions' => 'user_id',
                'primary' => true,
            ],
        ];
        $structure->getters = [
            'action_label' => true,
            'category_label' => true,
        ];

        return $structure;
    }

    public function getActionLabel()
    {
        $map = [
            'none' => 'nerospam_action_none',
            'log' => 'nerospam_action_log',
            'moderate' => 'nerospam_action_moderate',
            'delete' => 'nerospam_action_delete',
            'allowed' => 'nerospam_action_allowed',
            'banned' => 'nerospam_action_banned',
        ];

        $action = $this->action;

        // Contact form spam is rejected outright, it never reaches the
        // approval queue, so show it as rejected rather than "moderated".
        if ($action === 'moderate' && $this->content_type === 'contact') {
            return \XF::phrase('nerospam_action_rejected');
        }

        return isset($map[$action]) ? \XF::phrase($map[$action]) : $action;
    }

    public function getCategoryLabel()
    {
        $map = [
            'normal' => 'nerospam_category_normal',
            'spam' => 'nerospam_category_spam',
            'ad' => 'nerospam_category_ad',
            'insult' => 'nerospam_category_insult',
            'malicious' => 'nerospam_category_malicious',
            'hate' => 'nerospam_category_hate',
            'extremism' => 'nerospam_category_extremism',
            'political' => 'nerospam_category_political',
        ];

        $category = $this->category;
        return isset($map[$category]) ? \XF::phrase($map[$category]) : $category;
    }
}
