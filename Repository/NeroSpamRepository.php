<?php

namespace Kuper\NeroSpam\Repository;

use XF\Mvc\Entity\Repository;

class NeroSpamRepository extends Repository
{
    public function getLogs(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $finder = $this->finder('Kuper\NeroSpam:NeroSpamLog')
            ->with('User')
            ->order('log_date', 'desc');

        if (!empty($filters['action'])) {
            $finder->where('action', $filters['action']);
        }

        if (!empty($filters['category'])) {
            $finder->where('category', $filters['category']);
        }

        if (!empty($filters['content_type'])) {
            $finder->where('content_type', $filters['content_type']);
        }

        if (!empty($filters['user_id'])) {
            $finder->where('user_id', (int) $filters['user_id']);
        }

        $total = $finder->total();
        $logs = $finder->limitByPage($page, $perPage)->fetch();

        return [
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => (int) ceil($total / $perPage),
        ];
    }

    public function clearLogs(): int
    {
        $db = $this->db();
        $count = $db->fetchOne('SELECT COUNT(*) FROM xf_nero_spam_log');
        $db->emptyTable('xf_nero_spam_log');
        return (int) $count;
    }

    public function getStats(): array
    {
        $db = $this->db();

        $today = $db->fetchOne('
            SELECT COUNT(*) FROM xf_nero_spam_log
            WHERE log_date > ?
        ', [time() - 86400]);

        $total = $db->fetchOne('SELECT COUNT(*) FROM xf_nero_spam_log');

        $byAction = $db->fetchPairs('
            SELECT action, COUNT(*) FROM xf_nero_spam_log GROUP BY action
        ');

        $byCategory = $db->fetchPairs('
            SELECT category, COUNT(*) FROM xf_nero_spam_log GROUP BY category
        ');

        return [
            'today' => (int) $today,
            'total' => (int) $total,
            'by_action' => $byAction,
            'by_category' => $byCategory,
        ];
    }
}