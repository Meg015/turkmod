<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/autoloader.php';

use App\Modules\Notifications\Services\NotificationControlService;

$checks = 0;
$failures = 0;
function check(bool $condition, string $name): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "FAIL: {$name}\n");
    }
}

if (!class_exists(NotificationControlService::class)) {
    check(false, 'Notification event/channel control service exists');
    exit(1);
}

/** Build the HTTP checkbox payload; absent supported checkboxes mean off. */
function postedRows(array $rows): array
{
    $posted = [];
    foreach ($rows as $id => $row) {
        $posted[$id] = ['_present' => '1'];
        foreach ($row['channels'] as $channel => $enabled) {
            if ($enabled === true) {
                $posted[$id][$channel] = '1';
            }
        }
    }
    return $posted;
}

function rejected(NotificationControlService $service, array $rows, array $posted): bool
{
    try {
        $service->changes($rows, $posted);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}

$service = new NotificationControlService();
$defaults = $service->catalog([], []);
check($defaults['welcome']['channels'] === ['site' => false, 'email' => true, 'pm' => false], 'Welcome defaults keep site and PM off while email is on');
check($defaults['welcome']['kind'] === 'welcome' && $defaults['welcome']['key'] === 'welcome', 'Welcome content has one editor row');
check(!isset($defaults['account:welcome']), 'Welcome email does not create a duplicate welcome row');
check($defaults['account:verification_request']['channels'] === ['site' => null, 'email' => true, 'pm' => null], 'Account events support email only');
check($defaults['admin_registration']['channels'] === ['site' => true, 'email' => true, 'pm' => null], 'Administrator registration merges the existing site and mail defaults');
check($defaults['admin:registration_suspicious_alert']['channels'] === ['site' => null, 'email' => true, 'pm' => null], 'Suspicious registration supports admin email only');
check($defaults['event:comment_on_topic']['channels'] === ['site' => true, 'email' => false, 'pm' => null], 'Event defaults come from the template catalog');
check($defaults['event:topic_approved']['channels'] === ['site' => true, 'email' => true, 'pm' => null], 'Topic approval email default is preserved');
check($defaults['event:favorite_topic_comment']['channels']['site'] === true, 'Template channels are independent of user preference defaults');
check(!isset($defaults['event:manual_announcement']), 'Manual announcements are not automatic event controls');

$settings = [
    'notif_welcome_enabled' => '0', 'account_email_welcome_enabled' => '0', 'notif_welcome_pm_enabled' => '1',
    'account_email_password_changed_enabled' => '0',
    'notif_admin_registration_enabled' => '0', 'notif_admin_registration_email_enabled' => '1',
    'admin_email_registration_suspicious_alert_enabled' => '0',
    'notif_welcome_title' => 'Özel başlık', 'notif_welcome_pm_body' => 'Özel özel mesaj',
];
$templates = [
    ['template_key' => 'comment_on_topic', 'is_active' => '0', 'in_app_enabled' => '1', 'email_enabled' => '1', 'title_template' => 'Özel başlık', 'message_template' => 'Özel içerik'],
    ['template_key' => 'topic_approved', 'is_active' => '1', 'in_app_enabled' => '0', 'email_enabled' => '1'],
    ['template_key' => 'manual_maintenance', 'is_active' => 1, 'in_app_enabled' => 1, 'email_enabled' => 1],
    ['template_key' => 'custom_notice', 'is_active' => 1, 'in_app_enabled' => 1, 'email_enabled' => 1],
];
$rows = $service->catalog($settings, $templates);
check($rows['welcome']['channels'] === ['site' => false, 'email' => false, 'pm' => true], 'Welcome preserves the three independently selected channels');
check($rows['account:password_changed']['channels']['email'] === false, 'Disabled account email stays disabled');
check($rows['admin_registration']['channels'] === ['site' => false, 'email' => true, 'pm' => null], 'Legacy admin site and email choices migrate independently');
check($rows['admin:registration_suspicious_alert']['channels']['email'] === false, 'Admin email choices are preserved');
check($rows['event:comment_on_topic']['channels'] === ['site' => false, 'email' => false, 'pm' => null], 'Inactive templates do not show stale channel flags as enabled');
check($rows['event:topic_approved']['channels'] === ['site' => false, 'email' => true, 'pm' => null], 'Enabled template preserves its selected email channel');
check(!isset($rows['event:custom_notice'], $rows['event:manual_maintenance']), 'Manual and unrelated templates stay outside the automatic event catalog');
check(array_keys($rows) === array_keys($defaults), 'Configuration and template-list shapes do not change row IDs');
$keyed = $service->catalog([], ['comment_on_topic' => ['is_active' => 1, 'in_app_enabled' => 0, 'email_enabled' => 1]]);
check($keyed['event:comment_on_topic']['channels'] === ['site' => false, 'email' => true, 'pm' => null], 'Keyed template input does not require duplicate template_key');

$newKeys = $service->catalog([
    'notif_admin_registration_enabled' => '1', 'notif_admin_registration_site_enabled' => '0',
    'notif_admin_registration_email_enabled' => '1', 'admin_email_registration_admin_notice_enabled' => '0',
], []);
check($newKeys['admin_registration']['channels'] === ['site' => false, 'email' => false, 'pm' => null], 'Explicit new keys override legacy registration values even when off');
$legacyOff = $service->catalog(['notif_admin_registration_enabled' => '0'], []);
check($legacyOff['admin_registration']['channels'] === ['site' => false, 'email' => false, 'pm' => null], 'Legacy umbrella off supplies both channels when independent keys are absent');
$falsey = $service->catalog(['notif_welcome_enabled' => false, 'account_email_welcome_enabled' => 0, 'notif_welcome_pm_enabled' => 'false'], []);
check($falsey['welcome']['channels'] === ['site' => false, 'email' => false, 'pm' => false], 'Falsey current values do not fall back to enabled defaults');
$truthy = $service->catalog(['notif_welcome_enabled' => ' yes ', 'account_email_welcome_enabled' => 'OFF', 'notif_welcome_pm_enabled' => true], []);
check($truthy['welcome']['channels'] === ['site' => true, 'email' => false, 'pm' => true], 'Saved boolean strings use the existing notification setting convention');

$posted = postedRows($rows);
$changes = $service->changes($rows, $posted);
check(array_keys($changes) === ['settings', 'templates'], 'Change planning has only persistence settings and template flags');
check($changes['settings']['notif_welcome_enabled'] === '0' && $changes['settings']['account_email_welcome_enabled'] === '0' && $changes['settings']['notif_welcome_pm_enabled'] === '1', 'Welcome checkbox values map to their original independent setting keys');
check($changes['settings']['account_email_password_changed_enabled'] === '0', 'Account changes use account email setting keys');
check($changes['settings']['notif_admin_registration_site_enabled'] === '0' && $changes['settings']['admin_email_registration_admin_notice_enabled'] === '1' && $changes['settings']['notif_admin_registration_email_enabled'] === '1', 'Registration persistence writes independent current keys and legacy email mirror');
check(!isset($changes['settings']['notif_admin_registration_enabled']), 'Independent channels do not rewrite the legacy shared registration switch');
check($changes['templates']['comment_on_topic'] === ['is_active' => 0, 'in_app_enabled' => 0, 'email_enabled' => 0], 'Saving an inactive event clears stale channel flags');
check($changes['templates']['topic_approved'] === ['is_active' => 1, 'in_app_enabled' => 0, 'email_enabled' => 1], 'Saving an email-only event derives active from the selected channel');
check(!isset($changes['settings']['notif_welcome_title'], $changes['settings']['notif_welcome_pm_body']), 'Channel saving does not plan content writes');

$allOff = array_fill_keys(array_keys($rows), ['_present' => '1']);
$paused = $service->changes($rows, $allOff);
check(count(array_filter($paused['settings'], static fn ($value): bool => $value !== '0')) === 0, 'All unchecked channels pause every settings-backed event');
check($paused['templates']['topic_approved'] === ['is_active' => 0, 'in_app_enabled' => 0, 'email_enabled' => 0], 'All unchecked channels pause template dispatch');
$resumedPost = $allOff;
$resumedPost['event:comment_on_topic']['email'] = '1';
$resumedPost['welcome']['pm'] = '1';
$resumed = $service->changes($rows, $resumedPost);
check($resumed['templates']['comment_on_topic'] === ['is_active' => 1, 'in_app_enabled' => 0, 'email_enabled' => 1], 'Selecting a paused event channel reactivates that event');
check($resumed['settings']['notif_welcome_pm_enabled'] === '1', 'Welcome private messages can resume independently');
foreach ($resumed['templates'] as $key => $flags) {
    check(array_keys($flags) === ['is_active', 'in_app_enabled', 'email_enabled'], "Resuming {$key} preserves all template content by planning flags only");
}

$unknown = $posted;
$unknown['unknown'] = ['_present' => '1'];
check(rejected($service, $rows, $unknown), 'Unknown rows are rejected');
$missing = $posted;
unset($missing['welcome']);
check(rejected($service, $rows, $missing), 'Missing rows reject partial form submissions');
foreach ([[], ['_present' => '0'], ['_present' => ['1']], ['_present' => 1], '1'] as $badRow) {
    $bad = $posted;
    $bad['welcome'] = $badRow;
    check(rejected($service, $rows, $bad), 'Malformed row or missing presence marker is rejected');
}
foreach ([['pm' => '1'], ['pm' => '0'], ['site' => '1']] as $unsupported) {
    $bad = $posted;
    $bad['account:verification_request'] += $unsupported;
    check(rejected($service, $rows, $bad), 'Unsupported account channels cannot be posted');
}
foreach ([['1'], '', 'yes', '2', 1, true, null, new stdClass()] as $badValue) {
    $bad = $posted;
    $bad['welcome']['pm'] = $badValue;
    check(rejected($service, $rows, $bad), 'Channel values must be scalar checkbox strings 0 or 1');
}
$bad = $posted;
$bad['welcome']['is_active'] = '1';
check(rejected($service, $rows, $bad), 'Unknown row fields cannot introduce a second overall switch');
$explicitZero = $posted;
$explicitZero['welcome']['pm'] = '0';
check($service->changes($rows, $explicitZero)['settings']['notif_welcome_pm_enabled'] === '0', 'Explicit checkbox zero switches a supported channel off');

$version = $service->version($rows);
check(preg_match('/^[a-f0-9]{64}$/', $version) === 1, 'Concurrency version is a SHA256 digest');
check($version === $service->version(array_reverse($rows, true)), 'Row ordering does not change the channel version');
$copyOnly = $rows;
$copyOnly['welcome']['label'] = 'Değişen metin';
$copyOnly['event:comment_on_topic']['title_template'] = 'Değişen başlık';
check($version === $service->version($copyOnly), 'Editing copy does not invalidate the channel version');
$channelChanged = $rows;
$channelChanged['welcome']['channels']['pm'] = false;
check($version !== $service->version($channelChanged), 'Changing a channel invalidates the concurrency version');
$differentSupport = $rows;
$differentSupport['event:comment_on_topic']['channels']['pm'] = false;
check($version !== $service->version($differentSupport), 'Changing supported channels invalidates the concurrency version');

fwrite(STDOUT, "{$checks} checks, {$failures} failures\n");
exit($failures > 0 ? 1 : 0);
