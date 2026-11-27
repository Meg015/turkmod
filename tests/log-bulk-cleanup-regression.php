<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/autoloader.php';
require_once dirname(__DIR__) . '/includes/src/Engine/AdminAudit/Support/helpers.php';
require_once dirname(__DIR__) . '/includes/src/Engine/UserActivity/Support/helpers.php';
require_once dirname(__DIR__) . '/includes/src/Engine/Email/Support/helpers.php';

use App\Engine\Logs\BulkLogCleanup;

if (!class_exists(BulkLogCleanup::class)) {
    fwrite(STDERR, "FAIL: Bulk log cleanup is unavailable.\n");
    exit(1);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$tables = ['admin_action_log', 'user_activity_events', 'application_logs', 'email_logs', 'request_rate_limits'];
$rowsPerTable = 12005;
foreach ($tables as $table) {
    $pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT)");
    $pdo->exec("WITH RECURSIVE n(id) AS (SELECT 1 UNION ALL SELECT id + 1 FROM n WHERE id < {$rowsPerTable})
        INSERT INTO {$table} SELECT id, CASE WHEN id % 2 = 0 THEN 'cron' ELSE 'app' END FROM n");
}
$pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, is_admin_loggable INTEGER)');
$pdo->exec('WITH RECURSIVE n(id) AS (SELECT 1 UNION ALL SELECT id + 1 FROM n WHERE id < 12005)
    INSERT INTO notifications SELECT id, CASE WHEN id % 1000 = 0 THEN 1 ELSE 0 END FROM n');
$dependencies = ['notification_email_queue', 'notification_reads', 'notification_dismissals'];
foreach ($dependencies as $table) {
    $pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY, notification_id INTEGER REFERENCES notifications(id) ON DELETE RESTRICT)");
    $pdo->exec("INSERT INTO {$table}(notification_id) SELECT id FROM notifications");
    $pdo->exec("CREATE INDEX {$table}_ref ON {$table}(notification_id)");
}
$pdo->exec('CREATE TABLE activity_logs (id INTEGER PRIMARY KEY)');
$pdo->exec('INSERT INTO activity_logs VALUES (1)');

