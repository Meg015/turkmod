<?php

declare(strict_types=1);

require_once __DIR__ . '/_shared.php';

global $pdo, $baseUri;

$ready = eventsTablesReady($pdo ?? null);
$errors = [];
$savedInput = null;
$sections = eventsConfigUiSections();
unset($sections['activity']);

if ($ready && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['_events_action'] ?? '') === 'save_config') {
    if (!verify_csrf_token($_POST['_token'] ?? '')) {
        flash('error', 'Güvenlik doğrulaması başarısız.');
        header('Location: events-settings.php');
        exit;
    }

    try {
        $normalized = eventsNormalizeConfigInput($_POST, array_keys($sections));
        $savedInput = $normalized['data'];
        $errors = $normalized['errors'];

        if ($errors === []) {
            eventsAdminSaveConfig($pdo, $savedInput, 'ui-events-settings');
            flash('success', 'Etkinlik ayarları kaydedildi.');
            header('Location: events-settings.php');
            exit;
        }
    } catch (Throwable $e) {
        eventsErrorLog($pdo, 'Events settings save failed.', ['error' => $e->getMessage()], 'ERROR');
        $errors['server'] = safeErrorMessage($e, 'Ayarlar kaydedilemedi.');
    }
}

$eventsAdminAssets = eventsAdminAssets();
$config = eventsGetConfig($pdo ?? null, true);
if ($savedInput) {
    $config = array_replace($config, $savedInput);
}

$tabs = [
    'general' => [
        'label' => 'Genel',
        'icon' => 'bi-gear',
        'sections' => ['general', 'modules', 'security'],
    ],
    'wheel' => [
        'label' => 'Çark & Çekiliş',
        'icon' => 'bi-arrow-clockwise',
        'sections' => ['wheel', 'raffle'],
    ],
    'user' => [
        'label' => 'Kullanıcı',
        'icon' => 'bi-person',
        'sections' => ['notifications', 'frontend', 'system'],
    ],
];
$renderSection = static function (string $sectionKey) use ($sections, $config, $errors, $ready): void {
    if (!isset($sections[$sectionKey])) {
        return;
    }

    $section = $sections[$sectionKey];
    $fields = $section['fields'] ?? [];
    echo adminRenderPanelOpen([
        'class' => 'ui-events-settings-card',
        'body_class' => 'ui-events-settings-section-body',
        'attrs' => ['data-ui-events-settings-section' => $sectionKey],
        'title' => (string)$section['title'],
        'icon' => (string)$section['icon'],
        'subtitle' => (string)($section['description'] ?? ''),
    ]);
    foreach ($fields as $field) {
        eventsAdminRenderConfigField($field, $config, $errors, $ready);
    }
    echo adminRenderPanelClose();
};
?>
<div class="ui-events-admin-page ui-events-admin-console ui-section" data-ui-events-admin-page="settings">
    <?php
    eventsAdminPageHero('Etkinlik Ayarları', 'Etkinlik modüllerini ve çalışma kurallarını yönetin.', 'bi-sliders2-vertical');
    eventsAdminTabs($baseUri ?? '');
    eventsAdminSetupNotice($ready);
    ?>

    <form id="ui-events-settings-form" method="post" action="<?= e(rtrim($baseUri ?? '', '/') . '/admin/events-settings.php') ?>" class="ui-events-settings-form" data-ui-events-settings-form>
        <?= csrf_field() ?>
        <input type="hidden" name="_events_action" value="save_config">

        <?php eventsAdminErrorList(array_values($errors)); ?>

        <div class="ui-events-settings-tools">
            <div class="settings-tabs ui-events-settings-tabs" role="tablist" aria-label="Etkinlik ayar grupları">
                <?php foreach ($tabs as $tabKey => $tab): ?>
                    <?php $active = $tabKey === 'general'; ?>
                    <button class="settings-tab-btn<?= $active ? ' active' : '' ?>" id="event-settings-tab-<?= e($tabKey) ?>" data-tab="<?= e($tabKey) ?>" type="button" role="tab" tabindex="<?= $active ? '0' : '-1' ?>" aria-selected="<?= $active ? 'true' : 'false' ?>" aria-controls="event-settings-panel-<?= e($tabKey) ?>">
                        <i class="bi <?= e($tab['icon']) ?>" aria-hidden="true"></i><?= e($tab['label']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="ui-events-settings-search">
                <input class="ui-admin-form-control" type="search" aria-label="Etkinlik ayarlarında ara" placeholder="Ayarlarda ara" data-ui-events-settings-search autocomplete="off">
            </div>
        </div>

        <?php foreach ($tabs as $tabKey => $tab): ?>
            <div class="ui-events-settings-panel<?= $tabKey === 'general' ? ' active' : '' ?>" id="event-settings-panel-<?= e($tabKey) ?>" data-tab="<?= e($tabKey) ?>" role="tabpanel" aria-labelledby="event-settings-tab-<?= e($tabKey) ?>"<?= $tabKey === 'general' ? '' : ' hidden' ?>>
                <?php foreach ($tab['sections'] as $sectionKey) { $renderSection($sectionKey); } ?>
            </div>
        <?php endforeach; ?>

        <?= adminRenderEmptyState(['size' => 'compact', 'icon' => 'bi-search', 'title' => 'Aramayla eşleşen ayar bulunamadı', 'description' => 'Farklı bir sözcükle tekrar deneyebilirsiniz.', 'attrs' => ['data-ui-events-settings-empty-search' => true, 'hidden' => true]]) ?>

        <div class="ui-events-settings-savebar ui-events-settings-footer-savebar ui-panel__foot" data-ui-events-dirty-message="Kaydedilmemiş değişiklikler var.">
            <span role="status" data-ui-events-savebar-message></span>
            <button class="ui-admin-btn ui-admin-btn-primary" type="submit"<?= !$ready ? ' disabled' : '' ?>><i class="bi bi-save" aria-hidden="true"></i> Ayarları Kaydet</button>
        </div>
    </form>
</div>
