<?php

declare(strict_types=1);

require_once __DIR__ . '/_shared.php';

global $pdo, $baseUri;

function eventsAuditLogRedirectUrl(): string
{
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $path = (string) parse_url($requestUri, PHP_URL_PATH);
    if ($path === '' || str_starts_with($path, '//')) {
        $path = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/events-audit-log.php');
    }

    $query = [];
    $rawQuery = (string) parse_url($requestUri, PHP_URL_QUERY);
    if ($rawQuery !== '') {
        parse_str($rawQuery, $query);
    }
    unset($query['p']);

    return $path . ($query !== [] ? '?' . http_build_query($query) : '');
}

$ready = eventsTablesReady($pdo ?? null);
if ($ready) {
    eventsEnsureAuditLogTable($pdo ?? null);
}
$auditReady = $ready && eventsTableExists($pdo ?? null, 'events_audit_log');
$rows = [];
$subjectNames = [];
$loadFailed = false;
$totalRows = 0;
$perPage = function_exists('adminPaginationPerPage') ? adminPaginationPerPage() : 10;
$currentPage = max(1, (int)($_GET['p'] ?? 1));
$actions = ['all' => 'Tüm İşlemler', 'creates' => 'Oluşturma ve Katılım', 'updates' => 'Güncelleme ve Etkinleştirme', 'deletes' => 'Silme, İptal ve Pasifleştirme', 'errors' => 'Hatalar'];
$dates = ['all' => 'Tüm Zamanlar', '24h' => 'Son 24 Saat', '7d' => 'Son 7 Gün', '30d' => 'Son 30 Gün'];
$filterAction = is_scalar($_GET['action'] ?? null) ? (string)$_GET['action'] : 'all';
$filterDate = is_scalar($_GET['date'] ?? null) ? (string)$_GET['date'] : 'all';
$filterAction = isset($actions[$filterAction]) ? $filterAction : 'all';
$filterDate = isset($dates[$filterDate]) ? $filterDate : 'all';
$hasFilters = $filterAction !== 'all' || $filterDate !== 'all';

