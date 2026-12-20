<?php

namespace Kuper\NeroSpam\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

class NeroSpamActivity extends Entity
{
    public static function getStructure(Structure $structure): Structure
    {
        $structure->table = 'xf_nerospam_activity';
        $structure->shortName = 'Kuper\NeroSpam:NeroSpamActivity';
        $structure->primaryKey = 'activity_id';
        $structure->columns = [
            'activity_id' => ['type' => self::UINT, 'auto' => true],
            'operation' => ['type' => self::STR, 'max' => 50, 'required' => true],
            'content_type' => ['type' => self::STR, 'max' => 50, 'default' => ''],
            'content_id' => ['type' => self::UINT, 'default' => 0],
            'user_id' => ['type' => self::UINT, 'default' => 0],
            'user_name' => ['type' => self::STR, 'max' => 100, 'default' => ''],
            'job_id' => ['type' => self::UINT, 'nullable' => true],
            'job_type' => ['type' => self::STR, 'max' => 100, 'nullable' => true],
            'status' => ['type' => self::STR, 'max' => 20, 'default' => 'queued'],
            'started_at' => ['type' => self::UINT, 'nullable' => true],
            'completed_at' => ['type' => self::UINT, 'nullable' => true],
            'duration_ms' => ['type' => self::UINT, 'nullable' => true],
            'tokens_in' => ['type' => self::UINT, 'nullable' => true],
            'tokens_out' => ['type' => self::UINT, 'nullable' => true],
            'model' => ['type' => self::STR, 'max' => 100, 'nullable' => true],
            'error' => ['type' => self::STR, 'nullable' => true],
            'prompt_excerpt' => ['type' => self::STR, 'max' => 500, 'nullable' => true],
            'response_excerpt' => ['type' => self::STR, 'max' => 500, 'nullable' => true],
            'ip' => ['type' => self::BINARY, 'maxLength' => 16, 'nullable' => true],
            'session_id' => ['type' => self::STR, 'max' => 64, 'nullable' => true],
        ];

        return $structure;
    }

    public function getStatusLabel(): string
    {
        $labels = [
            'queued' => \XF::phrase('nerospam_status_queued'),
            'processing' => \XF::phrase('nerospam_status_processing'),
            'completed' => \XF::phrase('nerospam_status_completed'),
            'failed' => \XF::phrase('nerospam_status_failed'),
            'cancelled' => \XF::phrase('nerospam_status_cancelled'),
        ];

        return $labels[$this->status] ?? $this->status;
    }

    public function getDurationHuman(): string
    {
        if (!$this->duration_ms) {
            return '-';
        }

        if ($this->duration_ms < 1000) {
            return $this->duration_ms . ' ms';
        }

        $seconds = round($this->duration_ms / 1000, 1);
        if ($seconds < 60) {
            return $seconds . ' s';
        }

        $minutes = floor($seconds / 60);
        $remainingSeconds = $seconds % 60;
        return $minutes . 'm ' . $remainingSeconds . 's';
    }
}
