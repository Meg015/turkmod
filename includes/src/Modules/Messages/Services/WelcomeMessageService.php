<?php

declare(strict_types=1);

namespace App\Modules\Messages\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class WelcomeMessageService
{
    public const DEFAULT_BODY = 'Merhaba {{username}}, {{site_name}} ailesine hoş geldiniz! Kuralları okumayı unutmayın. Sorularınız varsa bu mesaja yanıt verebilirsiniz.';

    /** @return list<array{id:int,username:string}> */
    public function searchSenders(PDO $pdo, string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }
        $query = mb_substr($query, 0, 60);
        $pattern = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $stmt = $pdo->prepare("SELECT id, username FROM users
            WHERE status = 'active' AND is_banned = 0
                AND COALESCE(CAST(deleted_at AS CHAR), '') IN ('', '0000-00-00 00:00:00')
                AND username LIKE ? ESCAPE '!'
            ORDER BY username ASC, id ASC LIMIT 10");
        $stmt->execute([$pattern]);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function validateSettings(PDO $pdo, array $settings): void
    {
        if (!self::enabled($settings)) {
            return;
        }

        $senderId = (int) ($settings['notif_welcome_pm_sender_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT status, is_banned, deleted_at FROM users WHERE id = ?');
        $stmt->execute([$senderId]);
        $sender = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($senderId <= 0 || !$sender || $sender['status'] !== 'active' || !empty($sender['is_banned'])
            || !in_array((string) ($sender['deleted_at'] ?? ''), ['', '0000-00-00 00:00:00'], true)) {
            throw new InvalidArgumentException('Hoş geldin özel mesajı için aktif, yasaklanmamış bir gönderen hesabı seçin.');
        }

        $body = trim(strip_tags((string) ($settings['notif_welcome_pm_body'] ?? self::DEFAULT_BODY)));
        if ($body === '' || mb_strlen($body) > 4000) {
            throw new InvalidArgumentException('Hoş geldin özel mesajı 1 ile 4000 karakter arasında olmalıdır.');
        }
    }

    public function send(PDO $pdo, int $newUserId, array $settings, string $baseUri = ''): bool
    {
        if ($newUserId <= 0 || !self::enabled($settings)) {
            return false;
        }

        try {
            self::validateSettings($pdo, $settings);
            $senderId = (int) $settings['notif_welcome_pm_sender_id'];
            if ($senderId === $newUserId) {
                return false;
            }

            $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
            $stmt->execute([$newUserId]);
            $username = $stmt->fetchColumn();
            if ($username === false) {
                return false;
            }
            $body = strtr((string) ($settings['notif_welcome_pm_body'] ?? self::DEFAULT_BODY), [
                '{{username}}' => (string) $username,
                '{{site_name}}' => (string) ($settings['site_name'] ?? 'Türk Mod'),
            ]);
            if (mb_strlen(trim(strip_tags($body))) > 4000) {
                throw new RuntimeException('Kişiselleştirilmiş hoş geldin özel mesajı 4000 karakter sınırını aşıyor.');
            }

            $messages = new MessageService();
            $messages->ensureSchema($pdo);
            // Registration normally runs once; a repeated hook must not add another welcome to the same conversation.
            $existing = $pdo->prepare('SELECT m.id FROM message_messages m
                INNER JOIN message_threads t ON t.id = m.thread_id
                WHERE t.thread_key = ? AND m.sender_user_id = ? LIMIT 1');
            $existing->execute([$messages->canonicalThreadKey($senderId, $newUserId), $senderId]);
            if ($existing->fetchColumn()) {
                return false;
            }

            // Pending accounts receive the welcome in their inbox before their first approved login.
            // Bell notifications and email remain controlled by their own welcome settings.
            $result = $messages->sendMessage($pdo, $senderId, $newUserId, $body, $baseUri, false, true);
            if (empty($result['success'])) {
                throw new RuntimeException((string) ($result['message'] ?? 'Hoş geldin özel mesajı gönderilemedi.'));
            }

            return true;
        } catch (Throwable $exception) {
            if (function_exists('appLogException')) {
                appLogException($exception, ['source' => self::class, 'user_id' => $newUserId]);
            } else {
                error_log('Welcome private message failed: ' . $exception->getMessage());
            }
            return false;
        }
    }

    private static function enabled(array $settings): bool
    {
        return in_array(strtolower(trim((string) ($settings['notif_welcome_pm_enabled'] ?? '0'))), ['1', 'true', 'yes', 'on'], true);
    }
}
