<?php

namespace Kuper\NeroSpam\Service;

use XF\App;
use XF\Db\AbstractAdapter;

class OllamaMonitor
{
    protected $app;
    protected $db;
    protected $options;

    public function __construct(App $app)
    {
        $this->app = $app;
        $this->db = $app->db();
        $this->options = $app->options();
    }

    public function isProcessingEnabled(): bool
    {
        if (empty($this->options->nerospam_processing_enabled)) {
            return false;
        }

        if (!empty($this->options->nerospam_pause_until)) {
            $pauseUntil = (int)$this->options->nerospam_pause_until;
            if ($pauseUntil > time()) {
                return false;
            }
        }

        return true;
    }

    public function getPauseUntil(): ?int
    {
        if (empty($this->options->nerospam_pause_until)) {
            return null;
        }

        $pauseUntil = (int)$this->options->nerospam_pause_until;
        return $pauseUntil > time() ? $pauseUntil : null;
    }

    public function startActivity(string $operation, array $data = []): int
    {
        $activityData = [
            'operation' => $operation,
            'content_type' => $data['content_type'] ?? '',
            'content_id' => $data['content_id'] ?? 0,
            'user_id' => $data['user_id'] ?? 0,
            'user_name' => $data['user_name'] ?? '',
            'job_id' => $data['job_id'] ?? null,
            'job_type' => $data['job_type'] ?? null,
            'status' => 'processing',
            'started_at' => time(),
            'session_id' => session_id() ?: null,
            'prompt_excerpt' => isset($data['prompt']) ? mb_substr($data['prompt'], 0, 500) : null,
            'ip' => \XF\Util\Ip::stringToBinary($_SERVER['REMOTE_ADDR'] ?? ''),
        ];

        return (int) $this->db->insert('xf_nerospam_activity', $activityData, 'activity_id');
    }

    public function updateActivity(int $activityId, array $updates): void
    {
        $allowed = [
            'status', 'completed_at', 'duration_ms', 'tokens_in', 'tokens_out',
            'model', 'error', 'response_excerpt', 'job_id', 'job_type'
        ];

        $data = [];
        foreach ($updates as $key => $value) {
            if (in_array($key, $allowed)) {
                $data[$key] = $value;
            }
        }

        if (!empty($data)) {
            $this->db->update('xf_nerospam_activity', $data, 'activity_id = ?', [$activityId]);
        }
    }

    public function completeActivity(int $activityId, array $result = []): void
    {
        $updates = [
            'status' => $result['success'] ? 'completed' : 'failed',
            'completed_at' => time(),
            'duration_ms' => $result['duration_ms'] ?? null,
            'tokens_in' => $result['tokens_in'] ?? null,
            'tokens_out' => $result['tokens_out'] ?? null,
            'model' => $result['model'] ?? null,
            'error' => $result['error'] ?? null,
            'response_excerpt' => isset($result['response']) ? mb_substr($result['response'], 0, 500) : null,
        ];

        $this->updateActivity($activityId, $updates);
    }

