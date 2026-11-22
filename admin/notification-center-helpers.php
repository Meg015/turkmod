<?php
declare(strict_types=1);

use App\Engine\Email\AccountEmailService;
use App\Engine\Email\AdminEmailService;
use App\Modules\Messages\Services\WelcomeMessageService;
use App\Modules\Notifications\Services\NotificationControlService;
use App\Modules\Notifications\Services\NotificationControlStore;

function admin_notification_center_editor_url(string $kind, string $key, string $channel = ''): string
{
    $query = ['tab' => 'content', 'kind' => $kind, 'key' => $key, 'channel' => $channel];
    if (($_GET['drawer'] ?? '') === '1') $query['drawer'] = '1';
    return 'notifications.php?' . http_build_query($query);
}

function admin_notification_parse_target_user_id(mixed $input): ?int
{
    if (!is_string($input)) {
        throw new InvalidArgumentException('Hedef kullanıcı ID değeri geçersiz.');
    }

    $value = trim($input);
    if ($value === '') {
        return null;
    }

    $id = preg_match('/\A[0-9]+\z/', $value) === 1
        ? filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($id === false) {
        throw new InvalidArgumentException('Hedef kullanıcı ID pozitif bir tam sayı olmalıdır.');
    }
    return $id;
}

function admin_notification_center_verify(PDO $pdo, array $values): void
{
    invalidateAdminSettingsCache($pdo);
    $fresh = getAdminSettings($pdo);
    foreach ($values as $key => $value) {
        if (!array_key_exists($key, $fresh) || (string) $fresh[$key] !== (string) $value) {
            throw new RuntimeException('Kaydedilen ayar yeniden okunamadı: ' . $key);
        }
    }
}

function admin_notification_center_save_channels(PDO $pdo, array $source, array $settings): void
{
    $control = new NotificationControlService();
    $templates = notificationTemplateList($pdo);
    $rows = $control->catalog($settings, $templates);
    $posted = $source['channels'] ?? null;
    $version = $source['rules_version'] ?? null;
    if (!is_array($posted) || !is_string($version)) {
        throw new InvalidArgumentException('Gönderim seçimleri eksik. Sayfayı yenileyip tekrar deneyin.');
    }
    $changes = $control->changes($rows, $posted);
    (new NotificationControlStore())->save($pdo, $changes['settings'], $changes['templates'],
        static function (array $storedSettings, array $storedTemplates) use ($pdo, $control, $version, $posted, $settings): void {
            $fresh = array_replace($settings, $storedSettings);
            $currentRows = $control->catalog($fresh, $storedTemplates);
            if (!hash_equals($control->version($currentRows), $version)) {
                throw new InvalidArgumentException('Bildirim ayarları başka bir işlemde değişti. Sayfayı yenileyip tekrar kaydedin.');
            }
            $plan = $control->changes($currentRows, $posted);
            WelcomeMessageService::validateSettings($pdo, array_replace($fresh, $plan['settings']));
            $indexed = array_column($storedTemplates, null, 'template_key');
            foreach ($currentRows as $row) {
                if ($row['channels']['email'] === null || $row['channels']['email'] || ($posted[$row['id']]['email'] ?? '0') !== '1') {
                    continue;
                }
                $key = $row['key'];
                if (in_array($row['kind'], ['welcome', 'account'], true)) {
                    $default = AccountEmailService::catalog()[$key];
                    admin_notification_validate_account_email_copy($key,
                        (string) ($fresh[AccountEmailService::settingKey($key, 'subject')] ?? $default['subject']),
                        (string) ($fresh[AccountEmailService::settingKey($key, 'body')] ?? $default['body']));
                } elseif (in_array($row['kind'], ['admin', 'admin_registration'], true)) {
                    $default = AdminEmailService::catalog()[$key];
                    admin_notification_validate_admin_email_copy($key,
                        (string) ($fresh[AdminEmailService::settingKey($key, 'subject')] ?? $default['subject']),
                        (string) ($fresh[AdminEmailService::settingKey($key, 'body')] ?? $default['body']),
                        (string) ($fresh[AdminEmailService::settingKey($key, 'action_label')] ?? $default['action_label']));
                } elseif ($row['kind'] === 'event') {
                    if (!notificationTemplateEmailSchemaReady($pdo)) {
                        throw new InvalidArgumentException('Olay e-postası açılmadan önce Veritabanı Senkronizasyonu çalıştırılmalı.');
                    }
                    $template = notificationNormalizeTemplateRow($indexed[$key]);
                    $template['email_enabled'] = 1;
                    $errors = notificationTemplateEmailCopyErrors($template);
                    if ($errors !== []) {
                        throw new InvalidArgumentException($row['label'] . ': ' . implode(' ', $errors));
                    }
                    admin_notification_validate_notification_email_variables($key, $template);
                }
            }
        });
    admin_notification_center_verify($pdo, $changes['settings']);
}

