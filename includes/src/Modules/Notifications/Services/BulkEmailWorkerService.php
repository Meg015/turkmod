<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use PDO;
use Throwable;

final class BulkEmailWorkerService
{
    public function __construct(
        private ?BulkEmailCampaignService $campaigns = null,
        private ?BulkEmailContentService $content = null,
    ) {
        $this->content ??= new BulkEmailContentService();
        $this->campaigns ??= new BulkEmailCampaignService($this->content);
    }

    /** @return array{locked:bool,prepared:int,selected:int,sent:int,failed:int,unconfirmed:int,requeued:int,campaign_id:int,errors:list<string>} */
    public function process(PDO $pdo, int $limit = 100, int $maxAttempts = 3, bool $dryRun = false, ?callable $sender = null, int $timeBudgetSeconds = 50): array
    {
        $this->campaigns->requireSchema($pdo);
        $limit = max(1, min(200, $limit));
        $maxAttempts = max(1, min(10, $maxAttempts));
        $result = [
            'locked' => false,
            'prepared' => 0,
            'selected' => 0,
            'sent' => 0,
            'failed' => 0,
            'unconfirmed' => 0,
            'requeued' => 0,
            'campaign_id' => 0,
            'errors' => [],
        ];

        if ($dryRun) {
            $preparingId = $this->campaigns->nextPreparingCampaignId($pdo);
            $campaign = $preparingId > 0 ? null : $this->selectCampaign($pdo);
            $result['campaign_id'] = $preparingId ?: (int) ($campaign['id'] ?? 0);
            if ($campaign) {
                $result['selected'] = count($this->pendingBatch($pdo, $result['campaign_id'], $limit));
            }
            return $result;
        }

        $deadline = hrtime(true) + $timeBudgetSeconds * 1_000_000_000;
        $lockStmt = $pdo->query("SELECT GET_LOCK('bulk_email_campaign_worker', 0)");
        if (!$lockStmt || (int) $lockStmt->fetchColumn() !== 1) {
            $result['locked'] = true;
            return $result;
        }

        try {
            $result['unconfirmed'] = $this->recoverInterruptedRecipients($pdo);
            if ($result['unconfirmed'] > 0) {
                $result['errors'][] = 'Önceki çalışmada sonucu doğrulanamayan alıcılar tekrar gönderilmedi.';
            }

            $preparingId = $this->campaigns->nextPreparingCampaignId($pdo);
            if ($preparingId > 0) {
                $prepared = $this->campaigns->prepareRecipientChunk($pdo, $preparingId, 1000);
                $result['prepared'] = (int) $prepared['inserted'];
                $result['campaign_id'] = $preparingId;
                if (!$prepared['complete']) {
                    return $result;
                }
            }

            $campaign = $this->selectCampaign($pdo);
            if (!$campaign) {
                return $result;
            }
            $campaignId = (int) $campaign['id'];
            $result['campaign_id'] = $campaignId;
            $update = $pdo->prepare("UPDATE bulk_email_campaigns
                SET status = 'sending', started_at = COALESCE(started_at, NOW()), updated_at = NOW()
                WHERE id = ? AND status = 'queued'");
            if ($campaign['status'] === 'queued') {
                $update->execute([$campaignId]);
                if ($update->rowCount() !== 1) {
                    return $result;
                }
            }

            $token = bin2hex(random_bytes(24));
            $rows = $this->pendingBatch($pdo, $campaignId, $limit);
            $result['selected'] = count($rows);

            foreach ($rows as $row) {
                if (hrtime(true) >= $deadline) {
                    break;
                }
                $recipientId = (int) $row['id'];
                if (!$this->startRecipient($pdo, $recipientId, $campaignId, $token)) {
                    continue;
                }

                $ok = false;
                $error = '';
                $mailResult = [];
                $subject = (string) $campaign['subject_template'];
                $body = (string) $campaign['body_html_template'];
                $attempt = (int) $row['attempt_count'] + 1;
                try {
                    $payload = $this->content->recipientPayload($row);
                    if ($sender) {
                        $message = $this->content->render($subject, $body, $payload);
                        $ok = (bool) $sender($row, $message);
                    } else {
                        $ok = $this->content->send(
                            (string) $row['recipient_email'],
                            $subject,
                            $body,
                            $payload,
                            [
                                'source' => 'bulk_email',
                                'source_key' => 'campaign:' . $campaignId,
                                'queue_id' => $recipientId,
                                'user_id' => (int) ($row['user_id'] ?? 0),
                                'recipient_name' => (string) $row['recipient_username'],
                                'attempt_no' => $attempt,
                                'max_attempts' => $maxAttempts,
                            ]
                        );
                    }
                    if (!$ok && !$sender && function_exists('appLastMailResult')) {
                        $mailResult = appLastMailResult();
                        $error = trim((string) ($mailResult['error'] ?? '')) ?: trim((string) ($mailResult['smtp_response'] ?? ''));
                    }
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                    if (function_exists('appLogException')) {
                        appLogException($e, ['source' => 'bulk_email_worker', 'campaign_id' => $campaignId, 'recipient_id' => $recipientId]);
                    }
                }

                if ($ok) {
                    $stmt = $pdo->prepare("UPDATE bulk_email_recipients
                        SET status = 'sent', sent_at = NOW(), last_error = NULL,
                            lock_token = NULL, locked_at = NULL, updated_at = NOW()
                        WHERE id = ? AND status = 'processing' AND lock_token = ?");
                    $stmt->execute([$recipientId, $token]);
                    $result['sent'] += $stmt->rowCount();
                    continue;
                }

                $error = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $error) ?? '');
                $unconfirmed = !empty($mailResult['delivery_unconfirmed']);
                $code = (int) ($mailResult['smtp_code'] ?? 0);
                $terminal = $attempt >= $maxAttempts || ($code >= 500 && $code <= 599);
                $status = $unconfirmed ? 'unconfirmed' : ($terminal ? 'failed' : 'pending');
                $error = $error !== '' ? $error : 'E-posta servisi gönderimi tamamlayamadı.';
                if ($unconfirmed) {
                    $error = 'SMTP kabulü doğrulanamadı. ' . $error;
                }
                $error = mb_substr($error, 0, 1000, 'UTF-8');
                $stmt = $pdo->prepare("UPDATE bulk_email_recipients r
                    INNER JOIN bulk_email_campaigns c ON c.id = r.campaign_id
                    SET r.status = ?,
                        r.available_at = TIMESTAMPADD(SECOND, ?, NOW()), r.last_error = ?,
                        r.lock_token = NULL, r.locked_at = NULL, r.updated_at = NOW()
                    WHERE r.id = ? AND r.status = 'processing' AND r.lock_token = ?
                        AND (? <> 'pending' OR c.status <> 'cancelled')");
                $stmt->execute([$status, $this->retryDelaySeconds($attempt), $error, $recipientId, $token, $status]);
                if ($stmt->rowCount() === 0) {
                    $cancelled = $pdo->prepare("UPDATE bulk_email_recipients
                        SET status = 'cancelled', lock_token = NULL, locked_at = NULL, updated_at = NOW()
                        WHERE id = ? AND status = 'processing' AND lock_token = ?");
                    $cancelled->execute([$recipientId, $token]);
                    continue;
                }
                if ($unconfirmed) {
                    $result['unconfirmed']++;
                    $result['errors'][] = '#' . $recipientId . ': ' . $error;
                } elseif ($terminal) {
                    $result['failed']++;
                    $result['errors'][] = '#' . $recipientId . ': ' . $error;
                } else {
                    $result['requeued']++;
                }
            }

            $this->campaigns->reconcile($pdo, $campaignId);
            return $result;
        } finally {
            try {
                $pdo->query("SELECT RELEASE_LOCK('bulk_email_campaign_worker')");
            } catch (Throwable) {
            }
        }
    }

    private function recoverInterruptedRecipients(PDO $pdo): int
    {
        // The named worker lock guarantees a previous worker no longer owns these rows.
        $campaignIds = $pdo->query("SELECT DISTINCT campaign_id FROM bulk_email_recipients WHERE status = 'processing'")->fetchAll(PDO::FETCH_COLUMN);
        $stmt = $pdo->prepare("UPDATE bulk_email_recipients
            SET status = 'unconfirmed', last_error = 'Worker kesildi. SMTP kabulü doğrulanamadı.',
                lock_token = NULL, locked_at = NULL, updated_at = NOW()
            WHERE campaign_id = ? AND status = 'processing'");
        $recovered = 0;
        foreach ($campaignIds as $campaignId) {
            $stmt->execute([(int) $campaignId]);
            $recovered += $stmt->rowCount();
            $this->campaigns->reconcile($pdo, (int) $campaignId);
        }
        return $recovered;
    }

    private function selectCampaign(PDO $pdo): ?array
    {
        $stmt = $pdo->query("SELECT * FROM bulk_email_campaigns WHERE status = 'sending' ORDER BY id ASC LIMIT 1");
        $campaign = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if ($campaign) {
            return $campaign;
        }

        $stmt = $pdo->query("SELECT * FROM bulk_email_campaigns WHERE status = 'queued' ORDER BY id ASC LIMIT 1");
        return ($stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false) ?: null;
    }

    /** @return list<array<string,mixed>> */
    private function pendingBatch(PDO $pdo, int $campaignId, int $limit): array
    {
        $stmt = $pdo->prepare("SELECT * FROM bulk_email_recipients
            WHERE campaign_id = ? AND status = 'pending' AND (available_at IS NULL OR available_at <= NOW())
            ORDER BY id ASC LIMIT ?");
        $stmt->bindValue(1, $campaignId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function startRecipient(PDO $pdo, int $recipientId, int $campaignId, string $token): bool
    {
        $eligibleUser = "u.id = r.user_id AND u.status = 'active' AND COALESCE(u.is_banned, 0) = 0
            AND u.deleted_at IS NULL AND TRIM(u.email) = r.recipient_email";
        $stmt = $pdo->prepare("UPDATE bulk_email_recipients r
            INNER JOIN bulk_email_campaigns c ON c.id = r.campaign_id
            INNER JOIN users u ON {$eligibleUser}
            SET r.status = 'processing', r.attempt_count = r.attempt_count + 1,
                r.lock_token = ?, r.locked_at = NOW(), r.updated_at = NOW()
            WHERE r.id = ? AND c.id = ? AND c.status = 'sending' AND r.status = 'pending'");
        $stmt->execute([$token, $recipientId, $campaignId]);
        if ($stmt->rowCount() === 1) {
            return true;
        }

        $skip = $pdo->prepare("UPDATE bulk_email_recipients r
            INNER JOIN bulk_email_campaigns c ON c.id = r.campaign_id
            LEFT JOIN users u ON {$eligibleUser}
            SET r.status = 'cancelled', r.last_error = 'Alıcının hesabı veya e-posta adresi değişti.', r.updated_at = NOW()
            WHERE r.id = ? AND c.id = ? AND c.status = 'sending' AND r.status = 'pending' AND u.id IS NULL");
        $skip->execute([$recipientId, $campaignId]);
        return false;
    }

    private function retryDelaySeconds(int $attempt): int
    {
        return match ($attempt) {
            1 => 60,
            2 => 300,
            default => 900,
        };
    }
}
