<?php

declare(strict_types=1);

namespace App\Modules\Messages\Services;

use App\Core\Realtime\WebSocketBroadcaster;
use App\Engine\UserActivity\UserPresence;
use PDO;
use Throwable;

final class MessageService
{
    private const SCHEMA_UNAVAILABLE_MESSAGE = 'Mesajlasma altyapisi henuz hazir degil. Lutfen yoneticiyle iletisime gecin.';

    /** @var callable|null */
    private $notificationDispatcher;

    /** @var callable(string,string):string */
    private $routeUrlResolver;

    /** @var array<int,bool> */
    private array $schemaReadyByConnection = [];

    /** @var array<int,bool> */
    private array $typingColumnByConnection = [];

    private UserPresence $presence;

    public function __construct(
        private ?MessageSchemaService $schema = null,
        ?callable $notificationDispatcher = null,
        ?callable $routeUrlResolver = null,
        ?UserPresence $presence = null,
    ) {
        $this->schema ??= new MessageSchemaService();
        $this->notificationDispatcher = $notificationDispatcher;
        $this->presence = $presence ?? new UserPresence();
        $this->routeUrlResolver = $routeUrlResolver ?? static function (string $routeKey, string $baseUri): string {
            if (function_exists('routePublicStaticUrl')) {
                return routePublicStaticUrl($routeKey);
            }

            return rtrim($baseUri, '/') . '/mesajlar';
        };
    }

    public function ensureSchema(PDO $pdo, bool $respectRuntimeGate = true): void
    {
        $key = spl_object_id($pdo);

        $this->schema->ensureSchema($pdo, $respectRuntimeGate);

        $this->schemaReadyByConnection[$key] = $this->hasRequiredTables($pdo);
    }

    public function isSchemaReady(PDO $pdo, bool $attemptEnsure = true): bool
    {
        $key = spl_object_id($pdo);
        if ($attemptEnsure) {
            $this->ensureSchema($pdo, true);
        }

        if (!array_key_exists($key, $this->schemaReadyByConnection)) {
            $this->schemaReadyByConnection[$key] = $this->hasRequiredTables($pdo);
        }

        return $this->schemaReadyByConnection[$key];
    }

    public function unavailableMessage(): string
    {
        return self::SCHEMA_UNAVAILABLE_MESSAGE;
    }

