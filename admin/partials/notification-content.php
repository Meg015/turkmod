<?php
declare(strict_types=1);
use App\Engine\Email\AccountEmailService;
use App\Engine\Email\AdminEmailService;

$contentKind = (string) ($_GET['kind'] ?? '');
$contentKey = (string) ($_GET['key'] ?? '');
$contentRows = (new \App\Modules\Notifications\Services\NotificationControlService())->catalog($adminSettings, $notificationTemplates);
$contentRow = null;
foreach ($contentRows as $candidate) if ($candidate['kind'] === $contentKind && $candidate['key'] === $contentKey) $contentRow = $candidate;
if (!$contentRow) { echo adminRenderAlert('Bildirim içeriği bulunamadı. Otomatik bildirimler tablosundan bir olay seçin.', 'warning'); return; }
$contentChannels = array_filter($contentRow['channels'], static fn ($enabled): bool => $enabled !== null);
$contentChannel = (string) ($_GET['channel'] ?? '');
if (!array_key_exists($contentChannel, $contentChannels)) $contentChannel = array_key_first($contentChannels);
$contentSubject = ''; $contentBody = ''; $contentLink = ''; $contentPreview = ''; $contentActionLabel = '';
$contentName = $contentRow['label']; $contentDescription = ''; $contentType = 'system';
$contentAllowedVariables = []; $contentRich = false;
$contentRequiredVariables = [];
if (($contentKind === 'welcome' && $contentChannel === 'email') || $contentKind === 'account') {
    $default = AccountEmailService::catalog()[$contentKey];
    $contentSubject = (string) ($adminSettings[AccountEmailService::settingKey($contentKey, 'subject')] ?? $default['subject']);
    $contentBody = (string) ($adminSettings[AccountEmailService::settingKey($contentKey, 'body')] ?? $default['body']);
    $contentAllowedVariables = AccountEmailService::allowedVariables();
    $contentRequiredVariables = AccountEmailService::requiredVariables()[$contentKey] ?? [];
    $contentRich = true;
} elseif ($contentKind === 'welcome') {
    $contentBody = (string) ($contentChannel === 'pm' ? ($adminSettings['notif_welcome_pm_body'] ?? \App\Modules\Messages\Services\WelcomeMessageService::DEFAULT_BODY) : ($adminSettings['notif_welcome_msg'] ?? 'Aramıza hoş geldiniz! Kuralları okumayı unutmayın.'));
    $contentAllowedVariables = $contentChannel === 'pm' ? ['username', 'site_name'] : [];
} elseif ($contentKind === 'admin_registration' && $contentChannel === 'site') {
    $template = usersAdminRegistrationSiteTemplate($adminSettings);
    $contentSubject = $template['title_template']; $contentBody = $template['message_template']; $contentLink = $template['link_template'];
    $contentName = $template['name']; $contentDescription = $template['description']; $contentType = $template['type'];
    $contentAllowedVariables = array_keys(usersAdminRegistrationSiteAllowedVariables());
    $contentRequiredVariables = ['username'];
} elseif (in_array($contentKind, ['admin', 'admin_registration'], true)) {
    $template = (new AdminEmailService($pdo))->template($contentKey, $adminSettings);
    $contentSubject = $template['subject']; $contentBody = AdminEmailService::bodyForEditor($contentKey, $template['body']); $contentActionLabel = $template['action_label'];
    $contentAllowedVariables = array_keys(AdminEmailService::allowedVariables());
    $contentRequiredVariables = AdminEmailService::requiredVariables()[$contentKey] ?? [];
} else {
    $template = notificationTemplateGet($pdo, $contentKey);
    if (!$template) { echo adminRenderAlert('Bildirim metni yüklenemedi.', 'danger'); return; }
    $contentSubject = (string) $template[$contentChannel === 'email' ? 'email_subject_template' : 'title_template'];
    $contentBody = (string) $template[$contentChannel === 'email' ? 'email_body_template' : 'message_template'];
    $contentLink = (string) $template[$contentChannel === 'email' ? 'email_link_template' : 'link_template'];
    $contentPreview = (string) ($template['email_preview_template'] ?? '');
    $contentAllowedVariables = array_keys(notificationTemplateAllowedVariables());
    $contentRequiredVariables = admin_notification_required_notification_variables($contentKey, $contentChannel);
    $contentRich = $contentChannel === 'email' && preg_match('/<[a-z][\s\S]*>/i', $contentBody) === 1;
}
$contentChannelLabels = ['site' => 'Site içi bildirim', 'email' => 'E-posta', 'pm' => 'Özel mesaj'];
$contentFormUrl = admin_notification_center_editor_url($contentKind, $contentKey, $contentChannel);
$hasSenderAccount = $contentKind === 'welcome' && $contentChannel === 'pm';
$hasSenderName = $contentKind === 'welcome' && $contentChannel === 'site';
$hasLink = $contentKind === 'event' || ($contentKind === 'admin_registration' && $contentChannel === 'site');
$hasPreviewText = $contentKind === 'event' && $contentChannel === 'email';
$hasActionLabel = in_array($contentKind, ['admin', 'admin_registration'], true) && $contentChannel === 'email';
$hasDetails = $hasSenderAccount || $hasSenderName || $hasLink || $hasPreviewText || $hasActionLabel;
$canTest = $contentChannel !== 'pm';
$hasTestRecipient = $contentChannel === 'email' && $contentKind !== 'event';
$senderId = $hasSenderAccount ? (int) ($adminSettings['notif_welcome_pm_sender_id'] ?? 0) : 0;
$senderName = '';
if ($senderId > 0) {
    $stmt = $pdo->prepare('SELECT username FROM users WHERE id=?');
    $stmt->execute([$senderId]);
    $senderName = (string) ($stmt->fetchColumn() ?: '');
}
$editorSections = ['message' => ['İçerik', 'bi-pencil-square']];
if ($hasDetails) $editorSections['details'] = ['Ayrıntılar', 'bi-sliders'];
$editorSections['preview'] = [$canTest ? 'Önizleme ve test' : 'Önizleme', 'bi-eye'];
$panelAttributes = static fn (string $section): string => $notificationDrawerMode
    ? ' id="notification-editor-panel-' . $section . '" role="tabpanel" aria-labelledby="notification-editor-tab-' . $section . '"'
    : '';