/** Save copy without changing any channel flags. Returns the editor URL. */
function admin_notification_center_save_content(PDO $pdo, array $source, array $settings): string
{
    $kind = is_string($source['content_kind'] ?? null) ? $source['content_kind'] : '';
    $key = is_string($source['content_key'] ?? null) ? $source['content_key'] : '';
    $channel = is_string($source['content_channel'] ?? null) ? $source['content_channel'] : '';
    $text = static function (string $field) use ($source): string {
        if (!is_string($source[$field] ?? '')) throw new InvalidArgumentException('Geçersiz metin alanı.');
        return trim((string) ($source[$field] ?? ''));
    };
    $values = [];
    if ($kind === 'welcome' && in_array($channel, ['site', 'pm'], true)) {
        $key = 'welcome';
        if ($channel === 'pm') {
            $values = ['notif_welcome_pm_sender_id' => (string) max(0, (int) $text('sender_id')), 'notif_welcome_pm_body' => $text('message')];
            // Drafts may be saved while disabled; enabled messages must always be deliverable.
            WelcomeMessageService::validateSettings($pdo, array_replace($settings, $values));
            if (mb_strlen($values['notif_welcome_pm_body']) > 4000) throw new InvalidArgumentException('Özel mesaj en fazla 4000 karakter olabilir.');
        } else {
            $values = ['notif_system_sender' => $text('sender_name'), 'notif_welcome_msg' => $text('message')];
            if ($values['notif_welcome_msg'] === '') throw new InvalidArgumentException('Hoş geldin bildirim metni boş bırakılamaz.');
        }
    } elseif (($kind === 'welcome' && $channel === 'email') || $kind === 'account') {
        if ($kind === 'welcome') $key = 'welcome';
        if (!isset(AccountEmailService::catalog()[$key])) throw new InvalidArgumentException('Hesap e-postası bulunamadı.');
        admin_notification_validate_account_email_copy($key, $text('subject'), $text('message'));
        $values = [AccountEmailService::settingKey($key, 'subject') => $text('subject'), AccountEmailService::settingKey($key, 'body') => $text('message')];
    } elseif ($kind === 'admin_registration' && $channel === 'site') {
        $input = array_replace(usersAdminRegistrationSiteTemplate($settings), [
            'name' => $text('name'), 'description' => $text('description'), 'type' => $text('type'),
            'title_template' => $text('subject'), 'message_template' => $text('message'), 'link_template' => $text('link'),
        ]);
        admin_notification_validate_admin_registration_site_template($input);
        $values = admin_notification_admin_registration_site_setting_values($input,
            admin_notification_bool_with_legacy($settings, 'notif_admin_registration_site_enabled', '1', 'notif_admin_registration_enabled') ? '1' : '0');
        unset($values['notif_admin_registration_site_enabled']);
    } elseif (in_array($kind, ['admin', 'admin_registration'], true) && $channel === 'email') {
        if (!isset(AdminEmailService::catalog()[$key])) throw new InvalidArgumentException('Yönetici e-postası bulunamadı.');
        admin_notification_validate_admin_email_copy($key, $text('subject'), $text('message'), $text('action_label'));
        foreach (['subject' => 'subject', 'body' => 'message', 'action_label' => 'action_label'] as $field => $inputName) {
            $values[AdminEmailService::settingKey($key, $field)] = $text($inputName);
        }
    } elseif ($kind === 'event' && in_array($channel, ['site', 'email'], true)) {
        if (!isset((new \App\Modules\Notifications\Services\NotificationPreferenceService())->eventDefinitions()[$key])) throw new InvalidArgumentException('Olay bulunamadı.');
        $template = notificationTemplateGet($pdo, $key);
        if (!$template) throw new InvalidArgumentException('Bildirim metni bulunamadı.');
        $input = $template;
        $input['channel'] = $channel;
        if ($channel === 'email') {
            $input['email_subject_template'] = $text('subject');
            $input['email_body_template'] = $text('message');
            $input['email_link_template'] = $text('link');
            $input['email_preview_template'] = $text('preview');
            admin_notification_validate_notification_email_variables($key, $input, true);
        } else {
            $input['title_template'] = $text('subject');
            $input['message_template'] = $text('message');
            $input['link_template'] = $text('link');
        }
        $errors = notificationTemplateValidate($input);
        if ($errors) throw new InvalidArgumentException(implode(' ', $errors));
        $copyFields = $channel === 'email'
            ? ['email_subject_template', 'email_body_template', 'email_link_template', 'email_preview_template']
            : ['title_template', 'message_template', 'link_template'];
        (new NotificationControlStore())->saveCopy($pdo, $key, $channel, array_intersect_key($input, array_flip($copyFields)));
    } else {
        throw new InvalidArgumentException('Geçersiz içerik veya kanal seçimi.');
    }
    if ($values !== []) admin_notification_save_setting_values($pdo, $values);
    return admin_notification_center_editor_url($kind, $key, $channel);
}

