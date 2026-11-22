<?php

declare(strict_types=1);

use App\Modules\Messages\Services\WelcomeMessageService;

require_once __DIR__ . '/../../includes/init.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$connection = requireDatabaseConnection($pdo ?? null);
$currentUserId = (int) ($_SESSION['_auth_user_id'] ?? 0);
if ($currentUserId <= 0 || !userHasPermission($connection, $currentUserId, 'notifications.manage')) {
    sendForbidden('Gönderen hesaplarını arama yetkiniz yok.');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    sendError('METHOD_NOT_ALLOWED', 'Bu işlem yalnızca GET isteğini destekler.', 405);
}
session_write_close();

try {
    $query = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
    sendSuccess('OK', ['users' => (new WelcomeMessageService())->searchSenders($connection, $query)]);
} catch (Throwable $exception) {
    if (function_exists('appLogException')) {
        appLogException($exception, ['source' => 'notification-senders']);
    }
    sendError('SEARCH_FAILED', 'Kullanıcı araması yapılamadı. Lütfen tekrar deneyin.', 500);
}