function verify(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$cleanup = new BulkLogCleanup('is_admin_loggable = 1');
$job = $cleanup->start($pdo);
$pdo->exec("INSERT INTO application_logs VALUES (13000, 'app'), (13001, 'cron')");
$pdo->exec('INSERT INTO notifications VALUES (13000, 1)');
verify(!$cleanup->step($pdo, $job), 'A large cleanup yields after a bounded step.');
verify($job['deleted'] > 0 && $job['deleted'] < $rowsPerTable, 'One step deletes a bounded number of rows.');

$pdo->exec("CREATE TRIGGER keep_notification BEFORE DELETE ON notifications WHEN OLD.id = 1000
    BEGIN SELECT RAISE(ABORT, 'test interruption'); END");
$interrupted = false;
for ($steps = 1; $steps < 100; ++$steps) {
    try {
        if ($cleanup->step($pdo, $job)) {
            break;
        }
    } catch (PDOException $exception) {
        $interrupted = str_contains($exception->getMessage(), 'test interruption');
        break;
    }
}
verify($interrupted, 'A failed notification batch surfaces the error.');
foreach ($dependencies as $table) {
    verify((int) $pdo->query("SELECT COUNT(*) FROM {$table} WHERE notification_id = 1000")->fetchColumn() === 1, "{$table} rolls back with its notification.");
}
$pdo->exec('DROP TRIGGER keep_notification');

// The request handler persists and reloads this state between HTTP requests.
$job = unserialize(serialize($job), ['allowed_classes' => false]);
while (!$cleanup->step($pdo, $job)) {
    verify(++$steps < 100, 'Cleanup completes within the expected number of batches.');
}
verify($job['deleted'] === (count($tables) * $rowsPerTable) + 12, 'Every matching log row is counted exactly once.');
foreach ($tables as $table) {
    $expected = $table === 'application_logs' ? 2 : 0;
    verify((int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn() === $expected, "{$table} removes only snapshot rows.");
}
verify((int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE is_admin_loggable = 1')->fetchColumn() === 1, 'New system notifications are preserved.');
verify((int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE is_admin_loggable = 0')->fetchColumn() === $rowsPerTable - 12, 'Ordinary user notifications are preserved.');
foreach ($dependencies as $table) {
    verify((int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn() === $rowsPerTable - 12, "{$table} deletes only dependents of erased notifications.");
}
verify((int) $pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn() === 1, 'Unrelated activity history is preserved.');
verify($cleanup->step($pdo, $job) && $job['deleted'] === count($tables) * $rowsPerTable + 12, 'Repeating the completed job is harmless.');

$pdo->exec('DELETE FROM application_logs');
$pdo->exec('WITH RECURSIVE n(id) AS (SELECT 1 UNION ALL SELECT id + 1 FROM n WHERE id < 12000)
    INSERT INTO notification_reads(notification_id) SELECT 13000 FROM n');
$job = $cleanup->start($pdo);
$readCount = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM notification_reads WHERE notification_id = 13000')->fetchColumn();
for ($steps = 0; $readCount() === 12000; $steps++) {
    verify($steps < 10, 'Cleanup reaches the distributed notification.');
    verify(!$cleanup->step($pdo, $job), 'One widely distributed notification yields after a bounded step.');
}
verify($readCount() > 0 && $readCount() < 12000, 'The first step removes a bounded portion of its reads.');
verify($job['deleted'] === 0, 'A notification is counted only when its parent row is deleted.');
verify((int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE id = 13000')->fetchColumn() === 1, 'The parent remains while dependencies are still being cleaned.');
$job = unserialize(serialize($job), ['allowed_classes' => false]);
for ($steps = 0; !$cleanup->step($pdo, $job); $steps++) {
    verify($steps < 10, 'The distributed notification cleanup completes after resuming.');
}
verify($readCount() === 0 && $job['deleted'] === 1, 'Resuming removes the remaining reads and the notification itself.');

$pdo->exec('CREATE TABLE admin_log_cleanup_state (id INTEGER PRIMARY KEY, progress TEXT)');
$resetters = ['admin_action_log' => 'adminClearActionLog', 'user_activity_events' => 'userActivityClear', 'email_logs' => 'emailLogsClearAll'];
foreach ($resetters as $table => $clear) {
    $pdo->exec("INSERT INTO {$table} (channel) VALUES ('old')");
}
$snapshot = $cleanup->start($pdo);
foreach ($resetters as $table => $clear) {
    verify($clear($pdo, 'all') === 1, "Existing {$table} cleanup returns the actual affected count.");
    $pdo->exec("INSERT INTO {$table} (channel) VALUES ('new')");
    verify((int) $pdo->lastInsertId() > $snapshot['remaining'][$table], "Existing {$table} cleanup cannot reuse a snapshot ID.");
}
while (!$cleanup->step($pdo, $snapshot)) {
}
verify($snapshot['deleted'] === 0, 'An in-progress clear preserves rows created by the legacy sequence after the snapshot.');

foreach ($dependencies as $table) {
    $pdo->exec("DELETE FROM {$table}");
}
$pdo->exec('DELETE FROM notifications');
$pdo->exec("INSERT INTO application_logs (channel) VALUES ('old')");
$audit = static function (array $operation) use ($pdo): void {
    $pdo->exec("INSERT INTO admin_action_log (channel) VALUES ('bulk audit')");
};
$first = $cleanup->advance($pdo, 7, '', $audit);
$second = $cleanup->advance($pdo, 8, '', $audit);
verify($first['id'] === $second['id'] && $second['started_by'] === 7, 'Multiple administrators share the same active operation.');
try {
    $cleanup->advance($pdo, 8, $second['id'], static function () use ($pdo): void {
        $pdo->exec("INSERT INTO admin_action_log (channel) VALUES ('uncommitted audit')");
        throw new RuntimeException('audit interrupted');
    });
    verify(false, 'An interrupted audit must not complete the operation.');
} catch (RuntimeException $exception) {
    verify($exception->getMessage() === 'audit interrupted', 'The failure is surfaced for retry.');
}
verify((int) $pdo->query('SELECT COUNT(*) FROM application_logs')->fetchColumn() === 1, 'Deletions roll back when the operation cannot be persisted.');
$completed = $cleanup->advance($pdo, 8, $second['id'], $audit);
verify($completed['complete'] && $completed['progress']['deleted'] === 4, 'An interrupted operation can be resumed by a second administrator.');
$repeated = $cleanup->advance($pdo, 7, $first['id'], $audit);
verify($repeated === $completed, 'Repeated completion returns the existing result.');
verify((int) $pdo->query('SELECT COUNT(*) FROM admin_action_log')->fetchColumn() === 1, 'Completion writes exactly one audit and rolls back failed audit rows.');

echo "Bulk log cleanup passed (snapshot, bounded steps and dependencies, rollback, retry and shared state).\n";