/** Validate a focused editor identity using the same catalog as the matrix. */
function admin_notification_center_content_identity(array $source, array $settings): array
{
    $kind = $source['content_kind'] ?? null; $key = $source['content_key'] ?? null; $channel = $source['content_channel'] ?? null;
    if (!is_string($kind) || !is_string($key) || !is_string($channel)) throw new InvalidArgumentException('Geçersiz içerik seçimi.');
    foreach ((new NotificationControlService())->catalog($settings, []) as $row) {
        if ($row['kind'] === $kind && $row['key'] === $key && array_key_exists($channel, $row['channels']) && $row['channels'][$channel] !== null) {
            return [$kind, $key, $channel];
        }
    }
    throw new InvalidArgumentException('Bildirim veya seçili kanal bulunamadı.');
}

/** Build a reset for one channel. Never include its enable flags or change its sender. */
function admin_notification_center_default_content_source(array $source, array $settings): array
{
    [$kind, $key, $channel] = admin_notification_center_content_identity($source, $settings);
    $result = ['content_kind' => $kind, 'content_key' => $key, 'content_channel' => $channel];
    if ($kind === 'welcome' && $channel === 'pm') {
        return $result + ['sender_id' => (string) ($settings['notif_welcome_pm_sender_id'] ?? '0'), 'message' => WelcomeMessageService::DEFAULT_BODY];
    }
    if ($kind === 'welcome' && $channel === 'site') {
        return $result + ['sender_name' => (string) ($settings['notif_system_sender'] ?? 'Sistem'), 'message' => 'Aramıza hoş geldiniz! Kuralları okumayı unutmayın.'];
    }
    if ($kind === 'welcome' || $kind === 'account') {
        $default = AccountEmailService::catalog()[$key];
        return $result + ['subject' => $default['subject'], 'message' => $default['body']];
    }
    if ($kind === 'admin_registration' && $channel === 'site') {
        $default = usersAdminRegistrationSiteTemplateDefaults();
        return $result + ['name' => $default['name'], 'description' => $default['description'], 'type' => $default['type'], 'subject' => $default['title_template'], 'message' => $default['message_template'], 'link' => $default['link_template']];
    }
    if (in_array($kind, ['admin', 'admin_registration'], true)) {
        $default = AdminEmailService::catalog()[$key];
        return $result + ['subject' => $default['subject'], 'message' => $default['body'], 'action_label' => $default['action_label']];
    }
    $default = (new \App\Modules\Notifications\Services\NotificationTemplateService())->defaults()[$key];
    $prefix = $channel === 'email' ? 'email_' : '';
    return $result + ['subject' => $default[$channel === 'email' ? 'email_subject_template' : 'title_template'], 'message' => $default[$prefix . 'message_template'] ?? $default['email_body_template'], 'link' => $default[$prefix . 'link_template'] ?? '', 'preview' => $default['email_preview_template'] ?? ''];
}