    public function getCurrentActivity(): array
    {
        $rows = $this->db->fetchAll('
            SELECT * FROM xf_nerospam_activity
            WHERE status IN (\'queued\', \'processing\')
            ORDER BY started_at DESC
            LIMIT 20
        ');

        return $this->formatActivityRows($rows);
    }

    public function getRecentActivity(int $limit = 50, int $offset = 0): array
    {
        $rows = $this->db->fetchAll('
            SELECT * FROM xf_nerospam_activity
            ORDER BY started_at DESC
            LIMIT ? OFFSET ?
        ', [$limit, $offset]);

        return $this->formatActivityRows($rows);
    }

    public function getActivityStats(): array
    {
        $stats = [];

        $stats['processing'] = (int) $this->db->fetchOne('
            SELECT COUNT(*) FROM xf_nerospam_activity
            WHERE status = \'processing\'
        ');

        $stats['queued'] = (int) $this->db->fetchOne('
            SELECT COUNT(*) FROM xf_nerospam_activity
            WHERE status = \'queued\'
        ');

        $stats['today_total'] = (int) $this->db->fetchOne('
            SELECT COUNT(*) FROM xf_nerospam_activity
            WHERE started_at >= ?
        ', [strtotime('today midnight')]);

        $stats['today_failed'] = (int) $this->db->fetchOne('
            SELECT COUNT(*) FROM xf_nerospam_activity
            WHERE started_at >= ? AND status = \'failed\'
        ', [strtotime('today midnight')]);

        $stats['avg_duration'] = (int) $this->db->fetchOne('
            SELECT AVG(duration_ms) FROM xf_nerospam_activity
            WHERE status = \'completed\' AND started_at >= ?
        ', [strtotime('-24 hours')]) ?: 0;

        return $stats;
    }

    public function cancelActivity(int $activityId): bool
    {
        $activity = $this->db->fetchRow('
            SELECT * FROM xf_nerospam_activity WHERE activity_id = ?
        ', [$activityId]);

        if (!$activity || $activity['status'] === 'completed' || $activity['status'] === 'failed') {
            return false;
        }

        $this->updateActivity($activityId, [
            'status' => 'cancelled',
            'completed_at' => time(),
            'error' => 'Cancelled by admin',
        ]);

        if ($activity['job_id']) {
            $this->app->jobManager()->cancel($activity['job_id']);
        }

        return true;
    }

    public function cancelAllProcessing(): int
    {
        $activities = $this->db->fetchAll('
            SELECT activity_id FROM xf_nerospam_activity
            WHERE status IN (\'queued\', \'processing\')
        ');

        $count = 0;
        foreach ($activities as $activity) {
            if ($this->cancelActivity((int) $activity['activity_id'])) {
                $count++;
            }
        }

        return $count;
    }

    public function clearOldActivity(int $days = 7): int
    {
        $cutoff = time() - ($days * 86400);
        return (int) $this->db->delete('xf_nerospam_activity', 'started_at < ?', [$cutoff]);
    }

    protected function formatActivityRows(array $rows): array
    {
        $formatted = [];
        foreach ($rows as $row) {
            $formatted[] = [
                'activity_id' => (int) $row['activity_id'],
                'operation' => $row['operation'],
                'content_type' => $row['content_type'],
                'content_id' => (int) $row['content_id'],
                'user_id' => (int) $row['user_id'],
                'user_name' => $row['user_name'],
                'job_id' => $row['job_id'] ? (int) $row['job_id'] : null,
                'job_type' => $row['job_type'],
                'status' => $row['status'],
                'started_at' => (int) $row['started_at'],
                'completed_at' => $row['completed_at'] ? (int) $row['completed_at'] : null,
                'duration_ms' => $row['duration_ms'] ? (int) $row['duration_ms'] : null,
                'duration_human' => $this->formatDuration($row['duration_ms']),
                'tokens_in' => $row['tokens_in'] ? (int) $row['tokens_in'] : null,
                'tokens_out' => $row['tokens_out'] ? (int) $row['tokens_out'] : null,
                'model' => $row['model'],
                'error' => $row['error'],
                'prompt_excerpt' => $row['prompt_excerpt'],
                'response_excerpt' => $row['response_excerpt'],
                'ip' => $row['ip'] ? inet_ntop($row['ip']) : null,
                'session_id' => $row['session_id'],
            ];
        }

        return $formatted;
    }

    protected function formatDuration(?int $ms): string
    {
        if (!$ms) {
            return '-';
        }

        if ($ms < 1000) {
            return $ms . ' ms';
        }

        $seconds = round($ms / 1000, 1);
        if ($seconds < 60) {
            return $seconds . ' s';
        }

        $minutes = floor($seconds / 60);
        $remainingSeconds = $seconds % 60;
        return $minutes . 'm ' . $remainingSeconds . 's';
    }
}
