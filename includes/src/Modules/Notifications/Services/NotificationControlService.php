<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Engine\Email\AccountEmailService;
use App\Engine\Email\AdminEmailService;
use InvalidArgumentException;

/** Builds the automatic event/channel matrix and plans flag-only changes, without I/O. */
final class NotificationControlService
{
    /** @return array<string,array<string,mixed>> */
    public function catalog(array $settings, array $templates): array
    {
        $accountCatalog = AccountEmailService::catalog();
        $adminCatalog = AdminEmailService::catalog();
        $rows = [];
        $rows['welcome'] = $this->settingRow(
            'welcome', 'welcome', 'welcome', (string) $accountCatalog['welcome']['label'],
            'Üyelik', 'Üye',
            [
                'site' => 'notif_welcome_enabled',
                'email' => AccountEmailService::settingKey('welcome', 'enabled'),
                'pm' => 'notif_welcome_pm_enabled',
            ],
            [
                'site' => $this->enabled($settings['notif_welcome_enabled'] ?? '0'),
                'email' => $this->enabled($settings['account_email_welcome_enabled'] ?? $accountCatalog['welcome']['enabled']),
                'pm' => $this->enabled($settings['notif_welcome_pm_enabled'] ?? '0'),
            ],
        );

        foreach ($accountCatalog as $key => $template) {
            if ($key === 'welcome') {
                continue;
            }
            $settingKey = AccountEmailService::settingKey($key, 'enabled');
            $rows['account:' . $key] = $this->settingRow(
                'account:' . $key, 'account', $key, (string) $template['label'],
                str_starts_with($key, 'verification_') ? 'Üyelik' : 'Güvenlik', 'Üye',
                ['email' => $settingKey],
                ['site' => null, 'email' => $this->enabled($settings[$settingKey] ?? $template['enabled']), 'pm' => null],
            );
        }

        $registrationKey = AdminEmailService::settingKey('registration_admin_notice', 'enabled');
        $legacyRegistration = $settings['notif_admin_registration_enabled'] ?? '1';
        $rows['admin_registration'] = $this->settingRow(
            'admin_registration', 'admin_registration', 'registration_admin_notice',
            (string) $adminCatalog['registration_admin_notice']['label'], 'Yönetim', 'Yönetici',
            ['site' => 'notif_admin_registration_site_enabled', 'email' => $registrationKey],
            [
                'site' => $this->enabled($settings['notif_admin_registration_site_enabled'] ?? $legacyRegistration),
                'email' => $this->enabled($settings[$registrationKey] ?? $settings['notif_admin_registration_email_enabled'] ?? $legacyRegistration),
                'pm' => null,
            ],
        );
        // Older registration delivery consumers still read this independent email setting.
        $rows['admin_registration']['mirrors'] = ['email' => ['notif_admin_registration_email_enabled']];

        foreach ($adminCatalog as $key => $template) {
            if ($key === 'registration_admin_notice') {
                continue;
            }
            $settingKey = AdminEmailService::settingKey($key, 'enabled');
            $rows['admin:' . $key] = $this->settingRow(
                'admin:' . $key, 'admin', $key, (string) $template['label'], 'Yönetim', 'Yönetici',
                ['email' => $settingKey],
                ['site' => null, 'email' => $this->enabled($settings[$settingKey] ?? $template['enabled']), 'pm' => null],
            );
        }

        $definitions = (new NotificationPreferenceService())->eventDefinitions();
        $eventTemplates = (new NotificationTemplateService())->defaults();
        foreach ($templates as $index => $template) {
            if (!is_array($template)) {
                continue;
            }
            $key = $template['template_key'] ?? $index;
            if (!is_string($key) || !isset($definitions[$key])) {
                continue;
            }
            $eventTemplates[$key] = array_replace($eventTemplates[$key] ?? [], $template);
        }

        foreach ($definitions as $key => $definition) {
            $template = $eventTemplates[$key];
            $active = $this->enabled($template['is_active'] ?? 1);
            $id = 'event:' . $key;
            $rows[$id] = [
                'id' => $id,
                'kind' => 'event',
                'key' => $key,
                'label' => (string) ($template['name'] ?? $definition['preference_title'] ?? $definition['title']),
                'group' => $this->eventGroup($key),
                'recipient' => in_array($key, ['ban_appeal_created', 'ban_appeal_message_added'], true) ? 'Yönetici' : 'Üye',
                'channels' => [
                    'site' => $active && $this->enabled($template['in_app_enabled'] ?? 1),
                    'email' => $active && $this->enabled($template['email_enabled'] ?? 0),
                    'pm' => null,
                ],
                'template_key' => $key,
            ];
        }

        return $rows;
    }

