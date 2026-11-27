<?php

declare(strict_types=1);

use App\Modules\Notifications\Services\BulkEmailCampaignService;
use App\Modules\Notifications\Services\BulkEmailWorkerService;

require_once dirname(__DIR__) . '/includes/autoloader.php';

function verifyBulkEmail(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$pdo = new PDO(
    'mysql:host=127.0.0.1;port=' . (int) (getenv('BULK_EMAIL_TEST_MYSQL_PORT') ?: 3306) . ';charset=utf8mb4',
    getenv('BULK_EMAIL_TEST_MYSQL_USER') ?: 'root',
    getenv('BULK_EMAIL_TEST_MYSQL_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$database = 'turkmod_bulk_email_test_' . bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    $pdo->exec("USE `{$database}`");
    $pdo->exec("CREATE TABLE users (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY, username VARCHAR(30) NOT NULL,
        email VARCHAR(255) NOT NULL, status VARCHAR(50) NOT NULL DEFAULT 'active',
        is_banned TINYINT NOT NULL DEFAULT 0, deleted_at TIMESTAMP NULL
    ) ENGINE=InnoDB");
    $migration = require dirname(__DIR__) . '/includes/src/Modules/Notifications/Database/migrations/2026_08_08_0001_create_bulk_email_campaign_tables.php';
    $migration->up($pdo);
    $insert = $pdo->prepare('INSERT INTO users (id, username, email) VALUES (?, ?, ?)');
    $pdo->beginTransaction();
    for ($id = 1; $id <= 8000; $id++) {
        $insert->execute([$id, 'Member ' . $id, "member{$id}@example.test"]);
    }
    $insert->execute([8001, 'Invalid address', 'invalid']);
    $pdo->commit();

    $campaigns = new BulkEmailCampaignService();
    $worker = new BulkEmailWorkerService($campaigns);
    $campaignId = $campaigns->saveDraft($pdo, 1, 'Hello {{username}}', '<p>Campaign for {{email}}</p>');
    $campaigns->beginPreparation($pdo, $campaignId);
    $campaigns->prepareRecipientChunk($pdo, $campaignId);
    $duplicate = $campaigns->startCampaign($pdo, 1, 'Hello {{username}}', '<p>Campaign for {{email}}</p>');
    verifyBulkEmail($duplicate === ['id' => $campaignId, 'started' => false], 'Repeated start without a draft ID must reuse the identical active campaign.');
    $replayed = $campaigns->startCampaign($pdo, 1, 'Hello {{username}}', '<p>Campaign for {{email}}</p>', $campaignId);
    verifyBulkEmail($replayed === $duplicate, 'Repeated start with a draft ID must reuse the started campaign.');
    $unexpectedSend = static function (): bool {
        throw new LogicException('Unexpected attempt to send.');
    };
    $before = $campaigns->find($pdo, $campaignId);
    $worker->process($pdo, 100, 3, true, $unexpectedSend);
    verifyBulkEmail($campaigns->find($pdo, $campaignId) === $before, 'Dry run must leave a preparing campaign unchanged.');
    for ($chunk = 0; $chunk < 8; $chunk++) {
        $campaigns->prepareRecipientChunk($pdo, $campaignId);
    }
    $before = $campaigns->find($pdo, $campaignId);
    $dryRun = $worker->process($pdo, 100, 3, true, $unexpectedSend);
    verifyBulkEmail($dryRun['selected'] === 100 && $campaigns->find($pdo, $campaignId) === $before, 'Dry run must count a queued batch without changing its state.');
    verifyBulkEmail((int) $before['recipient_total'] === 8000, 'Exactly 8,000 eligible recipients are queued.');

    $sentTo = [];
    $sender = static function (array $recipient, array $message) use (&$sentTo): bool {
        $id = (int) $recipient['user_id'];
        if (isset($sentTo[$id]) || $message['subject'] !== 'Hello Member ' . $id) {
            throw new LogicException("Duplicate or incorrect delivery for user {$id}.");
        }
        $sentTo[$id] = true;
        return true;
    };
    $interruptedSend = static function (array $recipient, array $message) use ($pdo, $sender): bool {
        $sender($recipient, $message);
        // Simulate storage failing after the mail transport accepted the first message.
        $pdo->exec("CREATE TRIGGER fail_recipient_ack BEFORE UPDATE ON bulk_email_recipients
            FOR EACH ROW BEGIN IF NEW.status = 'sent' THEN SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'test interruption after SMTP'; END IF; END");
        return true;
    };
    try {
        $worker->process($pdo, 100, 3, false, $interruptedSend);
        throw new LogicException('The interruption did not reach the worker.');
    } catch (PDOException $exception) {
        verifyBulkEmail(str_contains($exception->getMessage(), 'test interruption after SMTP'), 'The failure must occur when recording a successful delivery.');
    }
    $pdo->exec('DROP TRIGGER fail_recipient_ack');
    $pdo->exec("UPDATE bulk_email_recipients SET locked_at = DATE_SUB(NOW(), INTERVAL 21 MINUTE) WHERE status = 'processing'");
    $result = $worker->process($pdo, 100, 3, false, $sender);
    verifyBulkEmail($result['sent'] === 100 && $result['unconfirmed'] === 1 && !empty($sentTo[101]), 'Recovery must isolate the interrupted recipient and send the rest of the batch right away.');

    $campaigns->pause($pdo, $campaignId);
    verifyBulkEmail($worker->process($pdo, 100, 3, false, $unexpectedSend)['selected'] === 0, 'Paused campaigns must not select recipients.');
    $campaigns->resume($pdo, $campaignId);
    verifyBulkEmail($pdo->exec("UPDATE users SET email = 'changed@example.test' WHERE id = 102") === 1, 'The queued email address changes after snapshot.');

    $attempts = 0;
    $temporaryFailure = static function (array $recipient, array $message) use ($sender, &$attempts): bool {
        if ((int) $recipient['user_id'] === 103 && ++$attempts === 1) {
            return false;
        }
        return $sender($recipient, $message);
    };
    $pdo->exec("SET time_zone = '+08:00'");
    date_default_timezone_set('UTC');
    $result = $worker->process($pdo, 100, 3, false, $temporaryFailure);
    verifyBulkEmail($result['requeued'] === 1 && !isset($sentTo[102]) && !isset($sentTo[103]), 'A changed address is skipped and a definite temporary failure is queued for retry.');
    $retryDelay = (int) $pdo->query('SELECT TIMESTAMPDIFF(SECOND, NOW(), available_at) FROM bulk_email_recipients WHERE user_id = 103')->fetchColumn();
    verifyBulkEmail($retryDelay >= 55 && $retryDelay <= 60, 'Retry delay uses the database time zone.');
    $pdo->exec('UPDATE bulk_email_recipients SET available_at = NOW() WHERE user_id = 103');
    for ($batch = 0; $batch < 80; $batch++) {
        if ($worker->process($pdo, 100, 3, false, $temporaryFailure)['selected'] === 0) {
            break;
        }
    }
    $result = $campaigns->progress($pdo, $campaignId);
    verifyBulkEmail(count($sentTo) === 7999 && !isset($sentTo[102]) && $attempts === 2, 'All 7,999 remaining eligible addresses receive one message each.');
    verifyBulkEmail($result['status'] === 'completed' && $result['completed_at'] !== null && $result['progress_percent'] === 100, 'A fully processed campaign is completed and timestamped.');
    verifyBulkEmail((int) $result['sent_count'] === 7998 && (int) $result['cancelled_count'] === 1 && $result['unconfirmed_count'] === 1, 'Completion accounts for accepted, skipped, and uncertain recipients.');
    try {
        $campaigns->retryFailed($pdo, $campaignId);
        throw new LogicException('An uncertain delivery was offered for retry.');
    } catch (RuntimeException) {
        // Only definite failures can be retried.
    }
    verifyBulkEmail($campaigns->startCampaign($pdo, 1, 'Hello {{username}}', '<p>Campaign for {{email}}</p>', $campaignId) === $duplicate, 'Replaying the start of a completed draft must not create another campaign.');

    $cancelled = $campaigns->startCampaign($pdo, 1, 'Cancel during send', '<p>Campaign content</p>');
    $cancelId = $cancelled['id'];
    do {
        $prepared = $campaigns->prepareRecipientChunk($pdo, $cancelId, 2000);
    } while (!$prepared['complete']);
    $cancelInFlight = static function () use ($campaigns, $pdo, $cancelId): bool {
        $campaigns->cancel($pdo, $cancelId);
        return false;
    };
    $result = $worker->process($pdo, 1, 3, false, $cancelInFlight);
    verifyBulkEmail($result['requeued'] === 0 && (int) $campaigns->progress($pdo, $cancelId)['cancelled_count'] === 8000, 'Cancelling during a temporary failure must leave no pending retries.');

    echo "PASS: 8,000 recipients, dry run, duplicate start, interruption, pause/resume, changed address, retry, cancellation and completion.\n";
} finally {
    $pdo->exec("DROP DATABASE `{$database}`");
}
