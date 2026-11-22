<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/autoloader.php';
use App\Modules\Notifications\Services\NotificationControlStore;
$failures=0; $checks=0;
function verify(bool $ok,string $name):void {global $checks,$failures;$checks++;if(!$ok){$failures++;fwrite(STDERR,"FAIL: {$name}\n");}}
if(!class_exists(NotificationControlStore::class)){verify(false,'Atomic notification control store exists');exit(1);}
function dbFixture():PDO {
    $p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $p->exec('CREATE TABLE admin_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $p->exec("INSERT INTO admin_settings(setting_key,setting_value) VALUES('notif_welcome_pm_enabled','0'),('site_name','Keep site')");
    $p->exec("CREATE TABLE notification_templates(template_key TEXT PRIMARY KEY,is_active INTEGER,in_app_enabled INTEGER,email_enabled INTEGER,body TEXT,updated_at TEXT, CHECK(template_key <> 'bad' OR email_enabled=0))");
    $p->exec("INSERT INTO notification_templates VALUES('comment',1,1,0,'Keep copy',CURRENT_TIMESTAMP),('bad',1,1,0,'Keep other copy',CURRENT_TIMESTAMP)");
    $p->exec('CREATE TABLE notifications(id INTEGER PRIMARY KEY)');$p->exec('INSERT INTO notifications VALUES(1)');
    return $p;
}
$p=dbFixture();$store=new NotificationControlStore();
$flags=['comment'=>['is_active'=>1,'in_app_enabled'=>0,'email_enabled'=>1]];
$store->save($p,['notif_welcome_pm_enabled'=>'1'],$flags,function(array $settings,array $templates):void {verify($settings['notif_welcome_pm_enabled']==='0','Locked validator receives prior setting');verify(count($templates)===2,'Locked validator receives templates');});
verify($p->query("SELECT setting_value FROM admin_settings WHERE setting_key='notif_welcome_pm_enabled'")->fetchColumn()==='1','Setting saved');
verify((int)$p->query("SELECT email_enabled FROM notification_templates WHERE template_key='comment'")->fetchColumn()===1,'Channel saved');
verify($p->query("SELECT body FROM notification_templates WHERE template_key='comment'")->fetchColumn()==='Keep copy','Copy preserved');
verify($p->query("SELECT setting_value FROM admin_settings WHERE setting_key='site_name'")->fetchColumn()==='Keep site','Unrelated setting preserved');
verify((int)$p->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===1,'History preserved');
$p=dbFixture();try{$store->save($p,['notif_welcome_pm_enabled'=>'1'],array_merge($flags,['bad'=>['is_active'=>1,'in_app_enabled'=>1,'email_enabled'=>1]]));verify(false,'Failing write must throw');}catch(Throwable){verify(true,'Failing write throws');}
verify($p->query("SELECT setting_value FROM admin_settings WHERE setting_key='notif_welcome_pm_enabled'")->fetchColumn()==='0','Settings rolled back after later template failure');
verify((int)$p->query("SELECT email_enabled FROM notification_templates WHERE template_key='comment'")->fetchColumn()===0,'Prior template update rolled back');
verify(!$p->inTransaction(),'Failed transaction closed');
$p=dbFixture();try{$store->save($p,['notif_welcome_pm_enabled'=>'1'],$flags,static function():void{throw new InvalidArgumentException('Stale form');});verify(false,'Stale validation throws');}catch(InvalidArgumentException){verify(true,'Stale validation throws');}
verify($p->query("SELECT setting_value FROM admin_settings WHERE setting_key='notif_welcome_pm_enabled'")->fetchColumn()==='0','Validation happens before writes');
if(!method_exists($store,'saveCopy')){verify(false,'Copy saves update only the chosen channel columns');exit(1);}
$p=dbFixture();
$p->exec("ALTER TABLE notification_templates ADD COLUMN title_template TEXT DEFAULT 'Original title'");
$p->exec("ALTER TABLE notification_templates ADD COLUMN message_template TEXT DEFAULT 'Original site copy'");
$p->exec("ALTER TABLE notification_templates ADD COLUMN email_body_template TEXT DEFAULT 'Original email copy'");
$p->exec("UPDATE notification_templates SET is_active=0,in_app_enabled=0,email_enabled=0 WHERE template_key='comment'");
$store->saveCopy($p,'comment','site',['title_template'=>'Updated title','message_template'=>'Updated site copy']);
$r=$p->query("SELECT * FROM notification_templates WHERE template_key='comment'")->fetch(PDO::FETCH_ASSOC);
verify((int)$r['is_active']===0 && (int)$r['in_app_enabled']===0 && (int)$r['email_enabled']===0,'Copy save preserves a concurrent all-off channel update');
verify($r['title_template']==='Updated title' && $r['message_template']==='Updated site copy','Chosen copy updated');
verify($r['email_body_template']==='Original email copy','Other channel copy preserved');
$p->prepare("UPDATE notification_templates SET message_template=? WHERE template_key='comment'")->execute(["Line one\nLine two"]);
$store->saveCopy($p,'comment','site',['message_template'=>"Line one\r\nLine two"]);
verify($p->query("SELECT message_template FROM notification_templates WHERE template_key='comment'")->fetchColumn()==="Line one\nLine two",'Unchanged browser text preserves original newline bytes');
try{$store->saveCopy($p,'comment','site',['is_active'=>'1']);verify(false,'Copy API rejects flags');}catch(InvalidArgumentException){verify(true,'Copy API rejects flags');}
echo "{$checks} checks, {$failures} failures\n";exit($failures?1:0);
