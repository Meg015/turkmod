<?php
$activeEventsTab = $activeEventsTab ?? 'overview';
$baseEventsUrl = htmlspecialchars(eventsPublicUrl());

$tabbarUserId = (int)($_SESSION['_auth_user_id'] ?? 0);
$tabbarClaimableTasksCount = 0;
$tabbarPendingRewardsCount = 0;

if ($tabbarUserId > 0 && isset($pdo) && $pdo instanceof PDO) {
    if (eventsFeatureGate($config, 'tasks')['enabled']) {
        try {
            $tabbarTasks = $taskData ?? eventsGetUserTasks($pdo, $tabbarUserId);
            foreach (($tabbarTasks['groups'] ?? []) as $tasks) {
                foreach ($tasks as $task) {
                    if (!empty($task['is_completed']) && empty($task['is_claimed'])) {
                        $tabbarClaimableTasksCount++;
                    }
                }
            }
        } catch (Throwable $e) { error_log('[silent-catch] ' . $e->getMessage()); }
    }

    if (eventsFeatureGate($config, 'rewards')['enabled']) {
        try {
            $tabbarPendingRewardsCount = (int)($pendingRewardCount ?? $overview['pending_rewards'] ?? eventsPendingRewardCount($pdo, $tabbarUserId));
        } catch (Throwable $e) { error_log('[silent-catch] ' . $e->getMessage()); }
    }
}
?>
<div class="ui-events-nav-container">
    <nav class="ui-events-tabbar ui-events-primary-nav" aria-label="Etkinlik bölümleri">
        <a class="ui-events-tab-button <?= $activeEventsTab === 'overview' ? 'is-active' : '' ?>" href="<?= $baseEventsUrl ?>" <?= $activeEventsTab === 'overview' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-grid-1x2"></i><span>Genel Bakış</span>
        </a>
        <a class="ui-events-tab-button <?= $activeEventsTab === 'wheel' ? 'is-active' : '' ?>" href="<?= htmlspecialchars(eventsPublicUrl('wheel')) ?>" <?= $activeEventsTab === 'wheel' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-arrow-clockwise"></i><span>Şans Çarkı</span>
        </a>
        <a class="ui-events-tab-button <?= $activeEventsTab === 'raffle' ? 'is-active' : '' ?>" href="<?= htmlspecialchars(eventsPublicUrl('raffle')) ?>" <?= $activeEventsTab === 'raffle' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-ticket-perforated"></i><span>Çekiliş</span>
        </a>
        <a class="ui-events-tab-button <?= $activeEventsTab === 'tasks' ? 'is-active' : '' ?>" href="<?= htmlspecialchars(eventsPublicUrl('tasks')) ?>" <?= $activeEventsTab === 'tasks' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-check2-square"></i><span>Görevler</span>
            <?php if ($tabbarClaimableTasksCount > 0): ?>
                <span class="ui-events-badge-dot bg-success" title="<?= $tabbarClaimableTasksCount ?> Görev Ödülü Alınabilir"><?= $tabbarClaimableTasksCount ?></span>
            <?php endif; ?>
        </a>
        <a class="ui-events-tab-button <?= $activeEventsTab === 'points' ? 'is-active' : '' ?>" href="<?= $baseEventsUrl ?>?tab=points" <?= $activeEventsTab === 'points' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-stars"></i><span>Puan</span>
        </a>
        <a class="ui-events-tab-button <?= $activeEventsTab === 'rewards' ? 'is-active' : '' ?>" href="<?= htmlspecialchars(eventsPublicUrl('rewards')) ?>" <?= $activeEventsTab === 'rewards' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-gift"></i><span>Ödüller</span>
            <?php if ($tabbarPendingRewardsCount > 0): ?>
                <span class="ui-events-badge-dot bg-danger" data-ui-events-pending-rewards title="<?= $tabbarPendingRewardsCount ?> Bekleyen Ödül"><?= $tabbarPendingRewardsCount ?></span>
            <?php endif; ?>
        </a>
    </nav>
</div>
