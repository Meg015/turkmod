<?php

declare(strict_types=1);

require_once __DIR__ . '/_shared.php';

$eventsAdminAssets = [];
$stats = eventsAdminStats($pdo ?? null);
$adminBase = rtrim((string)($baseUri ?? ''), '/') . '/admin/';
?>
<div class="dashboard-page ui-section" data-ui-events-admin-page="dashboard">
    <?php
    eventsAdminPageHero(
        'Etkinlik Yönetimi',
        'Çark, çekiliş, görev ve ödül işlemlerini yönetin.',
        'bi-speedometer2'
    );
    eventsAdminTabs($baseUri ?? '');
    ?>

    <?php eventsAdminSetupNotice((bool)$stats['ready']); ?>

    <?= adminRenderStatCards([
        ['label' => 'Aktif çark ödülü', 'value' => (int)$stats['active_wheel_rewards'], 'icon' => 'bi-arrow-clockwise', 'href' => $adminBase . 'events-wheel.php'],
        ['label' => 'Aktif çekiliş', 'value' => (int)$stats['active_raffles'], 'icon' => 'bi-ticket-perforated', 'href' => $adminBase . 'events-raffles.php'],
        ['label' => 'Onay bekleyen ödül', 'value' => (int)$stats['pending_rewards'], 'icon' => 'bi-gift', 'tone' => 'warning', 'href' => $adminBase . 'events-pending.php?tab=rewards'],
    ], ['aria_label' => 'Etkinlik özeti']) ?>

    <?= adminRenderPanelOpen(['title' => 'Son Etkinlik İşlemleri', 'icon' => 'bi-journal-text']) ?>
        <?php if (($stats['recent_audit'] ?? []) === []): ?>
            <?php eventsAdminEmptyState('bi-journal-x', 'İşlem Kaydı Yok', 'Etkinlikler modülü ile ilgili log ve işlem kayıtları burada görünür.'); ?>
        <?php else: ?>
            <?= adminRenderTableOpen(['İşlem', 'Konu', 'Tarih'], ['label' => 'Son etkinlik işlemleri']) ?>
            <?php foreach ($stats['recent_audit'] as $row): ?>
                <?php
                $actionTitle = eventsAdminAuditActionLabel((string)$row['action']);
                $subjectType = (string)($row['subject_type'] ?? '');
                $subjectId = (int)($row['subject_id'] ?? 0);
                $subject = $subjectType === '' ? 'Sistem Ayarları' : eventsAdminAuditSubjectLabel($subjectType);
                if ($subjectId > 0) {
                    $subject .= ' (#' . $subjectId . ')';
                }
                ?>
                <tr>
                    <td><?= e($actionTitle) ?></td>
                    <td><?= e($subject) ?></td>
                    <td class="ui-admin-table-cell-date"><?= e(eventsFormatDateTime((string)$row['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            <?= adminRenderTableClose() ?>
        <?php endif; ?>
    <?= adminRenderPanelClose() ?>
</div>
