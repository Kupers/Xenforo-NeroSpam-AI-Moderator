<?php

namespace Kuper\NeroSpam\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

class NeroSpamQueue extends Entity
{
    public static function getStructure(Structure $structure): Structure
    {
        $structure->table = 'xf_nero_spam_queue';
        $structure->shortName = 'Kuper\NeroSpam:NeroSpamQueue';
        $structure->primaryKey = 'queue_id';
        $structure->columns = [
            'queue_id' => ['type' => self::UINT, 'auto' => true],
            'content_type' => ['type' => self::STR, 'max' => 50, 'required' => true],
            'content_id' => ['type' => self::UINT, 'required' => true],
            'user_id' => ['type' => self::UINT, 'default' => 0],
            'message' => ['type' => self::STR, 'nullable' => true],
            'status' => ['type' => self::STR, 'allowedValues' => ['pending', 'running', 'done', 'error'], 'default' => 'pending'],
            'created_at' => ['type' => self::UINT, 'required' => true],
            'checked_at' => ['type' => self::UINT, 'nullable' => true, 'default' => null],
        ];

        return $structure;
    }
}