?>
<section class="notification-control-center">
    <a class="notification-back-link" href="notifications.php?tab=rules"><i class="bi bi-arrow-left"></i> Olay ve kanal tablosuna dön</a>
    <div class="notification-control-heading">
        <?php if (!$notificationDrawerMode): ?><div><h2><?= htmlspecialchars($contentRow['label']) ?></h2><p>İçeriği düzenleyin. Kanal seçimleri bu ekranda değişmez.</p></div><?php endif; ?>
        <span class="notification-content-state"><?= htmlspecialchars($contentChannelLabels[$contentChannel]) ?> · <?= $contentRow['channels'][$contentChannel] ? 'Gönderim açık' : 'Gönderim kapalı' ?></span>
    </div>
    <nav class="notification-content-tabs" aria-label="İçerik kanalı">
        <?php foreach ($contentChannels as $channel => $enabled): ?><a href="<?= htmlspecialchars(admin_notification_center_editor_url($contentKind, $contentKey, $channel)) ?>" <?= $contentChannel === $channel ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($contentChannelLabels[$channel]) ?></a><?php endforeach; ?>
    </nav>
    <form method="POST" action="<?= htmlspecialchars($contentFormUrl) ?>" data-notification-content-form data-content-channel="<?= $contentChannel ?>" data-variable-control="1" data-variable-fields="subject,message,link,action_label" data-variable-allowed="<?= admin_notification_json_attr($contentAllowedVariables) ?>" data-variable-required="<?= admin_notification_json_attr($contentRequiredVariables) ?>" data-variable-enforce-required="0">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="save_content">
        <input type="hidden" name="content_kind" value="<?= htmlspecialchars($contentKind) ?>"><input type="hidden" name="content_key" value="<?= htmlspecialchars($contentKey) ?>"><input type="hidden" name="content_channel" value="<?= htmlspecialchars($contentChannel) ?>">
        <?php if ($notificationDrawerMode): ?>
        <div class="notification-editor-tabs" role="tablist" aria-label="İçerik düzenleme bölümleri" data-notification-tablist hidden>
            <?php foreach ($editorSections as $section => [$label, $icon]): ?>
            <button type="button" id="notification-editor-tab-<?= $section ?>" role="tab" aria-controls="notification-editor-panel-<?= $section ?>" aria-selected="<?= $section === 'message' ? 'true' : 'false' ?>" tabindex="<?= $section === 'message' ? '0' : '-1' ?>">
                <i class="bi <?= $icon ?>" aria-hidden="true"></i><?= htmlspecialchars($label) ?>
            </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="notification-content-layout">
            <div class="notification-editor-fields">
                <div class="notification-content-fields"<?= $panelAttributes('message') ?>>
                    <?php if (!($contentKind === 'welcome' && $contentChannel !== 'email')): ?>
                    <label class="ui-admin-form-label" for="notificationContentSubject"><?= $contentChannel === 'email' ? 'E-posta konusu' : 'Bildirim başlığı' ?></label>
                    <input id="notificationContentSubject" name="subject" class="ui-admin-form-control" maxlength="255" required value="<?= htmlspecialchars($contentSubject, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <label class="ui-admin-form-label" for="notificationContentMessage">Mesaj içeriği</label>
                    <textarea id="notificationContentMessage" name="message" class="ui-admin-form-control<?= $contentRich ? ' account-email-body' : '' ?>" rows="8" <?= $contentChannel === 'pm' ? 'maxlength="4000"' : '' ?> <?= !$contentRich ? 'required' : '' ?>><?= htmlspecialchars($contentBody, ENT_QUOTES, 'UTF-8') ?></textarea>
                    <?php if ($contentAllowedVariables): ?><details class="notification-content-variables"><summary>Kullanılabilir değişkenler</summary><div class="notification-template-token-list"><?php foreach ($contentAllowedVariables as $variable): ?><button class="notification-template-token" type="button" data-content-token="{{<?= htmlspecialchars($variable) ?>}}">{{<?= htmlspecialchars($variable) ?>}}</button><?php endforeach; ?></div></details><?php endif; ?>
                    <?php if ($contentRequiredVariables): ?><p class="notif-help">Bu içerikte korunması gerekenler: <?= htmlspecialchars(implode(', ', array_map(static fn ($variable) => '{{' . $variable . '}}', $contentRequiredVariables))) ?></p><?php endif; ?>
                </div>
                <?php if ($hasDetails): ?>
                <div class="notification-content-fields"<?= $panelAttributes('details') ?>>
                    <?php if ($hasSenderAccount): ?>
                    <label class="ui-admin-form-label" for="welcomePmSenderSearch">Gönderen hesap</label>
                    <div class="notification-sender-picker" data-notification-sender-picker data-sender-required="<?= $contentRow['channels'][$contentChannel] ? '1' : '0' ?>" data-search-url="<?= htmlspecialchars($baseUri . '/admin/api/notification-senders.php', ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="sender_id" value="<?= $senderId ?>" data-sender-id>
                        <input type="text" id="welcomePmSenderSearch" class="ui-admin-form-control" value="<?= htmlspecialchars($senderName, ENT_QUOTES, 'UTF-8') ?>" placeholder="Kullanıcı adı ara…" autocomplete="off" maxlength="60" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="welcomePmSenderResults" aria-describedby="welcomePmSenderStatus" data-sender-search>
                        <div id="welcomePmSenderResults" class="notification-sender-results" role="listbox" aria-label="Gönderen hesapları" hidden data-sender-results></div>
                        <p id="welcomePmSenderStatus" class="notif-help" role="status" data-sender-status><?= $senderName !== '' ? 'Seçili hesap: ' . htmlspecialchars($senderName) : 'Aramak için en az 2 harf yazın.' ?></p>
                    </div>
                    <?php elseif ($hasSenderName): ?>
                    <label class="ui-admin-form-label" for="notificationSenderName">Sistem gönderen adı</label>
                    <input id="notificationSenderName" name="sender_name" class="ui-admin-form-control" maxlength="80" value="<?= htmlspecialchars((string) ($adminSettings['notif_system_sender'] ?? 'Sistem')) ?>">
                    <?php endif; ?>
                    <?php if ($hasLink): ?><label class="ui-admin-form-label" for="notificationContentLink">Bağlantı</label><input id="notificationContentLink" name="link" class="ui-admin-form-control" maxlength="1024" value="<?= htmlspecialchars($contentLink, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
                    <?php if ($hasPreviewText): ?><label class="ui-admin-form-label" for="notificationContentPreview">E-posta önizleme metni</label><input id="notificationContentPreview" name="preview" class="ui-admin-form-control" maxlength="255" value="<?= htmlspecialchars($contentPreview, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
                    <?php if ($hasActionLabel): ?><label class="ui-admin-form-label" for="notificationContentAction">Buton metni</label><input id="notificationContentAction" name="action_label" class="ui-admin-form-control" maxlength="80" value="<?= htmlspecialchars($contentActionLabel, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="notification-editor-preview-panel"<?= $panelAttributes('preview') ?><?= $notificationDrawerMode ? ' tabindex="0"' : '' ?>>
                <?php if ($canTest && $notificationDrawerMode): ?>
                <div class="notification-editor-test">
                    <?php if ($hasTestRecipient): ?>
                    <div class="notification-content-test">
                        <label class="ui-admin-form-label" for="notificationContentTestRecipient">Test e-postası alıcısı</label>
                        <input id="notificationContentTestRecipient" name="test_recipient" type="text" inputmode="email" class="ui-admin-form-control" value="<?= htmlspecialchars((string) ($_SESSION['_auth_user_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="test@example.com" aria-describedby="notificationContentTestFeedback" data-content-test-recipient>
                    </div>
                    <?php elseif ($contentChannel === 'email'): ?><p class="notif-help">Test, yönetici hesabınızın e-posta adresine gönderilir.</p><?php endif; ?>
                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-content-test><i class="bi bi-send-check" aria-hidden="true"></i> <?= $contentChannel === 'email' ? 'Test e-postası gönder' : 'Kendime test gönder' ?></button>
                    <p id="notificationContentTestFeedback" class="notification-editor-test-feedback" role="status" data-content-test-feedback></p>
                </div>
                <?php endif; ?>
                <aside class="notification-content-preview" aria-label="Üyenin göreceği içerik"><h3><?= htmlspecialchars($contentChannelLabels[$contentChannel]) ?> önizlemesi</h3><p class="notif-help">Örnek verilerle gösterilir.</p><div data-content-preview></div></aside>
            </div>
        </div>
        <?php if ($contentKind === 'admin_registration' && $contentChannel === 'site'): ?><input type="hidden" name="name" value="<?= htmlspecialchars($contentName, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="description" value="<?= htmlspecialchars($contentDescription, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="type" value="<?= htmlspecialchars($contentType, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
        <?php if ($hasTestRecipient && !$notificationDrawerMode): ?><div class="notification-content-test"><label class="ui-admin-form-label" for="notificationContentTestRecipient">Test e-postası alıcısı</label><input id="notificationContentTestRecipient" name="test_recipient" type="email" class="ui-admin-form-control" value="<?= htmlspecialchars((string) ($_SESSION['_auth_user_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="test@example.com"></div><?php endif; ?>
        <div data-variable-status tabindex="-1"></div>
        <div class="notification-control-footer notification-editor-footer">
            <span role="status" data-content-status></span>
            <div class="notification-content-actions">
                <?php if ($notificationDrawerMode): ?><button type="button" class="ui-admin-btn ui-admin-btn-outline" data-content-discard-draft hidden>Taslağı sil</button><?php endif; ?>
                <button type="submit" name="action" value="save_content" class="ui-admin-btn ui-admin-btn-primary"><i class="bi bi-save" aria-hidden="true"></i> İçeriği kaydet</button>
                <button type="submit" name="action" value="reset_content" formnovalidate class="ui-admin-btn ui-admin-btn-outline"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Varsayılana dön</button>
                <?php if ($canTest && !$notificationDrawerMode): ?><button type="submit" name="action" value="test_content" class="ui-admin-btn ui-admin-btn-outline"><i class="bi bi-send-check" aria-hidden="true"></i> <?= $contentChannel === 'email' ? 'Test e-postası gönder' : 'Kendime test gönder' ?></button><?php endif; ?>
            </div>
        </div>
    </form>
</section>