    /** The version tracks channel configuration, independently of labels or message copy. */
    public function version(array $rows): string
    {
        $configuration = [];
        foreach ($rows as $id => $row) {
            $configuration[$id] = [
                'site' => $row['channels']['site'],
                'email' => $row['channels']['email'],
                'pm' => $row['channels']['pm'],
            ];
        }
        ksort($configuration, SORT_STRING);

        return hash('sha256', json_encode($configuration, JSON_THROW_ON_ERROR));
    }

    /**
     * Requires the complete matrix so truncated or stale forms cannot silently pause rows.
     *
     * @return array{settings:array<string,string>,templates:array<string,array{is_active:int,in_app_enabled:int,email_enabled:int}>}
     */
    public function changes(array $rows, array $posted): array
    {
        if (count($rows) !== count($posted) || array_diff_key($rows, $posted) !== [] || array_diff_key($posted, $rows) !== []) {
            throw new InvalidArgumentException('Bildirim olaylarının tamamını içeren geçerli bir form gönderin.');
        }

        $changes = ['settings' => [], 'templates' => []];
        foreach ($rows as $id => $row) {
            $values = $posted[$id];
            if (!is_array($values) || ($values['_present'] ?? null) !== '1') {
                throw new InvalidArgumentException('Bildirim olayı için geçerli form işareti bulunamadı.');
            }

            foreach ($values as $channel => $value) {
                if ($channel === '_present') {
                    continue;
                }
                if (!array_key_exists($channel, $row['channels']) || $row['channels'][$channel] === null) {
                    throw new InvalidArgumentException('Bu bildirim olayı için desteklenmeyen bir kanal gönderildi.');
                }
                if ($value !== '0' && $value !== '1') {
                    throw new InvalidArgumentException('Bildirim kanalı değeri 0 veya 1 olmalıdır.');
                }
            }

            $flags = [];
            foreach ($row['channels'] as $channel => $enabled) {
                if ($enabled === null) {
                    continue;
                }
                $flags[$channel] = $values[$channel] ?? '0';
                if (isset($row['settings'][$channel])) {
                    $changes['settings'][$row['settings'][$channel]] = $flags[$channel];
                    foreach ($row['mirrors'][$channel] ?? [] as $mirror) {
                        $changes['settings'][$mirror] = $flags[$channel];
                    }
                }
            }

            if ($row['kind'] === 'event') {
                $site = (int) ($flags['site'] ?? 0);
                $email = (int) ($flags['email'] ?? 0);
                $changes['templates'][$row['template_key']] = [
                    'is_active' => (int) ($site === 1 || $email === 1),
                    'in_app_enabled' => $site,
                    'email_enabled' => $email,
                ];
            }
        }

        return $changes;
    }

    private function settingRow(string $id, string $kind, string $key, string $label, string $group, string $recipient, array $mapping, array $channels): array
    {
        return [
            'id' => $id,
            'kind' => $kind,
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'recipient' => $recipient,
            'channels' => $channels,
            'settings' => $mapping,
        ];
    }

    private function enabled(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return is_scalar($value) && in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    private function eventGroup(string $key): string
    {
        return in_array($key, ['comment_on_topic', 'comment_reply', 'comment_mention', 'direct_message_received', 'favorite_topic_comment'], true)
            ? 'Topluluk'
            : 'Moderasyon';
    }
}
