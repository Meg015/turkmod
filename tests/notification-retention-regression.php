<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/autoloader.php';

use App\Modules\Notifications\Services\NotificationRetentionService;

$checks = 0;
$failures = 0;
function verify(bool $ok, string $name): void
{
    global $checks, $failures;
    $checks++;
    if (!$ok) {
        $failures++;
        fwrite(STDERR, "FAIL: {$name}\n");
    }
}

if (!class_exists(NotificationRetentionService::class)) {
    verify(false, 'Explicit notification retention cleanup service exists');
    exit(1);
}

function fixture(array $dependents = ['notification_email_queue', 'notification_reads', 'notification_dismissals']): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE notifications(id INTEGER PRIMARY KEY, user_id INTEGER, is_global INTEGER, created_at TEXT)');
    $pdo->exec("INSERT INTO notifications VALUES
        (1, 7, 0, '2026-10-21 12:00:00'),
        (2, NULL, 1, '2026-10-22 11:59:59'),
        (3, 7, 0, '2026-11-21 11:00:00'),
        (4, NULL, 1, '2026-10-22 12:00:01'),
        (5, NULL, 1, '2026-10-22 12:00:00'),
        (6, 7, 0, NULL)");
    foreach ($dependents as $table) {
        $pdo->exec("CREATE TABLE {$table}(id INTEGER PRIMARY KEY, notification_id INTEGER, user_id INTEGER, FOREIGN KEY(notification_id) REFERENCES notifications(id) ON DELETE RESTRICT)");
        $pdo->exec("INSERT INTO {$table}(id,notification_id,user_id) SELECT id,id,7 FROM notifications");
    }
    $pdo->exec('CREATE TABLE messages(id INTEGER PRIMARY KEY, content TEXT)');
    $pdo->exec("INSERT INTO messages VALUES(1,'Keep private message')");
    $pdo->exec('CREATE TABLE admin_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT)');
    $pdo->exec("INSERT INTO admin_settings VALUES('notif_retention_days','30')");
    return $pdo;
}

