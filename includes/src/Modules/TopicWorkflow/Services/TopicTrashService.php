<?php

declare(strict_types=1);

namespace App\Modules\TopicWorkflow\Services;

use PDO;

final class TopicTrashService
{
    /** @return array{deleted:int,failed:int} */
    public function purge(PDO $pdo, string $baseUri): array
    {
        $snapshot = $pdo->query('SELECT COALESCE(MAX(id), 0) AS last_id, CURRENT_TIMESTAMP AS cutoff
            FROM topics WHERE deleted_at IS NOT NULL')->fetch(PDO::FETCH_ASSOC);
        $result = ['deleted' => 0, 'failed' => 0];
        $lastId = (int) $snapshot['last_id'];
        $cursor = 0;
        $query = $pdo->prepare('SELECT id, deleted_at FROM topics
            WHERE id > ? AND id <= ? AND deleted_at <= ?
            ORDER BY id LIMIT 100');

        while ($cursor < $lastId) {
            $query->execute([$cursor, $lastId, $snapshot['cutoff']]);
            $topics = $query->fetchAll(PDO::FETCH_ASSOC);
            if ($topics === []) {
                break;
            }

            foreach ($topics as $topic) {
                $cursor = (int) $topic['id'];
                $deleted = \permanentlyDeleteTopic($pdo, $cursor, $baseUri, (string) $topic['deleted_at']);
                ++$result[$deleted['success'] ? 'deleted' : 'failed'];
            }
        }

        return $result;
    }
}
