<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/helpers/asset-helpers.php';

function eventsAdminSaveConfig(PDO $pdo, array $data, string $source): void
{
    $definitions = eventsDefaultConfig();
    $stmt = $pdo->prepare("INSERT INTO events_config (config_key, config_value, value_type, created_at, updated_at)
        VALUES (:key, :value, :type, NOW(), NOW())
        ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), value_type = VALUES(value_type), updated_at = NOW()");
    $pdo->beginTransaction();
    try {
        foreach ($data as $key => $value) {
            $stmt->execute(['key' => $key, 'value' => $value, 'type' => $definitions[$key]['type']]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
    eventsAuditLog($pdo, 'config_update', 'events_config', null, ['source' => $source, 'keys' => array_keys($data)]);
}

function eventsAdminRenderConfigField(array $field, array $config, array $errors, bool $ready): void {
    $key = (string)$field['key'];
    $type = (string)$field['type'];
    $inputId = 'ui-events-config-' . $key;
    $value = eventsConfigFieldDisplayValue($config, $field);
    $hasError = isset($errors[$key]);
    $helpAttr = !empty($field['help']) ? ' aria-describedby="' . e($inputId) . '-help"' : '';
    $fieldClass = match ($type) {
        'textarea' => ' is-full',
        'bool' => ' is-toggle',
        default => '',
    };
    $isNumber = $type === 'number';
    $disabledAttr = !$ready ? ' disabled' : '';
    $searchText = trim($key . ' ' . (string)($field['label'] ?? '') . ' ' . (string)($field['help'] ?? ''));
    $maxlengthAttr = isset($field['maxlength'])
        ? ' maxlength="' . e((string)$field['maxlength']) . '"'
        : ($type === 'textarea' ? ' maxlength="300"' : '');
    $readableAttrs = $isNumber ? ' ' . eventsReadableNumberDataAttributes($field) : '';
    ?>
    <div class="ui-events-setting-field<?= $fieldClass ?><?= $hasError ? ' has-error' : '' ?>" data-ui-events-setting-row data-ui-events-setting-text="<?= e($searchText) ?>">
        <div class="ui-events-setting-copy">
            <label class="ui-admin-form-label" for="<?= e($inputId) ?>"><?= e((string)$field['label']) ?></label>
            <?php if (!empty($field['help'])): ?>
                <small id="<?= e($inputId) ?>-help"><?= e((string)$field['help']) ?></small>
            <?php endif; ?>
        </div>

        <?php if ($type === 'bool'): ?>
            <label class="ui-admin-switch ui-events-settings-toggle">
                <input id="<?= e($inputId) ?>" type="checkbox" name="<?= e($key) ?>" value="1"<?= eventsAdminChecked(eventsConfigBool($config, $key)) ?><?= $disabledAttr . $helpAttr ?>>
            </label>
        <?php else: ?>
            <div class="ui-events-settings-input">
                <?php if ($type === 'textarea'): ?>
                    <textarea id="<?= e($inputId) ?>" name="<?= e($key) ?>"<?= $maxlengthAttr ?> class="ui-admin-form-control"<?= $disabledAttr . $helpAttr ?><?= $hasError ? ' aria-invalid="true"' : '' ?>><?= e($value) ?></textarea>
                <?php elseif ($type === 'select'): ?>
                    <select id="<?= e($inputId) ?>" name="<?= e($key) ?>" class="ui-admin-form-select"<?= $disabledAttr . $helpAttr ?><?= $hasError ? ' aria-invalid="true"' : '' ?>>
                        <?php foreach (($field['options'] ?? []) as $optionValue => $optionLabel): ?>
                            <option value="<?= e((string)$optionValue) ?>"<?= (string)$optionValue === $value ? ' selected' : '' ?>><?= e((string)$optionLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <?php
                    $minAttr = $isNumber ? ' min="' . e((string)($field['min'] ?? 0)) . '"' : '';
                    $maxAttr = $isNumber && isset($field['max']) ? ' max="' . e((string)$field['max']) . '"' : '';
                    $stepAttr = $isNumber ? ' step="' . e((string)($field['step'] ?? ($key === 'wheel_pity_threshold' ? '0.1' : '1'))) . '"' : '';
                    ?>
                    <input id="<?= e($inputId) ?>" type="<?= $isNumber ? 'number' : 'text' ?>"<?= $minAttr ?><?= $maxAttr ?><?= $stepAttr ?><?= $maxlengthAttr ?> name="<?= e($key) ?>" value="<?= e($value) ?>" placeholder="<?= e((string)($field['placeholder'] ?? '')) ?>" class="ui-admin-form-control"<?= $readableAttrs ?><?= $disabledAttr . $helpAttr ?><?= $hasError ? ' aria-invalid="true"' : '' ?>>
                    <?php if ($isNumber): ?>
                        <?= eventsRenderReadableNumberValue($value, $field) ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($hasError): ?>
            <em class="ui-events-field-error"><?= e((string)$errors[$key]) ?></em>
        <?php endif; ?>
    </div>
    <?php
}

if (!function_exists('eventsAdminAssets')) {
    function eventsAdminAssets(bool $interactive = true): array
    {
        return [
            'css' => eventsGetAssetUrl('/events/assets/css/admin-module.css', 'css'),
            'js' => $interactive ? eventsGetAssetUrl('/events/assets/js/admin-ui.js', 'js') : '',
        ];
    }
}

if (!function_exists('eventsAdminTabs')) {
    function eventsAdminTabs(string $baseUri): void
    {
        $pages = [
            'events.php' => ['Genel Bakış', 'bi-speedometer2'],
            'events-pending.php' => ['İşlem Bekleyenler', 'bi-bell-fill'],
            'events-settings.php' => ['Ayarlar', 'bi-sliders2-vertical'],
            'events-wheel.php' => ['Çark', 'bi-arrow-clockwise'],
            'events-raffles.php' => ['Çekilişler', 'bi-ticket-perforated'],
            'events-tasks.php' => ['Görevler', 'bi-check2-square'],
            'events-rewards.php' => ['Ödüller', 'bi-gift'],
            'events-audit-log.php' => ['İşlem Kayıtları', 'bi-journal-check'],
            'events-stats.php' => ['İstatistik', 'bi-graph-up'],
        ];
        $items = [];
        foreach ($pages as $file => [$label, $icon]) {
            $items[$file] = ['label' => $label, 'icon' => $icon, 'href' => '/admin/' . $file, 'attrs' => ['aria-label' => $label]];
        }

        echo adminRenderTabBar($items, basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), [
            'aria_label' => 'Etkinlik yönetimi',
            'base_uri' => $baseUri,
        ]);
    }
}

if (!function_exists('eventsAdminPageHero')) {
    function eventsAdminPageHero(string $title, string $description, string $icon, string $actionsHtml = ''): void
    {
        echo adminRenderPageHero($icon, 'Etkinlikler', $title, $description, options: ['actions_html' => $actionsHtml]);
    }
}

if (!function_exists('eventsAdminPanelHeader')) {
    function eventsAdminPanelHeader(string $icon, string $title, string $description = '', string $actionsHtml = ''): void
    {
        echo '<div class="card-header ui-events-panel-header ui-events-admin-panel-header ui-panel__head ui-panel" data-ui-events-admin-component="panel-header">';
        echo '  <div class="ui-events-panel-title ui-events-admin-panel-title ui-panel">';
        echo '    <span class="ui-events-panel-icon ui-panel"><i class="bi ' . htmlspecialchars($icon) . '"></i></span>';
        echo '    <div>';
        echo '      <h3>' . htmlspecialchars($title) . '</h3>';
        if ($description !== '') {
            echo '      <p>' . htmlspecialchars($description) . '</p>';
        }
        echo '    </div>';
        echo '  </div>';
        if ($actionsHtml !== '') {
            echo '  <div class="ui-events-panel-actions ui-events-admin-actions ui-panel">' . $actionsHtml . '</div>';
        }
        echo '</div>';
    }
}

if (!function_exists('eventsAdminSetupNotice')) {
    function eventsAdminSetupNotice(bool $ready): void
    {
        if (!$ready) {
            echo adminRenderAlert('Etkinlik tabloları hazır değil. Veritabanı senkronizasyonu ekranından modül geçişlerini kontrol edin.', 'warning', ['icon' => 'bi-database-exclamation']);
        }
    }
}

if (!function_exists('eventsAdminErrorList')) {
    function eventsAdminErrorList(array $errors): void
    {
        if ($errors === []) {
            return;
        }
        echo '<div class="ui-events-error-list">';
        foreach ($errors as $error) {
            echo '<div>' . htmlspecialchars((string)$error) . '</div>';
        }
        echo '</div>';
    }
}

if (!function_exists('eventsAdminChecked')) {
    function eventsAdminChecked(mixed $value): string
    {
        return !empty($value) ? ' checked' : '';
    }
}

if (!function_exists('eventsAdminEmptyState')) {
    function eventsAdminEmptyState(string $icon, string $title, string $description, string $actionHtml = ''): void
    {
        echo adminRenderEmptyState([
            'icon' => $icon,
            'title' => $title,
            'description' => $description,
            'actions_html' => $actionHtml,
        ]);
    }
}

if (!function_exists('eventsAdminPrizeCodeSnippet')) {
    function eventsAdminPrizeCodeSnippet(?string $value, string $emptyLabel = '-'): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '<span class="ui-events-prize-code ui-events-prize-code--empty">' . htmlspecialchars($emptyLabel, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        $length = mb_strlen($value, 'UTF-8');
        $escapedValue = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        if ($length <= 6 || preg_match('/^\d+(?:[.,]\d+)?$/', $value) === 1) {
            return '<code class="ui-events-prize-code ui-events-prize-code--plain">' . $escapedValue . '</code>';
        }

        $head = mb_substr($value, 0, min(3, $length), 'UTF-8');
        $tail = mb_substr($value, max(0, $length - 2), null, 'UTF-8');
        $masked = htmlspecialchars($head . str_repeat('•', min(8, max(3, $length - 5))) . $tail, ENT_QUOTES, 'UTF-8');

        return '<span class="ui-events-prize-code" data-ui-events-prize-code data-code-visible="0" data-code-value="' . $escapedValue . '" data-code-mask="' . $masked . '">'
            . '<code class="ui-events-prize-code__mask" data-ui-events-prize-code-mask>' . $masked . '</code>'
            . '<span class="ui-events-prize-code__actions">'
            . '<button type="button" class="ui-events-prize-code__btn" data-ui-events-prize-code-toggle aria-pressed="false">Göster</button>'
            . '<button type="button" class="ui-events-prize-code__btn" data-ui-events-prize-code-copy>Kopyala</button>'
            . '</span>'
            . '</span>';
    }
}

if (!function_exists('eventsAdminAuditWords')) {
    function eventsAdminAuditWords(string $key): string
    {
        $wordMap = [
            'activate' => 'Aktifleştirme', 'deactivate' => 'Pasifleştirme', 'save' => 'Kaydetme',
            'topic' => 'Konu', 'activity' => 'Aktivite', 'rule' => 'Kural', 'record' => 'Kayıt', 'skipped' => 'Atlandı',
            'bonus' => 'Bonus', 'extra' => 'Ekstra', 'purchased' => 'Satın Alındı', 'stock' => 'Stok',
            'alert' => 'Uyarı', 'clear' => 'Temizleme', 'streak' => 'Seri', 'manual' => 'Manuel',
            'config' => 'Ayar', 'update' => 'Güncelleme', 'create' => 'Oluşturma', 'delete' => 'Silme',
            'edit' => 'Düzenleme', 'add' => 'Ekleme', 'remove' => 'Kaldırma', 'wheel' => 'Çark',
            'spin' => 'Çevirme', 'raffle' => 'Çekiliş', 'join' => 'Katılma', 'reward' => 'Ödül',
            'claim' => 'Talep', 'fail' => 'Başarısız', 'error' => 'Hata', 'user' => 'Kullanıcı',
            'pool' => 'Havuz', 'task' => 'Görev', 'rewards' => 'Ödülleri', 'raffles' => 'Çekilişler',
            'pools' => 'Havuzlar', 'tasks' => 'Görevler', 'events' => 'Etkinlik', 'item' => 'Öğe', 'items' => 'Öğeler',
            'cancel' => 'İptal', 'draw' => 'Çekim', 'entries' => 'Kayıtlar', 'points' => 'Puan', 'history' => 'Geçmiş'
        ];
        return implode(' ', array_map(static fn(string $word): string => $wordMap[$word] ?? ucfirst($word), explode('_', $key)));
    }
}

if (!function_exists('eventsAdminAuditActionLabel')) {
    function eventsAdminAuditActionLabel(string $action): string
    {
        $actionMap = [
            'wheel_config_update' => 'Çark Ayarları Güncellendi',
            'wheel_reward_create' => 'Çark Ödülü Oluşturuldu',
            'wheel_reward_update' => 'Çark Ödülü Güncellendi',
            'wheel_reward_deactivate' => 'Çark Ödülü Pasifleştirildi',
            'wheel_spin_delete' => 'Çark Kaydı Silindi',
            'wheel_user_spins_delete' => 'Kullanıcı Çark Kayıtları Silindi',
            'wheel_all_spins_delete' => 'Tüm Çark Kayıtları Silindi',
            'raffle_entry_manual' => 'Çekiliş Katılımı Alındı',
            'raffle_create' => 'Çekiliş Oluşturuldu',
            'raffle_update' => 'Çekiliş Güncellendi',
            'raffle_cancel' => 'Çekiliş İptal Edildi',
            'raffle_draw' => 'Çekiliş Çekildi',
            'reward_expired' => 'Ödül Süresi Doldu',
            'reward_expire_sweep' => 'Süresi Dolan Ödüller Temizlendi',
            'task_save' => 'Görev Kaydedildi',
            'task_activate' => 'Görev Aktif Edildi',
            'task_deactivate' => 'Görev Pasifleştirildi',
            'task_claim' => 'Görev Ödülü Alındı',
            'activity_rule_update' => 'Aktivite Kuralı Güncellendi',
            'activity_record' => 'Aktivite Puanı Yazıldı',
            'activity_record_skipped_points' => 'Aktivite Puanı Atlandı',
            'activity_points_reversal' => 'Aktivite Puanı Geri Alındı',
            'login_streak_reward' => 'Günlük Giriş Serisi Ödülü',
            'bonus_spin_consumed' => 'Bonus Çark Hakkı Kullanıldı',
            'extra_spin_purchased' => 'Ekstra Çark Hakkı Alındı',
            'low_stock_alert' => 'Düşük Stok Uyarısı',
            'audit_log_clear' => 'İşlem Kayıtları Temizlendi',
            'points_apply' => 'Puan Ödülü Teslim Edildi',
            'custom_reward_apply' => 'Özel Ödül Teslim Edildi',
            'config_update' => 'Ayarlar Güncellendi',
            'wheel_spin' => 'Çark Çevrildi',
            'raffle_join' => 'Çekilişe Katılındı',
            'reward_claim' => 'Ödül Alındı',
            'reward_cancel' => 'Ödül İptal Edildi',
            'pool_item_create' => 'Ödül Kataloğa Eklendi',
            'pool_item_update' => 'Katalog Ödülü Güncellendi',
            'create' => 'Oluşturuldu',
            'update' => 'Güncellendi',
            'delete' => 'Silindi',
            'edit' => 'Düzenlendi',
            'add' => 'Eklendi',
            'remove' => 'Kaldırıldı'
        ];
        return $actionMap[$action] ?? eventsAdminAuditWords($action);
    }
}

if (!function_exists('eventsAdminAuditSubjectLabel')) {
    function eventsAdminAuditSubjectLabel(string $subjectType): string
    {
        $subjectMap = [
            'activity_rule' => 'Aktivite Kuralı',
            'bonus_spin' => 'Bonus Çark Hakkı',
            'wheel' => 'Çark',
            'events_config' => 'Etkinlik Ayarları',
            'events_wheel_rewards' => 'Çark Ödülü',
            'events_raffles' => 'Çekiliş',
            'events_pools' => 'Ödül Havuzu',
            'events_tasks' => 'Görev',
            'comment' => 'Yorum',
            'collection' => 'Koleksiyon',
            'streak' => 'Giriş Serisi',
            'users' => 'Kullanıcı',
            'user_reward' => 'Kullanıcı Ödülü',
            'pool_item' => 'Katalog Ödülü',
            'events_audit_log' => 'İşlem Kaydı',
            'wheel_reward' => 'Çark Ödülü',
            'raffle' => 'Çekiliş',
            'task' => 'Görev',
            'wheel_spin' => 'Çark Geçmişi',
            'wheel_spins' => 'Çark Geçmişi'
        ];
        return $subjectMap[$subjectType] ?? eventsAdminAuditWords(str_replace('events_', '', $subjectType));
    }
}

if (!function_exists('eventsAdminModalShellStart')) {
    function eventsAdminModalShellStart(string $ariaLabel, array $attributes = []): void
    {
        $classes = [
            'ui-events-rule-detail-panel',
            'ui-events-admin-detail-panel',
            'ui-events-admin-modal-panel',
            'ui-events-admin-detail-overlay',
            'ui-admin-modal-overlay',
        ];

        $attributes = array_merge([
            'data-ui-events-admin-modal' => null,
        ], $attributes);

        $attributeHtml = '';
        foreach ($attributes as $name => $value) {
            if ($value === false) {
                continue;
            }

            $escapedName = htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8');
            if ($value === null || $value === true) {
                $attributeHtml .= ' ' . $escapedName;
                continue;
            }

            $attributeHtml .= ' ' . $escapedName . '="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '"';
        }

        echo '<div class="' . htmlspecialchars(implode(' ', $classes), ENT_QUOTES, 'UTF-8') . '" role="dialog" aria-modal="true" aria-label="' . htmlspecialchars($ariaLabel, ENT_QUOTES, 'UTF-8') . '"' . $attributeHtml . ' hidden>';
    }
}

if (!function_exists('eventsAdminModalShellEnd')) {
    function eventsAdminModalShellEnd(): void
    {
        echo '</div>';
    }
}