/** Adapt focused editor inputs to the existing, validated test-delivery actions; no writes. */
function admin_notification_center_test_post(array $source, array $settings, array $templates, string $adminEmail): array
{
    [$kind, $key, $channel] = admin_notification_center_content_identity($source, $settings);
    if ($channel === 'pm') throw new InvalidArgumentException('Özel mesaj için önizlemeyi kullanın.');
    $value = static function (string $name, string $fallback = '') use ($source): string {
        if (!is_string($source[$name] ?? $fallback)) throw new InvalidArgumentException('Geçersiz test içeriği.');
        return (string) ($source[$name] ?? $fallback);
    };
    $result = array_intersect_key($source, array_flip(['_token', 'content_kind', 'content_key', 'content_channel']));
    $recipient = trim($value('test_recipient', $adminEmail));
    if ($kind === 'welcome' && $channel === 'email' || $kind === 'account') {
        return $result + ['action' => 'send_account_email_test', 'account_email_template_key' => $key, 'account_email_test_recipient' => $recipient,
            AccountEmailService::settingKey($key, 'subject') => $value('subject'), AccountEmailService::settingKey($key, 'body') => $value('message'), AccountEmailService::settingKey($key, 'enabled') => '1'];
    }
    if (($kind === 'admin' || $kind === 'admin_registration') && $channel === 'email') {
        return $result + ['action' => 'send_admin_email_test', 'admin_email_template_key' => $key, 'admin_email_test_recipient' => $recipient,
            AdminEmailService::settingKey($key, 'subject') => $value('subject'), AdminEmailService::settingKey($key, 'body') => $value('message'), AdminEmailService::settingKey($key, 'action_label') => $value('action_label'), AdminEmailService::settingKey($key, 'enabled') => '1'];
    }
    if ($kind === 'admin_registration' && $channel === 'site') {
        return $result + ['action' => 'send_admin_registration_site_test', 'notif_admin_registration_site_name' => $value('name'), 'notif_admin_registration_site_description' => $value('description'), 'notif_admin_registration_site_type' => $value('type', 'system'), 'notif_admin_registration_site_title_template' => $value('subject'), 'notif_admin_registration_site_message_template' => $value('message'), 'notif_admin_registration_site_link_template' => $value('link')];
    }
    $defaults = (new \App\Modules\Notifications\Services\NotificationTemplateService())->defaults();
    $indexed = array_column($templates, null, 'template_key');
    $templateKey = $kind === 'welcome' ? 'manual_announcement' : $key;
    $template = array_replace($defaults[$templateKey], $indexed[$templateKey] ?? []);
    $result += $template;
    $result['action'] = $channel === 'email' ? 'send_email_test' : 'send_site_test';
    $result['channel'] = $channel;
    $result['template_key'] = $templateKey;
    if ($channel === 'email') {
        $result['email_subject_template'] = $value('subject'); $result['email_body_template'] = $value('message'); $result['email_link_template'] = $value('link'); $result['email_preview_template'] = $value('preview');
    } else {
        $result['title_template'] = $value('subject', ($settings['notif_system_sender'] ?? 'Sistem') . ' hoş geldin dedi');
        $result['message_template'] = $value('message'); $result['link_template'] = $value('link');
    }
    return $result;
}
