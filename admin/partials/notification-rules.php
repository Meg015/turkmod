<?php
declare(strict_types=1);
$control = new \App\Modules\Notifications\Services\NotificationControlService();
$controlRows = $control->catalog($adminSettings, $notificationTemplates);
$groups = [];
foreach ($controlRows as $rule) $groups[$rule['group']][] = $rule;
$canManageControls = $pdo && userHasPermission($pdo, $currentUserId, 'notifications.manage');
$eventDefinitions = (new \App\Modules\Notifications\Services\NotificationPreferenceService())->eventDefinitions();
$channelLabels = ['site' => 'Site içi', 'email' => 'E-posta', 'pm' => 'Özel mesaj'];
?>
<section class="notification-control-center" aria-labelledby="notificationRulesTitle">
    <div class="notification-control-heading">
        <div><h2 id="notificationRulesTitle">Hangi olay, hangi kanaldan?</h2><p>Göndermek istediğiniz kanalları seçin. Tüm kanallar kapatıldığında olay durur; metinler korunur.</p></div>
        <label class="notification-rule-search"><span class="ui-admin-sr-only">Olay ara</span><i class="bi bi-search" aria-hidden="true"></i><input class="ui-admin-form-control" type="search" placeholder="Olay ara…" data-rule-search></label>
    </div>
    <?php if ($templateLoadError): ?><?= adminRenderAlert($templateLoadError . ' Kanal seçimleri kaydedilmeden önce altyapıyı kontrol edin.', 'danger') ?><?php endif; ?>
    <?php
    $serviceWarnings = [];
    if (!admin_notification_bool($adminSettings, 'notif_center_enabled')) $serviceWarnings[] = 'Site içi bildirim hizmeti kapalı.';
    if (!admin_notification_bool($adminSettings, 'notif_events_enabled')) $serviceWarnings[] = 'Otomatik olay gönderimleri duraklatılmış.';
    if (!admin_notification_bool($adminSettings, 'account_email_system_enabled')) $serviceWarnings[] = 'Hesap e-postası hizmeti kapalı.';
    if (!admin_notification_bool($adminSettings, 'notif_email_channel_ready', '0')) $serviceWarnings[] = 'Olay e-postaları için kuyruk kapalı; hesap e-postaları bu kuyruktan bağımsızdır.';
    ?>
    <?php if ($serviceWarnings): ?><div class="notification-control-service-note"><i class="bi bi-info-circle" aria-hidden="true"></i><div><?= htmlspecialchars(implode(' ', $serviceWarnings)) ?> <a href="notifications.php?tab=delivery">Altyapıyı düzenle</a></div></div><?php endif; ?>
    <form method="POST" action="notifications.php?tab=rules" data-notification-rules-form>
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="save_channels">
        <input type="hidden" name="rules_version" value="<?= htmlspecialchars($control->version($controlRows)) ?>">
        <div class="notification-rule-table-wrap">
            <table class="notification-rule-table">
                <caption class="ui-admin-sr-only">Otomatik bildirim olayları ve gönderim kanalları</caption>
                <thead><tr><th scope="col">Olay</th><th scope="col"><i class="bi bi-bell" aria-hidden="true"></i><span>Site içi</span></th><th scope="col"><i class="bi bi-envelope" aria-hidden="true"></i><span>E-posta</span></th><th scope="col"><i class="bi bi-chat-dots" aria-hidden="true"></i><span>Özel mesaj</span></th><th scope="col">İçerik</th></tr></thead>
                <?php foreach ($groups as $groupLabel => $rules): ?>
                <tbody data-rule-group>
                    <tr class="notification-rule-group"><th scope="rowgroup" colspan="5"><?= htmlspecialchars($groupLabel) ?></th></tr>
                    <?php foreach ($rules as $rule): ?>
                    <tr data-rule-row data-rule-label="<?= htmlspecialchars($rule['label'] . ' ' . $rule['group'] . ' ' . $rule['recipient'], ENT_QUOTES, 'UTF-8') ?>">
                        <td><strong><?= htmlspecialchars($rule['label']) ?></strong><small><?= htmlspecialchars($rule['recipient']) ?> hesabına <span data-rule-row-summary></span></small>
                            <input type="hidden" name="channels[<?= htmlspecialchars($rule['id']) ?>][_present]" value="1">
                            <?php if ($rule['kind'] === 'welcome' && (int) ($adminSettings['notif_welcome_pm_sender_id'] ?? 0) <= 0): ?><small class="notification-rule-hint">Özel mesaj için <a href="<?= htmlspecialchars(admin_notification_center_editor_url('welcome', 'welcome', 'pm')) ?>">gönderen hesap seçin</a>.</small><?php endif; ?>
                            <?php $groupSetting = $eventDefinitions[$rule['key']]['admin_setting'] ?? null; ?>
                            <?php if ($groupSetting && !admin_notification_bool($adminSettings, $groupSetting, (string) ($eventDefinitions[$rule['key']]['admin_default'] ?? '1'))): ?><small class="notification-rule-hint">Bu olayın grubu altyapı ayarlarında duraklatılmış.</small><?php endif; ?>
                        </td>
                        <?php foreach ($channelLabels as $channel => $channelLabel): ?>
                        <td class="notification-rule-channel" data-channel-label="<?= htmlspecialchars($channelLabel) ?>">
                            <?php if ($rule['channels'][$channel] === null): ?><span class="notification-rule-unavailable" aria-label="Bu olayda <?= htmlspecialchars($channelLabel) ?> kullanılmaz">—</span>
                            <?php else: ?><label class="notification-rule-check"><input type="checkbox" name="channels[<?= htmlspecialchars($rule['id']) ?>][<?= $channel ?>]" value="1" aria-label="<?= htmlspecialchars($rule['label'] . ' — ' . $channelLabel, ENT_QUOTES, 'UTF-8') ?>" <?= $rule['channels'][$channel] ? 'checked' : '' ?> <?= !$canManageControls || $templateLoadError ? 'disabled' : '' ?>><span class="ui-admin-sr-only"><?= htmlspecialchars($channelLabel) ?></span></label><?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                        <td><a class="notification-rule-edit" href="<?= htmlspecialchars(admin_notification_center_editor_url($rule['kind'], $rule['key'], $rule['kind'] === 'welcome' ? 'pm' : ($rule['channels']['site'] !== null ? 'site' : 'email'))) ?>" aria-label="<?= htmlspecialchars($rule['label'] . ' içeriğini düzenle', ENT_QUOTES, 'UTF-8') ?>">Düzenle <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php endforeach; ?>
            </table>
            <p class="notification-rule-empty" data-rule-empty hidden>Aramanıza uygun olay bulunamadı.</p>
        </div>
        <div class="notification-rule-legend"><span>İşaretli kanal gönderim için seçilidir.</span><span>— Bu olayda kullanılmaz.</span><span>Kullanıcının bildirim tercihleri uygulanır.</span></div>
        <div class="notification-control-footer"><span role="status" aria-live="polite" data-rules-status>Gönderim kanallarını bu tablodan, metinleri Düzenle bağlantısından yönetin.</span><button class="ui-admin-btn ui-admin-btn-primary" type="submit" <?= !$canManageControls || $templateLoadError ? 'disabled' : '' ?>><i class="bi bi-check2"></i> Değişiklikleri kaydet</button></div>
    </form>
</section>
