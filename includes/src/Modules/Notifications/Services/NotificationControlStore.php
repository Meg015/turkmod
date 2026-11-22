<?php
declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Atomic flag persistence; deliberately leaves template copy, history and caches untouched. */
final class NotificationControlStore
{
    /** Update copy only: a concurrent channel change must never be overwritten. */
    public function saveCopy(PDO $pdo, string $templateKey, string $channel, array $fields): void
    {
        $allowed = match ($channel) {
            'site' => ['title_template', 'message_template', 'link_template'],
            'email' => ['email_subject_template', 'email_body_template', 'email_link_template', 'email_preview_template'],
            default => [],
        };
        if ($fields === [] || array_diff(array_keys($fields), $allowed) !== []) {
            throw new \InvalidArgumentException('İçerik kaydı yalnızca seçili kanalın metin alanlarını değiştirebilir.');
        }
        $select = $pdo->prepare('SELECT ' . implode(',', array_map(static fn (string $field): string => '`' . $field . '`', array_keys($fields))) . ' FROM notification_templates WHERE template_key=?');
        $select->execute([$templateKey]);
        $stored = $select->fetch(PDO::FETCH_ASSOC);
        if (!$stored) throw new RuntimeException('Bildirim metni bulunamadı. Sayfayı yenileyin.');
        foreach ($fields as $field => $value) {
            // Browsers post textarea newlines as CRLF. An unchanged save must preserve existing copy.
            $normalized = str_replace(["\r\n", "\r"], "\n", (string) $value);
            $fields[$field] = $normalized === str_replace(["\r\n", "\r"], "\n", (string) $stored[$field]) ? $stored[$field] : $normalized;
        }
        $assignments = array_map(static fn (string $field): string => '`' . $field . '`=?', array_keys($fields));
        $now = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "datetime('now')" : 'NOW()';
        $stmt = $pdo->prepare('UPDATE notification_templates SET ' . implode(',', $assignments) . ",updated_at={$now} WHERE template_key=?");
        $stmt->execute([...array_values($fields), $templateKey]);
    }

    public function save(PDO $pdo, array $settings, array $templates, ?callable $validate = null): void
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Bildirim ayarları başka bir işlem tamamlandıktan sonra kaydedilebilir.');
        }
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $lock = $sqlite ? '' : ' FOR UPDATE';
        $now = $sqlite ? "datetime('now')" : 'NOW()';
        $pdo->beginTransaction();
        try {
            $currentSettings = $pdo->query('SELECT setting_key, setting_value FROM admin_settings' . $lock)->fetchAll(PDO::FETCH_KEY_PAIR);
            $currentTemplates = $pdo->query('SELECT * FROM notification_templates' . $lock)->fetchAll(PDO::FETCH_ASSOC);
            if ($validate) {
                $validate($currentSettings, $currentTemplates);
            }
            $upsert = $sqlite
                ? 'ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value, updated_at=excluded.updated_at'
                : 'ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=VALUES(updated_at)';
            $stmt = $pdo->prepare("INSERT INTO admin_settings(setting_key,setting_value,created_at,updated_at) VALUES(?,?,{$now},{$now}) {$upsert}");
            foreach ($settings as $key => $value) {
                $stmt->execute([(string) $key, (string) $value]);
            }
            $knownKeys = array_column($currentTemplates, 'template_key');
            $update = $pdo->prepare("UPDATE notification_templates SET is_active=?,in_app_enabled=?,email_enabled=?,updated_at={$now} WHERE template_key=?");
            foreach ($templates as $key => $flags) {
                if (!in_array($key, $knownKeys, true)) {
                    throw new RuntimeException('Bildirim metni bulunamadı. Sayfayı yenileyin: ' . $key);
                }
                $update->execute([(int) $flags['is_active'], (int) $flags['in_app_enabled'], (int) $flags['email_enabled'], $key]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
