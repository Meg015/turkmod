<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Core\Database\SchemaInspector;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Explicit history cleanup; settings persistence never invokes this service. */
final class NotificationRetentionService
{
    public function __construct(
        private ?DateTimeImmutable $now = null,
        private ?SchemaInspector $inspector = null,
    ) {
        $this->inspector ??= new SchemaInspector();
    }

    /** Deletes expired notifications and their dependents, returning the notification count. */
    public function purge(PDO $pdo, int $days): int
    {
        if ($days <= 0) {
            return 0;
        }
        if ($days > 3650) {
            throw new InvalidArgumentException('Bildirim saklama süresi en fazla 3650 gün olabilir.');
        }
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Bildirim temizliği başka bir işlem tamamlandıktan sonra yapılabilir.');
        }

        $sqlite = $this->inspector->isSqlite($pdo);
        $pdo->beginTransaction();
        try {
            // Capture the cutoff once using the database's timezone and clock by default.
            $cutoff = $this->now !== null
                ? $this->now->modify('-' . $days . ' days')->format('Y-m-d H:i:s')
                : (string) $pdo->query($sqlite
                    ? "SELECT datetime('now', '-{$days} days')"
                    : "SELECT DATE_SUB(NOW(), INTERVAL {$days} DAY)")->fetchColumn();
            $lock = $sqlite ? '' : ' FOR UPDATE';
            $select = $pdo->prepare('SELECT id FROM notifications WHERE created_at < ? ORDER BY id' . $lock);
            $select->execute([$cutoff]);
            $ids = $select->fetchAll(PDO::FETCH_COLUMN);

            $dependentTables = [];
            foreach (['notification_email_queue', 'notification_reads', 'notification_dismissals'] as $table) {
                if ($this->inspector->tableExists($pdo, $table)) {
                    $dependentTables[] = $table;
                }
            }

            $deleted = 0;
            // Bounded placeholders also support SQLite builds with a low variable limit.
            foreach (array_chunk($ids, 500) as $batch) {
                $placeholders = implode(',', array_fill(0, count($batch), '?'));
                foreach ($dependentTables as $table) {
                    $delete = $pdo->prepare("DELETE FROM {$table} WHERE notification_id IN ({$placeholders})");
                    $delete->execute($batch);
                }
                $delete = $pdo->prepare("DELETE FROM notifications WHERE id IN ({$placeholders})");
                $delete->execute($batch);
                $deleted += $delete->rowCount();
            }

            $pdo->commit();
            return $deleted;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