if ($auditReady) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['_events_action'] ?? '') === 'clear_logs') {
        adminRunLogCleanup($pdo, [
            'action_type' => 'events_audit_logs_cleared',
            'scope' => 'all',
            'allowed_scopes' => ['all'],
            'permission' => 'events.manage',
            'permission_message' => 'Etkinlik işlem kayıtlarını temizlemek için gerekli izin hesabınıza tanımlanmamış.',
            'redirect_url' => eventsAuditLogRedirectUrl(),
            'ready' => $auditReady,
            'ready_message' => 'Etkinlik işlem kayıtları hazır olmadığı için temizleme yapılamadı.',
            'source' => 'admin_events_audit_log',
            'activity_subject' => 'events',
            'delete' => static function (PDO $pdo): int {
                $count = (int) $pdo->query('SELECT COUNT(*) FROM events_audit_log')->fetchColumn();
                $pdo->exec('DELETE FROM events_audit_log');
                return $count;
            },
            'after' => static function (PDO $pdo): void {
                eventsAuditLog($pdo, 'audit_log_clear', 'events_audit_log', null, ['source' => 'admin_events_audit_log']);
            },
            'success_message' => 'Eski kayıtlar temizlendi.',
            'error_prefix' => 'Etkinlik işlem kayıtları temizlenemedi: ',
        ]);
    }

    try {
        $whereSql = "1=1";
        $whereParams = [];

        if ($filterAction !== 'all') {
            if ($filterAction === 'errors') {
                $whereSql .= " AND (l.action LIKE '%fail%' OR l.action LIKE '%error%')";
            } elseif ($filterAction === 'deletes') {
                $whereSql .= " AND (l.action LIKE '%delete%' OR l.action LIKE '%remove%' OR l.action LIKE '%cancel%' OR l.action LIKE '%deactivate%')";
            } elseif ($filterAction === 'creates') {
                $whereSql .= " AND (l.action LIKE '%create%' OR l.action LIKE '%add%' OR l.action LIKE '%join%' OR l.action LIKE '%claim%' OR l.action LIKE '%spin%' OR l.action LIKE '%entry%')";
            } elseif ($filterAction === 'updates') {
                $whereSql .= " AND (l.action LIKE '%update%' OR l.action LIKE '%edit%' OR l.action LIKE '%config%' OR l.action LIKE '%activate%' OR l.action LIKE '%save%') AND l.action NOT LIKE '%deactivate%'";
            }
        }

        if ($filterDate !== 'all') {
            if ($filterDate === '24h') {
                $whereSql .= " AND l.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            } elseif ($filterDate === '7d') {
                $whereSql .= " AND l.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            } elseif ($filterDate === '30d') {
                $whereSql .= " AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            }
        }

        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM events_audit_log l WHERE $whereSql");
        $stmtTotal->execute($whereParams);
        $totalRows = (int)$stmtTotal->fetchColumn();

        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $stmtRows = $pdo->prepare("SELECT l.*, u.username AS user_name FROM events_audit_log l LEFT JOIN users u ON u.id = l.user_id WHERE $whereSql ORDER BY l.id DESC LIMIT $perPage OFFSET $offset");
        $stmtRows->execute($whereParams);
        $rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $lookups = [];
        foreach ($rows as $row) {
            $st = $row['subject_type'];
            $sid = $row['subject_id'];
            if ($st && $sid) {
                $lookups[$st][$sid] = true;
            }
        }

        foreach ($lookups as $st => $idsArr) {
            $ids = array_keys($idsArr);
            $idList = implode(',', array_map('intval', $ids));
            if (!$idList) continue;

            try {
                if ($st === 'events_raffles' || $st === 'raffle') {
                    $q = $pdo->query("SELECT id, name FROM events_raffles WHERE id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                } elseif ($st === 'events_tasks' || $st === 'task') {
                    $q = $pdo->query("SELECT id, title FROM events_tasks WHERE id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                } elseif ($st === 'activity_rule') {
                    $q = $pdo->query("SELECT id, activity_type FROM events_activity_rules WHERE id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                } elseif ($st === 'events_wheel_rewards' || $st === 'wheel_reward') {
                    $q = $pdo->query("SELECT id, name FROM events_wheel_rewards WHERE id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                } elseif ($st === 'events_pools' || $st === 'pool_item') {
                    $q = $pdo->query("SELECT id, name FROM events_prize_pool_items WHERE id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                } elseif ($st === 'user' || $st === 'users') {
                    $q = $pdo->query("SELECT id, username FROM users WHERE id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                } elseif ($st === 'user_reward') {
                    $q = $pdo->query("SELECT ur.id, CONCAT_WS(' · ', ur.reward_name, u.username) FROM events_user_rewards ur LEFT JOIN users u ON u.id = ur.user_id WHERE ur.id IN ($idList)")->fetchAll(PDO::FETCH_KEY_PAIR);
                    foreach ($q as $id => $val) $subjectNames[$st][$id] = $val;
                }
            } catch (Throwable $e) { error_log('[silent-catch] ' . $e->getMessage()); }
        }
    } catch (Throwable $e) {
        $loadFailed = true;
        eventsErrorLog($pdo, 'Audit admin list failed.', ['error' => $e->getMessage()], 'WARNING');
    }
}

$eventsAdminAssets = eventsAdminAssets();
$canClearLogs = $auditReady && adminCurrentUserCan('events.manage');
$activityLabels = eventsAllowedActivityTypes();
?>
<div class="ui-events-admin-page ui-events-admin-console ui-section" data-ui-events-admin-page="audit-log">
    <?php
    eventsAdminPageHero(
        'Etkinlik İşlem Kayıtları',
        'Çekiliş, çark, görev ve ödül işlemlerinin kim tarafından ve ne zaman yapıldığını inceleyin.',
        'bi-journal-check'
    );
    ?>
    <?php eventsAdminTabs($baseUri ?? ''); ?>
    <?php eventsAdminSetupNotice($ready); ?>
    <div class="admin-card ui-events-admin-panel ui-panel logs-list-card">
        <div class="ui-events-audit-toolbar">
            <form method="get" class="ui-events-audit-filter-form">
                <label class="ui-events-audit-field">
                    <span>İşlem türü</span>
                    <select name="action" class="ui-events-compact-input">
                        <?php foreach ($actions as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $filterAction === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="ui-events-audit-field">
                    <span>Tarih aralığı</span>
                    <select name="date" class="ui-events-compact-input">
                        <?php foreach ($dates as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $filterDate === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="ui-events-audit-actions">
                    <button type="submit" class="ui-admin-btn ui-admin-btn-primary ui-admin-btn-sm">Filtrele</button>
                    <?php if ($canClearLogs): ?>
                        <?= adminRenderLogClearTrigger(['label' => 'Logları Temizle', 'base_class' => 'ui-admin-btn ui-admin-btn-danger-outline ui-admin-btn-sm']) ?>
                    <?php endif; ?>
                    <?php if ($hasFilters): ?>
                        <a href="?" class="ui-admin-btn ui-admin-btn-outline ui-admin-btn-sm">Filtreleri Sıfırla</a>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($auditReady && !$loadFailed): ?>
                <span class="ui-events-audit-count"><?= number_format($totalRows, 0, ',', '.') ?> <?= $hasFilters ? 'eşleşen kayıt' : 'kayıt' ?></span>
            <?php endif; ?>
        </div>
        <div class="card-body ui-events-table-wrap ui-events-admin-table-wrap ui-panel__body ui-table-wrap ui-surface admin-log-table-wrap">
            <?php if (!$auditReady): ?>
                <?php eventsAdminEmptyState('bi-database-x', 'İşlem Kayıtları Hazır Değil', 'Etkinlik modülünün veritabanı kurulumu tamamlandığında kayıtlar burada görünecek.'); ?>
            <?php elseif ($loadFailed): ?>
                <?php eventsAdminEmptyState('bi-exclamation-triangle', 'İşlem Kayıtları Yüklenemedi', 'Sayfayı yenileyerek tekrar deneyin.'); ?>
            <?php elseif ($rows === []): ?>
                <?php eventsAdminEmptyState('bi-journal-x', $hasFilters ? 'Filtreye Uygun Kayıt Bulunamadı' : 'Henüz İşlem Kaydı Yok', $hasFilters ? 'İşlem türünü veya tarih aralığını değiştirin.' : 'Etkinlik işlemleri gerçekleştiğinde burada görünecek.'); ?>
            <?php else: ?>
                <table class="ui-events-table admin-log-table">
                    <thead><tr><th scope="col">İşlem</th><th scope="col">İşlemi Yapan</th><th scope="col">İlgili Kayıt</th><th scope="col">IP Adresi</th><th scope="col">Tarih ve Saat</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $actionRaw = (string)$row['action'];
                        $iconClass = 'info';
                        $icon = 'bi-journal-text';

                        if (str_contains($actionRaw, 'fail') || str_contains($actionRaw, 'error')) {
                            $iconClass = 'danger';
                            $icon = 'bi-exclamation-triangle';
                        } elseif (str_contains($actionRaw, 'update') || str_contains($actionRaw, 'edit') || str_contains($actionRaw, 'settings') || str_contains($actionRaw, 'config')) {
                            $iconClass = 'info';
                            $icon = 'bi-pencil';
                        } elseif (str_contains($actionRaw, 'delete') || str_contains($actionRaw, 'remove') || $actionRaw === 'audit_log_clear') {
                            $iconClass = 'danger';
                            $icon = 'bi-trash';
                        } elseif (str_contains($actionRaw, 'cancel') || str_contains($actionRaw, 'reject') || str_contains($actionRaw, 'deactivate')) {
                            $iconClass = 'danger';
                            $icon = 'bi-x-circle';
                        } elseif (str_contains($actionRaw, 'create') || str_contains($actionRaw, 'add') || str_contains($actionRaw, 'join') || str_contains($actionRaw, 'spin') || str_contains($actionRaw, 'claim')) {
                            $iconClass = 'success';
                            $icon = 'bi-check-circle';
                        }

                        $actionTitle = eventsAdminAuditActionLabel($actionRaw);
                        $subjectType = (string)($row['subject_type'] ?? '');
                        $subjectId = (string)($row['subject_id'] ?? '');

                        $subjectLabel = $subjectType !== '' ? eventsAdminAuditSubjectLabel($subjectType) : '—';
                        $subjectReference = $subjectLabel . ($subjectId !== '' ? ' #' . $subjectId : '');
                        $resolvedName = (string)($subjectNames[$subjectType][$subjectId] ?? '');
                        if ($subjectType === 'activity_rule') {
                            $resolvedName = $activityLabels[$resolvedName] ?? $resolvedName;
                        }
                        $actorId = (int)($row['user_id'] ?? 0);
                        $actor = $row['user_name'] ?? ($actorId > 0 ? 'Kullanıcı #' . $actorId : 'Sistem');

                        $actionDetails = [];
                        if (in_array($actionRaw, ['activity_record', 'activity_record_skipped_points', 'activity_points_reversal', 'activity_rule_update'], true)) {
                            $details = json_decode((string)($row['details'] ?? ''), true);
                            $activity = $details['activity_type'] ?? '';
                            if (is_string($activity) && isset($activityLabels[$activity])) {
                                $actionDetails[] = $activityLabels[$activity];
                            }
                            if (in_array($actionRaw, ['activity_record', 'activity_points_reversal'], true) && is_numeric($details['points'] ?? null)) {
                                $actionDetails[] = sprintf('%+d puan', (int)$details['points']);
                            }
                        }
                        ?>
                        <tr>
                            <td>
                                <span class="ui-admin-badge ui-admin-badge-<?= $iconClass ?> ui-events-admin-badge-inline">
                                    <i class="bi <?= $icon ?>" aria-hidden="true"></i> <?= e($actionTitle) ?>
                                </span>
                                <?php if ($actionDetails !== []): ?>
                                    <span class="ui-events-audit-detail"><?= e(implode(' · ', $actionDetails)) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e((string)$actor) ?></td>
                            <td>
                                <?php if ($resolvedName !== ''): ?>
                                    <strong><?= e($resolvedName) ?></strong>
                                    <span class="ui-events-audit-detail"><?= e($subjectReference) ?></span>
                                <?php else: ?>
                                    <?= e($subjectReference) ?>
                                <?php endif; ?>
                            </td>
                            <td class="ui-events-admin-code-cell"><?= e((string)(($row['ip_address'] ?? '') ?: '—')) ?></td>
                            <td><?= e(eventsFormatDateTime((string)$row['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($totalRows > $perPage): ?>
                    <?php
                    $paginationQuery = $_GET;
                    unset($paginationQuery['p']);
                    $paginationBaseUrl = '?' . (count($paginationQuery) > 0 ? http_build_query($paginationQuery) . '&' : '') . 'p=';
                    echo adminRenderPagination($totalPages, $currentPage, static fn (int $targetPage): string => $paginationBaseUrl . $targetPage, [
                        'wrapper_class' => 'ui-events-audit-pagination',
                        'aria_label' => 'Etkinlik işlem kayıtları sayfaları',
                    ]);
                    ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php if ($canClearLogs): ?>
    <?php adminRenderLogClearModal([
        'form_action' => eventsAuditLogRedirectUrl(),
        'hidden_fields' => [['name' => '_events_action', 'value' => 'clear_logs']],
    ]); ?>
<?php endif; ?>
