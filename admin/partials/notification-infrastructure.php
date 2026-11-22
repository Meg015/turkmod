<?php
declare(strict_types=1);
$infrastructureCategories = [
    'email' => ['label' => 'E-posta hizmetleri', 'icon' => 'bi-envelope'],
    'delivery' => ['label' => 'Gönderim', 'icon' => 'bi-send'],
    'display' => ['label' => 'Görünüm', 'icon' => 'bi-window'],
    'composer' => ['label' => 'Form varsayılanları', 'icon' => 'bi-input-cursor-text'],
    'history' => ['label' => 'Geçmiş', 'icon' => 'bi-clock-history'],
    'events' => ['label' => 'Olay kuralları', 'icon' => 'bi-lightning'],
];
?>
<section class="notification-control-center notification-infrastructure-center">
    <div class="notification-control-heading"><div><h2>Altyapı ve görünüm</h2><p>Gönderim hizmetleri, ortak kurallar ve kullanıcı arayüzü. Olay seçimleri Otomatik bildirimler tablosundadır.</p></div></div>
    <form method="POST" action="notifications.php?tab=delivery" class="notification-infrastructure-form">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="save_infrastructure">
        <div class="notification-infrastructure-layout">
            <nav class="notification-infrastructure-nav" role="tablist" aria-label="Altyapı kategorileri" aria-orientation="vertical" data-notification-tablist>
                <?php foreach ($infrastructureCategories as $categoryKey => $category): ?>
                <button type="button" id="infrastructure-tab-<?= $categoryKey ?>" class="notification-infrastructure-tab<?= $categoryKey === 'email' ? ' is-active' : '' ?>" role="tab" data-infra-category="<?= $categoryKey ?>" aria-controls="infrastructure-panel-<?= $categoryKey ?>" aria-selected="<?= $categoryKey === 'email' ? 'true' : 'false' ?>" tabindex="<?= $categoryKey === 'email' ? '0' : '-1' ?>"><i class="bi <?= $category['icon'] ?>" aria-hidden="true"></i><span><?= $category['label'] ?></span></button>
                <?php endforeach; ?>
            </nav>
            <div class="notification-infrastructure-panels">
        <section class="notification-infrastructure-section" id="infrastructure-panel-email" role="tabpanel" aria-labelledby="infrastructure-tab-email" data-infra-panel="email" tabindex="0">
            <div class="notification-infrastructure-panel-heading"><h3>E-posta hizmetleri</h3><p class="notif-help">Hesap e-postaları ve olay kuyruğunun ortak çalışma ayarları.</p></div>
            <div class="notification-infrastructure-setting"><div><label for="infraAccountEmail">Hesap e-postası hizmeti</label><p>Hoş geldin, doğrulama ve hesap güvenliği e-postalarının ortak gönderim izni.</p></div><label class="ui-admin-switch"><input id="infraAccountEmail" name="account_email_system_enabled" type="checkbox" value="1" <?= $accountEmailSystemEnabled ? 'checked' : '' ?>><span class="ui-admin-switch-label">Çalıştır</span></label></div>
            <?php foreach ($emailSettingsSchema as $item): ?>
            <div class="notification-infrastructure-setting"><div><label for="infra-<?= htmlspecialchars($item['key']) ?>"><?= $item['type'] === 'bool' ? 'Olay e-postası kuyruğu' : htmlspecialchars($item['label']) ?></label><p><?= $item['type'] === 'bool' ? 'Yorum, bahsetme ve moderasyon e-postalarını arka planda gönderir. Hesap e-postalarından ayrıdır.' : htmlspecialchars($item['help']) ?></p></div>
            <?php if ($item['type'] === 'bool'): ?><label class="ui-admin-switch"><input id="infra-<?= htmlspecialchars($item['key']) ?>" name="<?= htmlspecialchars($item['key']) ?>" type="checkbox" value="1" <?= admin_notification_bool($adminSettings, $item['key'], $item['default']) ? 'checked' : '' ?>><span class="ui-admin-switch-label">Çalıştır</span></label><?php else: ?><input id="infra-<?= htmlspecialchars($item['key']) ?>" name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control" type="number" min="<?= $item['min'] ?>" max="<?= $item['max'] ?>" value="<?= htmlspecialchars(admin_notification_setting_value($adminSettings, $item)) ?>"><?php endif; ?></div>
            <?php endforeach; ?>
            <p class="notif-help">SMTP sunucusu ve gönderen e-posta adresi <a href="settings.php?tab=email">E-posta ayarlarından</a> yönetilir. <a href="notifications.php?tab=email&amp;email_group=bulk">Toplu e-posta kuyruğu</a> ayrı çalışır.</p>
        </section>
        <?php foreach ($settingsSchema as $sectionKey => $section): if (in_array($sectionKey, ['automation', 'welcome_private_message'], true)) continue; ?>
        <section class="notification-infrastructure-section" id="infrastructure-panel-<?= htmlspecialchars($sectionKey) ?>" role="tabpanel" aria-labelledby="infrastructure-tab-<?= htmlspecialchars($sectionKey) ?>" data-infra-panel="<?= htmlspecialchars($sectionKey) ?>" tabindex="0" hidden><div class="notification-infrastructure-panel-heading"><h3><?= htmlspecialchars($infrastructureCategories[$sectionKey]['label'] ?? $section['title']) ?></h3><p class="notif-help"><?= htmlspecialchars($section['description']) ?></p></div>
            <?php foreach ($section['items'] as $item): ?>
            <div class="notification-infrastructure-setting"><div><label for="infra-<?= htmlspecialchars($item['key']) ?>"><?= htmlspecialchars($item['label']) ?></label><p><?= htmlspecialchars($item['help']) ?></p></div>
            <?php if ($item['type'] === 'bool'): ?><label class="ui-admin-switch"><input id="infra-<?= htmlspecialchars($item['key']) ?>" name="<?= htmlspecialchars($item['key']) ?>" type="checkbox" value="1" <?= admin_notification_bool($adminSettings, $item['key'], $item['default']) ? 'checked' : '' ?>><span class="ui-admin-switch-label">Açık</span></label>
            <?php elseif ($item['type'] === 'select'): ?><select id="infra-<?= htmlspecialchars($item['key']) ?>" name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control"><?php foreach ($item['options'] as $optionKey => $optionLabel): ?><option value="<?= htmlspecialchars($optionKey) ?>" <?= admin_notification_setting_value($adminSettings, $item) === (string) $optionKey ? 'selected' : '' ?>><?= htmlspecialchars($optionLabel) ?></option><?php endforeach; ?></select>
            <?php else: ?><input id="infra-<?= htmlspecialchars($item['key']) ?>" name="<?= htmlspecialchars($item['key']) ?>" type="<?= $item['type'] === 'number' ? 'number' : 'text' ?>" class="ui-admin-form-control" value="<?= htmlspecialchars(admin_notification_setting_value($adminSettings, $item)) ?>" <?= $item['type'] === 'number' ? 'min="' . (int) $item['min'] . '" max="' . (int) $item['max'] . '"' : '' ?>><?php endif; ?></div>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
            </div>
        </div>
        <div class="notification-control-footer"><span>Hoş geldin içeriği ve gönderen hesap olay tablosundan düzenlenir.</span><button type="submit" class="ui-admin-btn ui-admin-btn-primary"><i class="bi bi-save"></i> Altyapı ayarlarını kaydet</button></div>
    </form>
    <?php $savedRetention = admin_notification_int($adminSettings, 'notif_retention_days', 30, 0, 3650); ?>
    <details class="notification-infrastructure-section notification-infrastructure-cleanup"><summary><span>Geçmiş temizliği</span><span class="notification-infrastructure-retention"><?= $savedRetention > 0 ? $savedRetention . ' gün saklanır' : 'Sınırsız' ?></span></summary><p class="notif-help"><?= $savedRetention > 0 ? 'Kayıtlı süre: ' . $savedRetention . ' gün. Bu süreden eski bildirimler ve bağlı okuma/kuyruk kayıtları kalıcı olarak temizlenir.' : 'Saklama süresi sınırsız; eski bildirim temizliği kapalı.' ?> Normal ayar kaydı geçmişi silmez.</p><form method="POST" action="notifications.php?tab=delivery"><input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>"><input type="hidden" name="action" value="purge_expired_notifications"><button type="submit" class="ui-admin-btn ui-admin-btn-outline" <?= $savedRetention <= 0 ? 'disabled' : '' ?>><i class="bi bi-trash"></i> <?= $savedRetention ?> günden eski bildirimleri temizle</button></form></details>
</section>
