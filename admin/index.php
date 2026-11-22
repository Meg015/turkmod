<?php

declare(strict_types=1);
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/../includes/src/Engine/Logs/Support/helpers.php';
require_once __DIR__ . '/../includes/src/Engine/AdminAudit/Support/helpers.php';

$pageTitle = 'Dashboard';
adminRequirePermission('dashboard.view', 'Dashboard goruntulemek icin gerekli izin hesabiniza tanimlanmamis.');

$stats = ['pending' => null, 'published' => null, 'categories' => null, 'reports' => null, 'comments' => null];
$attention = ['topic_reports' => null, 'user_reports' => null, 'ban_appeals' => null, 'pending_topics' => null];
$recentComments = [];
$recentCommentsLoaded = false;

// Kullanıcı özeti
$userStats = ['total' => null, 'active' => null, 'banned' => null];

if ($pdo) {
    try {
        $stats['pending'] = (int) $pdo->query("SELECT COUNT(*) FROM topics WHERE status = 'draft' AND deleted_at IS NULL")->fetchColumn();
        $attention['pending_topics'] = $stats['pending'];
        $stats['published'] = (int) $pdo->query("SELECT COUNT(*) FROM topics WHERE status IN ('published', 'approved') AND deleted_at IS NULL")->fetchColumn();
        $stats['categories'] = (int) $pdo->query("SELECT COUNT(*) FROM categories WHERE status = 'active'")->fetchColumn();
        $stats['comments'] = (int) $pdo->query("SELECT COUNT(*) FROM comments WHERE deleted_at IS NULL")->fetchColumn();
        try {
            $attention['topic_reports'] = (int) $pdo->query("SELECT COUNT(*) FROM topic_reports WHERE status IN ('open','reviewing')")->fetchColumn();
        } catch (Throwable $e) {
            error_log('Dashboard topic report count error: ' . $e->getMessage());
        }
        try {
            $attention['user_reports'] = function_exists('getOpenUserReportCount')
                ? getOpenUserReportCount($pdo)
                : (int) $pdo->query("SELECT COUNT(*) FROM user_reports WHERE status IN ('open','reviewing')")->fetchColumn();
        } catch (Throwable $e) {
            error_log('Dashboard user report count error: ' . $e->getMessage());
        }
        try {
            $appealStats = usersGetBanAppealStats($pdo);
            $attention['ban_appeals'] = (int) ($appealStats['open'] ?? 0) + (int) ($appealStats['reviewing'] ?? 0);
        } catch (Throwable $e) {
            error_log('Dashboard ban appeal count error: ' . $e->getMessage());
        }
        if ($attention['topic_reports'] !== null && $attention['user_reports'] !== null) {
            $stats['reports'] = $attention['topic_reports'] + $attention['user_reports'];
        }
    } catch (Throwable $e) {
        error_log('Admin dashboard stats error: ' . $e->getMessage());
    }

    try {
        $recentCommentsStmt = $pdo->query(
            "SELECT c.id, c.body, c.status, c.created_at, c.topic_id,
                    u.username AS author_name, u.avatar AS author_avatar,
                    t.title AS topic_title, t.slug AS topic_slug
             FROM comments c
             LEFT JOIN users u ON c.user_id = u.id
             LEFT JOIN topics t ON c.topic_id = t.id
             WHERE c.deleted_at IS NULL
             ORDER BY c.created_at DESC, c.id DESC
             LIMIT 6"
        );
        $recentComments = $recentCommentsStmt ? ($recentCommentsStmt->fetchAll() ?: []) : [];
        $recentCommentsLoaded = $recentCommentsStmt !== false;
    } catch (Throwable $e) {
        error_log('Dashboard recent comments error: ' . $e->getMessage());
    }

    try {
        $userStats['total']  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL")->fetchColumn();
        $userStats['active'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'active' AND COALESCE(is_banned, 0) = 0")->fetchColumn();
        $userStats['banned'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE is_banned = 1")->fetchColumn();

    } catch (Throwable $e) {
        error_log('Dashboard user stats error: ' . $e->getMessage());
    }
}

$successMsg = get_flash('success');

function dashboardActivityIcon(string $action): array
{
    if ($action === 'topic_viewed') {
        return ['info', 'bi-eye'];
    }
    if (str_contains($action, 'created') || str_contains($action, 'published')) {
        return ['success', 'bi-check-circle'];
    }
    if (str_contains($action, 'updated') || str_contains($action, 'settings')) {
        return ['info', 'bi-pencil'];
    }
    if (str_contains($action, 'deleted') || str_contains($action, 'rejected')) {
        return ['danger', 'bi-trash'];
    }
    return ['warning', 'bi-activity'];
}

require_once __DIR__ . '/header.php';
?>

<?php $formatDashboardCount = static fn (?int $value): string => $value === null ? '—' : number_format($value, 0, ',', '.'); ?>
<div class="dashboard-page">
<?= adminRenderPageHero('bi-speedometer2', 'Yönetim paneli', $pageTitle, 'İçerikleri, kullanıcıları ve bekleyen işleri tek ekrandan takip edin.') ?>

<?= adminRenderStatCards([
    ['href' => $baseUri . '/admin/topics.php?status=published', 'tone' => 'success', 'icon' => 'bi-check-circle-fill', 'label' => 'Yayındaki Konular', 'value' => $formatDashboardCount($stats['published']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Canlı', 'change_icon' => 'bi-arrow-up', 'change_class' => 'positive'],
    ['href' => $baseUri . '/admin/topics.php?status=draft', 'tone' => 'warning', 'icon' => 'bi-clock-history', 'label' => 'Taslak Konular', 'value' => $formatDashboardCount($stats['pending']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Taslak', 'change_icon' => 'bi-dash', 'change_class' => 'neutral'],
    ['href' => $baseUri . '/admin/categories.php', 'tone' => 'info', 'icon' => 'bi-diagram-3-fill', 'label' => 'Kategoriler', 'value' => $formatDashboardCount($stats['categories']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Aktif', 'change_icon' => 'bi-arrow-up', 'change_class' => 'positive'],
    ['href' => $baseUri . '/admin/complaints-reports.php?tab=topics&status=active', 'tone' => 'danger', 'icon' => 'bi-exclamation-triangle-fill', 'label' => 'Raporlar', 'value' => $formatDashboardCount($stats['reports']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Açık / incelenen', 'change_icon' => $stats['reports'] > 0 ? 'bi-arrow-up' : 'bi-dash', 'change_class' => $stats['reports'] > 0 ? 'negative' : 'neutral'],
], ['class' => 'dashboard-topic-summary', 'aria_label' => 'Dashboard konu özeti']) ?>


<!-- Kullanıcı İstatistikleri -->
<?= adminRenderStatCards([
    ['href' => $baseUri . '/admin/users.php', 'tone' => 'info', 'icon' => 'bi-people-fill', 'label' => 'Toplam Üye', 'value' => $formatDashboardCount($userStats['total']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Kayıtlı', 'change_icon' => 'bi-person', 'change_class' => 'neutral'],
    ['href' => $baseUri . '/admin/users.php?tab=users&status=active', 'tone' => 'success', 'icon' => 'bi-person-check-fill', 'label' => 'Aktif Üye', 'value' => $formatDashboardCount($userStats['active']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Aktif', 'change_icon' => 'bi-check-circle', 'change_class' => 'positive'],
    ['href' => $baseUri . '/admin/users.php?tab=moderation&moderation=banned', 'tone' => 'danger', 'icon' => 'bi-person-slash', 'label' => 'Banlı Üye', 'value' => $formatDashboardCount($userStats['banned']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Banlı', 'change_icon' => 'bi-slash-circle', 'change_class' => $userStats['banned'] > 0 ? 'negative' : 'neutral'],
    ['href' => $baseUri . '/admin/comments-manager.php', 'tone' => 'warning', 'icon' => 'bi-chat-square-text-fill', 'label' => 'Toplam Yorum', 'value' => $formatDashboardCount($stats['comments']), 'class' => 'ui-admin-link-plain', 'change_label' => 'Yorumlar', 'change_icon' => 'bi-chat-dots', 'change_class' => 'neutral'],
], [
    'base_class' => 'ui-admin-stat-grid ui-admin-stat-grid-compact ui-grid admin-ui-stat-grid',
    'class' => 'dashboard-user-summary',
    'aria_label' => 'Dashboard kullanıcı özeti',
]) ?>

<!-- Dikkat Bekleyenler: tüm moderasyon kuyruklarının tek birleşik özeti -->
<?php
$attentionQueues = [
    ['key' => 'topic_reports',  'label' => 'Konu Raporları',       'desc' => 'açık/incelenen rapor', 'icon' => 'bi-flag',                'href' => $baseUri . '/admin/complaints-reports.php?tab=topics&status=active'],
    ['key' => 'user_reports',   'label' => 'Kullanıcı Şikayetleri', 'desc' => 'açık/incelenen şikayet','icon' => 'bi-person-exclamation',  'href' => $baseUri . '/admin/complaints-reports.php?tab=users&status=active'],
    ['key' => 'ban_appeals',    'label' => 'Ban İtirazları',        'desc' => 'bekleyen itiraz',      'icon' => 'bi-megaphone',           'href' => $baseUri . '/admin/users.php?tab=appeals'],
    ['key' => 'pending_topics', 'label' => 'Taslak Konular',        'desc' => 'taslakta',             'icon' => 'bi-files',               'href' => $baseUri . '/admin/topics.php?status=draft'],
];
$attentionTotal = array_sum($attention);
$attentionIncomplete = in_array(null, $attention, true);
?>
<?= adminRenderPanelOpen([
    'tag' => 'div',
    'class' => 'ui-admin-attention-card ui-card',
    'icon' => $attentionTotal > 0 ? 'bi-bell-fill' : 'bi-bell',
    'title' => 'Dikkat Bekleyenler',
    'actions_html' => $attentionTotal > 0 ? '<span class="ui-admin-attention-badge">' . number_format($attentionTotal, 0, ',', '.') . '</span>' : '',
    'body_class' => 'ui-admin-card-flush',
]) ?>
        <?php if ($attentionIncomplete): ?>
            <div class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">Bazı kuyruklar yüklenemedi</span>
                    <span class="quick-action-desc">Gösterilen sayaçlar eksik olabilir.</span>
                </div>
            </div>
        <?php elseif ($attentionTotal === 0): ?>
            <div class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-check2-circle"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">Her şey yolunda</span>
                    <span class="quick-action-desc">Bekleyen moderasyon işi yok.</span>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($attentionTotal > 0): ?>
            <?php foreach ($attentionQueues as $q): $n = (int) ($attention[$q['key']] ?? 0); ?>
                <?php if ($n > 0): ?>
                    <a href="<?= htmlspecialchars($q['href']) ?>" class="quick-action-item">
                        <div class="quick-action-icon"><i class="bi <?= $q['icon'] ?>"></i></div>
                        <div class="quick-action-content">
                            <span class="quick-action-title"><?= htmlspecialchars($q['label']) ?></span>
                            <span class="quick-action-desc"><?= $n ?> <?= htmlspecialchars($q['desc']) ?></span>
                        </div>
                        <span class="ui-admin-attention-count"><?= $n ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
<?= adminRenderPanelClose('div') ?>

<!-- Hızlı İşlemler + Son Aktiviteler -->
<div class="dashboard-grid ui-grid">
    <?= adminRenderPanelOpen([
        'tag' => 'div',
        'icon' => 'bi-compass',
        'title' => 'Operasyon Merkezi',
        'body_class' => 'ui-admin-card-flush',
    ]) ?>
            <a href="<?= $baseUri ?>/admin/system-health.php" class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-clipboard2-pulse"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">Sistem Sağlığı</span>
                    <span class="quick-action-desc">Cron, kuyruk, log ve içerik sinyalleri</span>
                </div>
                <i class="bi bi-chevron-right"></i>
            </a>
            <a href="<?= $baseUri ?>/admin/complaints-reports.php" class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-shield-exclamation"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">Şikayetler &amp; Raporlar</span>
                    <span class="quick-action-desc">Konu raporları ve kullanıcı şikayetleri</span>
                </div>
                <i class="bi bi-chevron-right"></i>
            </a>
            <a href="<?= $baseUri ?>/admin/system-health.php?tab=queues" class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-envelope-paper"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">E-posta Kuyruğu</span>
                    <span class="quick-action-desc">Kanal durumu ve kuyruk özeti</span>
                </div>
                <i class="bi bi-chevron-right"></i>
            </a>
            <a href="<?= $baseUri ?>/admin/rate-limits.php?status=expired" class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-speedometer"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">Rate Limit Temizliği</span>
                    <span class="quick-action-desc">Süresi dolmuş ve aktif kilit kayıtları</span>
                </div>
                <i class="bi bi-chevron-right"></i>
            </a>
            <a href="<?= $baseUri ?>/admin/queue.php" class="quick-action-item">
                <div class="quick-action-icon"><i class="bi bi-inbox-fill"></i></div>
                <div class="quick-action-content">
                    <span class="quick-action-title">Bekleyen İşler</span>
                    <span class="quick-action-desc">Toplu moderasyon ve inceleme kuyruğu</span>
                </div>
                <i class="bi bi-chevron-right"></i>
            </a>
    <?= adminRenderPanelClose('div') ?>

    <?= adminRenderPanelOpen([
        'tag' => 'div',
        'icon' => 'bi-chat-left-text',
        'title' => 'Son Yorumlar',
        'body_class' => 'ui-admin-card-flush',
        'actions_html' => '<a href="' . htmlspecialchars($baseUri . '/admin/comments-manager.php') . '" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-ghost"><span>Tümünü Gör</span> <i class="bi bi-arrow-right" aria-hidden="true"></i></a>',
    ]) ?>
            <?php if (!$recentCommentsLoaded): ?>
                <?= adminRenderEmptyState(['size' => 'compact', 'icon' => 'bi-exclamation-circle', 'title' => 'Yorumlar yüklenemedi', 'description' => 'Son yorumlar şu anda gösterilemiyor.']) ?>
            <?php elseif (empty($recentComments)): ?>
                <?= adminRenderEmptyState(['size' => 'compact', 'icon' => 'bi-chat-dots', 'title' => 'Henüz yorum yok', 'description' => 'Kullanıcıların yaptığı son yorumlar burada görünür.']) ?>
            <?php else: ?>
                <?php foreach ($recentComments as $comment): ?>
                    <?php
                    $cAuthor = $comment['author_name'] ?? 'Misafir';
                    $rawTitle = (string)($comment['topic_title'] ?? ('Konu #' . (int)($comment['topic_id'] ?? 0)));
                    $cTopicTitle = mb_substr($rawTitle, 0, 45, 'UTF-8');
                    if (mb_strlen($rawTitle, 'UTF-8') > 45) {
                        $cTopicTitle .= '...';
                    }
                    $rawBody = trim(strip_tags((string)($comment['body'] ?? '')));
                    $cBody = mb_substr($rawBody, 0, 110, 'UTF-8');
                    if (mb_strlen($rawBody, 'UTF-8') > 110) {
                        $cBody .= '...';
                    }
                    $cStatus = (string)($comment['status'] ?? 'approved');
                    $statusTone = match($cStatus) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'info',
                    };
                    $statusIcon = match($cStatus) {
                        'approved' => 'bi-check-circle',
                        'pending' => 'bi-clock-history',
                        'rejected' => 'bi-x-circle',
                        default => 'bi-chat-left-text',
                    };
                    ?>
                    <a href="<?= $baseUri ?>/admin/comments-manager.php?id=<?= (int)$comment['id'] ?>" class="activity-item" style="text-decoration:none; color:inherit; display:flex; align-items:flex-start; gap:12px; min-width:0; max-width:100%; box-sizing:border-box; overflow:hidden; padding: 10px 12px;">
                        <div class="activity-icon <?= $statusTone ?>" style="flex-shrink:0; margin-top:2px;"><i class="bi <?= $statusIcon ?>"></i></div>
                        <div class="activity-content" style="flex:1 1 0%; min-width:0; overflow:hidden;">
                            <div class="activity-title" style="display:flex; justify-content:space-between; align-items:center; gap:8px; min-width:0; margin-bottom:3px;">
                                <strong style="font-weight:700; color:var(--ui-admin-text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; min-width:0; font-size:0.88rem;"><?= htmlspecialchars($cAuthor) ?></strong>
                                <span class="activity-time" style="margin:0; font-size:0.75rem; color:var(--ui-admin-text-secondary); flex-shrink:0; white-space:nowrap;"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$comment['created_at']))) ?></span>
                            </div>
                            <div class="activity-body-text" style="font-size:0.84rem; color:var(--ui-admin-text); line-height:1.4; word-break:break-word; overflow-wrap:anywhere; margin-bottom:4px; font-weight:500;">
                                "<?= htmlspecialchars($cBody) ?>"
                            </div>
                            <div class="activity-topic-hint" style="font-size:0.75rem; color:var(--ui-admin-primary); font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:flex; align-items:center; gap:4px;">
                                <i class="bi bi-file-text" style="font-size:0.75rem;"></i>
                                <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= htmlspecialchars($cTopicTitle) ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
    <?= adminRenderPanelClose('div') ?>
</div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>

