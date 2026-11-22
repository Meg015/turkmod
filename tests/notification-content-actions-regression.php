<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/autoloader.php';
require_once dirname(__DIR__).'/admin/notification-center-helpers.php';
require_once dirname(__DIR__).'/includes/src/Engine/Users/Support/users-helpers.php';
$checks=0;$failures=0;
function confirm(bool $ok,string $name):void{global $checks,$failures;$checks++;if(!$ok){$failures++;fwrite(STDERR,"FAIL: {$name}\n");}}
$normalUrl=admin_notification_center_editor_url('welcome','welcome','pm');
parse_str((string)parse_url($normalUrl,PHP_URL_QUERY),$normalQuery);
confirm(!isset($normalQuery['drawer']),'Normal edit links retain standalone fallback');
$_GET['drawer']='1';
$drawerUrl=admin_notification_center_editor_url('event','comment_reply','email');
parse_str((string)parse_url($drawerUrl,PHP_URL_QUERY),$drawerQuery);
confirm(($drawerQuery['drawer']??null)==='1','Drawer remains embedded across channel changes and save redirects');
confirm($drawerQuery['tab']==='content' && $drawerQuery['channel']==='email','Drawer URL preserves content identity');
$_GET['drawer']='0';
parse_str((string)parse_url(admin_notification_center_editor_url('welcome','welcome','pm'),PHP_URL_QUERY),$offQuery);
confirm(!isset($offQuery['drawer']),'Drawer mode accepts explicit enabled flag only');
unset($_GET['drawer']);
if (!function_exists('admin_notification_parse_target_user_id')) {
    confirm(false, 'Manual notification target has strict ID validation');
} else {
    confirm(admin_notification_parse_target_user_id('') === null, 'An empty target is a broadcast');
    confirm(admin_notification_parse_target_user_id('0042') === 42, 'A decimal ID with leading zeros targets the same user');
    confirm(admin_notification_parse_target_user_id((string) PHP_INT_MAX) === PHP_INT_MAX, 'Largest supported ID is preserved');
    foreach (['1e2', '42.0', '42x', '+42', '-42', '0', (string) PHP_INT_MAX . '0', ['42']] as $invalidTarget) {
        try {
            admin_notification_parse_target_user_id($invalidTarget);
            confirm(false, 'Invalid manual target is rejected');
        } catch (InvalidArgumentException) {
            confirm(true, 'Invalid manual target is rejected');
        }
    }
}
if(!function_exists('admin_notification_center_default_content_source') || !function_exists('admin_notification_center_test_post')){confirm(false,'Focused editor supports defaults and test actions');exit(1);}
$defaults=(new App\Modules\Notifications\Services\NotificationTemplateService())->defaults();
$settings=['notif_welcome_pm_sender_id'=>'7','notif_welcome_pm_enabled'=>'1'];
$base=['content_kind'=>'welcome','content_key'=>'welcome','content_channel'=>'pm'];
$reset=admin_notification_center_default_content_source($base,$settings);
confirm($reset['message']===App\Modules\Messages\Services\WelcomeMessageService::DEFAULT_BODY,'Reset restores default welcome copy');
confirm($reset['sender_id']==='7','Reset preserves chosen sender');
confirm(!isset($reset['notif_welcome_pm_enabled']),'Reset does not rewrite channel flag');
$base=['content_kind'=>'event','content_key'=>'comment_reply','content_channel'=>'email'];
$reset=admin_notification_center_default_content_source($base,$settings);
confirm($reset['message']===$defaults['comment_reply']['email_body_template'],'Email reset uses email copy');
confirm(!isset($reset['is_active'],$reset['in_app_enabled'],$reset['email_enabled']),'Reset contains no template flags');
$post=admin_notification_center_test_post(array_merge($base,['subject'=>'Example','message'=>'Test body','test_recipient'=>'test@example.invalid']),$settings,[$defaults['comment_reply']],'admin@example.invalid');
confirm($post['action']==='send_email_test' && $post['template_key']==='comment_reply','Event test routes to existing email test action');
confirm($post['email_body_template']==='Test body','Event test uses edited unsaved body');
$post=admin_notification_center_test_post(['content_kind'=>'account','content_key'=>'password_reset_request','content_channel'=>'email','subject'=>'Subject','message'=>'Body','test_recipient'=>'qa@example.invalid'],$settings,[],'admin@example.invalid');
confirm($post['action']==='send_account_email_test','Account test remains available');
confirm($post['account_email_test_recipient']==='qa@example.invalid','Existing test recipient choice preserved');
$post=admin_notification_center_test_post(['content_kind'=>'admin','content_key'=>'registration_suspicious_alert','content_channel'=>'email','subject'=>'Subject','message'=>'Body','action_label'=>'Review'],$settings,[],'admin@example.invalid');
confirm($post['action']==='send_admin_email_test','Administrator email test remains available');
confirm($post['admin_email_test_recipient']==='admin@example.invalid','Test recipient defaults to current admin');
$post=admin_notification_center_test_post(['content_kind'=>'event','content_key'=>'comment_reply','content_channel'=>'site','subject'=>'Title','message'=>'Site test'],$settings,[$defaults['comment_reply']],'admin@example.invalid');
confirm($post['action']==='send_site_test' && $post['message_template']==='Site test','Site notification test remains available');
foreach([['content_kind'=>'welcome','content_key'=>'welcome','content_channel'=>'pm'],['content_kind'=>'account','content_key'=>'unknown','content_channel'=>'email']] as $invalid){try{admin_notification_center_test_post($invalid,$settings,[],'admin@example.invalid');confirm(false,'Unsupported test rejected');}catch(InvalidArgumentException){confirm(true,'Unsupported test rejected');}}
$rows=(new App\Modules\Notifications\Services\NotificationControlService())->catalog($settings,[]);
foreach($rows as $row){
    foreach($row['channels'] as $channel=>$enabled){
        if($enabled===null)continue;
        $identity=['content_kind'=>$row['kind'],'content_key'=>$row['key'],'content_channel'=>$channel];
        $default=admin_notification_center_default_content_source($identity,$settings);
        confirm(is_string($default['message']??null) && trim($default['message'])!=='','Default copy exists: '.$row['id'].'/'.$channel);
        confirm(array_intersect(array_keys($default),['is_active','in_app_enabled','email_enabled','notif_welcome_pm_enabled','notif_admin_registration_site_enabled'])===[],'Reset has no channel flags: '.$row['id'].'/'.$channel);
        if($channel!=='pm'){
            $test=admin_notification_center_test_post($default,$settings,array_values($defaults),'admin@example.invalid');
            confirm(in_array($test['action'],['send_account_email_test','send_admin_email_test','send_site_test','send_email_test','send_admin_registration_site_test'],true),'Test action exists: '.$row['id'].'/'.$channel);
        }
    }
}
echo "{$checks} checks, {$failures} failures\n";exit($failures?1:0);
