<?php

declare(strict_types=1);

use App\Modules\Notifications\Services\BulkEmailWorkerService;

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../admin/helpers.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $secretKey = function_exists('adminSettingValue') ? adminSettingValue($pdo, 'cron_secret_key', '') : '';
    $providedSecret = $_GET['secret'] ?? '';
    if ($secretKey === '' || !is_string($providedSecret) || !hash_equals((string) $secretKey, $providedSecret)) {
        http_response_code(403);
        exit('Forbidden: Invalid or missing cron secret key.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$options = $isCli ? getopt('', ['limit::', 'dry-run', 'help']) : [];
if (isset($options['help'])) {
    echo "Bulk Email Campaign Worker\n";
    echo "Usage: php cron/send-bulk-email-campaigns.php [--limit=100] [--dry-run]\n";
    exit(0);
}
$writeError = static function (string $message) use ($isCli): void {
    if ($isCli) {
        fwrite(STDERR, $message . "\n");
        return;
    }
    http_response_code(500);
    echo $message . "\n";
};

if (!($pdo instanceof PDO)) {
    $writeError('Database connection is not available.');
    exit(1);
}

$dryRun = $isCli ? isset($options['dry-run']) : isset($_GET['dry-run']);
$settings = function_exists('getAdminSettings') ? (array) getAdminSettings($pdo) : [];
$enabled = in_array(strtolower(trim((string) ($settings['notif_bulk_email_enabled'] ?? '1'))), ['1', 'true', 'yes', 'on'], true);
if (!$enabled) {
    if (!$dryRun) {
        recordCronRun($pdo, 'bulk_email_campaigns', 'skipped', ['reason' => 'bulk_email_disabled']);
    }
    echo "Bulk email campaign worker is disabled.\n";
    exit(0);
}

$configuredLimit = max(1, min(200, (int) ($settings['notif_bulk_email_batch_size'] ?? 100)));
$configuredAttempts = max(1, min(10, (int) ($settings['notif_bulk_email_max_attempts'] ?? 3)));
$requestedLimit = $isCli ? ($options['limit'] ?? $configuredLimit) : ($_GET['limit'] ?? $configuredLimit);
$limit = max(1, min($configuredLimit, is_scalar($requestedLimit) ? (int) $requestedLimit : $configuredLimit));

try {
    $result = (new BulkEmailWorkerService())->process($pdo, $limit, $configuredAttempts, $dryRun, timeBudgetSeconds: $isCli ? 50 : 15);
    if (!$dryRun && !$result['locked']) {
        $status = $result['errors'] !== [] ? 'warning' : 'success';
        recordCronRun($pdo, 'bulk_email_campaigns', $status, ['limit' => $limit, 'result' => $result]);
    }
    echo "Bulk email campaign worker\n";
    echo 'Mode: ' . ($dryRun ? 'DRY RUN' : 'LIVE') . "\n";
    echo "Campaign: {$result['campaign_id']}\n";
    echo "Prepared: {$result['prepared']}\n";
    echo "Selected: {$result['selected']}\n";
    echo "Sent: {$result['sent']}\n";
    echo "Requeued: {$result['requeued']}\n";
    echo "Failed: {$result['failed']}\n";
    echo "Unconfirmed: {$result['unconfirmed']}\n";
    echo 'Worker locked: ' . ($result['locked'] ? 'yes' : 'no') . "\n";
    foreach ($result['errors'] as $error) {
        echo 'Error: ' . $error . "\n";
    }
    exit($result['errors'] !== [] ? 1 : 0);
} catch (Throwable $e) {
    if (function_exists('appLogException')) {
        appLogException($e, ['source' => 'cron/send-bulk-email-campaigns.php']);
    }
    if (!$dryRun) {
        recordCronRun($pdo, 'bulk_email_campaigns', 'error', ['error' => $e->getMessage()]);
    }
    $writeError('Bulk email worker failed: ' . $e->getMessage());
    exit(1);
}
