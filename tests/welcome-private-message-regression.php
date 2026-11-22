<?php

declare(strict_types=1);

namespace App\Core\Realtime {
    // Keep the real database/message flow; replace only the external WebSocket transport.
    final class WebSocketBroadcaster
    {
        public static function publish(array|int $userIds, array $payload): bool { return true; }
    }
}

namespace {

require_once dirname(__DIR__) . '/includes/autoloader.php';

use App\Modules\Messages\Database\migrations\Support\MessageSchemaInstaller;
use App\Modules\Messages\Services\MessageService;
use App\Modules\Messages\Services\WelcomeMessageService;

$failures = 0;
$checks = 0;
$GLOBALS['welcomeNotificationDispatches'] = 0;
function notificationDispatch(mixed ...$args): bool
{
    $GLOBALS['welcomeNotificationDispatches']++;
    return true;
}
function appLogException(Throwable $exception, array $context): void
{
    $GLOBALS['welcomeMessageErrors'][] = [$exception->getMessage(), $context];
}
function check(bool $condition, string $name): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "FAIL: {$name}\n");
    }
}

if (!class_exists(WelcomeMessageService::class)) {
    check(false, 'Automatic welcome private message service exists');
    exit(1);
}

function fixture(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec("CREATE TABLE users (
        id INTEGER PRIMARY KEY, username TEXT, avatar TEXT DEFAULT '',
        status TEXT DEFAULT 'active', is_banned INTEGER DEFAULT 0, deleted_at TEXT DEFAULT NULL
    )");
    $pdo->exec("INSERT INTO users (id, username, status) VALUES (1, 'Yönetim', 'active'), (2, 'YeniÜye', 'active'), (3, 'OnayBekleyen', 'inactive')");
    (new MessageSchemaInstaller())->ensureSchema($pdo, false);
    return $pdo;
}

function settings(array $overrides = []): array
{
    return array_replace([
        'notif_welcome_pm_enabled' => '1',
        'notif_welcome_pm_sender_id' => '1',
        'notif_welcome_pm_body' => 'Merhaba {{username}}, {{site_name}} ailesine hoş geldin!',
        'site_name' => 'Türk Mod',
    ], $overrides);
}

