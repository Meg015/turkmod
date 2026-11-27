<?php

declare(strict_types=1);

namespace App\Engine\Logs;

use App\Core\Database\SchemaInspector;
use PDO;
use Throwable;

final class BulkLogCleanup
{
    private const TABLES = [
        'admin_action_log',
        'user_activity_events',
        'application_logs', // Includes the Cron log.
        'email_logs',
        'notifications',
        'request_rate_limits',
    ];
    private const NOTIFICATION_DEPENDENCIES = ['notification_email_queue', 'notification_reads', 'notification_dismissals'];
    private const BATCH_SIZE = 500;
    private const MAX_BATCHES_PER_STEP = 10;

    public function __construct(private string $systemNotificationWhere)
    {
    }

    public function advance(PDO $pdo, int $actorId, string $operation, callable $audit): ?array
    {
        $isSqlite = (new SchemaInspector())->isSqlite($pdo);
        $pdo->beginTransaction();
        try {
            // The singleton row serializes administrators and commits progress with each batch.
            $pdo->exec($isSqlite
                ? 'INSERT OR IGNORE INTO admin_log_cleanup_state (id) VALUES (1)'
                : 'INSERT INTO admin_log_cleanup_state (id) VALUES (1) ON DUPLICATE KEY UPDATE id = id');
            $lock = $isSqlite ? '' : ' FOR UPDATE';
            $stored = $pdo->query('SELECT progress FROM admin_log_cleanup_state WHERE id = 1' . $lock)->fetchColumn();
            $job = $stored === null ? null : json_decode((string) $stored, true, flags: JSON_THROW_ON_ERROR);

            if ($operation !== '' && ($job['id'] ?? null) !== $operation) {
                $pdo->rollBack();
                return null;
            }

            if ($operation === '' && ($job === null || $job['complete'])) {
                $job = [
                    'id' => bin2hex(random_bytes(16)),
                    'started_by' => $actorId,
                    'complete' => false,
                    'progress' => $this->start($pdo),
                ];
            } elseif ($operation !== '' && !$job['complete'] && $this->step($pdo, $job['progress'])) {
                $audit($job);
                $job['complete'] = true;
            }

            $save = $pdo->prepare('UPDATE admin_log_cleanup_state SET progress = ? WHERE id = 1');
            $save->execute([json_encode($job, JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return $job;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function start(PDO $pdo): array
    {
        $remaining = [];
        foreach (self::TABLES as $table) {
            $lastId = (int) $pdo->query("SELECT MAX(id) FROM {$table}")->fetchColumn();
            if ($lastId > 0) {
                $remaining[$table] = $lastId;
            }
        }

        $inspector = new SchemaInspector();
        $dependencies = array_filter(self::NOTIFICATION_DEPENDENCIES, static fn (string $table): bool => $inspector->tableExists($pdo, $table));

        return ['remaining' => $remaining, 'cursor' => 0, 'deleted' => 0, 'notification_dependencies' => $dependencies];
    }

    /** Each response advances a bounded number of batches from the initial snapshot. */
    public function step(PDO $pdo, array &$job): bool
    {
        $deadline = hrtime(true) + 750_000_000;
        for ($batch = 0; $batch < self::MAX_BATCHES_PER_STEP && hrtime(true) < $deadline; $batch++) {
            $table = array_key_first($job['remaining']);
            if ($table === null) {
                return true;
            }
            $endId = $job['remaining'][$table];
            $isNotification = $table === 'notifications';
            $fields = $isNotification ? "id, CASE WHEN {$this->systemNotificationWhere} THEN 1 ELSE 0 END AS included" : 'id, 1 AS included';
            $stmt = $pdo->prepare("SELECT {$fields} FROM {$table} WHERE id > ? AND id <= ? ORDER BY id LIMIT " . self::BATCH_SIZE);
            $stmt->execute([$job['cursor'], $endId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $ids = [];
            foreach ($rows as $row) {
                if ((int) $row['included'] === 1) {
                    $ids[] = (int) $row['id'];
                }
            }

            if ($ids !== []) {
                $deleted = $isNotification
                    ? $this->deleteNotifications($pdo, $ids, $job['notification_dependencies'])
                    : $this->deleteRows($pdo, $table, $ids);
                if ($deleted === null) {
                    continue;
                }
                $job['deleted'] += $deleted;
            }

            if (count($rows) < self::BATCH_SIZE || (int) end($rows)['id'] >= $endId) {
                unset($job['remaining'][$table]);
                $job['cursor'] = 0;
            } else {
                $job['cursor'] = (int) end($rows)['id'];
            }
        }

        return $job['remaining'] === [];
    }

    /** Returns null when a large fan-out needs another batch before removing its parent rows. */
    private function deleteNotifications(PDO $pdo, array $ids, array $dependencies): ?int
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $lock = (new SchemaInspector())->isSqlite($pdo) ? '' : ' FOR UPDATE';
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            // Lock and revalidate parents before inspecting children. The lock blocks concurrent FK inserts.
            $parents = $pdo->prepare("SELECT id FROM notifications WHERE id IN ({$placeholders})
                AND ({$this->systemNotificationWhere}){$lock}");
            $parents->execute($ids);
            $ids = $parents->fetchAll(PDO::FETCH_COLUMN);
            if ($ids === []) {
                if ($ownTransaction) {
                    $pdo->commit();
                }
                return 0;
            }

            $childRows = [];
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            foreach ($dependencies as $dependentTable) {
                $stmt = $pdo->prepare("SELECT id FROM {$dependentTable} WHERE notification_id IN ({$placeholders}) LIMIT "
                    . (self::BATCH_SIZE + 1) . $lock);
                $stmt->execute($ids);
                $childIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
                if (count($childIds) > self::BATCH_SIZE) {
                    $this->deleteRows($pdo, $dependentTable, array_slice($childIds, 0, self::BATCH_SIZE));
                    if ($ownTransaction) {
                        $pdo->commit();
                    }
                    return null;
                }
                $childRows[$dependentTable] = $childIds;
            }

            foreach ($childRows as $dependentTable => $childIds) {
                if ($childIds !== []) {
                    $this->deleteRows($pdo, $dependentTable, $childIds);
                }
            }
            $deleted = $this->deleteRows($pdo, 'notifications', $ids);
            if ($ownTransaction) {
                $pdo->commit();
            }
            return $deleted;
        } catch (Throwable $exception) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function deleteRows(PDO $pdo, string $table, array $ids): int
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("DELETE FROM {$table} WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }
}