function ids(PDO $pdo, string $table): array
{
    return array_map('intval', $pdo->query("SELECT id FROM {$table} ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
}

function frozenService(): NotificationRetentionService
{
    return new NotificationRetentionService(new DateTimeImmutable('2026-11-21 12:00:00', new DateTimeZone('UTC')));
}

$service = frozenService();
$pdo = fixture();
verify($service->purge($pdo, 30) === 2, 'Returns the number of expired notifications rather than deleted dependencies');
verify(ids($pdo, 'notifications') === [3, 4, 5, 6], 'Strict cutoff removes expired global and direct notifications while preserving recent and exact boundary records');
foreach (['notification_email_queue', 'notification_reads', 'notification_dismissals'] as $table) {
    verify(ids($pdo, $table) === [3, 4, 5, 6], "Deletes {$table} dependencies only for expired notification IDs");
}
verify($pdo->query('SELECT content FROM messages')->fetchColumn() === 'Keep private message', 'Private message content is unrelated to retention cleanup');
verify($pdo->query('SELECT setting_value FROM admin_settings')->fetchColumn() === '30', 'Explicit cleanup leaves retention configuration unchanged');
verify(!$pdo->inTransaction(), 'Successful cleanup closes its own transaction');
verify($service->purge($pdo, 30) === 0, 'Repeating cleanup after removal reports no expired records');

foreach ([0, -1, -500] as $days) {
    $pdo = fixture();
    verify($service->purge($pdo, $days) === 0, "Retention {$days} means unlimited and deletes nothing");
    verify(ids($pdo, 'notifications') === [1, 2, 3, 4, 5, 6], 'Unlimited retention preserves every notification');
    verify(ids($pdo, 'notification_email_queue') === [1, 2, 3, 4, 5, 6], 'Unlimited retention preserves queued delivery history');
}
$empty = new PDO('sqlite::memory:');
verify($service->purge($empty, 0) === 0, 'Unlimited retention does not even require notification tables');
$pdo = fixture();
try {
    $service->purge($pdo, 3651);
    verify(false, 'Out of range retention is rejected');
} catch (InvalidArgumentException) {
    verify(true, 'Out of range retention is rejected');
}
verify(ids($pdo, 'notifications') === [1, 2, 3, 4, 5, 6] && !$pdo->inTransaction(), 'Invalid days never open a transaction or remove data');
$pdo->exec("INSERT INTO notifications VALUES(7,7,0,'2000-01-01 00:00:00')");
verify($service->purge($pdo, 3650) === 1, 'Maximum supported retention of 3650 days remains valid');

foreach ([[], ['notification_reads'], ['notification_email_queue', 'notification_dismissals']] as $optionalTables) {
    $pdo = fixture($optionalTables);
    verify($service->purge($pdo, 30) === 2, 'Cleanup works with any optional history tables absent');
    verify(ids($pdo, 'notifications') === [3, 4, 5, 6], 'Missing optional tables do not change expiration rules');
    foreach ($optionalTables as $table) {
        verify(ids($pdo, $table) === [3, 4, 5, 6], 'Available dependent tables still receive scoped cleanup');
    }
}

foreach (['notification_reads', 'notifications'] as $failureTable) {
    $pdo = fixture();
    $pdo->exec("CREATE TRIGGER fail_cleanup BEFORE DELETE ON {$failureTable} WHEN OLD.id = 2 BEGIN SELECT RAISE(ABORT, 'cleanup denied'); END");
    try {
        $service->purge($pdo, 30);
        verify(false, "Deletion failure in {$failureTable} propagates");
    } catch (PDOException) {
        verify(true, "Deletion failure in {$failureTable} propagates");
    }
    foreach (['notifications', 'notification_email_queue', 'notification_reads', 'notification_dismissals'] as $table) {
        verify(ids($pdo, $table) === [1, 2, 3, 4, 5, 6], "Failure in {$failureTable} rolls back all deletion from {$table}");
    }
    verify(!$pdo->inTransaction(), 'Failed cleanup closes its owned transaction after rollback');
}

$pdo = fixture();
$pdo->beginTransaction();
$pdo->exec("UPDATE messages SET content='Caller uncommitted content'");
try {
    $service->purge($pdo, 30);
    verify(false, 'Cleanup rejects a transaction owned by the caller');
} catch (RuntimeException) {
    verify(true, 'Cleanup rejects a transaction owned by the caller');
}
verify($pdo->inTransaction(), 'Rejected cleanup leaves caller transaction open');
verify($pdo->query('SELECT content FROM messages')->fetchColumn() === 'Caller uncommitted content', 'Rejected cleanup does not roll back caller changes');
verify(ids($pdo, 'notifications') === [1, 2, 3, 4, 5, 6], 'Rejected cleanup does not remove notification history');
verify($service->purge($pdo, 0) === 0 && $pdo->inTransaction(), 'Unlimited no-op leaves caller transaction untouched');
$pdo->rollBack();
verify($pdo->query('SELECT content FROM messages')->fetchColumn() === 'Keep private message', 'Caller can still roll back its own uncommitted changes');

$pdo = fixture([]);
$pdo->exec('DELETE FROM notifications');
$pdo->exec("INSERT INTO notifications VALUES (1,7,0,datetime('now','-31 days')),(2,NULL,1,datetime('now','-1 hour'))");
verify((new NotificationRetentionService())->purge($pdo, 30) === 1, 'Default cleanup uses the database clock to calculate expiration');
verify(ids($pdo, 'notifications') === [2], 'Default database-clock path preserves recent records');

// More than SQLite's conservative placeholder limit exercises bounded deletion batches.
$pdo = fixture([]);
$insert = $pdo->prepare("INSERT INTO notifications VALUES (?,7,0,'2000-01-01 00:00:00')");
for ($id = 7; $id <= 1106; $id++) {
    $insert->execute([$id]);
}
verify($service->purge($pdo, 30) === 1102, 'Large cleanup batches retain an accurate notification count');
verify(ids($pdo, 'notifications') === [3, 4, 5, 6], 'Large cleanup deletes only the selected expired IDs');

fwrite(STDOUT, "{$checks} checks, {$failures} failures\n");
exit($failures > 0 ? 1 : 0);
