<?php

declare(strict_types=1);

// Render the production view with example data, without booting the application or opening a database.
$projectRoot = dirname(__DIR__, 2);
$output = $projectRoot . '/output/playwright/messages-refinement';
if (!is_dir($output)) {
    mkdir($output, 0777, true);
}
date_default_timezone_set('Europe/Istanbul');
$baseUri = '/turkmod';
$messagesBaseUrl = $baseUri . '/mesajlar/';
$messagesApiUrl = $baseUri . '/api/messages.php';
$csrfToken = 'fixture-token';
$userId = 999;
$activeThreadId = 101;
$successMessage = $errorMessage = '';
$messagesReady = true;
$unreadTotal = 3;
$avatar = $baseUri . '/assets/images/noavatar-neon-helmet.svg';
$threads = [];
foreach (['Eren Yılmaz', 'İpek Işık', 'Mert Kaya', 'Selin', 'Arda', 'Mod Atölyesi', 'Deniz'] as $i => $name) {
    $threads[] = [
        'thread_id' => 101 + $i, 'with_user_id' => 2 + $i, 'with_user_name' => $name,
        'with_user_avatar' => $avatar, 'with_user_is_online' => $i < 2,
        'with_user_presence_visible' => $i !== 5, 'unread_count' => $i === 1 ? 2 : ($i === 2 ? 1 : 0),
        'thread_url' => '?thread=' . (101 + $i), 'last_message_at' => date('Y-m-d H:i:s'),
        'last_message_at_label' => $i === 0 ? '14:22' : '13:' . (47 - $i),
        'last_message_preview' => ['Akşam birlikte deneyelim.', 'Yeni güncellemeyi gördün mü?', 'Harita için teşekkürler!', 'Mod listesine ekledim.', 'Akşam görüşürüz.', 'Yeni mod rehberi yayında.', 'Tamamdır, haberleşiriz.'][$i],
        'last_message_is_mine' => $i === 0, 'last_message_read' => $i === 0,
    ];
}
$activeThread = $threads[0];
$activeMessages = [];
$bodies = ['Dünkü önerin için teşekkürler.', 'Merhaba! Yeni harita modunu denedin mi?', 'Özellikle gece ışıklarını beğendim.', 'Evet, detaylar çok iyi olmuş.', 'Ben de. Akşam birlikte deneyelim.'];
foreach ($bodies as $i => $body) {
    $created = $i === 0 ? date('Y-m-d', strtotime('-1 day')) . ' 23:59:00' : date('Y-m-d H:i:s', time() - (5 - $i) * 60);
    $activeMessages[] = [
        'id' => $i + 1, 'thread_id' => 101, 'sender_user_id' => $i > 2 ? 999 : 2,
        'body' => $body, 'is_mine' => $i > 2, 'is_deleted' => false,
        'created_at' => $created, 'created_at_label' => date('H:i', strtotime($created)),
        'is_read_by_recipient' => true, 'read_at_label' => '14:22',
    ];
}
if (in_array('--empty', $argv, true)) {
    $threads = [];
    $activeThread = null;
    $activeThreadId = 0;
    $activeMessages = [];
    $unreadTotal = 0;
}
$startRejected = in_array('--failed-start', $argv, true);
if ($startRejected) {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['action' => 'start', 'target_user_name' => 'Eren "Yılmaz"', 'target_user_id' => '2', 'body' => "\nİlk mesaj <örnek>\nİkinci satır"];
    $errorMessage = 'Mesaj gönderilemedi. Alıcıyı kontrol edin.';
}
function publicProfileUrl(array $user): string { return '#profile-' . (int) $user['id']; }
function asset_url(string $path, string $base): string {
    global $projectRoot;
    return $base . '/' . $path . '?v=' . filemtime($projectRoot . '/' . $path);
}

$source = file_get_contents($projectRoot . '/includes/src/Modules/Messages/Http/messages-page-content.php');
$start = strpos($source, '<section');
$end = strpos($source, '<?php require_once $projectRoot', $start);
$view = substr($source, $start, $end - $start);
ob_start();
eval('?>' . preg_replace('~<script src="<\?= asset_url\(.*?</script>~s', '', $view));
$markup = ob_get_clean();
$head = '<!doctype html><html lang="tr" data-public-theme="turkmod" data-theme-mode="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Özel mesajlar — tasarım kontrolü</title>';
foreach (['assets/css/roboto-local.css', 'assets/dist/public.min.css', 'assets/css/ui-foundation.css', 'themes/turkmod/css/bundle.min.css', 'themes/turkmod/css/mobile-fixes.css', 'themes/turkmod/css/layout-grid-fix.css', 'themes/turkmod/css/static-page.css', 'assets/css/messages-page.css'] as $css) {
    $head .= '<link rel="stylesheet" href="' . asset_url($css, $baseUri) . '">';
}
$head .= '<link rel="icon" href="data:,"><style>@font-face{font-family:bootstrap-icons;src:url(/turkmod/themes/turkmod/webfonts/bootstrap-icons.woff2) format("woff2")}</style></head><body class="site-body public-page-messages"><header class="site-header" style="position:static"><nav class="navbar"><div class="container ui-container"><a href="#" style="font-size:22px;font-weight:800;color:#8b1538;text-decoration:none">Türk Mod</a><div style="display:flex;gap:20px;align-items:center;font-size:13px"><span>Anasayfa</span><span>Kategoriler</span><span>İletişim</span></div></div></nav></header><main class="site-main site-main--full"><div class="container public-breadcrumb breadcrumb-container"><nav class="breadcrumb"><a href="#">Ana Sayfa</a><span>Mesajlar</span></nav></div><div class="container page-wrap ui-container"><div class="layout grid grid--full"><section class="content content-area vstack gap-4"><div class="ui-theme-messages-page ui-theme-messages-full-width">';
$footer = '</div></section></div></div></main>';
$data = json_encode(['threads' => $threads, 'thread' => $activeThread, 'messages' => $activeMessages], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$bundleParts = preg_split('~/\* --- .*? --- \*/~', file_get_contents($projectRoot . '/themes/turkmod/js/bundle.js'));
file_put_contents($output . '/bootstrap.js', $bundleParts[1]);
$scripts = '<script>window.messageFixtureData=' . $data . ';</script><script src="bootstrap.js"></script><script src="' . $baseUri . '/assets/js/ui-foundation.js"></script><script src="fixture-api.js?v=' . time() . '"></script><script src="' . asset_url('assets/js/messages-page.js', $baseUri) . '"></script>';
$name = $startRejected ? 'fixture-failed-start' : ($activeThread === null ? 'fixture-empty' : 'fixture');
file_put_contents($output . '/' . $name . '.html', $head . $markup . $footer . $scripts . '</body></html>');
file_put_contents($output . '/' . $name . '-nojs.html', $head . $markup . $footer . '</body></html>');
copy(__DIR__ . '/messages-page-api.js', $output . '/fixture-api.js');
echo "Rendered production messages view: {$output}/{$name}.html\n";
