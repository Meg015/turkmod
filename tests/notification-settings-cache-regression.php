<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/autoloader.php';

use App\Core\AppSettings;

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE admin_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
$insert = $pdo->prepare('INSERT INTO admin_settings VALUES (?, ?)');
$insert->execute(['notif_welcome_pm_enabled', '1']);
$insert->execute(['notif_welcome_pm_sender_id', '7']);
$insert->execute(['notif_welcome_pm_body', 'Merhaba {{username}}, aramıza hoş geldin!']);
$defaults = ['old_key' => '0', 'notif_welcome_pm_enabled' => '0', 'notif_welcome_pm_sender_id' => '0', 'notif_welcome_pm_body' => 'Default', 'never_stored' => 'fallback'];
$definitions = array_map(static fn ($default) => ['default' => $default], $defaults);
$instance = AppSettings::instance($pdo);
$complete = new ReflectionMethod(AppSettings::class, 'completeSettings');
$loaded = $complete->invoke($instance, $defaults, ['old_key' => '1', 'unknown_key' => 'ignore'], $definitions);
$failures = [];
foreach (['notif_welcome_pm_enabled' => '1', 'notif_welcome_pm_sender_id' => '7', 'notif_welcome_pm_body' => 'Merhaba {{username}}, aramıza hoş geldin!', 'old_key' => '1', 'never_stored' => 'fallback'] as $key => $value) {
    if (($loaded[$key] ?? null) !== $value) $failures[] = 'Preserve stored value when old cache lacks ' . $key;
}
if (isset($loaded['unknown_key'])) $failures[] = 'Unknown cached keys are excluded';
foreach ($failures as $failure) fwrite(STDERR, "FAIL: {$failure}\n");
echo '6 checks, ' . count($failures) . " failures\n";
exit($failures ? 1 : 0);