    public function canonicalThreadKey(int $leftUserId, int $rightUserId): string
    {
        $low = min($leftUserId, $rightUserId);
        $high = max($leftUserId, $rightUserId);

        return $low . ':' . $high;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function threadForUser(PDO $pdo, int $userId, int $threadId, string $baseUri = ''): ?array
    {
        if ($userId <= 0 || $threadId <= 0) {
            return null;
        }

        if (!$this->isSchemaReady($pdo)) {
            return null;
        }

        $typingSelect = $this->participantTypingSelectSql($pdo, 'other_p');
        $otherUserNameSql = $this->userDisplayNameSql($pdo, 'u');
        $otherUserAvatarSql = $this->userColumnSql($pdo, 'avatar', 'u');

        try {
            $stmt = $pdo->prepare("
            SELECT
                t.id AS thread_id,
                t.thread_key,
                t.last_message_id,
                t.last_message_at,
                t.created_at AS thread_created_at,
                self_p.last_read_message_id AS self_last_read_message_id,
                self_p.cleared_through_message_id AS self_cleared_through_message_id,
                other_p.user_id AS with_user_id,
                other_p.last_read_message_id AS with_last_read_message_id,
                {$typingSelect} AS with_typing_at,
                other_p.last_read_at AS with_last_read_at,
                {$otherUserNameSql} AS with_user_name,
                {$otherUserAvatarSql} AS with_user_avatar,
                u.status AS with_user_status,
                u.is_banned AS with_user_is_banned,
                u.deleted_at AS with_user_deleted_at,
                u.last_activity_at AS with_user_last_activity_at,
                lm.sender_user_id AS last_sender_user_id,
                lm.body AS last_message_body,
                lm.created_at AS last_message_created_at,
                (
                    SELECT COUNT(*)
                    FROM message_messages mm
                    WHERE mm.thread_id = t.id
                      AND mm.sender_user_id <> :user_id_unread
                      AND mm.id > self_p.cleared_through_message_id
                      AND (self_p.last_read_message_id IS NULL OR mm.id > self_p.last_read_message_id)
                ) AS unread_count
            FROM message_thread_participants self_p
            INNER JOIN message_threads t ON t.id = self_p.thread_id
            INNER JOIN message_thread_participants other_p ON other_p.thread_id = t.id AND other_p.user_id <> self_p.user_id
            LEFT JOIN users u ON u.id = other_p.user_id
            LEFT JOIN message_messages lm ON lm.id = t.last_message_id
            WHERE self_p.user_id = :user_id
              AND t.id = :thread_id
              AND EXISTS (
                  SELECT 1
                  FROM message_messages visible_mm
                  WHERE visible_mm.thread_id = t.id
                    AND visible_mm.id > self_p.cleared_through_message_id
              )
            LIMIT 1
        ");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id_unread', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':thread_id', $threadId, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
        } catch (Throwable $exception) {
            if (function_exists('appLogException')) {
                appLogException($exception, ['source' => 'MessageService::threadForUser', 'thread_id' => $threadId, 'user_id' => $userId]);
            }

            return null;
        }

        return $this->decorateThreadRow($row, $userId, $baseUri);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listThreads(PDO $pdo, int $userId, int $limit = 50, string $baseUri = ''): array
    {
        if ($userId <= 0) {
            return [];
        }

        if (!$this->isSchemaReady($pdo)) {
            return [];
        }
        $limit = max(1, min(100, $limit));

        $typingSelect = $this->participantTypingSelectSql($pdo, 'other_p');
        $otherUserNameSql = $this->userDisplayNameSql($pdo, 'u');
        $otherUserAvatarSql = $this->userColumnSql($pdo, 'avatar', 'u');

        try {
            $stmt = $pdo->prepare("
            SELECT
                t.id AS thread_id,
                t.thread_key,
                t.last_message_id,
                t.last_message_at,
                t.created_at AS thread_created_at,
                self_p.last_read_message_id AS self_last_read_message_id,
                self_p.cleared_through_message_id AS self_cleared_through_message_id,
                other_p.user_id AS with_user_id,
                other_p.last_read_message_id AS with_last_read_message_id,
                {$typingSelect} AS with_typing_at,
                other_p.last_read_at AS with_last_read_at,
                {$otherUserNameSql} AS with_user_name,
                {$otherUserAvatarSql} AS with_user_avatar,
                u.status AS with_user_status,
                u.is_banned AS with_user_is_banned,
                u.deleted_at AS with_user_deleted_at,
                u.last_activity_at AS with_user_last_activity_at,
                lm.sender_user_id AS last_sender_user_id,
                lm.body AS last_message_body,
                lm.created_at AS last_message_created_at,
                (
                    SELECT COUNT(*)
                    FROM message_messages mm
                    WHERE mm.thread_id = t.id
                      AND mm.sender_user_id <> :user_id_unread
                      AND mm.id > self_p.cleared_through_message_id
                      AND (self_p.last_read_message_id IS NULL OR mm.id > self_p.last_read_message_id)
                ) AS unread_count
            FROM message_thread_participants self_p
            INNER JOIN message_threads t ON t.id = self_p.thread_id
            INNER JOIN message_thread_participants other_p ON other_p.thread_id = t.id AND other_p.user_id <> self_p.user_id
            LEFT JOIN users u ON u.id = other_p.user_id
            LEFT JOIN message_messages lm ON lm.id = t.last_message_id
            WHERE self_p.user_id = :user_id
              AND EXISTS (
                  SELECT 1
                  FROM message_messages visible_mm
                  WHERE visible_mm.thread_id = t.id
                    AND visible_mm.id > self_p.cleared_through_message_id
              )
            ORDER BY COALESCE(t.last_message_at, t.created_at) DESC, t.id DESC
            LIMIT :limit
        ");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id_unread', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $exception) {
            if (function_exists('appLogException')) {
                appLogException($exception, ['source' => 'MessageService::listThreads', 'user_id' => $userId]);
            }

            return [];
        }

        $threads = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $threads[] = $this->decorateThreadRow($row, $userId, $baseUri);
        }

        return $threads;
    }

    /**
     * @return array<string,mixed>
     */
    public function dropdownPayload(PDO $pdo, int $userId, int $limit = 6, string $baseUri = ''): array
    {
        if (!$this->isSchemaReady($pdo)) {
            return [
                'ok' => false,
                'message' => self::SCHEMA_UNAVAILABLE_MESSAGE,
                'unread_count' => 0,
                'latest' => [],
            ];
        }

        return [
            'ok' => true,
            'unread_count' => $this->unreadCount($pdo, $userId),
            'latest' => $this->listThreads($pdo, $userId, $limit, $baseUri),
        ];
    }

    public function unreadCount(PDO $pdo, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        if (!$this->isSchemaReady($pdo)) {
            return 0;
        }

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(unread_per_thread), 0) AS unread_total
            FROM (
                SELECT
                    (
                        SELECT COUNT(*)
                        FROM message_messages mm
                        WHERE mm.thread_id = self_p.thread_id
                          AND mm.sender_user_id <> :user_id_unread
                          AND mm.id > self_p.cleared_through_message_id
                          AND (self_p.last_read_message_id IS NULL OR mm.id > self_p.last_read_message_id)
                    ) AS unread_per_thread
                FROM message_thread_participants self_p
                WHERE self_p.user_id = :user_id
            ) unread_counts
        ");
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id_unread', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function openThread(PDO $pdo, int $userId, int $threadId, string $baseUri = ''): ?array
    {
        if ($userId <= 0 || $threadId <= 0) {
            return null;
        }

        if (!$this->isSchemaReady($pdo)) {
            return null;
        }

        $thread = $this->threadForUser($pdo, $userId, $threadId, $baseUri);
        if ($thread === null) {
            return null;
        }

        $markedUnreadCount = $this->markThreadReadOnOpen($pdo, $threadId, $userId);
        $thread = $this->threadForUser($pdo, $userId, $threadId, $baseUri);
        if ($thread === null) {
            return null;
        }

        $clearedThroughMessageId = (int) ($thread['self_cleared_through_message_id'] ?? 0);
        $messages = $this->fetchThreadMessages($pdo, $threadId, $clearedThroughMessageId, 300);
        $withCursor = isset($thread['with_last_read_message_id']) ? (int) $thread['with_last_read_message_id'] : 0;
        $withReadAt = (string) ($thread['with_last_read_at'] ?? '');

        return [
            'thread' => $thread,
            'messages' => $this->decorateMessages($messages, $userId, $withCursor, $withReadAt),
            'marked_unread_count' => $markedUnreadCount,
        ];
    }

    /**
     * @return array{success:bool,message:string,thread_id:int,message_id:int}
     */
    public function sendMessage(PDO $pdo, int $senderUserId, int $targetUserId, string $body, string $baseUri = '', bool $notifyRecipient = true, bool $allowInactiveRecipient = false): array
    {
        if ($senderUserId <= 0) {
            return ['success' => false, 'message' => 'Mesaj gonderebilmek icin giris yapmalisiniz.', 'thread_id' => 0, 'message_id' => 0];
        }

        if ($targetUserId <= 0) {
            return ['success' => false, 'message' => 'Gecerli bir kullanici secilmedi.', 'thread_id' => 0, 'message_id' => 0];
        }

        if ($senderUserId === $targetUserId) {
            return ['success' => false, 'message' => 'Kendinize mesaj gonderemezsiniz.', 'thread_id' => 0, 'message_id' => 0];
        }

        if (!$this->isSchemaReady($pdo)) {
            return ['success' => false, 'message' => self::SCHEMA_UNAVAILABLE_MESSAGE, 'thread_id' => 0, 'message_id' => 0];
        }

        $targetUser = $this->lookupUser($pdo, $targetUserId);
        if (!$this->isUserMessageEligible($targetUser, $allowInactiveRecipient)) {
            return ['success' => false, 'message' => 'Mesaj gonderilecek kullanici su anda uygun degil.', 'thread_id' => 0, 'message_id' => 0];
        }

        $threadId = $this->getOrCreateThreadByUser($pdo, $senderUserId, $targetUserId);
        if ($threadId <= 0) {
            return ['success' => false, 'message' => 'Sohbet acilamadi.', 'thread_id' => 0, 'message_id' => 0];
        }

        return $this->persistMessage($pdo, $senderUserId, $targetUserId, $threadId, $body, $baseUri, $notifyRecipient);
    }

    /**
     * @return array{success:bool,message:string,thread_id:int,message_id:int}
     */
    public function sendMessageToThread(PDO $pdo, int $senderUserId, int $threadId, string $body, string $baseUri = ''): array
    {
        if ($senderUserId <= 0) {
            return ['success' => false, 'message' => 'Mesaj gonderebilmek icin giris yapmalisiniz.', 'thread_id' => 0, 'message_id' => 0];
        }

        if (!$this->isSchemaReady($pdo)) {
            return ['success' => false, 'message' => self::SCHEMA_UNAVAILABLE_MESSAGE, 'thread_id' => 0, 'message_id' => 0];
        }

        $thread = $this->threadForUser($pdo, $senderUserId, $threadId, $baseUri);
        if ($thread === null) {
            return ['success' => false, 'message' => 'Sohbet bulunamadi.', 'thread_id' => 0, 'message_id' => 0];
        }

        $targetUserId = (int) ($thread['with_user_id'] ?? 0);
        if ($targetUserId <= 0 || $targetUserId === $senderUserId) {
            return ['success' => false, 'message' => 'Sohbet katilimcisi gecersiz.', 'thread_id' => 0, 'message_id' => 0];
        }

        $targetUser = $this->lookupUser($pdo, $targetUserId);
        if (!$this->isUserMessageEligible($targetUser)) {
            return ['success' => false, 'message' => 'Mesaj gonderilecek kullanici su anda uygun degil.', 'thread_id' => 0, 'message_id' => 0];
        }

        return $this->persistMessage($pdo, $senderUserId, $targetUserId, $threadId, $body, $baseUri);
    }

    public function getOrCreateThreadByUser(PDO $pdo, int $userId, int $otherUserId): int
    {
        if ($userId <= 0 || $otherUserId <= 0 || $userId === $otherUserId) {
            return 0;
        }

        if (!$this->isSchemaReady($pdo)) {
            return 0;
        }

        $threadKey = $this->canonicalThreadKey($userId, $otherUserId);
        $existingId = $this->threadIdByKey($pdo, $threadKey);
        if ($existingId > 0) {
            $this->ensureParticipants($pdo, $existingId, $userId, $otherUserId);

            return $existingId;
        }

        $nowSql = $this->schema->nowSql($pdo);
        $insertSql = "INSERT INTO message_threads (thread_key, created_at, updated_at) VALUES (:thread_key, {$nowSql}, {$nowSql})";

        try {
            $ownsTransaction = false;
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $ownsTransaction = true;
            }

            try {
                $insert = $pdo->prepare($insertSql);
                $insert->execute(['thread_key' => $threadKey]);
            } catch (Throwable) {
                // Duplicate thread_key can happen under race conditions; read existing id below.
            }

            $threadId = $this->threadIdByKey($pdo, $threadKey);
            if ($threadId > 0) {
                $this->ensureParticipants($pdo, $threadId, $userId, $otherUserId);
            }

            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return $threadId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return 0;
        }
    }

    public function markAllRead(PDO $pdo, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        if (!$this->isSchemaReady($pdo)) {
            return 0;
        }

        $stmt = $pdo->prepare("
            SELECT
                self_p.thread_id,
                self_p.last_read_message_id,
                MAX(CASE
                    WHEN mm.sender_user_id <> :user_id_other
                     AND mm.id > self_p.cleared_through_message_id
                    THEN mm.id
                    ELSE NULL
                END) AS max_other_message_id
            FROM message_thread_participants self_p
            LEFT JOIN message_messages mm ON mm.thread_id = self_p.thread_id
            WHERE self_p.user_id = :user_id
            GROUP BY self_p.thread_id, self_p.last_read_message_id, self_p.cleared_through_message_id
        ");
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id_other', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($rows === []) {
            return 0;
        }

        $updatedThreads = 0;
        $readBoundaries = [];
        $nowSql = $this->schema->nowSql($pdo);
        $update = $pdo->prepare("
            UPDATE message_thread_participants
            SET last_read_message_id = :last_read_message_id,
                last_read_at = {$nowSql},
                updated_at = {$nowSql}
            WHERE thread_id = :thread_id
              AND user_id = :user_id
              AND (last_read_message_id IS NULL OR last_read_message_id < :read_boundary)
        ");

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $threadId = (int) ($row['thread_id'] ?? 0);
            $currentCursor = isset($row['last_read_message_id']) ? (int) $row['last_read_message_id'] : 0;
            $maxOtherMessageId = isset($row['max_other_message_id']) ? (int) $row['max_other_message_id'] : 0;

            if ($threadId <= 0) {
                continue;
            }
            $readBoundaries[$threadId] = max($currentCursor, $maxOtherMessageId);
            if ($maxOtherMessageId <= $currentCursor) {
                continue;
            }

            $update->execute([
                'last_read_message_id' => $maxOtherMessageId,
                'thread_id' => $threadId,
                'user_id' => $userId,
                'read_boundary' => $maxOtherMessageId,
            ]);
            if ($update->rowCount() > 0) {
                $updatedThreads++;
            }
        }

        foreach (array_chunk($readBoundaries, 100, true) as $boundaries) {
            $this->markThreadsNotificationsRead($pdo, $userId, $boundaries);
        }
        return $updatedThreads;
    }

    /**
     * @param list<int|string> $threadIds
     */
    public function markThreadsRead(PDO $pdo, int $userId, array $threadIds): int
    {
        if ($userId <= 0 || $threadIds === [] || !$this->isSchemaReady($pdo)) {
            return 0;
        }

        $uniqueThreadIds = [];
        foreach ($threadIds as $threadId) {
            $threadId = (int) $threadId;
            if ($threadId > 0) {
                $uniqueThreadIds[$threadId] = $threadId;
            }
        }

        if ($uniqueThreadIds === []) {
            return 0;
        }

        $updatedThreads = 0;
        foreach ($uniqueThreadIds as $threadId) {
            if ($this->markThreadReadOnOpen($pdo, $threadId, $userId) > 0) {
                $updatedThreads++;
            }
        }

        return $updatedThreads;
    }

    /**
     * @return array{success:bool,message:string,thread_id:int,cleared_through_message_id:int}
     */
    public function clearThreadForUser(PDO $pdo, int $threadId, int $userId): array
    {
        $result = $this->clearThreadsForUser($pdo, [$threadId], $userId);

        return [
            'success' => $result['success'],
            'message' => $result['message'],
            'thread_id' => $result['success'] ? $threadId : 0,
            'cleared_through_message_id' => $result['boundaries'][$threadId] ?? 0,
        ];
    }

    /**
     * @param list<int> $threadIds
     * @return array{success:bool,message:string,boundaries:array<int,int>}
     */
    public function clearThreadsForUser(PDO $pdo, array $threadIds, int $userId): array
    {
        $failure = ['success' => false, 'message' => 'Sohbet bulunamadı.', 'boundaries' => []];
        if ($userId <= 0 || $threadIds === [] || count($threadIds) > 100 || !$this->isSchemaReady($pdo)) {
            return $failure;
        }
        foreach ($threadIds as $threadId) {
            if (!is_int($threadId) || $threadId <= 0) {
                return $failure;
            }
        }
        $threadIds = array_values(array_unique($threadIds));
        sort($threadIds, SORT_NUMERIC);

        $placeholders = implode(',', array_fill(0, count($threadIds), '?'));
        $ownsTransaction = !$pdo->inTransaction();
        try {
            $ownsTransaction ? $pdo->beginTransaction() : $pdo->exec('SAVEPOINT message_clear_batch');
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $participants = $pdo->prepare("
                SELECT thread_id, cleared_through_message_id
                FROM message_thread_participants
                WHERE user_id = ? AND thread_id IN ({$placeholders})
                ORDER BY thread_id{$lock}
            ");
            $participants->execute([$userId, ...$threadIds]);
            $previousBoundaries = $participants->fetchAll(PDO::FETCH_KEY_PAIR);
            if (count($previousBoundaries) !== count($threadIds)) {
                $ownsTransaction ? $pdo->rollBack() : $pdo->exec('RELEASE SAVEPOINT message_clear_batch');
                return $failure;
            }

            $latestMessages = $pdo->prepare("
                SELECT thread_id, MAX(id)
                FROM message_messages
                WHERE thread_id IN ({$placeholders})
                GROUP BY thread_id
            ");
            $latestMessages->execute($threadIds);
            $latestIds = $latestMessages->fetchAll(PDO::FETCH_KEY_PAIR);
            $nowSql = $this->schema->nowSql($pdo);
            $update = $pdo->prepare("
                UPDATE message_thread_participants
                SET cleared_through_message_id = ?,
                    last_read_message_id = ?,
                    last_read_at = {$nowSql},
                    typing_at = NULL,
                    updated_at = {$nowSql}
                WHERE thread_id = ? AND user_id = ?
            ");
            $boundaries = [];
            foreach ($threadIds as $threadId) {
                $boundary = max((int) ($latestIds[$threadId] ?? 0), (int) $previousBoundaries[$threadId]);
                $update->execute([$boundary, $boundary > 0 ? $boundary : null, $threadId, $userId]);
                $boundaries[$threadId] = $boundary;
            }
            $ownsTransaction ? $pdo->commit() : $pdo->exec('RELEASE SAVEPOINT message_clear_batch');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                if ($ownsTransaction) {
                    $pdo->rollBack();
                } else {
                    $pdo->exec('ROLLBACK TO SAVEPOINT message_clear_batch');
                    $pdo->exec('RELEASE SAVEPOINT message_clear_batch');
                }
            }
            if (function_exists('appLogException')) {
                appLogException($exception, ['source' => 'MessageService::clearThreadsForUser', 'user_id' => $userId]);
            }
            return ['success' => false, 'message' => 'Sohbet silinemedi.', 'boundaries' => []];
        }

        $this->markThreadsNotificationsRead($pdo, $userId, $boundaries);
        if ($ownsTransaction) {
            $event = count($threadIds) === 1
                ? ['type' => 'thread_cleared', 'thread_id' => $threadIds[0]]
                : ['type' => 'threads_cleared', 'thread_ids' => $threadIds];
            $this->broadcastToWebSocket($userId, $event + ['user_id' => $userId]);
        }

        return [
            'success' => true,
            'message' => count($threadIds) === 1 ? 'Sohbet mesaj listenizden silindi.' : 'Seçili sohbetler mesaj listenizden silindi.',
            'boundaries' => $boundaries,
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function searchUsers(PDO $pdo, int $userId, string $query, int $limit = 8, string $baseUri = ''): array
    {
        $query = trim($query);
        if ($userId <= 0 || mb_strlen($query) < 2) {
            return [];
        }

        $limit = max(1, min(20, $limit));
        $rows = [];
        $displayNameSql = $this->userDisplayNameSql($pdo);
        $avatarSql = $this->userColumnSql($pdo, 'avatar');
        $statusSql = $this->userColumnSql($pdo, 'status');
        $isBannedSql = $this->userColumnSql($pdo, 'is_banned');
        $deletedAtSql = $this->userColumnSql($pdo, 'deleted_at');
        $sql = "
            SELECT id, {$displayNameSql} AS username, {$avatarSql} AS avatar, {$statusSql} AS status, {$isBannedSql} AS is_banned, {$deletedAtSql} AS deleted_at
            FROM users
            WHERE id <> :user_id
              AND {$displayNameSql} LIKE :query
            ORDER BY {$displayNameSql} ASC
            LIMIT :limit
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':query', '%' . $query . '%', PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $users = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !$this->isUserMessageEligible($row)) {
                continue;
            }

            $users[] = [
                'id' => (int) ($row['id'] ?? 0),
                'username' => trim((string) ($row['username'] ?? 'Kullanici')) ?: 'Kullanici',
                'name' => trim((string) ($row['username'] ?? 'Kullanici')) ?: 'Kullanici',
                'avatar' => $this->resolveAvatar((string) ($row['avatar'] ?? ''), $baseUri),
            ];
        }

        return $users;
    }

    private function threadIdByKey(PDO $pdo, string $threadKey): int
    {
        $stmt = $pdo->prepare('SELECT id FROM message_threads WHERE thread_key = ? LIMIT 1');
        $stmt->execute([$threadKey]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function ensureParticipants(PDO $pdo, int $threadId, int $firstUserId, int $secondUserId): void
    {
        if ($threadId <= 0 || $firstUserId <= 0 || $secondUserId <= 0) {
            return;
        }

        $nowSql = $this->schema->nowSql($pdo);
        $insert = $pdo->prepare($this->schema->insertIgnorePrefix($pdo) . "
            INTO message_thread_participants (thread_id, user_id, last_read_message_id, last_read_at, created_at, updated_at)
            VALUES (:thread_id, :user_id, NULL, NULL, {$nowSql}, {$nowSql})
        ");

        foreach ([$firstUserId, $secondUserId] as $participantId) {
            $insert->execute([
                'thread_id' => $threadId,
                'user_id' => $participantId,
            ]);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function fetchThreadMessages(PDO $pdo, int $threadId, int $afterMessageId = 0, int $limit = 300): array
    {
        $afterMessageId = max(0, $afterMessageId);
        $limit = max(1, min(500, $limit));

        $stmt = $pdo->prepare("
            SELECT id, thread_id, sender_user_id, body, is_deleted, created_at, updated_at
            FROM message_messages
            WHERE thread_id = :thread_id
              AND id > :after_message_id
            ORDER BY id DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':thread_id', $threadId, PDO::PARAM_INT);
        $stmt->bindValue(':after_message_id', $afterMessageId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        // Start at the latest messages; older messages are available through getHistory().
        return array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * @param list<array<string,mixed>> $messages
     * @return list<array<string,mixed>>
     */
    private function decorateMessages(array $messages, int $viewerUserId, int $otherReadCursor, string $otherReadAt = ''): array
    {
        $items = [];
        foreach ($messages as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = (int) ($row['id'] ?? 0);
            $senderId = (int) ($row['sender_user_id'] ?? 0);
            $createdAt = (string) ($row['created_at'] ?? '');
            $isMine = $senderId === $viewerUserId;

            $items[] = [
                'id' => $id,
                'thread_id' => (int) ($row['thread_id'] ?? 0),
                'sender_user_id' => $senderId,
                'body' => (string) ($row['body'] ?? ''),
                'is_deleted' => !empty($row['is_deleted']),
                'created_at' => $createdAt,
                'created_at_label' => $this->formatDateTime($createdAt),
                'is_mine' => $isMine,
                'is_read_by_recipient' => $isMine && $otherReadCursor > 0 && $id <= $otherReadCursor,
                'read_at_label' => ($isMine && $otherReadCursor > 0 && $id <= $otherReadCursor && $otherReadAt !== '') ? $this->formatDateTime($otherReadAt) : '',
            ];
        }

        return $items;
    }

    private function markThreadReadOnOpen(PDO $pdo, int $threadId, int $userId): int
    {
        $participant = $this->participantForThread($pdo, $threadId, $userId);
        if ($participant === null) {
            return 0;
        }

        $currentCursor = max(
            isset($participant['last_read_message_id']) ? (int) $participant['last_read_message_id'] : 0,
            (int) ($participant['cleared_through_message_id'] ?? 0),
        );
        $unreadCount = $this->countUnreadMessages($pdo, $threadId, $userId, $currentCursor);
        if ($unreadCount <= 0) {
            $this->markThreadsNotificationsRead($pdo, $userId, [$threadId => $currentCursor]);
            return 0;
        }

        $latestMessageId = $this->latestMessageId($pdo, $threadId);
        if ($latestMessageId <= 0 || $latestMessageId <= $currentCursor) {
            return 0;
        }

        $nowSql = $this->schema->nowSql($pdo);
        $update = $pdo->prepare("
            UPDATE message_thread_participants
            SET last_read_message_id = :last_read_message_id,
                last_read_at = {$nowSql},
                updated_at = {$nowSql}
            WHERE thread_id = :thread_id
              AND user_id = :user_id
              AND (last_read_message_id IS NULL OR last_read_message_id < :read_boundary)
        ");
        $update->execute([
            'last_read_message_id' => $latestMessageId,
            'thread_id' => $threadId,
            'user_id' => $userId,
            'read_boundary' => $latestMessageId,
        ]);

        $this->markThreadsNotificationsRead($pdo, $userId, [$threadId => $latestMessageId]);

        return $unreadCount;
    }

    /** @param array<int,int> $boundaries */
    private function markThreadsNotificationsRead(PDO $pdo, int $userId, array $boundaries): void
    {
        $boundaries = array_filter($boundaries, static fn (int $cursor): bool => $cursor > 0);
        if ($boundaries === []) return;

        $placeholders = implode(',', array_fill(0, count($boundaries), '?'));
        try {
            $stmt = $pdo->prepare("SELECT n.id, n.entity_id, n.dedupe_key FROM notifications n
                WHERE n.user_id = ? AND n.event_key = 'direct_message_received'
                  AND n.entity_type = 'message_thread' AND n.entity_id IN ({$placeholders})
                  AND NOT EXISTS (SELECT 1 FROM notification_reads nr WHERE nr.notification_id = n.id AND nr.user_id = ?)");
            $stmt->execute([$userId, ...array_keys($boundaries), $userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($rows === []) return;
            $insert = $pdo->prepare($this->schema->insertIgnorePrefix($pdo) . ' INTO notification_reads (notification_id, user_id) VALUES (?, ?)');
            foreach ($rows as $row) {
                // A concurrently arriving message must remain unread until it is fetched.
                $key = (string) ($row['dedupe_key'] ?? '');
                $readCursor = $boundaries[(int) $row['entity_id']];
                if (preg_match('/^direct_message_received:(\d+)$/', $key, $match) && (int) $match[1] > $readCursor) continue;
                $insert->execute([(int) $row['id'], $userId]);
            }
        } catch (Throwable $exception) {
            if (function_exists('appLogException')) {
                appLogException($exception, ['source' => 'MessageService notification read sync', 'user_id' => $userId]);
            }
        }
    }

    private function latestMessageId(PDO $pdo, int $threadId): int
    {
        $stmt = $pdo->prepare('SELECT MAX(id) FROM message_messages WHERE thread_id = ?');
        $stmt->execute([$threadId]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function participantForThread(PDO $pdo, int $threadId, int $userId): ?array
    {
        $stmt = $pdo->prepare('
            SELECT thread_id, user_id, last_read_message_id, last_read_at, cleared_through_message_id
            FROM message_thread_participants
            WHERE thread_id = :thread_id
              AND user_id = :user_id
            LIMIT 1
        ');
        $stmt->execute([
            'thread_id' => $threadId,
            'user_id' => $userId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function countUnreadMessages(PDO $pdo, int $threadId, int $userId, int $cursor): int
    {
        if ($cursor > 0) {
            $stmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM message_messages
                WHERE thread_id = :thread_id
                  AND sender_user_id <> :user_id
                  AND id > :cursor
            ');
            $stmt->execute([
                'thread_id' => $threadId,
                'user_id' => $userId,
                'cursor' => $cursor,
            ]);
        } else {
            $stmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM message_messages
                WHERE thread_id = :thread_id
                  AND sender_user_id <> :user_id
            ');
            $stmt->execute([
                'thread_id' => $threadId,
                'user_id' => $userId,
            ]);
        }

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /**
     * @return array{success:bool,message:string,thread_id:int,message_id:int}
     */
    private function persistMessage(PDO $pdo, int $senderUserId, int $targetUserId, int $threadId, string $body, string $baseUri, bool $notifyRecipient = true): array
    {
        $body = $this->normalizeBody($body);
        if ($body === '') {
            return ['success' => false, 'message' => 'Bos mesaj gonderemezsiniz.', 'thread_id' => $threadId, 'message_id' => 0];
        }

        if (mb_strlen($body) > 4000) {
            return ['success' => false, 'message' => 'Mesaj en fazla 4000 karakter olabilir.', 'thread_id' => $threadId, 'message_id' => 0];
        }

        $this->ensureSchema($pdo);
        $messageId = 0;
        $nowSql = $this->schema->nowSql($pdo);

        try {
            $ownsTransaction = false;
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $ownsTransaction = true;
            }

            $insertMessage = $pdo->prepare("
                INSERT INTO message_messages (thread_id, sender_user_id, body, created_at, updated_at)
                VALUES (:thread_id, :sender_user_id, :body, {$nowSql}, {$nowSql})
            ");
            $insertMessage->execute([
                'thread_id' => $threadId,
                'sender_user_id' => $senderUserId,
                'body' => $body,
            ]);
            $messageId = (int) $pdo->lastInsertId();

            $updateThread = $pdo->prepare("
                UPDATE message_threads
                SET last_message_id = :last_message_id,
                    last_message_at = {$nowSql},
                    updated_at = {$nowSql}
                WHERE id = :thread_id
            ");
            $updateThread->execute([
                'last_message_id' => $messageId,
                'thread_id' => $threadId,
            ]);

            $this->ensureParticipants($pdo, $threadId, $senderUserId, $targetUserId);

            $typingResetSql = $this->participantTypingColumnExists($pdo) ? ",\n                    typing_at = NULL" : '';
            $updateSenderCursor = $pdo->prepare("
                UPDATE message_thread_participants
                SET last_read_message_id = :last_read_message_id,
                    last_read_at = {$nowSql},
                    updated_at = {$nowSql}{$typingResetSql}
                WHERE thread_id = :thread_id
                  AND user_id = :user_id
            ");
            $updateSenderCursor->execute([
                'last_read_message_id' => $messageId,
                'thread_id' => $threadId,
                'user_id' => $senderUserId,
            ]);

            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['success' => false, 'message' => 'Mesaj gonderilemedi.', 'thread_id' => $threadId, 'message_id' => 0];
        }

        $sender = $this->lookupUser($pdo, $senderUserId);
        $senderName = is_array($sender) && trim((string) ($sender['username'] ?? '')) !== ''
            ? trim((string) $sender['username'])
            : 'Bir kullanıcı';
        $threadUrl = $this->threadUrl($threadId, $baseUri);

        if ($notifyRecipient) $this->dispatchNotificationBestEffort(
            $pdo,
            $targetUserId,
            $senderUserId,
            $threadId,
            $messageId,
            $body,
            $baseUri,
            $senderName,
        );

        $participants = $this->getThreadParticipants($pdo, $threadId);
        $this->broadcastToWebSocket($participants, [
            'type' => 'new_message',
            'thread_id' => $threadId,
            'message_id' => $messageId,
            'sender_user_id' => $senderUserId,
            'sender_name' => $senderName,
            'thread_url' => $threadUrl,
        ]);

        return [
            'success' => true,
            'message' => 'Mesaj gonderildi.',
            'thread_id' => $threadId,
            'message_id' => $messageId,
        ];
    }

    private function dispatchNotificationBestEffort(
        PDO $pdo,
        int $recipientUserId,
        int $senderUserId,
        int $threadId,
        int $messageId,
        string $body,
        string $baseUri,
        string $senderName,
    ): void {
        if ($recipientUserId <= 0 || $senderUserId <= 0 || $messageId <= 0 || $threadId <= 0) {
            return;
        }

        $link = $this->threadUrl($threadId, $baseUri);
        $title = $senderName . ' size bir mesaj gonderdi';
        $message = function_exists('mb_strimwidth')
            ? mb_strimwidth($body, 0, 220, '...')
            : substr($body, 0, 220);

        try {
            if (is_callable($this->notificationDispatcher)) {
                ($this->notificationDispatcher)($pdo, $recipientUserId, $senderUserId, $threadId, $messageId, $link, $title, $message);

                return;
            }

            if (function_exists('notificationDispatch')) {
                notificationDispatch(
                    $pdo,
                    'direct_message_received',
                    $recipientUserId,
                    $senderUserId,
                    'message_thread',
                    $threadId,
                    [
                        'title' => $title,
                        'message' => $message,
                        'link' => $link,
                        'actor_name' => $senderName,
                        'topic_title' => 'Mesajlar',
                        'dedupe_key' => 'direct_message_received:' . $messageId,
                    ],
                );
            }
        } catch (Throwable $exception) {
            if (function_exists('appLogException')) {
                appLogException($exception, ['source' => 'MessageService notification']);
            } else {
                error_log('Message notification dispatch failed: ' . $exception->getMessage());
            }
        }
    }

    private function normalizeBody(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", trim($body));
        $body = strip_tags($body);

        return trim($body);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function lookupUser(PDO $pdo, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        try {
            $displayNameSql = $this->userDisplayNameSql($pdo);
            $avatarSql = $this->userColumnSql($pdo, 'avatar');
            $statusSql = $this->userColumnSql($pdo, 'status');
            $isBannedSql = $this->userColumnSql($pdo, 'is_banned');
            $deletedAtSql = $this->userColumnSql($pdo, 'deleted_at');
            $stmt = $pdo->prepare('
                SELECT id, ' . $displayNameSql . ' AS username, ' . $avatarSql . ' AS avatar, ' . $statusSql . ' AS status, ' . $isBannedSql . ' AS is_banned, ' . $deletedAtSql . ' AS deleted_at
                FROM users
                WHERE id = :id
                LIMIT 1
            ');
            $stmt->execute(['id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                return $row;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function userDisplayNameSql(PDO $pdo, string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';

        return $prefix . 'username';
    }

    private function userColumnSql(PDO $pdo, string $column, string $alias = ''): string
    {
        return ($alias !== '' ? $alias . '.' : '') . $column;
    }

    /**
     * @param array<string,mixed>|null $user
     */
    private function isUserMessageEligible(?array $user, bool $allowInactive = false): bool
    {
        if (!is_array($user) || (int) ($user['id'] ?? 0) <= 0) {
            return false;
        }

        $status = strtolower(trim((string) ($user['status'] ?? 'active')));
        $allowedStatuses = $allowInactive ? ['active', 'inactive'] : ['active'];
        if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
            return false;
        }

        if (!empty($user['is_banned'])) {
            return false;
        }

        $deletedAt = trim((string) ($user['deleted_at'] ?? ''));
        if ($deletedAt !== '' && $deletedAt !== '0000-00-00 00:00:00') {
            return false;
        }

        return true;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function decorateThreadRow(array $row, int $userId, string $baseUri): array
    {
        $threadId = (int) ($row['thread_id'] ?? 0);
        $lastMessageBody = trim((string) ($row['last_message_body'] ?? ''));
        $preview = preg_replace('/\s+/u', ' ', $lastMessageBody) ?? $lastMessageBody;
        if ($preview !== '') {
            $preview = function_exists('mb_strimwidth')
                ? mb_strimwidth($preview, 0, 120, '...')
                : substr($preview, 0, 120);
        }

        $lastMessageId = (int) ($row['last_message_id'] ?? 0);
        $lastSenderId = (int) ($row['last_sender_user_id'] ?? 0);
        $withCursor = (int) ($row['with_last_read_message_id'] ?? 0);
        $lastMessageAt = (string) ($row['last_message_created_at'] ?? $row['last_message_at'] ?? $row['thread_created_at'] ?? '');

        $withTypingAt = (string) ($row['with_typing_at'] ?? '');
        $isTypingNow = false;
        if ($withTypingAt !== '') {
            $isTypingNow = strtotime($withTypingAt) >= time() - 6;
        }

        $presenceVisible = $this->isUserMessageEligible([
            'id' => (int) ($row['with_user_id'] ?? 0),
            'status' => $row['with_user_status'] ?? 'active',
            'is_banned' => $row['with_user_is_banned'] ?? 0,
            'deleted_at' => $row['with_user_deleted_at'] ?? null,
        ]);
        $presence = $presenceVisible
            ? $this->presence->describe((string) ($row['with_user_last_activity_at'] ?? ''))
            : ['is_online' => false, 'status_label' => 'Çevrimdışı', 'state_class' => 'is-offline'];

        return [
            'thread_id' => $threadId,
            'thread_key' => (string) ($row['thread_key'] ?? ''),
            'with_user_id' => (int) ($row['with_user_id'] ?? 0),
            'with_user_name' => trim((string) ($row['with_user_name'] ?? 'Kullanici')) ?: 'Kullanici',
            'with_user_avatar' => $this->resolveAvatar((string) ($row['with_user_avatar'] ?? ''), $baseUri),
            'with_user_presence_visible' => $presenceVisible,
            'with_user_is_online' => (bool) $presence['is_online'],
            'with_user_presence_label' => (string) $presence['status_label'],
            'with_user_presence_state_class' => (string) $presence['state_class'],
            'unread_count' => max(0, (int) ($row['unread_count'] ?? 0)),
            'last_message_id' => $lastMessageId,
            'last_message_body' => $lastMessageBody,
            'last_message_preview' => $preview !== '' ? $preview : 'Henuz mesaj yok',
            'last_message_at' => $lastMessageAt,
            'last_message_at_label' => $this->formatDateTime($lastMessageAt),
            'last_sender_user_id' => $lastSenderId,
            'last_message_is_mine' => $lastSenderId > 0 && $lastSenderId === $userId,
            'last_message_read' => $lastSenderId > 0 && $lastSenderId === $userId && $lastMessageId > 0 && $withCursor >= $lastMessageId,
            'self_last_read_message_id' => (int) ($row['self_last_read_message_id'] ?? 0),
            'self_cleared_through_message_id' => (int) ($row['self_cleared_through_message_id'] ?? 0),
            'with_last_read_message_id' => $withCursor,
            'with_last_read_at' => (string) ($row['with_last_read_at'] ?? ''),
            'is_typing_now' => $isTypingNow,
            'thread_url' => $this->threadUrl($threadId, $baseUri),
        ];
    }

    private function resolveAvatar(string $rawAvatar, string $baseUri): string
    {
        $baseUri = rtrim($baseUri, '/');
        $fallback = function_exists('defaultAvatarUrl')
            ? (string) defaultAvatarUrl($baseUri)
            : ($baseUri !== '' ? $baseUri . '/assets/images/noavatar-neon-helmet.svg' : '/assets/images/noavatar-neon-helmet.svg');

        $rawAvatar = trim($rawAvatar);
        if ($rawAvatar === '') {
            return $fallback;
        }

        if (function_exists('resolveAvatarUrl')) {
            $resolved = (string) resolveAvatarUrl($rawAvatar, $baseUri, true);
            if ($resolved !== '') {
                return $resolved;
            }
        }

        if (preg_match('~^(https?:)?//|^/~i', $rawAvatar) === 1) {
            return $rawAvatar;
        }

        if ($baseUri !== '') {
            return $baseUri . '/' . ltrim($rawAvatar, '/');
        }

        return '/' . ltrim($rawAvatar, '/');
    }

    private function formatDateTime(string $value): string
    {
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return '';
        }

        return date('d.m.Y H:i', $timestamp);
    }

    private function threadUrl(int $threadId, string $baseUri = ''): string
    {
        $threadId = max(0, $threadId);
        if ($threadId <= 0) {
            return '';
        }

        $base = (string) ($this->routeUrlResolver)('messages', $baseUri);

        return $base . '?thread=' . $threadId;
    }

    private function hasRequiredTables(PDO $pdo): bool
    {
        return $this->schema->tableExists($pdo, 'message_threads')
            && $this->schema->tableExists($pdo, 'message_thread_participants')
            && $this->schema->tableExists($pdo, 'message_messages')
            && $this->schema->columnExists($pdo, 'message_messages', 'is_deleted');
    }

    public function updateTypingStatus(PDO $pdo, int $threadId, int $userId): void
    {
        if ($threadId <= 0 || $userId <= 0 || !$this->isSchemaReady($pdo) || !$this->participantTypingColumnExists($pdo)) {
            return;
        }

        $nowSql = $this->schema->nowSql($pdo);
        $update = $pdo->prepare("
            UPDATE message_thread_participants
            SET typing_at = {$nowSql}
            WHERE thread_id = :thread_id
              AND user_id = :user_id
        ");
        $update->execute([
            'thread_id' => $threadId,
            'user_id' => $userId,
        ]);

        $participants = $this->getThreadParticipants($pdo, $threadId);
        $this->broadcastToWebSocket($participants, [
            'type' => 'typing',
            'thread_id' => $threadId,
            'user_id' => $userId
        ]);
    }

    public function clearTypingStatus(PDO $pdo, int $threadId, int $userId): void
    {
        if ($threadId <= 0 || $userId <= 0 || !$this->isSchemaReady($pdo) || !$this->participantTypingColumnExists($pdo)) {
            return;
        }

        $update = $pdo->prepare("
            UPDATE message_thread_participants
            SET typing_at = NULL
            WHERE thread_id = :thread_id
              AND user_id = :user_id
        ");
        $update->execute([
            'thread_id' => $threadId,
            'user_id' => $userId,
        ]);

        $participants = $this->getThreadParticipants($pdo, $threadId);
        $this->broadcastToWebSocket($participants, [
            'type' => 'stop_typing',
            'thread_id' => $threadId,
            'user_id' => $userId
        ]);
    }

    public function deleteMessage(PDO $pdo, int $messageId, int $userId): array
    {
        if ($messageId <= 0 || $userId <= 0 || !$this->isSchemaReady($pdo)) {
            return ['success' => false, 'message' => 'Geçersiz istek.'];
        }

        // Fetch only messages that remain visible to the requesting participant.
        $stmt = $pdo->prepare("
            SELECT mm.id, mm.thread_id, mm.sender_user_id, mm.created_at, mm.is_deleted
            FROM message_messages mm
            INNER JOIN message_thread_participants self_p
                ON self_p.thread_id = mm.thread_id
               AND self_p.user_id = :user_id
            WHERE mm.id = :id
              AND mm.id > self_p.cleared_through_message_id
        ");
        $stmt->execute(['id' => $messageId, 'user_id' => $userId]);
        $msg = $stmt->fetch();

        if (!$msg) {
            return ['success' => false, 'message' => 'Mesaj bulunamadı.'];
        }

        if ((int)$msg['sender_user_id'] !== $userId) {
            return ['success' => false, 'message' => 'Sadece kendi mesajlarınızı silebilirsiniz.'];
        }

        if (!empty($msg['is_deleted'])) {
            return ['success' => false, 'message' => 'Mesaj zaten silinmiş.'];
        }

        // 15 minute limit
        $createdAt = strtotime((string)$msg['created_at']);
        if (time() - $createdAt > 15 * 60) {
            return ['success' => false, 'message' => 'Mesajlar sadece ilk 15 dakika içinde silinebilir.'];
        }

        $nowSql = $this->schema->nowSql($pdo);
        $update = $pdo->prepare("UPDATE message_messages SET is_deleted = 1, body = :deleted_body, updated_at = {$nowSql} WHERE id = :id");
        $update->execute([
            'id' => $messageId,
            'deleted_body' => 'Bu mesaj silindi',
        ]);

        $threadId = (int) $msg['thread_id'];
        $participants = $this->getThreadParticipants($pdo, $threadId);
        $this->broadcastToWebSocket($participants, [
            'type' => 'delete_message',
            'thread_id' => $threadId,
            'message_id' => $messageId
        ]);

        return ['success' => true, 'message' => 'Mesaj başarıyla silindi.',
            'updated_message' => ['id' => $messageId, 'thread_id' => $threadId, 'body' => 'Bu mesaj silindi', 'is_deleted' => true]];
    }

    public function editMessage(PDO $pdo, int $messageId, int $userId, string $newBody): array
    {
        if ($messageId <= 0 || $userId <= 0 || !$this->isSchemaReady($pdo)) {
            return ['success' => false, 'message' => 'Geçersiz istek.'];
        }

        $newBody = $this->normalizeBody($newBody);
        if ($newBody === '') {
            return ['success' => false, 'message' => 'Mesaj içeriği boş olamaz.'];
        }
        if ((function_exists('mb_strlen') ? mb_strlen($newBody) : strlen($newBody)) > 4000) {
            return ['success' => false, 'message' => 'Mesaj en fazla 4000 karakter olabilir.'];
        }

        // Fetch only messages that remain visible to the requesting participant.
        $stmt = $pdo->prepare("
            SELECT mm.id, mm.thread_id, mm.sender_user_id, mm.created_at, mm.is_deleted
            FROM message_messages mm
            INNER JOIN message_thread_participants self_p
                ON self_p.thread_id = mm.thread_id
               AND self_p.user_id = :user_id
            WHERE mm.id = :id
              AND mm.id > self_p.cleared_through_message_id
        ");
        $stmt->execute(['id' => $messageId, 'user_id' => $userId]);
        $msg = $stmt->fetch();

        if (!$msg) {
            return ['success' => false, 'message' => 'Mesaj bulunamadı.'];
        }

        if ((int)$msg['sender_user_id'] !== $userId) {
            return ['success' => false, 'message' => 'Sadece kendi mesajlarınızı düzenleyebilirsiniz.'];
        }

        if (!empty($msg['is_deleted'])) {
            return ['success' => false, 'message' => 'Silinmiş mesajı düzenleyemezsiniz.'];
        }

        // 15 minute limit
        $createdAt = strtotime((string)$msg['created_at']);
        if (time() - $createdAt > 15 * 60) {
            return ['success' => false, 'message' => 'Mesajlar sadece ilk 15 dakika içinde düzenlenebilir.'];
        }

        $nowSql = $this->schema->nowSql($pdo);
        $update = $pdo->prepare("UPDATE message_messages SET body = :body, updated_at = {$nowSql} WHERE id = :id");
        $update->execute(['id' => $messageId, 'body' => $newBody]);

        $threadId = (int) $msg['thread_id'];
        $participants = $this->getThreadParticipants($pdo, $threadId);
        $this->broadcastToWebSocket($participants, [
            'type' => 'edit_message',
            'thread_id' => $threadId,
            'message_id' => $messageId,
            'body' => $newBody
        ]);

        return ['success' => true, 'message' => 'Mesaj başarıyla düzenlendi.',
            'updated_message' => ['id' => $messageId, 'thread_id' => $threadId, 'body' => $newBody, 'is_deleted' => false]];
    }

    public function getHistory(PDO $pdo, int $userId, int $threadId, int $beforeId): array
    {
        if ($userId <= 0 || $threadId <= 0 || $beforeId <= 0 || !$this->isSchemaReady($pdo)) {
            return [];
        }

        $thread = $this->threadForUser($pdo, $userId, $threadId);
        if (!$thread) {
            return [];
        }

        $stmt = $pdo->prepare("
            SELECT
                mm.id,
                mm.thread_id,
                mm.sender_user_id,
                mm.body,
                mm.created_at,
                (mm.sender_user_id = :user_id) AS is_mine,
                (mm.id <= :with_cursor) AS is_read_by_recipient,
                mm.is_deleted
            FROM message_messages mm
            WHERE mm.thread_id = :thread_id
              AND mm.id < :before_id
              AND mm.id > :cleared_through_message_id
            ORDER BY mm.id DESC
            LIMIT 50
        ");
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':with_cursor', (int) $thread['with_last_read_message_id'], PDO::PARAM_INT);
        $stmt->bindValue(':thread_id', $threadId, PDO::PARAM_INT);
        $stmt->bindValue(':before_id', $beforeId, PDO::PARAM_INT);
        $stmt->bindValue(':cleared_through_message_id', (int) ($thread['self_cleared_through_message_id'] ?? 0), PDO::PARAM_INT);
        $stmt->execute();
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $otherReadCursor = (int) $thread['with_last_read_message_id'];
        $otherReadAt = (string) ($thread['with_last_read_at'] ?? '');

        // Reverse to chronological
        $messages = array_reverse($messages);

        foreach ($messages as &$msg) {
            $msg['created_at_label'] = $this->formatDateTime((string) ($msg['created_at'] ?? ''));
            $isMine = !empty($msg['is_mine']);
            $id = (int)$msg['id'];
            if ($isMine && $otherReadCursor > 0 && $id <= $otherReadCursor && $otherReadAt !== '') {
                $msg['read_at_label'] = $this->formatDateTime($otherReadAt);
            } else {
                $msg['read_at_label'] = '';
            }
        }
        unset($msg);

        return $messages;
    }

    public function getThreadParticipants(PDO $pdo, int $threadId): array
    {
        $stmt = $pdo->prepare("SELECT user_id FROM message_thread_participants WHERE thread_id = :thread_id");
        $stmt->execute(['thread_id' => $threadId]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        return array_map('intval', $rows);
    }

    public function broadcastToWebSocket(array|int $userIds, array $payload): void
    {
        WebSocketBroadcaster::publish($userIds, $payload);
    }

    private function participantTypingSelectSql(PDO $pdo, string $alias = 'other_p'): string
    {
        $safeAlias = preg_replace('/[^a-zA-Z0-9_]/', '', $alias);
        $safeAlias = $safeAlias !== '' ? $safeAlias : 'other_p';

        return $this->participantTypingColumnExists($pdo) ? ($safeAlias . '.typing_at') : 'NULL';
    }

    private function participantTypingColumnExists(PDO $pdo): bool
    {
        $key = spl_object_id($pdo);
        if (!array_key_exists($key, $this->typingColumnByConnection)) {
            $this->typingColumnByConnection[$key] = $this->schema->columnExists($pdo, 'message_thread_participants', 'typing_at');
        }

        return $this->typingColumnByConnection[$key];
    }
}