function rejected(PDO $pdo, array $settings): bool
{
    try {
        WelcomeMessageService::validateSettings($pdo, $settings);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}

$service = new WelcomeMessageService();
if (!method_exists($service, 'searchSenders')) {
    check(false, 'Sender can be searched by username');
    exit(1);
}
$pdo = fixture();
check($service->searchSenders($pdo, 'Yö') === [['id' => 1, 'username' => 'Yönetim']], 'Username search includes the current administrator as a possible sender');
check($service->searchSenders($pdo, '  Yö  ') === [['id' => 1, 'username' => 'Yönetim']], 'Username search trims surrounding whitespace');
check($service->searchSenders($pdo, 'Onay') === [], 'Inactive accounts are not offered as senders');
check($service->searchSenders($pdo, 'Y') === [], 'Wait for two characters before searching');
check($service->searchSenders($pdo, 'missing') === [], 'No match yields an empty list');
$pdo->exec("UPDATE users SET deleted_at = '0000-00-00 00:00:00' WHERE id = 1");
check($service->searchSenders($pdo, 'Yö') === [['id' => 1, 'username' => 'Yönetim']], 'Legacy undeleted timestamps remain searchable');
check($service->searchSenders($pdo, '%%') === [], 'LIKE wildcards are treated as literal text');
$pdo->exec("INSERT INTO users (id, username) VALUES (4, 'literal_name'), (5, 'literalXname')");
check($service->searchSenders($pdo, 'literal_') === [['id' => 4, 'username' => 'literal_name']], 'Underscores in usernames are searched literally');
foreach (['is_banned = 1', "deleted_at = '2026-11-21 10:00:00'"] as $mutation) {
    $searchPdo = fixture();
    $searchPdo->exec('UPDATE users SET ' . $mutation . ' WHERE id = 1');
    check($service->searchSenders($searchPdo, 'Yö') === [], 'Unavailable sender is filtered: ' . $mutation);
}
for ($index = 10; $index < 30; $index++) {
    $pdo->exec("INSERT INTO users (id, username) VALUES ({$index}, 'SearchUser{$index}')");
}
check(count($service->searchSenders($pdo, 'SearchUser')) === 10, 'Search response is bounded');

$pdo = fixture();
check(!$service->send($pdo, 2, []), 'Disabled by default');
check(!$service->send($pdo, 2, settings(['notif_welcome_pm_enabled' => '0'])), 'Explicitly disabled');
check((int) $pdo->query('SELECT COUNT(*) FROM message_messages')->fetchColumn() === 0, 'Disabled feature creates no messages');
check($service->send($pdo, 2, settings(['notif_center_enabled' => '0', 'notif_welcome_enabled' => '0'])), 'Private message works independently of bell notifications');
$row = $pdo->query('SELECT * FROM message_messages')->fetch(PDO::FETCH_ASSOC);
check($row && (int) $row['sender_user_id'] === 1, 'Configured sender owns the message');
check($row && $row['body'] === 'Merhaba YeniÜye, Türk Mod ailesine hoş geldin!', 'Personalized Turkish template');
check((new MessageService())->unreadCount($pdo, 2) === 1, 'Recipient sees an unread private message');
check((new MessageService())->unreadCount($pdo, 1) === 0, 'Sender has no unread welcome message');
check(!$service->send($pdo, 2, settings()), 'Repeated registration hook does not send twice');
check((int) $pdo->query('SELECT COUNT(*) FROM message_messages')->fetchColumn() === 1, 'Exactly one message after repeated call');
check($GLOBALS['welcomeNotificationDispatches'] === 0, 'Welcome private message does not trigger extra bell or email dispatch');
$reply = (new MessageService())->sendMessage($pdo, 2, 1, 'Teşekkürler!', '', false);
check($reply['success'], 'New member can reply to the welcome sender');
check((int) $pdo->query('SELECT COUNT(*) FROM message_threads')->fetchColumn() === 1, 'Reply uses the welcome conversation');
check(!$service->send($pdo, 1, settings()), 'Does not send to self');
check(!$service->send($pdo, 0, settings()), 'Does not send to invalid recipient');

$pdo = fixture();
check(!(new MessageService())->sendMessage($pdo, 1, 3, 'Normal mesaj', '', false)['success'], 'Ordinary messages still reject inactive recipients');
check($service->send($pdo, 3, settings()), 'Welcome is stored for a member awaiting approval');
check((new MessageService())->unreadCount($pdo, 3) === 1, 'Pending member has unread welcome after approval');

foreach (['is_banned = 1', "deleted_at = '2026-11-21 10:00:00'", "status = 'inactive'"] as $mutation) {
    $pdo = fixture();
    $pdo->exec('UPDATE users SET ' . $mutation . ' WHERE id = 1');
    check(rejected($pdo, settings()), 'Reject unavailable sender: ' . $mutation);
    check(!$service->send($pdo, 2, settings()), 'Unavailable sender does not interrupt registration: ' . $mutation);
    check((int) $pdo->query('SELECT COUNT(*) FROM message_messages')->fetchColumn() === 0, 'Unavailable sender creates no messages');
}

$pdo = fixture();
foreach ([['notif_welcome_pm_sender_id' => '0'], ['notif_welcome_pm_sender_id' => '999'], ['notif_welcome_pm_body' => '  '], ['notif_welcome_pm_body' => str_repeat('ü', 4001)]] as $invalid) {
    check(rejected($pdo, settings($invalid)), 'Reject invalid enabled settings: ' . implode(',', array_keys($invalid)));
    check(!$service->send($pdo, 2, settings($invalid)), 'Invalid settings do not interrupt registration');
}
check(!rejected($pdo, settings(['notif_welcome_pm_enabled' => '0', 'notif_welcome_pm_sender_id' => '0', 'notif_welcome_pm_body' => ''])), 'Incomplete disabled configuration can be saved');
check(!$service->send($pdo, 2, settings(['notif_welcome_pm_body' => str_repeat('{{username}}', 1000)])), 'Expanded template is limited to 4000 characters');
check($service->send($pdo, 2, settings(['notif_welcome_pm_body' => str_repeat('ü', 4000)])), '4000 Unicode characters are accepted');

foreach (['is_banned = 1', "deleted_at = '2026-11-21 10:00:00'", "status = 'suspended'"] as $mutation) {
    $pdo = fixture();
    $pdo->exec('UPDATE users SET ' . $mutation . ' WHERE id = 2');
    check(!$service->send($pdo, 2, settings()), 'Welcome rejects unavailable recipient: ' . $mutation);
}

$pdo = fixture();
$pdo->exec('DROP TABLE message_messages');
check(!$service->send($pdo, 2, settings()), 'Missing message schema does not interrupt registration');
check(!empty($GLOBALS['welcomeMessageErrors']), 'Failed automatic sends are logged');

$registry = require dirname(__DIR__) . '/includes/src/Modules/Notifications/module.php';
foreach (['notif_welcome_pm_enabled', 'notif_welcome_pm_sender_id', 'notif_welcome_pm_body'] as $key) {
    check(isset($registry['config'][$key]), 'Setting registered: ' . $key);
}

fwrite(STDOUT, "{$checks} checks, {$failures} failures\n");
exit($failures === 0 ? 0 : 1);
}
