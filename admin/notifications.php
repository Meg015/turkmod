<?php
declare(strict_types=1);
require_once __DIR__ . '/init.php';

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

adminRequirePermission('notifications.view', 'Bildirim merkezini görüntülemek için gerekli izin hesabınıza tanımlanmamış.');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    adminRequirePermission('notifications.manage', 'Bildirimleri yönetmek için gerekli izin hesabınıza tanımlanmamış.');
}

$suppressAdminFooterToasts = true;

require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/notification-center-helpers.php';

$pageTitle = 'Bildirim Merkezi';
$currentUserId = (int) ($_SESSION['_auth_user_id'] ?? 0);
$tab = $_GET['tab'] ?? 'rules';
$legacyTabRedirects = ['templates' => 'site'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($legacyTabRedirects[(string) $tab])) {
    header('Location: notifications.php?tab=' . $legacyTabRedirects[(string) $tab]);
    exit;
}
$allowedTabs = ['rules', 'content', 'delivery', 'history', 'new', 'site', 'email'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'rules';
}
$notificationDrawerMode = $tab === 'content' && ($_GET['drawer'] ?? '') === '1';
$emailGroup = (string) ($_GET['email_group'] ?? 'account');
$allowedEmailGroups = ['bulk', 'account', 'admin', 'events', 'settings'];
if (!in_array($emailGroup, $allowedEmailGroups, true)) {
    $emailGroup = 'account';
}
$siteGroup = (string) ($_GET['site_group'] ?? 'user');
$allowedSiteGroups = ['user', 'admin', 'settings'];
if (!in_array($siteGroup, $allowedSiteGroups, true)) {
    $siteGroup = 'user';
}
$manualTemplateMode = (string) ($_GET['manual'] ?? '') === '1';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    if ($tab === 'site' && !$manualTemplateMode) {
        admin_notification_redirect('notifications.php?tab=' . ($siteGroup === 'settings' ? 'delivery' : 'rules'));
    }
    if ($tab === 'email' && $emailGroup !== 'bulk') {
        admin_notification_redirect('notifications.php?tab=' . ($emailGroup === 'settings' ? 'delivery' : 'rules'));
    }
}

function admin_notification_types(): array
{
    return [
        'info' => ['label' => 'Bilgi', 'icon' => 'bi-info-circle', 'class' => 'info'],
        'success' => ['label' => 'Başarılı', 'icon' => 'bi-check-circle', 'class' => 'success'],
        'warning' => ['label' => 'Uyarı', 'icon' => 'bi-exclamation-triangle', 'class' => 'warning'],
        'error' => ['label' => 'Hata', 'icon' => 'bi-x-circle', 'class' => 'error'],
        'system' => ['label' => 'Sistem', 'icon' => 'bi-cpu', 'class' => 'system'],
    ];
}

function admin_notification_settings_schema(): array
{
    return [
        'delivery' => [
            'title' => 'Gönderim Kuralları',
            'description' => 'Bildirim merkezinin açık olup olmadığını, hedefleme izinlerini ve kullanıcı tercihlerini belirler.',
            'items' => [
                ['key' => 'notif_center_enabled', 'type' => 'bool', 'label' => 'Bildirim Merkezi Aktif', 'help' => 'Kapatılırsa yeni bildirim gönderimi engellenir ve kullanıcı üst menü bildirimleri sessize alınır.', 'default' => '1'],
                ['key' => 'notif_allow_global_broadcasts', 'type' => 'bool', 'label' => 'Genel Yayınlara İzin Ver', 'help' => 'Hedef kullanıcı boş bırakılarak herkese bildirim gönderilmesine izin verir.', 'default' => '1'],
                ['key' => 'notif_allow_direct_messages', 'type' => 'bool', 'label' => 'Kullanıcıya Özel Bildirimlere İzin Ver', 'help' => 'Belirli kullanıcı ID hedefli bildirim gönderimini açar veya kapatır.', 'default' => '1'],
                ['key' => 'notif_respect_user_preferences', 'type' => 'bool', 'label' => 'Kullanıcı Tercihlerini Uygula', 'help' => 'Kullanıcının kapattığı bildirim tipleri için yeni bildirim gönderilmez; geçmiş bildirimler gösterilmeye devam eder.', 'default' => '1'],
                ['key' => 'notif_require_https_links', 'type' => 'bool', 'label' => 'Harici Linklerde HTTPS Zorunlu', 'help' => 'http:// ile başlayan harici bağlantıların gönderilmesini engeller. Site içi /link formatı serbesttir.', 'default' => '0'],
            ],
        ],
        'display' => [
            'title' => 'Görünüm ve Etkileşim',
            'description' => 'Kullanıcı arayüzünde kaç bildirim görüneceğini ve liste davranışını yönetir.',
            'items' => [
                ['key' => 'notif_show_header_badge', 'type' => 'bool', 'label' => 'Üst Menü Rozetini Göster', 'help' => 'Okunmamış bildirim sayısını üst menüde gösterir.', 'default' => '1'],
                ['key' => 'notif_auto_mark_link_click', 'type' => 'bool', 'label' => 'Linke Tıklayınca Okundu Yap', 'help' => 'Bildirim linki açıldığında okundu kaydı otomatik oluşturulur.', 'default' => '1'],
                ['key' => 'notif_enable_read_more', 'type' => 'bool', 'label' => 'Uzun Mesajlarda Genişletme Butonu', 'help' => 'Kullanıcı sayfasında uzun mesajlar için daha fazla göster düğmesi kullanılır.', 'default' => '1'],
                ['key' => 'notif_empty_state_tips', 'type' => 'bool', 'label' => 'Boş Durum Yardım Metni', 'help' => 'Bildirim olmadığında kullanıcıya kısa açıklama gösterir.', 'default' => '1'],
                ['key' => 'notif_dropdown_limit', 'type' => 'number', 'label' => 'Üst Menü Bildirim Limiti', 'help' => 'Üst menü açılır listesinde gösterilecek son bildirim sayısı.', 'default' => '5', 'min' => 1, 'max' => 20],
                ['key' => 'notif_user_page_per_page', 'type' => 'number', 'label' => 'Kullanıcı Sayfası Sayfa Başına', 'help' => 'Kullanıcı bildirim listesinde her sayfada gösterilecek kayıt sayısı.', 'default' => '10', 'min' => 5, 'max' => 50],
                ['key' => 'notif_user_message_lines', 'type' => 'number', 'label' => 'Kullanıcı Mesaj Satır Limiti', 'help' => 'Uzun mesajlar daraltıldığında görünecek satır sayısı.', 'default' => '3', 'min' => 1, 'max' => 8],
            ],
        ],
        'composer' => [
            'title' => 'Gönderim Formu Varsayılanları',
            'description' => 'Yeni bildirim oluşturma ekranındaki varsayılanlar ve güvenlik limitleri.',
            'items' => [
                ['key' => 'notif_default_type', 'type' => 'select', 'label' => 'Varsayılan Bildirim Tipi', 'help' => 'Yeni bildirim formunda otomatik seçilecek tip.', 'default' => 'info', 'options' => ['info' => 'Bilgi', 'success' => 'Başarılı', 'warning' => 'Uyarı', 'error' => 'Hata', 'system' => 'Sistem']],
                ['key' => 'notif_default_link', 'type' => 'text', 'label' => 'Varsayılan Link', 'help' => 'Yeni bildirimde link boş bırakılırsa bu adres kullanılır.', 'default' => ''],
                ['key' => 'notif_max_title_length', 'type' => 'number', 'label' => 'Maksimum Başlık Uzunluğu', 'help' => 'Gönderim sırasında başlık uzunluğu bu değerle sınırlandırılır.', 'default' => '120', 'min' => 20, 'max' => 255],
                ['key' => 'notif_max_message_length', 'type' => 'number', 'label' => 'Maksimum Mesaj Uzunluğu', 'help' => 'Gönderim sırasında mesaj uzunluğu bu değerle sınırlandırılır.', 'default' => '800', 'min' => 80, 'max' => 5000],
            ],
        ],
        'history' => [
            'title' => 'Geçmiş ve Bakım',
            'description' => 'Geçmiş tablosunun yoğunluğunu ve eski kayıt temizliğini kontrol eder.',
            'items' => [
                ['key' => 'notif_history_per_page', 'type' => 'number', 'label' => 'Geçmiş Sayfa Başına', 'help' => 'Admin geçmiş tablosunda her sayfada gösterilecek kayıt sayısı.', 'default' => '10', 'min' => 5, 'max' => 100],
                ['key' => 'notif_history_message_preview', 'type' => 'number', 'label' => 'Mesaj Önizleme Uzunluğu', 'help' => 'Geçmiş tablosunda mesaj metninin kaç karakter görüneceği.', 'default' => '140', 'min' => 40, 'max' => 500],
                ['key' => 'notif_retention_days', 'type' => 'number', 'label' => 'Saklama Süresi Gün', 'help' => '0 sınırsızdır. Eski bildirimler ayrı geçmiş temizliği işlemiyle silinir; ayar kaydı geçmişi silmez.', 'default' => '30', 'min' => 0, 'max' => 3650],
            ],
        ],
        'events' => [
            'title' => 'Olay Bildirimleri',
            'description' => 'Yorumlar, bahsetmeler, favori konular ve moderasyon kararlarından otomatik bildirim üretimini yönetir.',
            'items' => [
                ['key' => 'notif_events_enabled', 'type' => 'bool', 'label' => 'Otomatik Olay Bildirimleri', 'help' => 'Site içi yorum, bahsetme ve moderasyon olaylarından otomatik bildirim oluşturur.', 'default' => '1'],
                ['key' => 'notif_event_comments_enabled', 'type' => 'bool', 'label' => 'Yorum Olayları', 'help' => 'Konuya yorum, yoruma yanıt ve yorum onayı bildirimlerini etkinleştirir.', 'default' => '1'],
                ['key' => 'notif_event_mentions_enabled', 'type' => 'bool', 'label' => 'Bahsetme Olayları', 'help' => 'Yorumlarda @kullanıcı adı ile bahsedilen kullanıcılara bildirim gönderir.', 'default' => '1'],
                ['key' => 'notif_event_topic_moderation_enabled', 'type' => 'bool', 'label' => 'Konu Moderasyon Olayları', 'help' => 'Konu onaylandı, reddedildi veya revizyon istendi bildirimlerini yönetir.', 'default' => '1'],
                ['key' => 'notif_event_favorites_enabled', 'type' => 'bool', 'label' => 'Favori Konu Olayları', 'help' => 'Favoriye eklenen konulara yeni yorum geldiğinde bildirim üretir.', 'default' => '0'],
                ['key' => 'notif_event_skip_actor', 'type' => 'bool', 'label' => 'Kendi İşleminden Bildirim Alma', 'help' => 'Bir kullanıcı kendi yaptığı yorum veya işlemden bildirim almasın.', 'default' => '1'],
                ['key' => 'notif_event_dedupe_enabled', 'type' => 'bool', 'label' => 'Tekrar Bildirimlerini Engelle', 'help' => 'Aynı olay için aynı kullanıcıya tekrar bildirim oluşturulmasın.', 'default' => '1'],
            ],
        ],
        'automation' => [
            'title' => 'Otomatik Bildirimler',
            'description' => 'Yeni kullanıcılar için otomatik hoş geldin bildirimini ayarlar.',
            'items' => [
                ['key' => 'notif_system_sender', 'type' => 'text', 'label' => 'Sistem Gönderen Adı', 'help' => 'Otomatik bildirimlerde başlıkta kullanılacak kısa ad.', 'default' => 'Sistem'],
                ['key' => 'notif_welcome_enabled', 'type' => 'bool', 'label' => 'Site İçi Hoş Geldin Bildirimi', 'help' => 'Kayıt olan kullanıcıya yalnızca bildirim merkezinde otomatik sistem bildirimi gönderir.', 'default' => '0'],
                ['key' => 'notif_welcome_msg', 'type' => 'textarea', 'label' => 'Site İçi Hoş Geldin Mesajı', 'help' => 'Yeni üyeye bildirim merkezinde gösterilecek metin. E-posta metninden ayrıdır.', 'default' => 'Aramıza hoş geldiniz! Kuralları okumayı unutmayın.'],
            ],
        ],
        'welcome_private_message' => [
            'title' => 'Otomatik Hoş Geldin Özel Mesajı',
            'description' => 'Yeni üyeye Mesajlar kutusunda yanıtlayabileceği bir hoş geldin mesajı gönderir. Onay bekleyen üyeler mesajı giriş yapabildiklerinde görür.',
            'items' => [
                ['key' => 'notif_welcome_pm_enabled', 'type' => 'bool', 'label' => 'Hoş Geldin Özel Mesajı Gönder', 'help' => 'Yeni kayıtlarda otomatik gönderilir. Hoş geldin e-postası ve zil bildiriminden bağımsız çalışır.', 'default' => '0'],
                ['key' => 'notif_welcome_pm_sender_id', 'type' => 'user', 'label' => 'Gönderen Hesap', 'help' => 'Kullanıcı adını arayıp listeden seçin. Üyenin yanıtları bu hesaba gelir.', 'default' => '0', 'min' => 0, 'max' => 2147483647],
                ['key' => 'notif_welcome_pm_body', 'type' => 'textarea', 'label' => 'Hoş Geldin Özel Mesaj Metni', 'help' => 'En fazla 4000 karakter. {{username}} üyenin adı, {{site_name}} site adı ile değiştirilir. Yalnızca yeni kayıtlara gönderilir.', 'default' => \App\Modules\Messages\Services\WelcomeMessageService::DEFAULT_BODY, 'maxlength' => 4000],
            ],
        ],
    ];
}

function admin_notification_bool(array $settings, string $key, string $default = '1'): bool
{
    $value = $settings[$key] ?? $default;
    if (is_bool($value)) {
        return $value;
    }

    $normalized = strtolower(trim((string) $value));
    return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
}

function admin_notification_redirect(string $location, int $status = 303): never
{
    if (($_POST['_center_test_context'] ?? '') === '1') {
        $location = admin_notification_center_editor_url((string) ($_POST['content_kind'] ?? ''), (string) ($_POST['content_key'] ?? ''), (string) ($_POST['content_channel'] ?? ''));
    }
    header('Location: ' . $location, true, $status);
    exit;
}

function admin_notification_bool_with_legacy(array $settings, string $key, string $default = '1', ?string $legacyKey = null): bool
{
    if (array_key_exists($key, $settings)) {
        return admin_notification_bool($settings, $key, $default);
    }
    if ($legacyKey !== null && array_key_exists($legacyKey, $settings)) {
        return admin_notification_bool($settings, $legacyKey, $default);
    }

    return admin_notification_bool([], 'default', $default);
}

function admin_notification_int(array $settings, string $key, int $default, int $min, int $max): int
{
    $value = (int) ($settings[$key] ?? $default);
    return max($min, min($max, $value));
}

function admin_notification_setting_value(array $settings, array $item): string
{
    if (
        !array_key_exists((string) $item['key'], $settings)
        && in_array((string) $item['key'], ['notif_admin_registration_site_enabled', 'notif_admin_registration_email_enabled'], true)
        && array_key_exists('notif_admin_registration_enabled', $settings)
    ) {
        return (string) $settings['notif_admin_registration_enabled'];
    }

    return (string) ($settings[$item['key']] ?? $item['default'] ?? '');
}

function admin_notification_save_value(array $item, array $source): string
{
    $key = $item['key'];
    if ($item['type'] === 'bool') {
        return isset($source[$key]) ? '1' : '0';
    }

    $value = trim((string) ($source[$key] ?? ($item['default'] ?? '')));
    if (in_array($item['type'], ['number', 'user'], true)) {
        $min = (int) ($item['min'] ?? 0);
        $max = (int) ($item['max'] ?? 999999);
        return (string) max($min, min($max, (int) $value));
    }

    if ($item['type'] === 'select') {
        $options = $item['options'] ?? [];
        return array_key_exists($value, $options) ? $value : (string) ($item['default'] ?? '');
    }

    return $value;
}

function admin_notification_flat_settings_schema(): array
{
    $flat = [];
    foreach (admin_notification_settings_schema() as $section) {
        foreach ($section['items'] as $item) {
            $flat[$item['key']] = $item;
        }
    }

    return $flat;
}

function admin_notification_email_settings_schema(): array
{
    return [
        ['key' => 'notif_email_channel_ready', 'type' => 'bool', 'label' => 'E-posta Kuyruğu Aktif', 'help' => 'E-posta açık kayıtlardan notification_email_queue kaydı oluşturur; cron worker bu kayıtları gönderir.', 'default' => '0'],
        ['key' => 'notif_email_queue_max_attempts', 'type' => 'number', 'label' => 'E-posta Deneme Hakkı', 'help' => 'Worker başarısız gönderimleri en fazla bu kadar tekrar dener.', 'default' => '3', 'min' => 1, 'max' => 10],
    ];
}

function admin_notification_bulk_email_settings_schema(): array
{
    return [
        ['key' => 'notif_bulk_email_enabled', 'type' => 'bool', 'label' => 'Toplu E-posta Worker Aktif', 'help' => 'Kampanya alıcılarını kalıcı kuyruktan arka planda işler.', 'default' => '1'],
        ['key' => 'notif_bulk_email_batch_size', 'type' => 'number', 'label' => 'Toplu E-posta Parti Boyutu', 'help' => 'Cron her çalıştığında en fazla bu kadar kampanya alıcısını işler.', 'default' => '100', 'min' => 1, 'max' => 200],
        ['key' => 'notif_bulk_email_max_attempts', 'type' => 'number', 'label' => 'Toplu E-posta Deneme Hakkı', 'help' => 'Başarısız bir kampanya alıcısının otomatik deneme sınırı.', 'default' => '3', 'min' => 1, 'max' => 10],
    ];
}

function admin_notification_account_email_anchor(string $templateKey): string
{
    return 'account-email-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $templateKey);
}

function admin_notification_mail_diagnostic(array $mailResult, array $secrets = []): string
{
    $diagnostic = trim((string) ($mailResult['error'] ?? ''));
    if ($diagnostic === '') {
        $diagnostic = trim((string) ($mailResult['smtp_response'] ?? ''));
    }

    foreach ($secrets as $secret) {
        $secret = (string) $secret;
        if ($secret !== '') {
            $diagnostic = str_replace($secret, '[masked]', $diagnostic);
        }
    }

    $diagnostic = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $diagnostic) ?? '';
    $diagnostic = trim(preg_replace('/\s+/', ' ', $diagnostic) ?? '');

    return function_exists('mb_substr') ? mb_substr($diagnostic, 0, 700, 'UTF-8') : substr($diagnostic, 0, 700);
}

function admin_notification_json_attr(mixed $value): string
{
    return htmlspecialchars(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '[]', ENT_QUOTES, 'UTF-8');
}

function admin_notification_route_badge(string $kind, ?string $label = null, ?string $title = null): string
{
    $meta = [
        'site' => ['class' => 'site', 'icon' => 'bi-bell', 'label' => 'Site İçi', 'title' => 'Bildirim merkezi ve üst menü üzerinden görünür.'],
        'email' => ['class' => 'email', 'icon' => 'bi-envelope', 'label' => 'E-posta', 'title' => 'E-posta kanalı üzerinden gönderilir.'],
        'user' => ['class' => 'user', 'icon' => 'bi-person', 'label' => 'Kullanıcı', 'title' => 'Kullanıcı tarafına gönderilir.'],
        'global' => ['class' => 'global', 'icon' => 'bi-people', 'label' => 'Tüm Kullanıcılar', 'title' => 'Tüm kullanıcıların bildirim akışında görünür.'],
        'admin' => ['class' => 'admin', 'icon' => 'bi-shield-lock', 'label' => 'Admin', 'title' => 'Admin veya yetkili hesaplara gönderilir.'],
        'admin_flow' => ['class' => 'admin-flow', 'icon' => 'bi-eye', 'label' => 'Admin Akışı', 'title' => 'Bu kayıt admin bildirim akışında da izlenir.'],
    ];
    $item = $meta[$kind] ?? ['class' => 'unknown', 'icon' => 'bi-question-circle', 'label' => $kind, 'title' => 'Bildirim hedef bilgisi.'];

    $label = $label !== null && trim($label) !== '' ? trim($label) : (string) $item['label'];
    $title = $title !== null && trim($title) !== '' ? trim($title) : (string) $item['title'];

    return '<span class="notif-route-badge notif-route-badge-' . htmlspecialchars((string) $item['class']) . '" title="' . htmlspecialchars($title) . '">'
        . '<i class="bi ' . htmlspecialchars((string) $item['icon']) . '"></i>'
        . '<span>' . htmlspecialchars($label) . '</span>'
        . '</span>';
}

function admin_notification_route_badges(mixed ...$items): string
{
    $html = '';
    foreach ($items as $item) {
        if (is_array($item)) {
            $html .= admin_notification_route_badge(
                (string) ($item['kind'] ?? ''),
                isset($item['label']) ? (string) $item['label'] : null,
                isset($item['title']) ? (string) $item['title'] : null
            );
            continue;
        }

        $html .= admin_notification_route_badge((string) $item);
    }

    return '<span class="notif-route-badges" aria-label="Bildirim kanalı ve hedefi">' . $html . '</span>';
}

function admin_notification_delivery_channel_badges(mixed $deliveryChannels): array
{
    $channels = [];
    if (is_array($deliveryChannels)) {
        $channels = $deliveryChannels;
    } else {
        $raw = trim((string) ($deliveryChannels ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            $channels = is_array($decoded) ? $decoded : [$raw];
        }
    }

    $channelKinds = [];
    foreach ($channels as $channel) {
        $channel = strtolower(trim((string) $channel));
        if ($channel === '') {
            continue;
        }
        if (str_contains($channel, 'email')) {
            $channelKinds['email'] = true;
            continue;
        }
        if (in_array($channel, ['in_app', 'site', 'notification_center'], true)) {
            $channelKinds['site'] = true;
        }
    }

    if ($channelKinds === []) {
        $channelKinds['site'] = true;
    }

    return array_keys($channelKinds);
}

function admin_notification_history_target_badges(array $notification): string
{
    $items = [];
    foreach (admin_notification_delivery_channel_badges($notification['delivery_channels'] ?? null) as $channelKind) {
        $items[] = $channelKind;
    }

    $userId = (int) ($notification['user_id'] ?? 0);
    $isTargetAdmin = (int) ($notification['target_is_admin'] ?? 0) === 1;
    $isAdminFlow = (int) ($notification['is_admin_loggable'] ?? 0) === 1;

    if ($userId <= 0) {
        $items[] = 'global';
    } elseif ($isTargetAdmin) {
        $username = trim((string) ($notification['target_username'] ?? ''));
        $items[] = [
            'kind' => 'admin',
            'label' => $username !== '' ? 'Admin: ' . $username : 'Admin #' . $userId,
            'title' => 'Bu bildirim admin veya yetkili kullanıcı hesabına gönderildi.',
        ];
    } else {
        $username = trim((string) ($notification['target_username'] ?? ''));
        $items[] = [
            'kind' => 'user',
            'label' => $username !== '' ? 'Kullanıcı: ' . $username : 'Kullanıcı #' . $userId,
            'title' => 'Bu bildirim belirli bir kullanıcıya gönderildi.',
        ];
        if ($isAdminFlow) {
            $items[] = 'admin_flow';
        }
    }

    return admin_notification_route_badges(...$items);
}

function admin_notification_template_variables(string ...$parts): array
{
    preg_match_all('/{{\s*([a-zA-Z0-9_]+)\s*}}/', implode("\n", $parts), $matches);

    return array_values(array_unique($matches[1] ?? []));
}

function admin_notification_variable_names(array $variables): string
{
    return implode(', ', array_map(static fn (string $variable): string => '{{' . $variable . '}}', $variables));
}

function admin_notification_variable_issues(array $usedVariables, array $allowedVariables, array $requiredVariables = []): array
{
    return [
        'unknown' => array_values(array_diff($usedVariables, $allowedVariables)),
        'missing' => array_values(array_diff(array_values(array_unique($requiredVariables)), $usedVariables)),
    ];
}

function admin_notification_required_notification_variables(string $templateKey, string $channel): array
{
    $defaults = notificationTemplateDefaults();
    $default = $defaults[$templateKey] ?? null;
    if (!is_array($default)) {
        return [];
    }

    $fields = $channel === 'email'
        ? ['email_subject_template', 'email_body_template', 'email_link_template', 'email_preview_template']
        : ['title_template', 'message_template', 'link_template'];
    $parts = [];
    foreach ($fields as $field) {
        $parts[] = (string) ($default[$field] ?? '');
    }

    return admin_notification_template_variables(...$parts);
}

function admin_notification_validate_account_email_copy(string $templateKey, string $subject, string $body, bool $enforceRequired = true): void
{
    if (trim($subject) === '' || trim($body) === '') {
        throw new RuntimeException('Hesap e-posta konusu ve içeriği boş bırakılamaz.');
    }

    $usedVariables = admin_notification_template_variables($subject, $body);
    $requiredVariables = \App\Engine\Email\AccountEmailService::requiredVariables()[$templateKey] ?? [];
    $issues = admin_notification_variable_issues($usedVariables, \App\Engine\Email\AccountEmailService::allowedVariables(), $requiredVariables);
    if ($issues['unknown'] !== []) {
        throw new RuntimeException('Bilinmeyen hesap e-posta değişkeni: ' . admin_notification_variable_names($issues['unknown']));
    }
    if ($enforceRequired && $issues['missing'] !== []) {
        throw new RuntimeException('Zorunlu hesap e-posta değişkeni eksik: ' . admin_notification_variable_names($issues['missing']));
    }
}

function admin_notification_validate_admin_email_copy(string $templateKey, string $subject, string $body, string $actionLabel, bool $enforceRequired = true): void
{
    if (trim($subject) === '' || trim($body) === '') {
        throw new RuntimeException('Yönetici e-posta konusu ve içeriği boş bırakılamaz.');
    }

    $usedVariables = admin_notification_template_variables($subject, $body, $actionLabel);
    $requiredVariables = \App\Engine\Email\AdminEmailService::requiredVariables()[$templateKey] ?? [];
    $issues = admin_notification_variable_issues($usedVariables, array_keys(\App\Engine\Email\AdminEmailService::allowedVariables()), $requiredVariables);
    if ($issues['unknown'] !== []) {
        throw new RuntimeException('Bilinmeyen yönetici e-posta değişkeni: ' . admin_notification_variable_names($issues['unknown']));
    }
    if ($enforceRequired && $issues['missing'] !== []) {
        throw new RuntimeException('Zorunlu yönetici e-posta değişkeni eksik: ' . admin_notification_variable_names($issues['missing']));
    }
}

function admin_notification_validate_notification_email_variables(string $templateKey, array $input, bool $enforceRequired = true): void
{
    $usedVariables = admin_notification_template_variables(
        (string) ($input['email_subject_template'] ?? ''),
        (string) ($input['email_body_template'] ?? ''),
        (string) ($input['email_link_template'] ?? ''),
        (string) ($input['email_preview_template'] ?? '')
    );
    $requiredVariables = admin_notification_required_notification_variables($templateKey, 'email');
    $issues = admin_notification_variable_issues($usedVariables, array_keys(notificationTemplateAllowedVariables()), $requiredVariables);
    if ($issues['unknown'] !== []) {
        throw new RuntimeException('Bilinmeyen e-posta bildirim değişkeni: ' . admin_notification_variable_names($issues['unknown']));
    }
    if ($enforceRequired && $issues['missing'] !== []) {
        throw new RuntimeException('Zorunlu e-posta bildirim değişkeni eksik: ' . admin_notification_variable_names($issues['missing']));
    }
}

function admin_notification_validate_admin_registration_site_template(array $input): void
{
    $name = trim((string) ($input['name'] ?? ''));
    $title = trim((string) ($input['title_template'] ?? ''));
    $message = trim((string) ($input['message_template'] ?? ''));
    $link = trim((string) ($input['link_template'] ?? ''));
    $type = trim((string) ($input['type'] ?? 'system'));

    if ($name === '' || $title === '' || $message === '') {
        throw new RuntimeException('Metin adı, site içi başlık ve site içi mesaj alanları boş bırakılamaz.');
    }
    if (mb_strlen($name) > 160) {
        throw new RuntimeException('Metin adı en fazla 160 karakter olabilir.');
    }
    if (mb_strlen($title) > 255) {
        throw new RuntimeException('Site içi başlık en fazla 255 karakter olabilir.');
    }
    if (mb_strlen($message) > 5000) {
        throw new RuntimeException('Site içi mesaj en fazla 5000 karakter olabilir.');
    }
    if (mb_strlen($link) > 1024) {
        throw new RuntimeException('Site içi link en fazla 1024 karakter olabilir.');
    }
    if (!array_key_exists($type, admin_notification_types())) {
        throw new RuntimeException('Geçersiz bildirim tipi seçildi.');
    }

    $allowedVariables = function_exists('usersAdminRegistrationSiteAllowedVariables')
        ? array_keys(usersAdminRegistrationSiteAllowedVariables())
        : ['site_name', 'username', 'email', 'user_id', 'user_status', 'approval_status', 'admin_link', 'link'];
    $usedVariables = admin_notification_template_variables($title, $message, $link);
    $issues = admin_notification_variable_issues($usedVariables, $allowedVariables);
    if ($issues['unknown'] !== []) {
        throw new RuntimeException('Bilinmeyen admin kayıt bildirimi değişkeni: ' . admin_notification_variable_names($issues['unknown']));
    }
}

function admin_notification_admin_registration_site_input(array $source, array $fallback): array
{
    return [
        'name' => trim((string) ($source['notif_admin_registration_site_name'] ?? ($fallback['name'] ?? ''))),
        'description' => trim((string) ($source['notif_admin_registration_site_description'] ?? ($fallback['description'] ?? ''))),
        'type' => trim((string) ($source['notif_admin_registration_site_type'] ?? ($fallback['type'] ?? 'system'))),
        'title_template' => trim((string) ($source['notif_admin_registration_site_title_template'] ?? ($fallback['title_template'] ?? ''))),
        'message_template' => trim((string) ($source['notif_admin_registration_site_message_template'] ?? ($fallback['message_template'] ?? ''))),
        'link_template' => trim((string) ($source['notif_admin_registration_site_link_template'] ?? ($fallback['link_template'] ?? ''))),
    ];
}

function admin_notification_admin_registration_site_setting_values(array $input, string $enabled): array
{
    return [
        'notif_admin_registration_site_enabled' => $enabled,
        'notif_admin_registration_site_name' => $input['name'],
        'notif_admin_registration_site_description' => $input['description'],
        'notif_admin_registration_site_type' => $input['type'],
        'notif_admin_registration_site_title_template' => $input['title_template'],
        'notif_admin_registration_site_message_template' => $input['message_template'],
        'notif_admin_registration_site_link_template' => $input['link_template'],
    ];
}

function admin_notification_admin_registration_site_sample_payload(array $settings): array
{
    $baseUri = rtrim((string) ($GLOBALS['baseUri'] ?? ''), '/');
    $adminLink = $baseUri !== '' ? $baseUri . '/admin/user-edit.php?id=1001' : '/admin/user-edit.php?id=1001';
    if (function_exists('usersAdminRegistrationSiteVariables')) {
        return usersAdminRegistrationSiteVariables(
            1001,
            'Test Kullanıcısı',
            'test@example.com',
            false,
            $adminLink,
            $settings
        );
    }

    $siteName = trim((string) ($settings['site_name'] ?? ''));
    return [
        'site_name' => $siteName !== '' ? $siteName : 'Sistem',
        'username' => 'Test Kullanıcısı',
        'email' => 'test@example.com',
        'user_id' => '1001',
        'user_status' => 'Aktif',
        'approval_status' => 'Onay gerekmiyor',
        'admin_link' => $adminLink,
        'link' => $adminLink,
    ];
}

function admin_notification_render_admin_registration_site_preview(array $input, array $settings): array
{
    $payload = admin_notification_admin_registration_site_sample_payload($settings);
    $render = static function (string $template) use ($payload): string {
        if (function_exists('usersRenderAdminRegistrationSiteTemplate')) {
            return usersRenderAdminRegistrationSiteTemplate($template, $payload);
        }

        return trim((string) preg_replace_callback('/{{\s*([a-zA-Z0-9_]+)\s*}}/', static function (array $matches) use ($payload): string {
            $value = $payload[$matches[1]] ?? '';

            return is_scalar($value) || $value === null ? (string) $value : '';
        }, $template));
    };

    $type = (string) ($input['type'] ?? 'system');
    if (!array_key_exists($type, admin_notification_types())) {
        $type = 'system';
    }

    return [
        'type' => $type,
        'title' => $render((string) ($input['title_template'] ?? '')) ?: 'Yeni kullanıcı kaydı',
        'message' => $render((string) ($input['message_template'] ?? '')) ?: 'Test kullanıcısı yeni hesap oluşturdu.',
        'link' => $render((string) ($input['link_template'] ?? '')),
    ];
}

function admin_notification_save_setting_values(PDO $pdo, array $values): void
{
    if ($values === []) {
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO admin_settings (setting_key, setting_value, created_at, updated_at)
        VALUES (?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        foreach ($values as $key => $value) {
            $stmt->execute([(string) $key, (string) $value]);
        }
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }

    invalidateAdminSettingsCache($pdo);
    try {
        $freshSettings = getAdminSettings($pdo);
        foreach ($values as $key => $value) {
            if (!array_key_exists((string) $key, $freshSettings) || (string) $freshSettings[(string) $key] !== (string) $value) {
                throw new RuntimeException('Kaydedilen bildirim ayarı doğrulanamadı: ' . (string) $key);
            }
        }
    } catch (Throwable $e) {
        if (function_exists('appLogException')) {
            appLogException($e, ['source' => 'notifications.settings.readback']);
        } else {
            error_log('Notification settings readback failed: ' . $e->getMessage());
        }
        throw new RuntimeException('Kaydedilen bildirim ayarları yeniden okunamadı.', 0, $e);
    }
}

function admin_notification_account_email_sample_payload(array $settings, string $recipient = ''): array
{
    $recipient = trim($recipient) !== '' ? trim($recipient) : 'test@example.com';
    $publicBase = function_exists('appPublicBaseUrl') ? rtrim((string) appPublicBaseUrl(true), '/') : '';
    $absolutePublicUrl = static function (string $candidate) use ($publicBase): string {
        $candidate = trim($candidate);
        if ($candidate === '' || $candidate === '#') {
            return $candidate !== '' ? $candidate : '#';
        }
        if (preg_match('~^https?://~i', $candidate) === 1 || $publicBase === '') {
            return $candidate;
        }
        if (str_starts_with($candidate, '/')) {
            $parts = parse_url($publicBase);
            if (is_array($parts) && !empty($parts['scheme']) && !empty($parts['host'])) {
                $origin = $parts['scheme'] . '://' . $parts['host'];
                if (!empty($parts['port'])) {
                    $origin .= ':' . (int) $parts['port'];
                }

                return rtrim($origin, '/') . $candidate;
            }
        }

        return rtrim($publicBase, '/') . '/' . ltrim($candidate, '/');
    };
    $loginUrl = function_exists('routePublicStaticUrl')
        ? routePublicStaticUrl('login')
        : ($publicBase !== '' ? $publicBase . '/giris' : '#');

    return [
        'site_name' => (string) ($settings['site_name'] ?? 'Türk Mod'),
        'username' => 'Test Kullanıcısı',
        'recipient_email' => $recipient,
        'action_url' => $absolutePublicUrl('test-action'),
        'login_url' => $absolutePublicUrl($loginUrl),
        'profile_url' => $absolutePublicUrl('profil/test-kullanici'),
        'expires_minutes' => '60',
        'old_email' => 'eski@example.com',
        'new_email' => $recipient,
        'actor_context' => 'Yönetim paneli test gönderimi',
        'ip_address' => function_exists('getRealIp') ? (string) getRealIp() : (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
        'date_time' => date('d.m.Y H:i'),
        'support_email' => (string) ($settings['mail_from_address'] ?? ''),
    ];
}

function admin_notification_external_link_is_insecure(string $link): bool
{
    if ($link === '' || str_starts_with($link, '/')) {
        return false;
    }

    $scheme = parse_url($link, PHP_URL_SCHEME);
    return $scheme !== null && strtolower((string) $scheme) !== 'https';
}

function admin_notification_preview(string $message, int $limit): string
{
    if (mb_strlen($message) <= $limit) {
        return $message;
    }

    return rtrim(mb_substr($message, 0, max(0, $limit - 1))) . '…';
}

function admin_notification_insert(
    PDO $pdo,
    ?int $userId,
    string $title,
    string $message,
    string $type,
    ?string $link,
    bool $adminLoggable = false,
    ?array $deliveryChannels = null,
    array $logContext = []
): int {
    $columns = ['user_id', 'title', 'message', 'type', 'link'];
    $values = [$userId, $title, $message, $type, $link];

    try {
        if (function_exists('adminColumnExists') && adminColumnExists($pdo, 'notifications', 'is_admin_loggable')) {
            $columns[] = 'is_admin_loggable';
            $values[] = ($adminLoggable || $type === 'system') ? 1 : 0;
        }
        if ($deliveryChannels !== null && function_exists('adminColumnExists') && adminColumnExists($pdo, 'notifications', 'delivery_channels')) {
            $columns[] = 'delivery_channels';
            $values[] = json_encode(array_values($deliveryChannels), JSON_UNESCAPED_UNICODE);
        }
    } catch (Throwable $e) {
        error_log('Notification admin loggable column lookup failed: ' . $e->getMessage());
    }

    $quotedColumns = array_map(static fn (string $column): string => '`' . str_replace('`', '``', $column) . '`', $columns);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $stmt = $pdo->prepare('INSERT INTO notifications (' . implode(', ', $quotedColumns) . ") VALUES ({$placeholders})");
    $stmt->execute($values);

    $notificationId = (int) $pdo->lastInsertId();
    if ($notificationId > 0 && function_exists('notificationDeliveryLog')) {
        notificationDeliveryLog($pdo, 'notification_delivery_created', array_merge([
            'source' => 'admin_notification_insert',
            'status' => 'created',
            'recipient_user_id' => $userId,
            'recipient_type' => $userId !== null ? 'user' : 'broadcast',
            'notification_id' => $notificationId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'delivery_channels' => $deliveryChannels ?? ['in_app'],
        ], $logContext));
    }

    return $notificationId;
}

function admin_notification_update_delivery_channels(PDO $pdo, int $notificationId, array $deliveryChannels): void
{
    if ($notificationId <= 0) {
        return;
    }

    try {
        if (!function_exists('adminColumnExists') || !adminColumnExists($pdo, 'notifications', 'delivery_channels')) {
            return;
        }

        $channels = array_values(array_unique(array_filter(array_map(
            static fn (mixed $channel): string => trim((string) $channel),
            $deliveryChannels
        ))));

        $stmt = $pdo->prepare('UPDATE notifications SET delivery_channels = ? WHERE id = ?');
        $stmt->execute([json_encode($channels, JSON_UNESCAPED_UNICODE), $notificationId]);
    } catch (Throwable $e) {
        error_log('Notification delivery channel update failed: ' . $e->getMessage());
    }
}

function admin_notification_template_anchor(string $templateKey): string
{
    return 'notification-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $templateKey);
}

function admin_notification_template_key_from_name(string $name): string
{
    $value = strtr(trim($name), [
        'Ç' => 'C',
        'Ğ' => 'G',
        'İ' => 'I',
        'I' => 'I',
        'Ö' => 'O',
        'Ş' => 'S',
        'Ü' => 'U',
        'ç' => 'c',
        'ğ' => 'g',
        'ı' => 'i',
        'ö' => 'o',
        'ş' => 's',
        'ü' => 'u',
    ]);
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';
    $value = trim($value, '_');
    if ($value === '') {
        $value = 'bildirim_metni';
    }
    if (!str_starts_with($value, 'manual_')) {
        $value = 'manual_' . $value;
    }

    return substr($value, 0, 100);
}

function admin_notification_unique_template_key(PDO $pdo, string $name): string
{
    $base = admin_notification_template_key_from_name($name);
    $defaults = notificationTemplateDefaults();
    $exists = static function (string $candidate) use ($pdo, $defaults): bool {
        if (isset($defaults[$candidate])) {
            return true;
        }

        try {
            return notificationTemplateGet($pdo, $candidate) !== null;
        } catch (Throwable $e) {
            return false;
        }
    };

    if (!$exists($base)) {
        return $base;
    }

    for ($i = 2; $i <= 999; $i++) {
        $suffix = '_' . $i;
        $candidate = substr($base, 0, 100 - strlen($suffix)) . $suffix;
        if (!$exists($candidate)) {
            return $candidate;
        }
    }

    throw new RuntimeException('Otomatik kayıt anahtarı üretilemedi. Metin adını biraz değiştirip tekrar deneyin.');
}

function admin_notification_template_input(array $source): array
{
    $isActive = isset($source['is_active']) ? (string) $source['is_active'] : '1';
    $inAppEnabled = array_key_exists('in_app_enabled', $source) ? $source['in_app_enabled'] : $isActive;
    $emailEnabled = array_key_exists('email_enabled', $source) ? $source['email_enabled'] : $isActive;

    return [
        'name' => $source['name'] ?? '',
        'description' => $source['description'] ?? '',
        'type' => $source['type'] ?? 'info',
        'title_template' => $source['title_template'] ?? '',
        'message_template' => $source['message_template'] ?? '',
        'link_template' => $source['link_template'] ?? '',
        'in_app_enabled' => $inAppEnabled,
        'email_enabled' => $emailEnabled,
        'email_subject_template' => $source['email_subject_template'] ?? '',
        'email_body_template' => $source['email_body_template'] ?? '',
        'email_link_template' => $source['email_link_template'] ?? '',
        'email_preview_template' => $source['email_preview_template'] ?? '',
        'is_active' => $isActive,
        'allow_create' => $source['allow_create'] ?? null,
        'channel' => $source['channel'] ?? null,
    ];
}


function admin_notifications_delete_related(PDO $pdo, ?int $notificationId = null): void
{
    $tables = ['notification_email_queue', 'notification_reads', 'notification_dismissals'];
    foreach ($tables as $table) {
        if (function_exists('adminTableExists') && !adminTableExists($pdo, $table)) {
            continue;
        }

        if ($notificationId !== null) {
            $stmt = $pdo->prepare("DELETE FROM {$table} WHERE notification_id = ?");
            $stmt->execute([$notificationId]);
            continue;
        }

        $pdo->exec("DELETE FROM {$table}");
    }
}

function admin_notifications_delete_one(PDO $pdo, int $notificationId): int
{
    if ($notificationId <= 0) {
        return 0;
    }

    admin_notifications_delete_related($pdo, $notificationId);
    $stmt = $pdo->prepare('DELETE FROM notifications WHERE id = ?');
    $stmt->execute([$notificationId]);

    return $stmt->rowCount();
}

function admin_notifications_clear_all(PDO $pdo): int
{
    admin_notifications_delete_related($pdo);
    $deleted = $pdo->exec('DELETE FROM notifications');

    return is_int($deleted) ? $deleted : 0;
}

$adminSettings = function_exists('getAdminSettings') && $pdo ? getAdminSettings($pdo) : [];
$welcomePmSenderName = '';
if ($pdo && $tab === 'site' && $siteGroup === 'settings' && (int) ($adminSettings['notif_welcome_pm_sender_id'] ?? 0) > 0) {
    $senderStmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $senderStmt->execute([(int) $adminSettings['notif_welcome_pm_sender_id']]);
    $welcomePmSenderName = (string) ($senderStmt->fetchColumn() ?: '');
}
$settingsSchema = admin_notification_settings_schema();
$flatSettingsSchema = admin_notification_flat_settings_schema();
$emailSettingsSchema = admin_notification_email_settings_schema();
$bulkEmailSettingsSchema = admin_notification_bulk_email_settings_schema();
$accountEmailCatalog = \App\Engine\Email\AccountEmailService::catalog();
$accountEmailAllowedVariables = \App\Engine\Email\AccountEmailService::allowedVariables();
$accountEmailRequiredVariables = \App\Engine\Email\AccountEmailService::requiredVariables();
$adminEmailCatalog = \App\Engine\Email\AdminEmailService::catalog();
$adminEmailAllowedVariables = \App\Engine\Email\AdminEmailService::allowedVariables();
$adminEmailRequiredVariables = \App\Engine\Email\AdminEmailService::requiredVariables();
$accountEmailSystemEnabled = admin_notification_bool($adminSettings, 'account_email_system_enabled', '1');
$accountEmailStats = ['total' => count($accountEmailCatalog), 'enabled' => 0, 'disabled' => 0];
foreach ($accountEmailCatalog as $accountTemplateKey => $accountTemplate) {
    $accountEnabledKey = \App\Engine\Email\AccountEmailService::settingKey((string) $accountTemplateKey, 'enabled');
    if (admin_notification_bool($adminSettings, $accountEnabledKey, (string) ($accountTemplate['enabled'] ?? '1'))) {
        $accountEmailStats['enabled']++;
    } else {
        $accountEmailStats['disabled']++;
    }
}
$adminEmailStats = ['total' => count($adminEmailCatalog), 'enabled' => 0, 'disabled' => 0];
foreach ($adminEmailCatalog as $adminTemplateKey => $adminTemplate) {
    $adminEnabledKey = \App\Engine\Email\AdminEmailService::settingKey((string) $adminTemplateKey, 'enabled');
    if (admin_notification_bool($adminSettings, $adminEnabledKey, (string) ($adminTemplate['enabled'] ?? '1'))) {
        $adminEmailStats['enabled']++;
    } else {
        $adminEmailStats['disabled']++;
    }
}
$accountEmailPreviewPayload = admin_notification_account_email_sample_payload($adminSettings, (string) ($_SESSION['_auth_user_email'] ?? ''));
$adminEmailPreviewPayload = \App\Engine\Email\AdminEmailService::samplePayload($adminSettings);
$bulkEmailContentService = new \App\Modules\Notifications\Services\BulkEmailContentService();
$bulkEmailCampaignService = new \App\Modules\Notifications\Services\BulkEmailCampaignService($bulkEmailContentService);
$bulkEmailSchemaReady = $pdo instanceof PDO && $bulkEmailCampaignService->schemaReady($pdo);
$bulkEmailEligibleCount = 0;
$bulkEmailActiveCampaign = null;
$bulkEmailHistory = [];
if ($bulkEmailSchemaReady) {
    try {
        $bulkEmailEligibleCount = $bulkEmailCampaignService->eligibleRecipientCount($pdo);
        $bulkEmailActiveCampaign = $bulkEmailCampaignService->activeCampaign($pdo);
        $bulkEmailHistory = $bulkEmailCampaignService->history($pdo, 20);
    } catch (Throwable $e) {
        $bulkEmailSchemaReady = false;
    }
}
$bulkEmailQueueSnapshot = $bulkEmailSchemaReady ? $bulkEmailCampaignService->queueSnapshot($pdo) : ['pending' => 0, 'processing' => 0, 'failed' => 0];
$bulkEmailCronSnapshot = $bulkEmailCampaignService->latestCronRun($pdo);
$bulkEmailWorkerEnabled = admin_notification_bool($adminSettings, 'notif_bulk_email_enabled', '1');
$bulkEmailBatchSize = admin_notification_int($adminSettings, 'notif_bulk_email_batch_size', 100, 1, 200);
$bulkEmailMaxAttempts = admin_notification_int($adminSettings, 'notif_bulk_email_max_attempts', 3, 1, 10);
$bulkEmailCronStatus = (string) ($bulkEmailCronSnapshot['status'] ?? 'missing');
$bulkEmailCronStatusLabel = match ($bulkEmailCronStatus) {
    'success' => 'Başarılı',
    'warning' => 'Uyarı',
    'error' => 'Hatalı',
    default => 'Henüz çalışmadı',
};
$bulkEmailCronResult = is_array($bulkEmailCronSnapshot['context']['result'] ?? null)
    ? $bulkEmailCronSnapshot['context']['result']
    : [];
$bulkEmailCanDispatch = function_exists('userHasPermission') && $pdo instanceof PDO
    ? userHasPermission($pdo, $currentUserId, 'notifications.dispatch')
    : false;
$bulkEmailApiEndpoint = rtrim((string) ($baseUri ?? ''), '/') . '/admin/api/bulk-email-campaigns.php';
$adminRegistrationSiteTemplate = function_exists('usersAdminRegistrationSiteTemplate')
    ? usersAdminRegistrationSiteTemplate($adminSettings)
    : [
        'template_key' => 'registration_admin_notice',
        'name' => 'Yeni Kullanıcı Kaydı Admin Bildirimi',
        'description' => 'Yeni üyelik oluştuğunda admin ve yetkili hesapların bildirim merkezine düşer.',
        'type' => 'system',
        'title_template' => 'Yeni kullanıcı kaydı',
        'message_template' => '{{username}} ({{email}}) yeni hesap oluşturdu. Durum: {{user_status}}',
        'link_template' => '{{admin_link}}',
    ];
$adminRegistrationSiteVariables = function_exists('usersAdminRegistrationSiteAllowedVariables')
    ? usersAdminRegistrationSiteAllowedVariables()
    : [
        'site_name' => 'Site adı',
        'username' => 'Yeni kullanıcının adı',
        'email' => 'Yeni kullanıcının e-posta adresi',
        'user_id' => 'Yeni kullanıcı ID değeri',
        'user_status' => 'Kullanıcının kayıt sonrası durumu',
        'approval_status' => 'Yönetici onayı bilgisi',
        'admin_link' => 'Admin panelindeki kullanıcı düzenleme bağlantısı',
        'link' => 'Admin bağlantısı kısayolu',
    ];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    $action = (string) ($_POST['action'] ?? '');
    $drawerRequest = $notificationDrawerMode && in_array($action, ['save_content', 'reset_content', 'test_content'], true) && adminIsAjaxRequest();
    if (!verify_csrf_token($_POST['_token'] ?? '')) {
        if ($drawerRequest) {
            sendJsonResponse(419, false, 'Güvenlik doğrulaması başarısız.', [], 'csrf_token_invalid');
        }
        if (in_array($action, ['delete', 'clear_all'], true)) {
            adminLogCleanupRespond(false, 'Güvenlik doğrulaması başarısız.', 'notifications.php?tab=history', 403);
        }

        flash('error', 'Güvenlik hatası.');
        admin_notification_redirect('notifications.php?tab=' . $tab);
    }

    $completeContentOperation = static function (string $message, string $location) use ($drawerRequest): never {
        if ($drawerRequest) {
            sendJsonResponse(200, true, $message);
        }
        flash('success', $message);
        admin_notification_redirect($location);
    };

    try {
        if ($action === 'test_content') {
            $_POST['_center_test_context'] = '1';
            $recipientStmt = $pdo->prepare('SELECT email FROM users WHERE id=?');
            $recipientStmt->execute([$currentUserId]);
            $_POST = array_replace($_POST, admin_notification_center_test_post($_POST, $adminSettings, notificationTemplateList($pdo), (string) $recipientStmt->fetchColumn()));
            $action = (string) $_POST['action'];
        }
        if ($action === 'reset_content') {
            $returnUrl = admin_notification_center_save_content($pdo, admin_notification_center_default_content_source($_POST, $adminSettings), $adminSettings);
            $completeContentOperation('Bu kanalın metni varsayılana döndürüldü. Kanal seçimleri ve gönderen hesap korundu.', $returnUrl);
        }
        if ($action === 'purge_expired_notifications') {
            $days = admin_notification_int($adminSettings, 'notif_retention_days', 30, 0, 3650);
            adminRunLogCleanup($pdo, [
                'action_type' => 'notification_records_deleted', 'scope' => 'all', 'allowed_scopes' => ['all'],
                'permission' => 'notifications.manage', 'permission_message' => 'Bildirimleri yönetme izni gerekli.',
                'redirect_url' => 'notifications.php?tab=delivery', 'source' => 'notification_retention', 'activity_subject' => 'notifications',
                'delete' => static fn (PDO $connection): int => (new \App\Modules\Notifications\Services\NotificationRetentionService())->purge($connection, $days),
                'context' => ['action' => 'purge_expired_notifications', 'retention_days' => $days],
                'success_message' => static fn (int $deleted): string => $deleted > 0 ? $deleted . ' eski bildirim ve bağlı kayıtları temizlendi.' : 'Temizlenecek eski bildirim bulunmuyor.',
            ]);
        }
        if ($action === 'save_channels') {
            admin_notification_center_save_channels($pdo, $_POST, $adminSettings);
            flash('success', 'Gönderim kanalları kaydedildi.');
            admin_notification_redirect('notifications.php?tab=rules');
        }
        if ($action === 'save_content') {
            $returnUrl = admin_notification_center_save_content($pdo, $_POST, $adminSettings);
            $completeContentOperation('Bildirim içeriği kaydedildi. Gönderim kanalları korundu.', $returnUrl);
        }
        if ($action === 'save_infrastructure') {
            $values = [];
            foreach ($flatSettingsSchema as $item) {
                if (in_array($item['key'], ['notif_welcome_enabled', 'notif_welcome_msg', 'notif_system_sender', 'notif_welcome_pm_enabled', 'notif_welcome_pm_sender_id', 'notif_welcome_pm_body'], true)) continue;
                $values[$item['key']] = admin_notification_save_value($item, $_POST);
            }
            foreach (array_merge($emailSettingsSchema, [['key' => 'account_email_system_enabled', 'type' => 'bool', 'default' => '1']]) as $item) {
                $values[$item['key']] = admin_notification_save_value($item, $_POST);
            }
            if ($values['notif_email_channel_ready'] === '1' && !notificationTemplateEmailSchemaReady($pdo)) {
                throw new InvalidArgumentException('E-posta kuyruğu açılmadan önce Veritabanı Senkronizasyonu çalıştırılmalı.');
            }
            admin_notification_save_setting_values($pdo, $values);
            flash('success', 'Altyapı ve görünüm ayarları kaydedildi.');
            admin_notification_redirect('notifications.php?tab=delivery');
        }
        if (in_array($action, ['save_site_settings', 'send_admin_registration_site_test', 'reset_admin_registration_site_template'], true)) {
            if ($action === 'reset_admin_registration_site_template') {
                $adminRegistrationDefaults = function_exists('usersAdminRegistrationSiteTemplateDefaults')
                    ? usersAdminRegistrationSiteTemplateDefaults()
                    : [
                        'name' => 'Yeni Kullanıcı Kaydı Admin Bildirimi',
                        'description' => 'Yeni üyelik oluştuğunda admin ve yetkili hesapların bildirim merkezine düşer.',
                        'type' => 'system',
                        'title_template' => 'Yeni kullanıcı kaydı',
                        'message_template' => '{{username}} ({{email}}) yeni hesap oluşturdu. Durum: {{user_status}}',
                        'link_template' => '{{admin_link}}',
                    ];
                $siteSettings = admin_notification_admin_registration_site_setting_values($adminRegistrationDefaults, '1');
                admin_notification_save_setting_values($pdo, $siteSettings);
                $adminSettings = array_replace($adminSettings, $siteSettings);
                if (function_exists('usersAdminRegistrationSiteTemplate')) {
                    $adminRegistrationSiteTemplate = usersAdminRegistrationSiteTemplate($adminSettings);
                }

                flash('success', 'Yeni kullanıcı kayıt admin bildirimi varsayılana döndürüldü.');
                admin_notification_redirect('notifications.php?tab=site#admin-registration-site');
            }

            $adminRegistrationEnabled = isset($_POST['notif_admin_registration_site_enabled']) ? '1' : '0';
            $adminRegistrationSiteInput = admin_notification_admin_registration_site_input($_POST, $adminRegistrationSiteTemplate);
            admin_notification_validate_admin_registration_site_template($adminRegistrationSiteInput);

            if ($action === 'send_admin_registration_site_test') {
                if ($currentUserId <= 0) {
                    throw new RuntimeException('Test bildirimi için aktif admin hesabı bulunamadı.');
                }

                $preview = admin_notification_render_admin_registration_site_preview($adminRegistrationSiteInput, $adminSettings);
                admin_notification_insert(
                    $pdo,
                    $currentUserId,
                    mb_substr('Test: ' . $preview['title'], 0, 255),
                    $preview['message'],
                    $preview['type'],
                    $preview['link'] !== '' ? $preview['link'] : null,
                    true,
                    ['in_app'],
                    [
                        'source' => 'admin_registration_site_test',
                        'event_key' => 'registration_admin_notice',
                        'template_key' => 'registration_admin_notice',
                        'recipient_type' => 'admin',
                        'actor_user_id' => $currentUserId,
                    ]
                );

                $completeContentOperation('Admin kayıt bildirimi testi kendi hesabınıza gönderildi.', 'notifications.php?tab=site#admin-registration-site');
            }

            $siteSettings = admin_notification_admin_registration_site_setting_values($adminRegistrationSiteInput, $adminRegistrationEnabled);
            admin_notification_save_setting_values($pdo, $siteSettings);
            $adminSettings = array_replace($adminSettings, $siteSettings);
            if (function_exists('usersAdminRegistrationSiteTemplate')) {
                $adminRegistrationSiteTemplate = usersAdminRegistrationSiteTemplate($adminSettings);
            }

            flash('success', 'Yeni kullanıcı kayıt admin bildirimi kaydedildi.');
            admin_notification_redirect('notifications.php?tab=site#admin-registration-site');
        }

        if ($action === 'create') {
            if (!admin_notification_bool($adminSettings, 'notif_center_enabled', '1')) {
                throw new RuntimeException('Bildirim merkezi kapalı olduğu için yeni bildirim gönderilemez.');
            }

            $title = trim((string) ($_POST['title'] ?? ''));
            $message = trim((string) ($_POST['message'] ?? ''));
            $type = trim((string) ($_POST['type'] ?? ($adminSettings['notif_default_type'] ?? 'info')));
            $link = trim((string) ($_POST['link'] ?? ''));
            $userId = admin_notification_parse_target_user_id($_POST['target_user_id'] ?? '');
            $defaultLink = trim((string) ($adminSettings['notif_default_link'] ?? ''));
            $maxTitleLength = admin_notification_int($adminSettings, 'notif_max_title_length', 120, 20, 255);
            $maxMessageLength = admin_notification_int($adminSettings, 'notif_max_message_length', 800, 80, 5000);

            if ($title === '' || $message === '') {
                throw new RuntimeException('Başlık ve mesaj alanları zorunludur.');
            }
            if (mb_strlen($title) > $maxTitleLength) {
                throw new RuntimeException("Başlık en fazla {$maxTitleLength} karakter olabilir.");
            }
            if (mb_strlen($message) > $maxMessageLength) {
                throw new RuntimeException("Mesaj en fazla {$maxMessageLength} karakter olabilir.");
            }

            $validTypes = array_keys(admin_notification_types());
            if (!in_array($type, $validTypes, true)) {
                $type = 'info';
            }

            if ($userId !== null) {
                if (!admin_notification_bool($adminSettings, 'notif_allow_direct_messages', '1')) {
                    throw new RuntimeException('Kullanıcıya özel bildirim gönderimi kapalı.');
                }
                $target = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
                $target->execute([$userId]);
                if (!$target->fetchColumn()) {
                    throw new InvalidArgumentException('Hedef kullanıcı bulunamadı.');
                }
            } elseif (!admin_notification_bool($adminSettings, 'notif_allow_global_broadcasts', '1')) {
                throw new RuntimeException('Genel yayın gönderimi kapalı. Bir hedef kullanıcı ID girin.');
            }

            if ($link === '' && $defaultLink !== '') {
                $link = $defaultLink;
            }
            if (admin_notification_bool($adminSettings, 'notif_require_https_links', '0') && admin_notification_external_link_is_insecure($link)) {
                throw new RuntimeException('Harici bildirim linkleri HTTPS olmalıdır.');
            }

            admin_notification_insert($pdo, $userId, $title, $message, $type, $link !== '' ? $link : null, $type === 'system', null, [
                'source' => 'admin_manual_notification',
                'event_key' => 'manual_notification',
                'recipient_type' => $userId !== null ? 'user' : 'broadcast',
                'actor_user_id' => $currentUserId,
            ]);

            flash('success', 'Bildirim başarıyla gönderildi.');
            admin_notification_redirect('notifications.php?tab=history');
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            adminRunLogCleanup($pdo, [
                'action_type' => 'notification_records_deleted',
                'scope' => 'single',
                'allowed_scopes' => ['single'],
                'permission' => 'notifications.manage',
                'permission_message' => 'Bildirimleri yönetmek için gerekli izin hesabınıza tanımlanmamış.',
                'redirect_url' => 'notifications.php?tab=history',
                'source' => 'notification_history',
                'activity_subject' => 'notifications',
                'delete' => static fn (PDO $pdo): int => admin_notifications_delete_one($pdo, $id),
                'context' => [
                    'action' => 'delete',
                    'notification_id' => $id,
                ],
                'require_deleted' => true,
                'failure_message' => 'Silinecek bildirim bulunamadı.',
                'success_message' => 'Bildirim silindi.',
            ]);
        }

        if ($action === 'clear_all') {
            adminRunLogCleanup($pdo, [
                'action_type' => 'notification_records_deleted',
                'scope' => 'all',
                'allowed_scopes' => ['all'],
                'permission' => 'notifications.manage',
                'permission_message' => 'Bildirimleri yönetmek için gerekli izin hesabınıza tanımlanmamış.',
                'redirect_url' => 'notifications.php?tab=history',
                'source' => 'notification_history',
                'activity_subject' => 'notifications',
                'delete' => static fn (PDO $pdo): int => admin_notifications_clear_all($pdo),
                'context' => [
                    'action' => 'clear_all',
                ],
                'success_message' => static fn (int $deleted): string => $deleted > 0 ? 'Tüm bildirimler silindi.' : 'Silinecek bildirim bulunmuyor.',
            ]);
        }

        if (in_array($action, ['save_template', 'reset_template', 'delete_template', 'send_site_test', 'send_email_test'], true)) {
            $templateKey = strtolower(trim((string) ($_POST['template_key'] ?? '')));
            if ($templateKey === '' && $action === 'save_template' && !empty($_POST['allow_create'])) {
                $templateKey = admin_notification_unique_template_key($pdo, (string) ($_POST['name'] ?? ''));
                $_POST['template_key'] = $templateKey;
            }
            $channel = (string) ($_POST['channel'] ?? ($tab === 'email' ? 'email' : 'site'));
            if (!in_array($channel, ['site', 'email'], true)) {
                $channel = 'site';
            }
            $channelRedirect = $channel === 'email'
                ? 'notifications.php?tab=email&email_group=events'
                : 'notifications.php?tab=site&manual=1';
            if ($templateKey === '') {
                throw new RuntimeException('Bildirim metni anahtarı eksik.');
            }
            if (
                $channel === 'email'
                && in_array($action, ['save_template', 'reset_template', 'send_email_test'], true)
                && function_exists('notificationTemplateEmailSchemaReady')
                && !notificationTemplateEmailSchemaReady($pdo)
            ) {
                throw new RuntimeException('E-posta metin alanları henüz hazır değil. Admin Panel > Veritabanı Senkronizasyonu çalıştırılmalı.');
            }

            if ($action === 'reset_template') {
                if (!notificationTemplateReset($pdo, $templateKey, $channel)) {
                    throw new RuntimeException('Bildirim metni varsayılana döndürülemedi.');
                }
                flash('success', 'Bildirim metni varsayılana döndürüldü.');
                admin_notification_redirect($channelRedirect . '#' . admin_notification_template_anchor($templateKey));
            }

            if ($action === 'delete_template') {
                if (!notificationTemplateDelete($pdo, $templateKey)) {
                    throw new RuntimeException('Varsayılan bildirim metinleri silinemez.');
                }
                flash('success', 'Bildirim metni silindi.');
                admin_notification_redirect($channelRedirect);
            }

            $templateInput = admin_notification_template_input($_POST);
            if ($channel === 'email' && in_array($action, ['save_template', 'send_email_test'], true)) {
                admin_notification_validate_notification_email_variables(
                    $templateKey,
                    $templateInput,
                    $action === 'send_email_test' || !empty($templateInput['email_enabled'])
                );
            }

            if ($action === 'send_site_test') {
                if ($currentUserId <= 0) {
                    throw new RuntimeException('Test bildirimi için aktif admin hesabı bulunamadı.');
                }

                $errors = notificationTemplateValidate($templateInput);
                if (!empty($errors)) {
                    throw new RuntimeException(implode(' ', $errors));
                }

                $samplePayload = notificationTemplateSamplePayload();
                $samplePayload['recipient_name'] = (string) ($_SESSION['_auth_user_name'] ?? 'Admin');
                $preview = notificationTemplatePreview($templateInput, $samplePayload);
                $validTypes = array_keys(admin_notification_types());
                $testType = in_array($preview['type'], $validTypes, true) ? $preview['type'] : 'info';
                $testTitle = mb_substr('Test: ' . $preview['title'], 0, 255);

                admin_notification_insert(
                    $pdo,
                    $currentUserId,
                    $testTitle,
                    $preview['message'],
                    $testType,
                    $preview['link'] !== '' ? $preview['link'] : null,
                    $testType === 'system',
                    ['in_app'],
                    [
                        'source' => 'admin_site_notification_test',
                        'event_key' => $templateKey,
                        'template_key' => $templateKey,
                        'recipient_type' => 'admin',
                        'actor_user_id' => $currentUserId,
                    ]
                );

                $completeContentOperation('Test bildirimi kendi hesabınıza gönderildi.', 'notifications.php?tab=site#' . admin_notification_template_anchor($templateKey));
            }

            if ($action === 'send_email_test') {
                if ($currentUserId <= 0) {
                    throw new RuntimeException('Test e-postası için aktif admin hesabı bulunamadı.');
                }
                $sent = notificationEmailQueueService()->sendTest($pdo, $currentUserId, $templateKey, $templateInput, $adminSettings);
                if (!$sent) {
                    $mailResult = function_exists('appLastMailResult') ? appLastMailResult() : [];
                    $detail = admin_notification_mail_diagnostic($mailResult, [(string) ($adminSettings['smtp_password'] ?? '')]);
                    throw new RuntimeException('Olay e-posta testi gönderilemedi.' . ($detail !== '' ? ' ' . $detail : ''));
                }

                $completeContentOperation('Test e-postası admin hesabınızın e-posta adresine gönderildi.', 'notifications.php?tab=email&email_group=events#' . admin_notification_template_anchor($templateKey));
            }

            $saved = notificationTemplateSave($pdo, $templateKey, $templateInput);
            if (!$saved) {
                throw new RuntimeException('Bildirim metni kaydedilemedi.');
            }

            flash('success', 'Bildirim metni kaydedildi.');
            admin_notification_redirect($channelRedirect . '#' . admin_notification_template_anchor($templateKey));
        }

        if ($action === 'save_settings') {
            $settingValues = [];
            foreach ($flatSettingsSchema as $settingItem) {
                $value = admin_notification_save_value($settingItem, $_POST);
                $settingValues[$settingItem['key']] = $value;
                $adminSettings[$settingItem['key']] = $value;
            }
            \App\Modules\Messages\Services\WelcomeMessageService::validateSettings($pdo, $settingValues);
            admin_notification_save_setting_values($pdo, $settingValues);

            flash('success', 'Site içi bildirim ayarları kaydedildi.');
            admin_notification_redirect('notifications.php?tab=site&site_group=settings');
        }

        if ($action === 'save_bulk_email_settings') {
            $bulkSettingValues = [];
            foreach ($bulkEmailSettingsSchema as $settingItem) {
                $value = admin_notification_save_value($settingItem, $_POST);
                $bulkSettingValues[$settingItem['key']] = $value;
                $adminSettings[$settingItem['key']] = $value;
            }
            admin_notification_save_setting_values($pdo, $bulkSettingValues);
            if (function_exists('logActivity')) {
                logActivity($pdo, 'bulk_email_settings_updated', 'admin_settings', null, ['settings' => $bulkSettingValues]);
            }
            if (function_exists('adminAuditLogger')) {
                adminAuditLogger()->logAction($pdo, 'bulk_email_settings_updated', 'admin_settings', 0, 'Toplu e-posta ayarları güncellendi', [], $bulkSettingValues, false);
            }

            flash('success', 'Toplu e-posta ayarları kaydedildi.');
            admin_notification_redirect('notifications.php?tab=email&email_group=bulk');
        }

        if ($action === 'save_email_settings') {
            if (
                isset($_POST['notif_email_channel_ready'])
                && function_exists('notificationTemplateEmailSchemaReady')
                && !notificationTemplateEmailSchemaReady($pdo)
            ) {
                throw new RuntimeException('E-posta kanalı açılmadan önce Admin Panel > Veritabanı Senkronizasyonu çalıştırılmalı.');
            }

            $emailSettingValues = [];
            foreach (admin_notification_email_settings_schema() as $settingItem) {
                $value = admin_notification_save_value($settingItem, $_POST);
                $emailSettingValues[$settingItem['key']] = $value;
                $adminSettings[$settingItem['key']] = $value;
            }
            admin_notification_save_setting_values($pdo, $emailSettingValues);

            flash('success', 'E-posta bildirim ayarları kaydedildi.');
            admin_notification_redirect('notifications.php?tab=email&email_group=settings');
        }

        if ($action === 'save_account_email_settings') {
            $value = isset($_POST['account_email_system_enabled']) ? '1' : '0';
            admin_notification_save_setting_values($pdo, ['account_email_system_enabled' => $value]);
            $adminSettings['account_email_system_enabled'] = $value;

            flash('success', 'Hesap e-posta genel ayarı kaydedildi.');
            admin_notification_redirect('notifications.php?tab=email&email_group=account#account-email-settings');
        }

        if (in_array($action, ['save_account_email_template', 'send_account_email_test'], true)) {
            $accountTemplateKey = trim((string) ($_POST['account_email_template_key'] ?? ''));
            if (!isset($accountEmailCatalog[$accountTemplateKey])) {
                throw new RuntimeException('Geçersiz hesap e-posta şablonu.');
            }

            $enabledKey = \App\Engine\Email\AccountEmailService::settingKey($accountTemplateKey, 'enabled');
            $subjectKey = \App\Engine\Email\AccountEmailService::settingKey($accountTemplateKey, 'subject');
            $bodyKey = \App\Engine\Email\AccountEmailService::settingKey($accountTemplateKey, 'body');
            $enabledValue = isset($_POST[$enabledKey]) ? '1' : '0';
            $subjectValue = trim((string) ($_POST[$subjectKey] ?? $accountEmailCatalog[$accountTemplateKey]['subject']));
            $bodyValue = (string) ($_POST[$bodyKey] ?? $accountEmailCatalog[$accountTemplateKey]['body']);

            admin_notification_validate_account_email_copy($accountTemplateKey, $subjectValue, $bodyValue, true);

            if ($action === 'save_account_email_template') {
                admin_notification_save_setting_values($pdo, [
                    $enabledKey => $enabledValue,
                    $subjectKey => $subjectValue,
                    $bodyKey => $bodyValue,
                ]);

                flash('success', 'Hesap e-posta şablonu kaydedildi.');
                admin_notification_redirect('notifications.php?tab=email&email_group=account#' . admin_notification_account_email_anchor($accountTemplateKey));
            }

            $recipient = trim((string) ($_POST['account_email_test_recipient'] ?? ''));
            if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Geçerli bir test e-posta adresi girin.');
            }

            $testSettings = $adminSettings;
            $testSettings[$enabledKey] = $enabledValue;
            $testSettings[$subjectKey] = $subjectValue;
            $testSettings[$bodyKey] = $bodyValue;
            $ok = accountEmailService($pdo)->send($accountTemplateKey, $recipient, admin_notification_account_email_sample_payload($adminSettings, $recipient), [
                'force' => true,
                'enabled' => '1',
                'subject' => $subjectValue,
                'body' => $bodyValue,
                'settings' => $testSettings,
            ]);
            if (!$ok) {
                $mailResult = function_exists('appLastMailResult') ? appLastMailResult() : [];
                $detail = admin_notification_mail_diagnostic($mailResult, [(string) ($testSettings['smtp_password'] ?? '')]);
                throw new RuntimeException('Hesap e-posta testi gönderilemedi.' . ($detail !== '' ? ' ' . $detail : ''));
            }

            $completeContentOperation('Hesap e-posta testi gönderildi: ' . $recipient, 'notifications.php?tab=email&email_group=account#' . admin_notification_account_email_anchor($accountTemplateKey));
        }

        if (in_array($action, ['save_admin_email_template', 'send_admin_email_test'], true)) {
            $adminTemplateKey = trim((string) ($_POST['admin_email_template_key'] ?? ''));
            if (!isset($adminEmailCatalog[$adminTemplateKey])) {
                throw new RuntimeException('Geçersiz yönetici e-posta şablonu.');
            }

            $enabledKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'enabled');
            $subjectKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'subject');
            $bodyKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'body');
            $actionLabelKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'action_label');
            $enabledValue = isset($_POST[$enabledKey]) ? '1' : '0';
            $subjectValue = trim((string) ($_POST[$subjectKey] ?? $adminEmailCatalog[$adminTemplateKey]['subject']));
            $bodyValue = \App\Engine\Email\AdminEmailService::bodyForEditor(
                $adminTemplateKey,
                (string) ($_POST[$bodyKey] ?? $adminEmailCatalog[$adminTemplateKey]['body'])
            );
            $actionLabelValue = trim((string) ($_POST[$actionLabelKey] ?? $adminEmailCatalog[$adminTemplateKey]['action_label']));

            admin_notification_validate_admin_email_copy($adminTemplateKey, $subjectValue, $bodyValue, $actionLabelValue, true);

            if ($action === 'save_admin_email_template') {
                admin_notification_save_setting_values($pdo, [
                    $enabledKey => $enabledValue,
                    $subjectKey => $subjectValue,
                    $bodyKey => $bodyValue,
                    $actionLabelKey => $actionLabelValue,
                ]);

                flash('success', 'Yönetici e-posta şablonu kaydedildi.');
                admin_notification_redirect('notifications.php?tab=email&email_group=admin#admin-email-' . rawurlencode($adminTemplateKey));
            }

            $recipient = trim((string) ($_POST['admin_email_test_recipient'] ?? ''));
            if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Geçerli bir test e-posta adresi girin.');
            }

            $testSettings = $adminSettings;
            $testSettings[$enabledKey] = $enabledValue;
            $testSettings[$subjectKey] = $subjectValue;
            $testSettings[$bodyKey] = $bodyValue;
            $testSettings[$actionLabelKey] = $actionLabelValue;
            $ok = adminEmailService($pdo)->sendTest($adminTemplateKey, $recipient, $adminEmailPreviewPayload, [
                'force' => true,
                'enabled' => '1',
                'subject' => $subjectValue,
                'body' => $bodyValue,
                'action_label' => $actionLabelValue,
                'settings' => $testSettings,
            ]);
            if (!$ok) {
                $mailResult = function_exists('appLastMailResult') ? appLastMailResult() : [];
                $detail = admin_notification_mail_diagnostic($mailResult, [(string) ($testSettings['smtp_password'] ?? '')]);
                throw new RuntimeException('Yönetici e-posta testi gönderilemedi.' . ($detail !== '' ? ' ' . $detail : ''));
            }

            $completeContentOperation('Yönetici e-posta testi gönderildi: ' . $recipient, 'notifications.php?tab=email&email_group=admin#admin-email-' . rawurlencode($adminTemplateKey));
        }
    } catch (Throwable $e) {
        $failureMessage = (in_array($action, ['create', 'save_settings', 'save_channels', 'save_content', 'reset_content', 'test_content', 'save_infrastructure'], true) || ($_POST['_center_test_context'] ?? '') === '1') && !($e instanceof PDOException) && ($e instanceof InvalidArgumentException || $e instanceof RuntimeException && $action !== 'save_settings')
            ? $e->getMessage()
            : safeErrorMessage($e);
        if ($drawerRequest) {
            $errorCode = match ($action) {
                'save_content' => 'notification_save_failed',
                'reset_content' => 'notification_reset_failed',
                default => 'notification_test_failed',
            };
            sendJsonResponse(422, false, $failureMessage, [], $errorCode);
        }
        flash('error', 'İşlem başarısız: ' . $failureMessage);
        $failureFragment = '';
        if (in_array($action, ['save_site_settings', 'send_admin_registration_site_test', 'reset_admin_registration_site_template'], true)) {
            $failureFragment = '#admin-registration-site';
        }
        if (isset($_POST['account_email_template_key'])) {
            $failureFragment = '#' . admin_notification_account_email_anchor((string) $_POST['account_email_template_key']);
            $emailGroup = 'account';
        }
        if (isset($_POST['admin_email_template_key'])) {
            $failureFragment = '#admin-email-' . rawurlencode((string) $_POST['admin_email_template_key']);
            $emailGroup = 'admin';
        }
        if (($tab === 'email' || (string) ($_POST['channel'] ?? '') === 'email') && isset($_POST['template_key'])) {
            $failureFragment = '#' . admin_notification_template_anchor((string) $_POST['template_key']);
            $emailGroup = 'events';
        }
        $failureTarget = $tab === 'email'
            ? 'notifications.php?tab=email&email_group=' . rawurlencode($emailGroup)
            : 'notifications.php?tab=' . $tab;
        if ($action === 'save_settings') {
            $failureTarget = 'notifications.php?tab=delivery';
        }
        if ($action === 'save_channels') {
            $failureTarget = 'notifications.php?tab=rules';
        }
        if ($action === 'save_infrastructure') {
            $failureTarget = 'notifications.php?tab=delivery';
        }
        if (in_array($action, ['save_content', 'reset_content', 'test_content'], true)) {
            $failureTarget = admin_notification_center_editor_url((string) ($_POST['content_kind'] ?? ''), (string) ($_POST['content_key'] ?? ''), (string) ($_POST['content_channel'] ?? ''));
        }
        if ($manualTemplateMode && $tab === 'site') {
            $failureTarget = 'notifications.php?tab=site&manual=1';
        }
        admin_notification_redirect($failureTarget . $failureFragment);
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = admin_notification_int($adminSettings, 'notif_history_per_page', 10, 5, 100);
$offset = ($page - 1) * $perPage;
$previewLength = admin_notification_int($adminSettings, 'notif_history_message_preview', 140, 40, 500);
$maxTitleLength = admin_notification_int($adminSettings, 'notif_max_title_length', 120, 20, 255);
$maxMessageLength = admin_notification_int($adminSettings, 'notif_max_message_length', 800, 80, 5000);
$defaultType = (string) ($adminSettings['notif_default_type'] ?? 'info');
$defaultLink = (string) ($adminSettings['notif_default_link'] ?? '');

$notifications = [];
$totalNotifications = 0;
$totalPages = 1;
$notificationTemplates = [];
$siteTemplateStats = ['active' => 0, 'enabled' => 0, 'disabled' => 0];
$emailTemplateStats = ['active' => 0, 'enabled' => 0, 'missing' => 0];
$composerTemplates = [];
$composerTemplatePayload = [];
$templatePreviewPayloads = ['__new' => notificationTemplateSamplePayload()];
$templatePreviewPayloads['admin_registration_site'] = admin_notification_admin_registration_site_sample_payload($adminSettings);
$emailQueueStats = ['total' => 0, 'queued' => 0, 'processing' => 0, 'sent' => 0, 'failed' => 0];
$currentAdminEmailRecipient = null;
$templateLoadError = null;
$templateSchemaNotice = null;
$emailTemplateSchemaReady = true;
$emailTemplateMissingColumns = [];

if ($pdo) {
    try {
        $statsRow = $pdo->query("
            SELECT
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END), 0) AS global_count,
                COALESCE(SUM(CASE WHEN user_id IS NOT NULL THEN 1 ELSE 0 END), 0) AS direct_count
            FROM notifications
        ")->fetch(PDO::FETCH_ASSOC) ?: [];
        $notificationStats['total'] = (int) ($statsRow['total_count'] ?? 0);
        $notificationStats['global'] = (int) ($statsRow['global_count'] ?? 0);
        $notificationStats['direct'] = (int) ($statsRow['direct_count'] ?? 0);

        $unreadRow = $pdo->query("
            SELECT COUNT(*) FROM notifications n
            WHERE NOT EXISTS (
                SELECT 1 FROM notification_reads nr WHERE nr.notification_id = n.id
            )
        ");
        $notificationStats['unread'] = (int) $unreadRow->fetchColumn();
        try {
            $emailQueueStats = notificationEmailQueueStats($pdo);
        } catch (Throwable $e) {
            error_log('Notification email queue stats skipped: ' . $e->getMessage());
        }
        if ($currentUserId > 0) {
            $currentAdminEmailRecipient = notificationEmailRecipient($pdo, $currentUserId);
        }
        if (function_exists('notificationTemplateMissingEmailColumns')) {
            $emailTemplateMissingColumns = notificationTemplateMissingEmailColumns($pdo);
            $emailTemplateSchemaReady = $emailTemplateMissingColumns === [];
            if (!$emailTemplateSchemaReady) {
                $templateSchemaNotice = 'E-posta metin kolonları bekliyor: ' . implode(', ', $emailTemplateMissingColumns) . '. Veritabanı Senkronizasyonu çalıştırıldığında e-posta metinleri kaydedilebilir hale gelir.';
            }
        }

    } catch (Throwable $e) { error_log('[silent-catch] ' . $e->getMessage()); }

    try {
        $notificationTemplates = notificationTemplateList($pdo);
        $composerTemplates = notificationTemplateList($pdo, true);
        foreach ($composerTemplates as $template) {
            $preview = notificationTemplatePreview($template);
            $composerTemplatePayload[(string) $template['template_key']] = [
                'type' => $preview['type'],
                'title' => $preview['title'],
                'message' => $preview['message'],
                'link' => $preview['link'],
            ];
        }
        foreach ($notificationTemplates as $template) {
            $templateKey = (string) $template['template_key'];
            $templatePreviewPayloads[$templateKey] = $template['sample_payload_array'] ?? notificationTemplateSamplePayload();
            if ((int) ($template['is_active'] ?? 1) === 1) {
                $siteTemplateStats['active']++;
                $emailTemplateStats['active']++;
            }
            if ((int) ($template['in_app_enabled'] ?? 1) === 1) {
                $siteTemplateStats['enabled']++;
            } else {
                $siteTemplateStats['disabled']++;
            }
            if ((int) ($template['email_enabled'] ?? 0) === 1) {
                $emailTemplateStats['enabled']++;
            }
            if (notificationTemplateEmailCopyErrors($template) !== []) {
                $emailTemplateStats['missing']++;
            }
        }
    } catch (Throwable $e) {
        $templateLoadError = safeErrorMessage($e, 'Bildirim metni yüklenemedi.');
        $notificationTemplates = array_values(notificationTemplateDefaults());
        $composerTemplates = array_values(array_filter(
            $notificationTemplates,
            static fn (array $template): bool => (int) ($template['is_active'] ?? 1) === 1 && (int) ($template['in_app_enabled'] ?? 1) === 1
        ));
        foreach ($composerTemplates as $template) {
            $preview = notificationTemplatePreview($template);
            $composerTemplatePayload[(string) $template['template_key']] = [
                'type' => $preview['type'],
                'title' => $preview['title'],
                'message' => $preview['message'],
                'link' => $preview['link'],
            ];
        }
        foreach ($notificationTemplates as $template) {
            $templateKey = (string) $template['template_key'];
            $templatePreviewPayloads[$templateKey] = $template['sample_payload_array'] ?? $template['sample_payload'] ?? notificationTemplateSamplePayload();
            if ((int) ($template['is_active'] ?? 1) === 1) {
                $siteTemplateStats['active']++;
                $emailTemplateStats['active']++;
            }
            if ((int) ($template['in_app_enabled'] ?? 1) === 1) {
                $siteTemplateStats['enabled']++;
            } else {
                $siteTemplateStats['disabled']++;
            }
            if ((int) ($template['email_enabled'] ?? 0) === 1) {
                $emailTemplateStats['enabled']++;
            }
            if (notificationTemplateEmailCopyErrors($template) !== []) {
                $emailTemplateStats['missing']++;
            }
        }
    }
}

if ($pdo && $tab === 'history') {
    try {
        $countStmt = $pdo->query("SELECT COUNT(*) FROM notifications");
        $totalNotifications = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalNotifications / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $targetIsAdminSql = '0 AS target_is_admin';
        try {
            if (
                function_exists('adminTableExists')
                && function_exists('adminColumnExists')
                && adminTableExists($pdo, 'user_group_members')
                && adminTableExists($pdo, 'user_groups')
                && adminTableExists($pdo, 'user_group_permissions')
                && adminColumnExists($pdo, 'user_group_members', 'user_id')
                && adminColumnExists($pdo, 'user_group_members', 'group_id')
                && adminColumnExists($pdo, 'user_groups', 'id')
                && adminColumnExists($pdo, 'user_groups', 'slug')
                && adminColumnExists($pdo, 'user_groups', 'is_active')
                && adminColumnExists($pdo, 'user_group_permissions', 'group_id')
                && adminColumnExists($pdo, 'user_group_permissions', 'permission_key')
                && adminColumnExists($pdo, 'user_group_permissions', 'permission_value')
            ) {
                $targetIsAdminSql = "CASE WHEN n.user_id IS NOT NULL AND EXISTS (
                    SELECT 1
                    FROM user_group_members rgm
                    INNER JOIN user_groups rg ON rg.id = rgm.group_id
                    LEFT JOIN user_group_permissions rgp
                        ON rgp.group_id = rg.id
                       AND rgp.permission_value = 1
                       AND rgp.permission_key IN ('*', 'admin.access')
                    WHERE rgm.user_id = n.user_id
                      AND rg.is_active = 1
                      AND (rg.slug = 'admin' OR rgp.permission_key IS NOT NULL)
                    LIMIT 1
                ) THEN 1 ELSE 0 END AS target_is_admin";
            }
        } catch (Throwable $e) {
            $targetIsAdminSql = '0 AS target_is_admin';
        }

        $stmt = $pdo->prepare("SELECT n.*, u.username AS target_username, {$targetIsAdminSql} FROM notifications n LEFT JOIN users u ON n.user_id = u.id ORDER BY n.created_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        flash('error', 'Bildirimler yüklenemedi: ' . safeErrorMessage($e));
    }
}


$successMsg = get_flash('success');
$errorMsg = get_flash('error');
require_once __DIR__ . '/header.php';
if ($manualTemplateMode && $tab === 'site') {
    $automaticKeys = array_keys((new \App\Modules\Notifications\Services\NotificationPreferenceService())->eventDefinitions());
    $notificationTemplates = array_values(array_filter($notificationTemplates, static fn (array $template): bool => !in_array((string) $template['template_key'], $automaticKeys, true)));
}
$csrfToken = csrf_token();
?>
<link rel="stylesheet" href="<?= asset_url('admin/assets/notification-workspace.css', $baseUri) ?>">
<link rel="stylesheet" href="<?= asset_url('admin/assets/notification-compact.css', $baseUri) ?>">

<?php if ($successMsg): ?>
<?= adminRenderAlert('', 'success', [
    'icon' => '',
    'class' => 'notification-flash notification-flash-success',
    'role' => 'status',
    'closable' => true,
    'close_class' => 'notification-flash-close',
    'close_label' => 'Uyarıyı kapat',
    'html' => '<span class="notification-flash-icon"><i class="bi bi-check2-circle"></i></span><span class="notification-flash-copy"><strong>İşlem tamamlandı</strong><span>' . htmlspecialchars($successMsg) . '</span></span>',
]) ?>
<?php endif; ?>
<?php if ($errorMsg): ?>
<?= adminRenderAlert('', 'danger', [
    'icon' => '',
    'class' => 'notification-flash notification-flash-error',
    'role' => 'alert',
    'closable' => true,
    'close_class' => 'notification-flash-close',
    'close_label' => 'Uyarıyı kapat',
    'html' => '<span class="notification-flash-icon"><i class="bi bi-exclamation-triangle"></i></span><span class="notification-flash-copy"><strong>İşlem tamamlanamadı</strong><span>' . htmlspecialchars($errorMsg) . '</span></span>',
]) ?>
<?php endif; ?>
<div class="notifications-page<?= $tab === 'email' && $emailGroup === 'bulk' ? ' is-bulk-center is-broadcast-center' : '' ?><?= $tab === 'history' ? ' is-history-center' : '' ?><?= $manualTemplateMode ? ' is-manual-templates' : '' ?>">
    <?= adminRenderPageHero('bi-bell', 'Bildirim merkezi', 'Bildirim Merkezi', 'Olayı seçin, gönderim kanalını belirleyin. Metinler ve teknik ayarlar ayrı yerlerde.', [], [
        'tag' => 'div',
        'actions_html' => $tab !== 'history' ? '' : '<div class="notif-stats" aria-label="Bildirim özeti">'
            . '<div class="notif-stat"><strong>' . (int) $notificationStats['total'] . '</strong><span>Toplam</span></div>'
            . '<div class="notif-stat"><strong>' . (int) $notificationStats['global'] . '</strong><span>Genel yayın</span></div>'
            . '<div class="notif-stat"><strong>' . (int) $notificationStats['direct'] . '</strong><span>Özel hedef</span></div>'
            . '<div class="notif-stat"><strong>' . (int) $notificationStats['unread'] . '</strong><span>Hiç okunmamış</span></div>'
            . '</div>',
    ]) ?>

    <div class="notif-tabs">
        <a href="notifications.php?tab=rules" class="ui-admin-btn <?= in_array($tab, ['rules', 'content'], true) ? 'ui-admin-btn-primary' : 'ui-admin-btn-outline' ?>"><i class="bi bi-grid-3x3-gap"></i> Otomatik bildirimler</a>
        <a href="notifications.php?tab=new" class="ui-admin-btn <?= $tab === 'new' || $manualTemplateMode ? 'ui-admin-btn-primary' : 'ui-admin-btn-outline' ?>"><i class="bi bi-send"></i> Toplu Site İçi Bildirim</a>
        <a href="notifications.php?tab=email&amp;email_group=bulk" class="ui-admin-btn <?= $tab === 'email' && $emailGroup === 'bulk' ? 'ui-admin-btn-primary' : 'ui-admin-btn-outline' ?>"><i class="bi bi-envelope-paper"></i> Toplu e-posta</a>
        <a href="notifications.php?tab=history" class="ui-admin-btn <?= $tab === 'history' ? 'ui-admin-btn-primary' : 'ui-admin-btn-outline' ?>">
            <i class="bi bi-clock-history"></i> Gönderim geçmişi
        </a>
        <a href="notifications.php?tab=delivery" class="ui-admin-btn <?= $tab === 'delivery' ? 'ui-admin-btn-primary' : 'ui-admin-btn-outline' ?>"><i class="bi bi-sliders"></i> Altyapı ve görünüm</a>
    </div>

    <?php if ($tab === 'rules'): require __DIR__ . '/partials/notification-rules.php'; endif; ?>
    <?php if ($tab === 'content'): require __DIR__ . '/partials/notification-content.php'; endif; ?>
    <?php if ($tab === 'delivery'): require __DIR__ . '/partials/notification-infrastructure.php'; endif; ?>

    <?php if ($tab === 'new'): ?>
        <div class="notif-card">
            <div class="notif-card-header">
                <div>
                    <h3>Toplu Site İçi Bildirim</h3>
                    <p>Alıcıları belirleyin, içeriği hazırlayın ve önizleyip gönderin. <a href="notifications.php?tab=site&amp;manual=1">Kayıtlı metinler</a></p>
                </div>
                <div class="notif-toolbar-badges">
                    <?= admin_notification_route_badges('site', [
                        'kind' => 'user',
                        'label' => 'Kullanıcı / Tüm Kullanıcılar',
                        'title' => 'Hedef kullanıcı ID girilirse tek kullanıcıya, boş bırakılırsa tüm kullanıcılara gider.',
                    ]) ?>
                    <?php if (!admin_notification_bool($adminSettings, 'notif_center_enabled', '1')): ?>
                        <span class="notif-badge notif-badge-user"><i class="bi bi-lock"></i> Merkez Kapalı</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="notification-broadcast-audience"><i class="bi bi-people" aria-hidden="true"></i><div><strong>Alıcılar</strong><span data-site-audience>Tüm kullanıcılar · site içi bildirim merkezinde görünür</span></div><span class="notification-broadcast-channel">Site içi bildirim</span></div>
            <form method="POST" action="notifications.php?tab=new" class="ui-admin-form notification-broadcast-composer" data-live-template-preview="1" data-channel-preview="site" data-template-key="__new" data-site-broadcast-form>
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="action" value="create">

                <div class="notification-broadcast-editor"><div class="notification-broadcast-section"><div><h4>İçerik</h4><small>Başlık ve kullanıcı mesajı</small></div></div><div class="notif-form-grid">
                    <?php if (!empty($composerTemplates)): ?>
                        <div class="notif-form-wide">
                            <label for="notificationTemplatePicker" class="ui-admin-form-label">Kayıtlı Metin</label>
                            <select id="notificationTemplatePicker" class="ui-admin-form-control">
                                <option value="">Kayıtlı metin kullanma</option>
                                <?php foreach ($composerTemplates as $template): ?>
                                    <option value="<?= htmlspecialchars((string) $template['template_key']) ?>"><?= htmlspecialchars((string) $template['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="notif-help">Kayıt seçildiğinde başlık, mesaj, tip ve link alanları doldurulur; göndermeden önce düzenleyebilirsiniz.</small>
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="siteBroadcastTitle" class="ui-admin-form-label">Başlık <span class="ui-admin-required" aria-hidden="true">*</span></label>
                        <input id="siteBroadcastTitle" type="text" name="title" class="ui-admin-form-control" required maxlength="<?= (int) $maxTitleLength ?>" placeholder="Örn: Sistem Bakımı">
                        <small class="notif-help">Maksimum <?= (int) $maxTitleLength ?> karakter.</small>
                    </div>
                    <div>
                        <label for="siteBroadcastType" class="ui-admin-form-label">Bildirim Tipi</label>
                        <select id="siteBroadcastType" name="type" class="ui-admin-form-control">
                            <?php foreach (admin_notification_types() as $typeKey => $typeMeta): ?>
                                <option value="<?= htmlspecialchars($typeKey) ?>" <?= $defaultType === $typeKey ? 'selected' : '' ?>><?= htmlspecialchars($typeMeta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="siteBroadcastTarget" class="ui-admin-form-label">Hedef Kullanıcı ID</label>
                        <input id="siteBroadcastTarget" type="text" inputmode="numeric" pattern="0*[1-9][0-9]*" name="target_user_id" class="ui-admin-form-control" placeholder="Boş bırakılırsa genel yayın" aria-describedby="siteBroadcastTargetHelp">
                        <small id="siteBroadcastTargetHelp" class="notif-help">Yalnızca rakam girin. Alan boşsa bildirim tüm kullanıcılara görünür.</small>
                    </div>
                    <div>
                        <label for="siteBroadcastLink" class="ui-admin-form-label">Bağlantı</label>
                        <input id="siteBroadcastLink" type="text" name="link" class="ui-admin-form-control" value="<?= htmlspecialchars($defaultLink) ?>" placeholder="/konu/ornek-baslik-123 veya https://...">
                        <small class="notif-help">Boş bırakılırsa ayarlardaki varsayılan link kullanılır.</small>
                    </div>
                    <div class="notif-form-wide">
                        <label for="siteBroadcastMessage" class="ui-admin-form-label">Mesaj İçeriği <span class="ui-admin-required" aria-hidden="true">*</span></label>
                        <textarea id="siteBroadcastMessage" name="message" class="ui-admin-form-control" rows="5" required maxlength="<?= (int) $maxMessageLength ?>" placeholder="Bildirim içeriğini buraya yazın..."></textarea>
                        <small class="notif-help">Maksimum <?= (int) $maxMessageLength ?> karakter.</small>
                    </div>
                </div>

                <div class="notif-form-footer notif-composer-actions">
                    <button type="submit" class="ui-admin-btn ui-admin-btn-primary" <?= admin_notification_bool($adminSettings, 'notif_center_enabled', '1') ? '' : 'disabled' ?>>
                        <i class="bi bi-send"></i> Gönderimi Başlat
                    </button>
                </div>
                </div>
                <aside class="notification-broadcast-preview" aria-label="Site içi bildirim önizlemesi">
                    <div class="notification-broadcast-section"><div><h4>Birebir Önizleme</h4><small data-site-preview-recipient>Tüm kullanıcılar</small></div></div>
                    <div class="notification-site-preview-card">
                        <div class="notification-site-preview-brand"><i class="bi bi-bell" aria-hidden="true"></i> <?= htmlspecialchars((string) ($adminSettings['site_name'] ?? 'Türk Mod')) ?><span>Şimdi</span></div>
                        <strong data-site-preview-title>Bildirim başlığı</strong>
                        <p data-site-preview-message>İçeriği yazdığınızda bildirim burada görünür.</p>
                        <span data-site-preview-link hidden></span>
                    </div>
                </aside>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'history'): ?>
        <?php
            $historyActionsHtml = '<span class="notif-badge notif-badge-global">' . (int) $totalNotifications . ' kayıt</span>';
            if ($totalNotifications > 0) {
                ob_start();
                ?>
                        <form method="POST" action="notifications.php?tab=history" class="ui-admin-inline-form">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="action" value="clear_all">
                            <button type="submit" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger-outline" title="Tümünü Sil">
                                <i class="bi bi-trash"></i> Tümünü Sil
                            </button>
                        </form>
                <?php
                $historyActionsHtml .= ob_get_clean();
            }
            echo adminRenderLogListPanelOpen([
                'tag' => 'div',
                'class' => 'notif-card notif-card-flush ui-card',
                'header_class' => 'notif-card-header notif-card-header-flush',
                'icon' => 'bi-send-check',
                'title' => 'Gönderilmiş Bildirimler',
                'count_text' => 'Mesaj önizleme uzunluğu ve sayfa başına kayıt sayısı ayarlardan yönetilir.',
                'actions_html' => $historyActionsHtml,
            ]);
        ?>
            <?= adminRenderLogTableOpen([
                'wrapper_class' => 'ui-admin-table-wrapper ui-table-wrap ui-surface admin-log-table-wrap',
                'table_class' => 'ui-admin-table admin-log-table admin-log-card-table',
                'table_attrs' => ['role' => 'table', 'aria-label' => 'Gönderilmiş bildirimler'],
            ]) ?>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Hedef</th>
                            <th>Bildirim</th>
                            <th>Tarih</th>
                            <th class="notif-action-cell">İşlem</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        <?php if (empty($notifications)): ?>
                        <?= adminRenderTableEmptyRow(5, [
                            'icon' => 'bi-inbox',
                            'tone' => 'info',
                            'title' => 'Henüz hiç bildirim gönderilmemiş.',
                            'description' => 'Yeni bildirimler gönderildiğinde burada listelenir.',
                        ]) ?>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <?php
                                    $typeMeta = admin_notification_types()[$notification['type']] ?? admin_notification_types()['info'];
                                    $priority = $typeMeta['class'] === 'error' ? 'high' : (in_array($typeMeta['class'], ['warning', 'system'], true) ? 'medium' : 'normal');
                                    $priorityLabel = $priority === 'high' ? 'Yüksek öncelik' : ($priority === 'medium' ? 'Orta öncelik' : 'Normal');
                                ?>
                                <tr role="row" class="notif-row-priority-<?= htmlspecialchars($priority) ?>">
                                    <td role="cell">#<?= (int) $notification['id'] ?></td>
                                    <td role="cell" class="notif-target-cell">
                                        <?= admin_notification_history_target_badges($notification) ?>
                                    </td>
                                    <td role="cell">
                                        <div class="notif-message-line">
                                            <i class="bi <?= htmlspecialchars($typeMeta['icon']) ?> type-<?= htmlspecialchars($typeMeta['class']) ?> notif-type-icon"></i>
                                            <div>
                                                <strong class="notif-title-line"><?= htmlspecialchars($notification['title']) ?></strong>
                                                <span class="notif-priority-badge is-<?= htmlspecialchars($priority) ?>"><i class="bi bi-flag-fill"></i> <?= htmlspecialchars($priorityLabel) ?></span>
                                                <div class="history-message"><?= htmlspecialchars(admin_notification_preview((string) $notification['message'], $previewLength)) ?></div>
                                                <?php if ($notification['link']): ?>
                                                    <a href="<?= htmlspecialchars($notification['link']) ?>" target="_blank" rel="noopener" class="notif-link-inline"><i class="bi bi-link-45deg"></i><?= htmlspecialchars($notification['link']) ?></a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td role="cell" class="notif-date-cell"><?= date('d.m.Y H:i', strtotime((string) $notification['created_at'])) ?></td>
                                    <td role="cell" class="notif-action-cell">
                                        <form method="POST" action="notifications.php?tab=history" class="ui-admin-inline-form">
                                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $notification['id'] ?>">
                                            <button type="submit" class="ui-admin-btn ui-admin-btn-sm ui-admin-btn-danger notif-delete-btn" title="Sil" aria-label="<?= (int) $notification['id'] ?> numaralı bildirimi sil">
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
            <?= adminRenderLogTableClose() ?>

            <?php if ($totalPages > 1): ?>
            <div class="notif-pagination-bar">
                <span class="notif-pagination-meta">Sayfa <?= (int) $page ?> / <?= (int) $totalPages ?> (Toplam <?= (int) $totalNotifications ?> bildirim)</span>
                <?= adminRenderPagination($totalPages, $page, static fn (int $targetPage): string => '?tab=history&page=' . $targetPage, [
                    'wrapper_class' => 'notif-pagination-actions',
                    'inner_class' => 'notif-pagination-list',
                    'aria_label' => 'Bildirim geçmişi sayfalama',
                ]) ?>
            </div>
            <?php endif; ?>
        <?= adminRenderLogListPanelClose('div') ?>
    <?php endif; ?>


    <?php if ($tab === 'site'): ?>
        <?php
            $allowedTemplateVariables = notificationTemplateAllowedVariables();
        ?>
        <div class="notification-template-page notification-channel-page">
            <div class="notification-template-toolbar notification-channel-toolbar">
                <div>
                    <h3><i class="bi bi-file-earmark-text"></i> Manuel bildirim metinleri</h3>
                    <p>Gönderim formunda kullanacağınız hazır metinleri yönetin. Otomatik gönderim seçimleri olay tablosundadır.</p>
                </div>
                <div class="notif-toolbar-badges">
                    <span class="notif-badge notif-badge-global"><?= (int) count($notificationTemplates) ?> kayıt</span>
                    <?= admin_notification_route_badges('site', 'user') ?>
                </div>
            </div>

            <div class="notification-email-subtabs" role="tablist" aria-label="Site içi bildirim grupları" style="margin-bottom: 1rem;">
                <a role="tab" aria-selected="<?= $siteGroup === 'user' ? 'true' : 'false' ?>" href="notifications.php?tab=site&amp;site_group=user" class="notification-email-subtab <?= $siteGroup === 'user' ? 'is-active' : '' ?>">
                    <i class="bi bi-person"></i>
                    <span><strong>Kullanıcı Bildirimleri</strong><small><?= (int) count($notificationTemplates) ?> şablon</small></span>
                </a>
                <a role="tab" aria-selected="<?= $siteGroup === 'admin' ? 'true' : 'false' ?>" href="notifications.php?tab=site&amp;site_group=admin" class="notification-email-subtab <?= $siteGroup === 'admin' ? 'is-active' : '' ?>">
                    <i class="bi bi-shield-check"></i>
                    <span><strong>Yönetici Bildirimleri</strong><small>1 yönetici kaydı</small></span>
                </a>
                <a role="tab" aria-selected="<?= $siteGroup === 'settings' ? 'true' : 'false' ?>" href="notifications.php?tab=site&amp;site_group=settings" class="notification-email-subtab <?= $siteGroup === 'settings' ? 'is-active' : '' ?>">
                    <i class="bi bi-sliders"></i>
                    <span><strong>Kanal Ayarları</strong><small>Sistem &amp; Görünüm</small></span>
                </a>
            </div>

            <?= adminRenderStatCards([
                ['tone' => 'info', 'icon' => 'bi-check2-circle', 'label' => 'Aktif Kayıt', 'value' => number_format((int) $siteTemplateStats['active'], 0, ',', '.')],
                ['tone' => 'success', 'icon' => 'bi-bell', 'label' => 'Site İçi Açık', 'value' => number_format((int) $siteTemplateStats['enabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'site-templates', 'data-notification-status-count' => 'active']],
                ['tone' => 'warning', 'icon' => 'bi-bell-slash', 'label' => 'Site İçi Kapalı', 'value' => number_format((int) $siteTemplateStats['disabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'site-templates', 'data-notification-status-count' => 'inactive']],
            ], ['class' => 'notification-channel-summary', 'aria_label' => 'Site içi bildirim özeti']) ?>

            <?php if ($templateLoadError): ?>
                <?= adminRenderAlert('', 'warning', [
                    'icon' => '',
                    'class' => 'notification-flash notification-flash-warning',
                    'role' => 'alert',
                    'html' => '<span class="notification-flash-icon"><i class="bi bi-exclamation-triangle"></i></span><span class="notification-flash-copy"><strong>Varsayılan bildirim metinleri gösteriliyor</strong><span>' . htmlspecialchars($templateLoadError) . '</span></span>',
                ]) ?>
            <?php endif; ?>

            <?php if ($siteGroup === 'user' || $siteGroup === 'admin'): ?>
                <div class="notification-template-grid notification-channel-grid ui-grid">
            <?php endif; ?>
                <?php if ($siteGroup === 'admin'): ?>
                    <?php $adminRegistrationSiteType = (string) ($adminRegistrationSiteTemplate['type'] ?? 'system'); ?>
                    <form id="admin-registration-site"
                          method="POST"
                          action="notifications.php?tab=site&amp;site_group=admin#admin-registration-site"
                          class="notification-template-card notification-channel-card notification-admin-registration-card ui-card"
                          data-live-template-preview="1"
                          data-channel-preview="site"
                          data-template-key="admin_registration_site"
                          data-notification-status-card
                          data-notification-status-group="admin-registration-site"
                          data-preview-type-fields="notif_admin_registration_site_type"
                          data-preview-title-fields="notif_admin_registration_site_title_template"
                          data-preview-message-fields="notif_admin_registration_site_message_template"
                          data-preview-link-fields="notif_admin_registration_site_link_template"
                          data-variable-control="1"
                          data-variable-fields="notif_admin_registration_site_title_template,notif_admin_registration_site_message_template,notif_admin_registration_site_link_template"
                          data-variable-allowed="<?= admin_notification_json_attr(array_keys($adminRegistrationSiteVariables)) ?>"
                          data-variable-required="[]"
                          data-variable-enforce-required="0">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">

                        <div class="notification-template-head ui-panel__head">
                            <div>
                                <h4><?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['name'] ?? 'Yeni Kullanıcı Kaydı Admin Bildirimi')) ?></h4>
                                <p><?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['description'] ?? 'Yeni üyelik oluştuğunda admin ve yetkili hesapların bildirim merkezine düşer.')) ?></p>
                                <div class="notification-template-meta">
                                    <span class="notif-badge notif-badge-global"><i class="bi bi-person-plus"></i> Otomatik olay</span>
                                    <span class="notif-badge <?= admin_notification_bool_with_legacy($adminSettings, 'notif_admin_registration_site_enabled', '1', 'notif_admin_registration_enabled') ? 'notif-badge-global' : 'notif-badge-user' ?>"
                                          data-notification-status-badge
                                          data-active-label="Bildirim aktif"
                                          data-inactive-label="Bildirim kapalı"
                                          data-active-icon="bi-bell"
                                          data-inactive-icon="bi-bell-slash">
                                        <i class="bi <?= admin_notification_bool_with_legacy($adminSettings, 'notif_admin_registration_site_enabled', '1', 'notif_admin_registration_enabled') ? 'bi-bell' : 'bi-bell-slash' ?>"></i>
                                        <span data-notification-status-label><?= admin_notification_bool_with_legacy($adminSettings, 'notif_admin_registration_site_enabled', '1', 'notif_admin_registration_enabled') ? 'Bildirim aktif' : 'Bildirim kapalı' ?></span>
                                    </span>
                                    <?= admin_notification_route_badges('site', 'admin') ?>
                                </div>
                            </div>
                            <div class="notification-channel-switches">
                                <label class="ui-admin-switch">
                                    <input type="checkbox" name="notif_admin_registration_site_enabled" value="1" <?= admin_notification_bool_with_legacy($adminSettings, 'notif_admin_registration_site_enabled', '1', 'notif_admin_registration_enabled') ? 'checked' : '' ?> data-notification-status-toggle>
                                    <span class="ui-admin-switch-label">Aktif</span>
                                </label>
                            </div>
                        </div>

                        <div class="notification-template-body ui-panel__body">
                            <div>
                                <label class="ui-admin-form-label">Bildirim Tipi</label>
                                <select name="notif_admin_registration_site_type" class="ui-admin-form-control">
                                    <?php foreach (admin_notification_types() as $typeKey => $typeInfo): ?>
                                        <option value="<?= htmlspecialchars($typeKey) ?>" <?= $adminRegistrationSiteType === $typeKey ? 'selected' : '' ?>><?= htmlspecialchars($typeInfo['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="ui-admin-form-label">Metin Adı</label>
                                <input type="text" name="notif_admin_registration_site_name" class="ui-admin-form-control" required maxlength="160" value="<?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['name'] ?? '')) ?>">
                            </div>
                            <div>
                                <label class="ui-admin-form-label">Site İçi Link</label>
                                <input type="text" name="notif_admin_registration_site_link_template" class="ui-admin-form-control" maxlength="1024" value="<?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['link_template'] ?? '{{admin_link}}')) ?>">
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Açıklama</label>
                                <textarea name="notif_admin_registration_site_description" class="ui-admin-form-control" rows="2"><?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['description'] ?? '')) ?></textarea>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Site İçi Başlık</label>
                                <input type="text" name="notif_admin_registration_site_title_template" class="ui-admin-form-control" required maxlength="255" value="<?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['title_template'] ?? '')) ?>">
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Site İçi Mesaj</label>
                                <textarea name="notif_admin_registration_site_message_template" class="ui-admin-form-control" rows="4" required><?= htmlspecialchars((string) ($adminRegistrationSiteTemplate['message_template'] ?? '')) ?></textarea>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Değişkenler</label>
                                <div class="notification-template-token-list">
                                    <?php foreach ($adminRegistrationSiteVariables as $variable => $description): ?>
                                        <span class="notification-template-token" title="<?= htmlspecialchars((string) $description) ?>">{{<?= htmlspecialchars((string) $variable) ?>}}</span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="is-wide notification-variable-status" data-variable-status></div>
                        </div>

                        <div class="notification-template-actions">
                            <span class="notif-help">Bu metin yeni üyelik oluştuğunda admin ve yetkili hesaplara gönderilir.</span>
                            <div class="notification-template-actions-group">
                                <button type="submit" name="action" value="reset_admin_registration_site_template" class="ui-admin-btn ui-admin-btn-outline" formnovalidate>
                                    <i class="bi bi-arrow-counterclockwise"></i> Varsayılana Dön
                                </button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-notification-preview-open>
                                    <i class="bi bi-eye"></i> Önizle
                                </button>
                                <button type="submit" name="action" value="send_admin_registration_site_test" class="ui-admin-btn ui-admin-btn-outline" <?= $currentUserId > 0 ? '' : 'disabled' ?>>
                                    <i class="bi bi-send-check"></i> Test Gönder
                                </button>
                                <button type="submit" name="action" value="save_site_settings" class="ui-admin-btn ui-admin-btn-primary">
                                    <i class="bi bi-save"></i> Kaydet
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>

                <?php if ($siteGroup === 'user'): ?>
                    <?php foreach ($notificationTemplates as $template): ?>
                        <?php
                            $templateKey = (string) $template['template_key'];
                            $anchor = admin_notification_template_anchor($templateKey);
                            $variables = array_values((array) ($template['variables'] ?? []));
                        ?>
                        <form id="<?= htmlspecialchars($anchor) ?>" method="POST" action="notifications.php?tab=site&amp;site_group=user&amp;manual=1#<?= htmlspecialchars($anchor) ?>" class="notification-template-card notification-channel-card ui-card" data-live-template-preview="1" data-channel-preview="site" data-template-key="<?= htmlspecialchars($templateKey) ?>" data-notification-status-card data-notification-status-group="site-templates">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="channel" value="site">
                            <input type="hidden" name="template_key" value="<?= htmlspecialchars($templateKey) ?>">
                            <input type="hidden" name="email_enabled" value="<?= (int) ($template['email_enabled'] ?? 0) ?>">
                            <input type="hidden" name="email_subject_template" value="<?= htmlspecialchars((string) ($template['email_subject_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="email_body_template" value="<?= htmlspecialchars((string) ($template['email_body_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="email_link_template" value="<?= htmlspecialchars((string) ($template['email_link_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="email_preview_template" value="<?= htmlspecialchars((string) ($template['email_preview_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

                            <div class="notification-template-head ui-panel__head">
                                <div>
                                    <h4><?= htmlspecialchars((string) $template['name']) ?></h4>
                                    <p><?= htmlspecialchars((string) ($template['description'] ?? '')) ?></p>
                                    <div class="notification-template-meta">
                                        <span class="notif-badge <?= !empty($template['is_default']) ? 'notif-badge-global' : 'notif-badge-user' ?>">
                                            <i class="bi <?= !empty($template['is_default']) ? 'bi-diagram-3' : 'bi-pencil-square' ?>"></i>
                                            <?= !empty($template['is_default']) ? 'Varsayılan metin' : 'Özel metin' ?>
                                        </span>
                                        <span class="notif-badge <?= (int) ($template['is_active'] ?? 1) === 1 ? 'notif-badge-global' : 'notif-badge-user' ?>"
                                              data-notification-status-badge
                                              data-active-label="Aktif"
                                              data-inactive-label="Pasif"
                                              data-active-icon="bi-bell"
                                              data-inactive-icon="bi-bell-slash">
                                            <i class="bi <?= (int) ($template['is_active'] ?? 1) === 1 ? 'bi-bell' : 'bi-bell-slash' ?>"></i>
                                            <span data-notification-status-label><?= (int) ($template['is_active'] ?? 1) === 1 ? 'Aktif' : 'Pasif' ?></span>
                                        </span>
                                        <?= admin_notification_route_badges('site', 'user') ?>
                                    </div>
                                </div>
                                <div class="notification-channel-switches">
                                    <input type="hidden" name="is_active" value="0">
                                    <label class="ui-admin-switch">
                                        <input type="checkbox" name="is_active" value="1" <?= (int) ($template['is_active'] ?? 1) === 1 ? 'checked' : '' ?> data-notification-status-toggle>
                                        <span class="ui-admin-switch-label">Aktif</span>
                                    </label>
                                </div>
                            </div>

                            <div class="notification-template-body ui-panel__body">
                                <div>
                                    <label class="ui-admin-form-label">Metin Adı</label>
                                    <input type="text" name="name" class="ui-admin-form-control" required maxlength="160" value="<?= htmlspecialchars((string) $template['name']) ?>">
                                </div>
                                <div>
                                    <label class="ui-admin-form-label">Bildirim Tipi</label>
                                    <select name="type" class="ui-admin-form-control">
                                        <?php foreach (admin_notification_types() as $typeKey => $typeInfo): ?>
                                            <option value="<?= htmlspecialchars($typeKey) ?>" <?= (string) $template['type'] === $typeKey ? 'selected' : '' ?>><?= htmlspecialchars($typeInfo['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="is-wide">
                                    <label class="ui-admin-form-label">Açıklama</label>
                                    <textarea name="description" class="ui-admin-form-control" rows="2"><?= htmlspecialchars((string) ($template['description'] ?? '')) ?></textarea>
                                </div>
                                <div class="is-wide">
                                    <label class="ui-admin-form-label">Site İçi Başlık</label>
                                    <input type="text" name="title_template" class="ui-admin-form-control" required maxlength="255" value="<?= htmlspecialchars((string) $template['title_template']) ?>">
                                </div>
                                <div class="is-wide">
                                    <label class="ui-admin-form-label">Site İçi Mesaj</label>
                                    <textarea name="message_template" class="ui-admin-form-control" rows="4" required><?= htmlspecialchars((string) $template['message_template']) ?></textarea>
                                </div>
                                <div class="is-wide">
                                    <label class="ui-admin-form-label">Site İçi Link</label>
                                    <input type="text" name="link_template" class="ui-admin-form-control" maxlength="1024" value="<?= htmlspecialchars((string) ($template['link_template'] ?? '')) ?>">
                                </div>
                                <div>
                                    <label class="ui-admin-form-label">Değişkenler</label>
                                    <div class="notification-template-token-list">
                                        <?php foreach ($variables as $variable): ?>
                                            <span class="notification-template-token" title="<?= htmlspecialchars($allowedTemplateVariables[$variable] ?? '') ?>">{{<?= htmlspecialchars((string) $variable) ?>}}</span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="notification-template-actions">
                                <span class="notif-help"><?= !empty($template['is_default']) ? 'Varsayılan olay metni' : 'Özel manuel metin' ?></span>
                                <div class="notification-template-actions-group">
                                    <?php if (!empty($template['is_default'])): ?>
                                        <button type="submit" name="action" value="reset_template" class="ui-admin-btn ui-admin-btn-outline" formnovalidate>
                                            <i class="bi bi-arrow-counterclockwise"></i> Varsayılana Dön
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="action" value="delete_template" class="ui-admin-btn ui-admin-btn-danger" formnovalidate>
                                            <i class="bi bi-trash"></i> Sil
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-notification-preview-open>
                                        <i class="bi bi-eye"></i> Önizle
                                    </button>
                                    <button type="submit" name="action" value="send_site_test" class="ui-admin-btn ui-admin-btn-outline" <?= $currentUserId > 0 ? '' : 'disabled' ?>>
                                        <i class="bi bi-send-check"></i> Test Gönder
                                    </button>
                                    <button type="submit" name="action" value="save_template" class="ui-admin-btn ui-admin-btn-primary">
                                        <i class="bi bi-save"></i> Kaydet
                                    </button>
                                </div>
                            </div>
                        </form>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php if ($siteGroup === 'user' || $siteGroup === 'admin'): ?>
                </div>
            <?php endif; ?>

            <?php if ($siteGroup === 'settings'): ?>
                <div class="notif-card" style="width: 100%; box-sizing: border-box;">
                    <div class="notif-card-header">
                        <div>
                            <h3>Site İçi Bildirim Ayarları</h3>
                            <p>Bu ayarlar kullanıcı sayfası, üst menü API çıktısı, gönderim formu ve otomatik hoş geldin bildirimi üzerinde doğrudan çalışır.</p>
                        </div>
                    </div>
                    <form method="POST" action="notifications.php?tab=site&amp;site_group=settings" class="ui-admin-form">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="action" value="save_settings">

                        <div class="notification-settings-layout ui-section">
                            <?php foreach ($settingsSchema as $section): ?>
                                <section class="notification-settings-section ui-section">
                                    <div class="notification-settings-section-head ui-panel__head">
                                        <h4><?= htmlspecialchars($section['title']) ?></h4>
                                        <p><?= htmlspecialchars($section['description']) ?></p>
                                    </div>
                                    <div class="notification-settings-grid ui-grid">
                                        <?php foreach ($section['items'] as $item): ?>
                                            <?php
                                                $value = admin_notification_setting_value($adminSettings, $item);
                                                $isWide = in_array($item['type'], ['textarea'], true) || $item['key'] === 'notif_default_link';
                                            ?>
                                            <div class="notification-setting-item <?= $isWide ? 'is-wide' : '' ?>">
                                                <?php if ($item['type'] === 'bool'): ?>
                                                    <div class="notification-switch-row">
                                                        <span class="notification-setting-label notif-setting-label-flat">
                                                            <span>
                                                                <strong><?= htmlspecialchars($item['label']) ?></strong>
                                                                <span><?= htmlspecialchars($item['help']) ?></span>
                                                            </span>
                                                        </span>
                                                        <label class="ui-admin-switch">
                                                            <input type="checkbox" name="<?= htmlspecialchars($item['key']) ?>" value="1" <?= admin_notification_bool($adminSettings, (string) $item['key'], (string) ($item['default'] ?? '0')) ? 'checked' : '' ?>>
                                                            <span class="ui-admin-switch-label">Aktif</span>
                                                        </label>
                                                    </div>
                                                <?php else: ?>
                                                    <label class="notification-setting-label"<?= $item['type'] === 'user' ? ' for="welcomePmSenderSearch"' : '' ?>>
                                                        <span>
                                                            <strong><?= htmlspecialchars($item['label']) ?></strong>
                                                            <span><?= htmlspecialchars($item['help']) ?></span>
                                                        </span>
                                                    </label>
                                                    <?php if ($item['type'] === 'user'): ?>
                                                        <div class="notification-sender-picker" data-notification-sender-picker data-search-url="<?= htmlspecialchars($baseUri . '/admin/api/notification-senders.php', ENT_QUOTES, 'UTF-8') ?>">
                                                            <input type="hidden" name="<?= htmlspecialchars($item['key']) ?>" value="<?= htmlspecialchars($value) ?>" data-sender-id>
                                                            <input type="text" id="welcomePmSenderSearch" class="ui-admin-form-control" value="<?= htmlspecialchars($welcomePmSenderName, ENT_QUOTES, 'UTF-8') ?>" placeholder="Kullanıcı adı ara…" autocomplete="off" maxlength="60" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="welcomePmSenderResults" aria-describedby="welcomePmSenderStatus" data-sender-search>
                                                            <div id="welcomePmSenderResults" class="notification-sender-results" role="listbox" aria-label="Gönderen hesapları" hidden data-sender-results></div>
                                                            <p id="welcomePmSenderStatus" class="notif-help" role="status" data-sender-status><?= $welcomePmSenderName !== '' ? 'Seçili hesap: ' . htmlspecialchars($welcomePmSenderName, ENT_QUOTES, 'UTF-8') : 'Aramak için en az 2 harf yazın.' ?></p>
                                                        </div>
                                                    <?php elseif ($item['type'] === 'textarea'): ?>
                                                        <textarea name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control" rows="3"<?= isset($item['maxlength']) ? ' maxlength="' . (int) $item['maxlength'] . '"' : '' ?>><?= htmlspecialchars($value) ?></textarea>
                                                    <?php elseif ($item['type'] === 'select'): ?>
                                                        <select name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control">
                                                            <?php foreach (($item['options'] ?? []) as $optionValue => $optionLabel): ?>
                                                                <option value="<?= htmlspecialchars((string) $optionValue) ?>" <?= $value === (string) $optionValue ? 'selected' : '' ?>><?= htmlspecialchars((string) $optionLabel) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    <?php elseif ($item['type'] === 'number'): ?>
                                                        <input type="number" name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control" value="<?= htmlspecialchars($value) ?>" min="<?= (int) ($item['min'] ?? 0) ?>" max="<?= (int) ($item['max'] ?? 999999) ?>">
                                                    <?php else: ?>
                                                        <input type="text" name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control" value="<?= htmlspecialchars($value) ?>">
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            <?php endforeach; ?>
                        </div>

                        <div class="notif-form-footer">
                            <button type="submit" class="ui-admin-btn ui-admin-btn-primary">
                                <i class="bi bi-save"></i> Ayarları Kaydet
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'email'): ?>
        <?php $allowedTemplateVariables = notificationTemplateAllowedVariables(); ?>
        <?php $isBulkEmailGroup = $emailGroup === 'bulk'; ?>
        <div class="notification-template-page notification-channel-page">
            <div class="notification-template-toolbar notification-channel-toolbar">
                <div>
                    <h3><i class="bi bi-envelope-paper"></i> Toplu e-posta</h3>
                    <p>E-posta konu satırı, gövde metni, önizleme ve kuyruk davranışını site içi metinden bağımsız yönetin.</p>
                </div>
                <span class="notif-badge <?= $isBulkEmailGroup ? (admin_notification_bool($adminSettings, 'notif_bulk_email_enabled', '1') ? 'notif-badge-global' : 'notif-badge-user') : (admin_notification_bool($adminSettings, 'notif_email_channel_ready', '0') ? 'notif-badge-global' : 'notif-badge-user') ?>"
                      data-notification-status-mirror-target="email-channel"
                      data-active-label="<?= $isBulkEmailGroup ? 'Toplu worker aktif' : 'Kanal aktif' ?>"
                      data-inactive-label="<?= $isBulkEmailGroup ? 'Toplu worker kapalı' : 'Kanal kapalı' ?>">
                    <span data-notification-status-label><?= $isBulkEmailGroup ? (admin_notification_bool($adminSettings, 'notif_bulk_email_enabled', '1') ? 'Toplu worker aktif' : 'Toplu worker kapalı') : (admin_notification_bool($adminSettings, 'notif_email_channel_ready', '0') ? 'Kanal aktif' : 'Kanal kapalı') ?></span>
                </span>
            </div>

            <?php if (!$emailTemplateSchemaReady && $templateSchemaNotice): ?>
                <?= adminRenderAlert('', 'warning', [
                    'icon' => '',
                    'class' => 'notification-flash notification-flash-warning notification-schema-warning',
                    'role' => 'status',
                    'html' => '<span class="notification-flash-icon"><i class="bi bi-database-exclamation"></i></span><span class="notification-flash-copy"><strong>E-posta metin alanları bekliyor</strong><span>' . htmlspecialchars($templateSchemaNotice) . ' <a href="database-sync/" class="notif-link-inline">Veritabanı Senkronizasyonu</a></span></span>',
                ]) ?>
            <?php endif; ?>

            <div class="notification-email-subtabs" role="tablist" aria-label="E-posta bildirim grupları">
                <a role="tab" aria-selected="<?= $emailGroup === 'bulk' ? 'true' : 'false' ?>" href="notifications.php?tab=email&amp;email_group=bulk" class="notification-email-subtab <?= $emailGroup === 'bulk' ? 'is-active' : '' ?>">
                    <i class="bi bi-send"></i>
                    <span><strong>Toplu E-posta</strong><small><?= $bulkEmailActiveCampaign ? htmlspecialchars((string) $bulkEmailActiveCampaign['status']) : number_format($bulkEmailEligibleCount, 0, ',', '.') . ' uygun üye' ?></small></span>
                </a>
                <a role="tab" aria-selected="<?= $emailGroup === 'account' ? 'true' : 'false' ?>" href="notifications.php?tab=email&amp;email_group=account" class="notification-email-subtab <?= $emailGroup === 'account' ? 'is-active' : '' ?>">
                    <i class="bi bi-person-check"></i>
                    <span><strong>Kullanıcı E-Postaları</strong><small data-notification-status-group="account-email" data-notification-status-count="active" data-notification-status-count-suffix="/<?= (int) $accountEmailStats['total'] ?> aktif"><?= (int) $accountEmailStats['enabled'] ?>/<?= (int) $accountEmailStats['total'] ?> aktif</small></span>
                </a>
                <a role="tab" aria-selected="<?= $emailGroup === 'admin' ? 'true' : 'false' ?>" href="notifications.php?tab=email&amp;email_group=admin" class="notification-email-subtab <?= $emailGroup === 'admin' ? 'is-active' : '' ?>">
                    <i class="bi bi-shield-check"></i>
                    <span><strong>Yönetici E-Postaları</strong><small data-notification-status-group="admin-email" data-notification-status-count="active" data-notification-status-count-suffix="/<?= (int) $adminEmailStats['total'] ?> aktif"><?= (int) $adminEmailStats['enabled'] ?>/<?= (int) $adminEmailStats['total'] ?> aktif</small></span>
                </a>
                <a role="tab" aria-selected="<?= $emailGroup === 'events' ? 'true' : 'false' ?>" href="notifications.php?tab=email&amp;email_group=events" class="notification-email-subtab <?= $emailGroup === 'events' ? 'is-active' : '' ?>">
                    <i class="bi bi-envelope-check"></i>
                    <span><strong>Olay E-Postaları</strong><small data-notification-status-group="event-email" data-notification-status-count="active" data-notification-status-count-suffix="/<?= (int) count($notificationTemplates) ?> açık"><?= (int) $emailTemplateStats['enabled'] ?>/<?= (int) count($notificationTemplates) ?> açık</small></span>
                </a>
                <a role="tab" aria-selected="<?= $emailGroup === 'settings' ? 'true' : 'false' ?>" href="notifications.php?tab=email&amp;email_group=settings" class="notification-email-subtab <?= $emailGroup === 'settings' ? 'is-active' : '' ?>">
                    <i class="bi bi-sliders"></i>
                    <span><strong>Kuyruk &amp; Ayarlar</strong><small><?= admin_notification_bool($adminSettings, 'notif_email_channel_ready', '0') ? 'aktif' : 'kapalı' ?></small></span>
                </a>
            </div>

            <?php if ($emailGroup === 'bulk'): ?>
                <?php if (!$bulkEmailSchemaReady): ?>
                    <?= adminRenderAlert('', 'warning', [
                        'icon' => '',
                        'class' => 'notification-flash notification-flash-warning',
                        'role' => 'status',
                        'html' => '<span class="notification-flash-icon"><i class="bi bi-database-exclamation"></i></span><span class="notification-flash-copy"><strong>Toplu e-posta tabloları bekliyor</strong><span>Veritabanı Senkronizasyonunu çalıştırdıktan sonra kampanya oluşturabilirsiniz.</span></span>',
                    ]) ?>
                <?php else: ?>
                    <section class="bulk-email-workspace" data-bulk-email-root>
                        <div class="bulk-email-commandbar">
                            <div>
                                <span class="bulk-email-kicker">Alıcılar</span>
                                <h3>Toplu e-posta</h3>
                            </div>
                            <div class="bulk-email-audience" title="Aktif, yasaklı olmayan ve geçerli e-posta adresi bulunan üyeler">
                                <i class="bi bi-people"></i>
                                <span><strong><?= number_format($bulkEmailEligibleCount, 0, ',', '.') ?></strong> uygun alıcı</span>
                            </div>
                        </div>

                        <div class="bulk-email-ops-summary" aria-label="Toplu e-posta çalışma durumu">
                            <div class="bulk-email-ops-summary-item">
                                <small>Worker</small>
                                <strong data-bulk-operational="worker-status"><?= $bulkEmailWorkerEnabled ? 'Aktif' : 'Kapalı' ?></strong>
                                <span><?= $bulkEmailWorkerEnabled ? 'Yeni gönderimleri işler' : 'Yeni gönderimler beklemede' ?></span>
                            </div>
                            <div class="bulk-email-ops-summary-item">
                                <small>Cron</small>
                                <strong class="bulk-email-cron-status" data-bulk-operational="cron-status" data-status="<?= htmlspecialchars($bulkEmailCronStatus) ?>"><?= htmlspecialchars($bulkEmailCronStatusLabel) ?></strong>
                                <span data-bulk-operational="cron-time"><?= $bulkEmailCronSnapshot['found'] ? htmlspecialchars((string) $bulkEmailCronSnapshot['created_at']) : 'Çalışma kaydı yok' ?></span>
                            </div>
                            <div class="bulk-email-ops-summary-item">
                                <small>Kuyruk</small>
                                <strong data-bulk-operational="queue-pending"><?= number_format((int) $bulkEmailQueueSnapshot['pending'], 0, ',', '.') ?></strong>
                                <span><span data-bulk-operational="queue-processing"><?= number_format((int) $bulkEmailQueueSnapshot['processing'], 0, ',', '.') ?></span> işleniyor</span>
                            </div>
                            <div class="bulk-email-ops-summary-item">
                                <small>Aktif hatalar</small>
                                <strong data-bulk-operational="queue-failed"><?= number_format((int) $bulkEmailQueueSnapshot['failed'], 0, ',', '.') ?></strong>
                                <span>Yeniden denenebilir</span>
                            </div>
                        </div>

                        <div class="bulk-email-controlbar" aria-label="Toplu e-posta kampanya kontrolleri">
                            <div>
                                <small>Kampanya kontrolleri</small>
                                <strong data-bulk-control-status><?= $bulkEmailActiveCampaign ? htmlspecialchars((string) $bulkEmailActiveCampaign['status']) : 'Yeni kampanya hazır' ?></strong>
                            </div>
                            <div class="bulk-email-controlbar-actions">
                                <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-bulk-start <?= ($bulkEmailCanDispatch && $bulkEmailWorkerEnabled) ? '' : 'disabled' ?>><i class="bi bi-send"></i> Gönderimi Başlat</button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="pause" disabled><i class="bi bi-pause-fill"></i> Duraklat</button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="resume" disabled><i class="bi bi-play-fill"></i> Devam Et</button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="retry" disabled><i class="bi bi-arrow-clockwise"></i> Hatalıları Dene</button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-danger-outline" data-bulk-action="cancel" disabled><i class="bi bi-x-octagon"></i> İptal Et</button>
                            </div>
                            <div class="bulk-email-controlbar-test">
                                <label for="bulkEmailTestRecipient"><span>Test e-postası</span><small>Gerçek gönderim öncesi seçtiğiniz adrese deneyin</small></label>
                                <input id="bulkEmailTestRecipient" type="email" class="ui-admin-form-control" value="<?= htmlspecialchars((string) ($_SESSION['_auth_user_email'] ?? '')) ?>" placeholder="test@domain.com" required data-bulk-test-email>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-test><i class="bi bi-send-check"></i> Test Gönder</button>
                            </div>
                        </div>

                        <?php if ($bulkEmailActiveCampaign): ?>
                            <?php
                                $bulkTotal = max(0, (int) ($bulkEmailActiveCampaign['recipient_total'] ?? 0));
                                $bulkPercent = max(0, min(100, (int) ($bulkEmailActiveCampaign['progress_percent'] ?? 0)));
                            ?>
                            <article class="bulk-email-progress" data-bulk-progress-card data-campaign-id="<?= (int) $bulkEmailActiveCampaign['id'] ?>" data-status="<?= htmlspecialchars((string) $bulkEmailActiveCampaign['status']) ?>">
                                <div class="bulk-email-progress-head">
                                    <div>
                                        <span class="bulk-email-status" data-bulk-status><?= htmlspecialchars((string) $bulkEmailActiveCampaign['status']) ?></span>
                                        <h4 data-bulk-progress-subject><?= htmlspecialchars((string) $bulkEmailActiveCampaign['subject_template']) ?></h4>
                                    </div>
                                    <strong class="bulk-email-percent" data-bulk-percent><?= $bulkPercent ?>%</strong>
                                </div>
                                <div class="bulk-email-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $bulkPercent ?>">
                                    <span style="width: <?= $bulkPercent ?>%" data-bulk-progress-bar></span>
                                </div>
                                <div class="bulk-email-progress-stats">
                                    <span><small>Toplam</small><strong data-bulk-count="recipient_total"><?= number_format($bulkTotal, 0, ',', '.') ?></strong></span>
                                    <span><small>Gönderildi</small><strong data-bulk-count="sent_count"><?= number_format((int) $bulkEmailActiveCampaign['sent_count'], 0, ',', '.') ?></strong></span>
                                    <span><small>Bekliyor</small><strong data-bulk-count="pending_count"><?= number_format((int) $bulkEmailActiveCampaign['pending_count'], 0, ',', '.') ?></strong></span>
                                    <span><small>İşleniyor</small><strong data-bulk-count="processing_count"><?= number_format((int) $bulkEmailActiveCampaign['processing_count'], 0, ',', '.') ?></strong></span>
                                    <span><small>Hatalı</small><strong data-bulk-count="failed_count"><?= number_format((int) $bulkEmailActiveCampaign['failed_count'], 0, ',', '.') ?></strong></span>
                                    <span><small>İptal</small><strong data-bulk-count="cancelled_count"><?= number_format((int) $bulkEmailActiveCampaign['cancelled_count'], 0, ',', '.') ?></strong></span>
                                </div>
                                <p data-bulk-unconfirmed class="notif-help" hidden></p>
                                <div class="bulk-email-progress-actions">
                                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="pause"><i class="bi bi-pause-fill"></i> Duraklat</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-bulk-action="resume"><i class="bi bi-play-fill"></i> Devam Et</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="retry"><i class="bi bi-arrow-clockwise"></i> Hatalıları Dene</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-danger-outline" data-bulk-action="cancel"><i class="bi bi-x-octagon"></i> İptal Et</button>
                                </div>
                            </article>
                        <?php else: ?>
                            <div class="bulk-email-progress bulk-email-progress-empty" data-bulk-progress-card hidden>
                                <div class="bulk-email-progress-head"><div><span class="bulk-email-status" data-bulk-status>taslak</span><h4 data-bulk-progress-subject>Yeni kampanya</h4></div><strong class="bulk-email-percent" data-bulk-percent>0%</strong></div>
                                <div class="bulk-email-progress-track"><span data-bulk-progress-bar></span></div>
                                <div class="bulk-email-progress-stats">
                                    <?php foreach (['recipient_total' => 'Toplam', 'sent_count' => 'Gönderildi', 'pending_count' => 'Bekliyor', 'processing_count' => 'İşleniyor', 'failed_count' => 'Hatalı', 'cancelled_count' => 'İptal'] as $countKey => $countLabel): ?>
                                        <span><small><?= $countLabel ?></small><strong data-bulk-count="<?= $countKey ?>">0</strong></span>
                                    <?php endforeach; ?>
                                </div>
                                <p data-bulk-unconfirmed class="notif-help" hidden></p>
                                <div class="bulk-email-progress-actions">
                                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="pause"><i class="bi bi-pause-fill"></i> Duraklat</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-bulk-action="resume"><i class="bi bi-play-fill"></i> Devam Et</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-action="retry"><i class="bi bi-arrow-clockwise"></i> Hatalıları Dene</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-danger-outline" data-bulk-action="cancel"><i class="bi bi-x-octagon"></i> İptal Et</button>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form class="bulk-email-composer" data-bulk-composer novalidate>
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="campaign_id" value="" data-bulk-campaign-id>
                            <div class="bulk-email-editor-panel">
                                <div class="bulk-email-section-head">
                                    <div><div><h4>İçerik</h4><small>Konu ve üye mesajı</small></div></div>
                                    <span class="bulk-email-save-state" data-bulk-save-state>Yeni taslak</span>
                                </div>
                                <label class="ui-admin-form-label" for="bulkEmailSubject">E-posta konusu</label>
                                <input id="bulkEmailSubject" name="subject" class="ui-admin-form-control bulk-email-subject" maxlength="255" required placeholder="Üyelere gösterilecek konu satırı">

                                <div class="bulk-email-token-row" aria-label="Kişiselleştirme değişkenleri">
                                    <?php foreach ($bulkEmailContentService->allowedTokens() as $token): ?>
                                        <button type="button" class="notification-template-token" data-bulk-token="{{<?= htmlspecialchars($token) ?>}}">{{<?= htmlspecialchars($token) ?>}}</button>
                                    <?php endforeach; ?>
                                </div>

                                <label class="ui-admin-form-label" for="bulkEmailBody">E-posta içeriği</label>
                                <textarea id="bulkEmailBody" name="body_html" class="ui-admin-form-control bulk-email-body" rows="14" required><p>Merhaba {{username}},</p><p>Üyelerimizle paylaşmak istediğimiz güncellemeyi burada bulabilirsiniz.</p></textarea>

                                <div class="bulk-email-form-error" role="alert" data-bulk-error hidden></div>
                                <div class="bulk-email-composer-actions">
                                    <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-bulk-save><i class="bi bi-save"></i> Taslağı Kaydet</button>
                                    <button type="button" class="ui-admin-btn ui-admin-btn-primary" data-bulk-start <?= $bulkEmailCanDispatch ? '' : 'disabled' ?>><i class="bi bi-send"></i> Gönderimi Başlat</button>
                                </div>
                            </div>

                            <div class="bulk-email-preview-panel">
                                <div class="bulk-email-section-head">
                                    <div><div><h4>Birebir Önizleme</h4><small data-bulk-preview-subject>Konu bekleniyor</small></div></div>
                                    <div class="bulk-email-device-switch" role="group" aria-label="Önizleme genişliği">
                                        <button type="button" class="is-active" data-bulk-device="desktop" title="Masaüstü"><i class="bi bi-display"></i></button>
                                        <button type="button" data-bulk-device="mobile" title="Mobil"><i class="bi bi-phone"></i></button>
                                    </div>
                                </div>
                                <div class="bulk-email-preview-stage" data-bulk-preview-stage>
                                    <iframe sandbox="" title="Toplu e-posta birebir önizlemesi" data-bulk-preview-frame></iframe>
                                    <div class="bulk-email-preview-loading" data-bulk-preview-loading><i class="bi bi-arrow-repeat"></i><span>Önizleme hazırlanıyor</span></div>
                                </div>
                            </div>
                        </form>

                        <div class="bulk-email-operations-grid">
                            <form method="POST" action="notifications.php?tab=email&amp;email_group=bulk" class="bulk-email-settings-panel">
                                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="action" value="save_bulk_email_settings">
                                <div class="bulk-email-section-head">
                                    <div><div><h4>Gönderim ayarları</h4><small>Worker hızı ve yeniden deneme davranışı</small></div></div>
                                </div>
                                <div class="bulk-email-settings-grid">
                                    <?php foreach ($bulkEmailSettingsSchema as $item): ?>
                                        <?php $value = admin_notification_setting_value($adminSettings, $item); ?>
                                        <div class="notification-setting-item">
                                            <?php if ($item['type'] === 'bool'): ?>
                                                <div class="notification-switch-row">
                                                    <span class="notification-setting-label notif-setting-label-flat"><span><strong><?= htmlspecialchars($item['label']) ?></strong><span><?= htmlspecialchars($item['help']) ?></span></span></span>
                                                    <label class="ui-admin-switch"><input type="checkbox" name="<?= htmlspecialchars($item['key']) ?>" value="1" <?= $bulkEmailWorkerEnabled ? 'checked' : '' ?> data-bulk-setting-worker><span class="ui-admin-switch-label">Aktif</span></label>
                                                </div>
                                            <?php else: ?>
                                                <label class="notification-setting-label" for="bulk-setting-<?= htmlspecialchars($item['key']) ?>"><span><strong><?= htmlspecialchars($item['label']) ?></strong><span><?= htmlspecialchars($item['help']) ?></span></span></label>
                                                <input id="bulk-setting-<?= htmlspecialchars($item['key']) ?>" type="number" name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control" value="<?= htmlspecialchars($value) ?>" min="<?= (int) ($item['min'] ?? 0) ?>" max="<?= (int) ($item['max'] ?? 999999) ?>">
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="bulk-email-settings-actions"><small class="notif-help">Değişiklikler bir sonraki cron çalışmasında uygulanır.</small><button type="submit" class="ui-admin-btn ui-admin-btn-primary"><i class="bi bi-save"></i> Ayarları Kaydet</button></div>
                            </form>

                            <details class="bulk-email-operations-panel">
                                <summary><span><i class="bi bi-terminal"></i> Cron ve operasyon bilgileri</span><i class="bi bi-chevron-down"></i></summary>
                                <div class="bulk-email-operations-content">
                                    <div><small>CLI komutu</small><code>php cron/send-bulk-email-campaigns.php</code></div>
                                    <div><small>HTTP yedek endpoint</small><code><?= htmlspecialchars(rtrim((string) ($baseUri ?? ''), '/') . '/cron/send-bulk-email-campaigns.php?secret=CRON_SECRET') ?></code></div>
                                    <div class="bulk-email-operations-result"><small>Son sonuç</small><span><?= $bulkEmailCronSnapshot['found'] ? htmlspecialchars($bulkEmailCronStatusLabel . ' · ' . (string) $bulkEmailCronSnapshot['created_at']) : 'Henüz cron çalışma kaydı yok.' ?></span><?php if ($bulkEmailCronResult !== []): ?><small><?= number_format((int) ($bulkEmailCronResult['sent'] ?? 0), 0, ',', '.') ?> gönderildi · <?= number_format((int) ($bulkEmailCronResult['failed'] ?? 0), 0, ',', '.') ?> hatalı</small><?php endif; ?></div>
                                </div>
                            </details>
                        </div>

                        <section class="bulk-email-history">
                            <div class="bulk-email-section-head">
                                <div><span>04</span><div><h4>Kampanya Geçmişi</h4><small>Son 20 gönderim ve taslak</small></div></div>
                            </div>
                            <div class="ui-admin-table-wrap">
                                <table class="ui-admin-table">
                                    <thead><tr><th>Kampanya</th><th>Durum</th><th>Sonuç</th><th>Tarih</th><th class="ui-admin-table-actions">İşlem</th></tr></thead>
                                    <tbody data-bulk-history-body>
                                        <?php if ($bulkEmailHistory === []): ?>
                                            <?= adminRenderTableEmptyRow(5, ['icon' => 'bi-envelope-paper', 'title' => 'Henüz kampanya yok', 'description' => 'Oluşturduğunuz toplu e-posta kampanyaları burada listelenir.'], ['attrs' => ['data-bulk-history-empty' => true]]) ?>
                                        <?php endif; ?>
                                        <?php foreach ($bulkEmailHistory as $campaign): ?>
                                            <tr data-bulk-history-row="<?= (int) $campaign['id'] ?>">
                                                <td data-label="Kampanya"><strong><?= htmlspecialchars((string) $campaign['subject_template']) ?></strong><small>#<?= (int) $campaign['id'] ?> · <?= htmlspecialchars((string) ($campaign['creator_username'] ?? 'Sistem')) ?></small></td>
                                                <td data-label="Durum"><span class="bulk-email-history-status" data-status="<?= htmlspecialchars((string) $campaign['status']) ?>"><?= htmlspecialchars((string) $campaign['status']) ?></span></td>
                                                <td data-label="Sonuç"><strong><?= number_format((int) $campaign['sent_count'], 0, ',', '.') ?></strong> / <?= number_format((int) $campaign['recipient_total'], 0, ',', '.') ?> <small><?= (int) $campaign['failed_count'] > 0 ? number_format((int) $campaign['failed_count'], 0, ',', '.') . ' hata' : 'hata yok' ?></small></td>
                                                <td data-label="Tarih"><?= htmlspecialchars((string) ($campaign['created_at'] ?? '-')) ?></td>
                                                <td data-label="İşlem" class="ui-admin-table-actions">
                                                    <?php if ((string) $campaign['status'] === 'draft'): ?>
                                                        <button type="button" class="ui-admin-btn ui-admin-btn-outline ui-admin-btn-xs" data-bulk-edit="<?= (int) $campaign['id'] ?>"><i class="bi bi-pencil"></i> Düzenle</button>
                                                    <?php else: ?>
                                                        <button type="button" class="ui-admin-btn ui-admin-btn-outline ui-admin-btn-xs" data-bulk-history-preview="<?= (int) $campaign['id'] ?>"><i class="bi bi-eye"></i> Ayrıntılar</button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </section>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($emailGroup === 'settings'): ?>
            <form method="POST" action="notifications.php?tab=email&amp;email_group=settings" class="notification-email-settings-card ui-card">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="action" value="save_email_settings">
                <?= adminRenderStatCards([
                    ['tone' => 'warning', 'icon' => 'bi-hourglass-split', 'label' => 'Kuyrukta', 'value' => number_format((int) $emailQueueStats['queued'], 0, ',', '.')],
                    ['tone' => 'info', 'icon' => 'bi-arrow-repeat', 'label' => 'İşleniyor', 'value' => number_format((int) $emailQueueStats['processing'], 0, ',', '.')],
                    ['tone' => 'success', 'icon' => 'bi-envelope-check', 'label' => 'Gönderildi', 'value' => number_format((int) $emailQueueStats['sent'], 0, ',', '.')],
                    ['tone' => 'danger', 'icon' => 'bi-envelope-exclamation', 'label' => 'Hatalı', 'value' => number_format((int) $emailQueueStats['failed'], 0, ',', '.')],
                ], ['class' => 'notification-email-queue-summary', 'aria_label' => 'E-posta kuyruğu özeti']) ?>
                <div class="notification-email-settings-grid">
                    <?php foreach ($emailSettingsSchema as $item): ?>
                        <?php $value = admin_notification_setting_value($adminSettings, $item); ?>
                        <div class="notification-setting-item">
                            <?php if ($item['type'] === 'bool'): ?>
                                <div class="notification-switch-row">
                                    <span class="notification-setting-label notif-setting-label-flat">
                                        <span>
                                            <strong><?= htmlspecialchars($item['label']) ?></strong>
                                            <span><?= htmlspecialchars($item['help']) ?></span>
                                        </span>
                                    </span>
                                    <label class="ui-admin-switch">
                                        <input type="checkbox" name="<?= htmlspecialchars($item['key']) ?>" value="1" <?= admin_notification_bool($adminSettings, (string) $item['key'], (string) ($item['default'] ?? '0')) ? 'checked' : '' ?> <?= (!$emailTemplateSchemaReady && $item['key'] === 'notif_email_channel_ready') ? 'disabled' : '' ?><?= $item['key'] === 'notif_email_channel_ready' ? ' data-notification-status-mirror-toggle="email-channel"' : '' ?>>
                                        <span class="ui-admin-switch-label">Aktif</span>
                                    </label>
                                </div>
                            <?php else: ?>
                                <label class="notification-setting-label">
                                    <span>
                                        <strong><?= htmlspecialchars($item['label']) ?></strong>
                                        <span><?= htmlspecialchars($item['help']) ?></span>
                                    </span>
                                </label>
                                <input type="number" name="<?= htmlspecialchars($item['key']) ?>" class="ui-admin-form-control" value="<?= htmlspecialchars($value) ?>" min="<?= (int) ($item['min'] ?? 0) ?>" max="<?= (int) ($item['max'] ?? 999999) ?>">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="notification-template-actions">
                    <small class="notif-help notif-cron-help">Cron komutu: <code>php cron/send-notification-email-queue.php --limit=25</code></small>
                    <button type="submit" class="ui-admin-btn ui-admin-btn-primary"><i class="bi bi-save"></i> E-Posta Ayarlarını Kaydet</button>
                </div>
            </form>
            <?php endif; ?>

            <?php if ($emailGroup === 'account'): ?>
            <div id="account-email-settings" class="notification-template-toolbar notification-channel-toolbar notification-account-email-toolbar">
                <div>
                    <h3><i class="bi bi-person-check"></i> Hesap E-Posta Şablonları</h3>
                    <p>Kayıt sonrası hoş geldin, doğrulama, şifre ve hesap güvenliği e-postalarını ayrı ayrı yönetin. SMTP sunucusu ve gönderen bilgileri Gelişmiş Ayarlar > E-posta Ayarları bölümünden kullanılır.</p>
                </div>
                <div class="notif-toolbar-badges">
                    <span class="notif-badge <?= $accountEmailSystemEnabled ? 'notif-badge-global' : 'notif-badge-user' ?>"
                          data-notification-status-mirror-target="account-email-system"
                          data-active-label="Hesap e-postaları aktif"
                          data-inactive-label="Hesap e-postaları kapalı">
                        <span data-notification-status-label><?= $accountEmailSystemEnabled ? 'Hesap e-postaları aktif' : 'Hesap e-postaları kapalı' ?></span>
                    </span>
                    <?= admin_notification_route_badges('email', 'user') ?>
                </div>
            </div>

            <?= adminRenderStatCards([
                ['tone' => 'info', 'icon' => 'bi-envelope-paper', 'label' => 'Hesap Şablonu', 'value' => number_format((int) $accountEmailStats['total'], 0, ',', '.')],
                ['tone' => 'success', 'icon' => 'bi-envelope-check', 'label' => 'Aktif', 'value' => number_format((int) $accountEmailStats['enabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'account-email', 'data-notification-status-count' => 'active']],
                ['tone' => 'warning', 'icon' => 'bi-envelope-slash', 'label' => 'Kapalı', 'value' => number_format((int) $accountEmailStats['disabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'account-email', 'data-notification-status-count' => 'inactive']],
            ], ['class' => 'notification-channel-summary notification-account-email-summary', 'aria_label' => 'Hesap e-posta şablon özeti']) ?>

            <?php if (!$accountEmailSystemEnabled): ?>
                <?= adminRenderAlert('Hesap e-postaları genel anahtarı kapalı olduğu için yeni üyelere hoş geldin e-postası gönderilmez. "Hesap E-postaları Aktif" anahtarını açıp kaydedin.', 'warning', ['icon' => 'bi-exclamation-triangle']) ?>
            <?php endif; ?>

            <form method="POST" action="notifications.php?tab=email&amp;email_group=account#account-email-settings" class="notification-email-settings-card notification-account-email-settings-card ui-card">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="action" value="save_account_email_settings">
                <div class="notification-email-settings-grid">
                    <div class="notification-setting-item is-wide">
                        <div class="notification-switch-row">
                            <span class="notification-setting-label notif-setting-label-flat">
                                <span>
                                    <strong>Hesap E-postaları Aktif</strong>
                                    <span>Kayıt sonrası hoş geldin ve hesap güvenliği e-postalarının otomatik gönderimini açar veya kapatır.</span>
                                </span>
                            </span>
                            <label class="ui-admin-switch">
                                <input type="checkbox" name="account_email_system_enabled" value="1" <?= $accountEmailSystemEnabled ? 'checked' : '' ?> data-notification-status-mirror-toggle="account-email-system">
                                <span class="ui-admin-switch-label">Aktif</span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="notification-template-actions">
                    <small class="notif-help">Hoş geldin e-postası için “Yeni Üyeye Hoş Geldin” şablonu ve bu genel anahtar açık olmalıdır.</small>
                    <button type="submit" class="ui-admin-btn ui-admin-btn-primary"><i class="bi bi-save"></i> Hesap E-Posta Ayarını Kaydet</button>
                </div>
            </form>

            <div class="notification-template-grid notification-channel-grid account-email-template-list ui-grid">
                <?php foreach ($accountEmailCatalog as $accountTemplateKey => $accountTemplate): ?>
                    <?php
                        $accountTemplateKey = (string) $accountTemplateKey;
                        $accountAnchor = admin_notification_account_email_anchor($accountTemplateKey);
                        $enabledKey = \App\Engine\Email\AccountEmailService::settingKey($accountTemplateKey, 'enabled');
                        $subjectKey = \App\Engine\Email\AccountEmailService::settingKey($accountTemplateKey, 'subject');
                        $bodyKey = \App\Engine\Email\AccountEmailService::settingKey($accountTemplateKey, 'body');
                        $enabledActive = admin_notification_bool($adminSettings, $enabledKey, (string) ($accountTemplate['enabled'] ?? '1'));
                        $subjectValue = (string) ($adminSettings[$subjectKey] ?? $accountTemplate['subject']);
                        $bodyValue = (string) ($adminSettings[$bodyKey] ?? $accountTemplate['body']);
                        $accountRequired = $accountEmailRequiredVariables[$accountTemplateKey] ?? [];
                    ?>
                    <form id="<?= htmlspecialchars($accountAnchor) ?>"
                          method="POST"
                          action="notifications.php?tab=email&amp;email_group=account#<?= htmlspecialchars($accountAnchor) ?>"
                          class="notification-template-card notification-channel-card account-email-template-card ui-card"
                          data-account-email-card="<?= htmlspecialchars($accountTemplateKey) ?>"
                          data-notification-status-card
                          data-notification-status-group="account-email"
                          data-variable-control="1"
                          data-variable-fields="<?= htmlspecialchars($subjectKey . ',' . $bodyKey) ?>"
                          data-variable-allowed="<?= admin_notification_json_attr($accountEmailAllowedVariables) ?>"
                          data-variable-required="<?= admin_notification_json_attr($accountRequired) ?>"
                          data-variable-enforce-required="1">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="account_email_template_key" value="<?= htmlspecialchars($accountTemplateKey) ?>">

                        <div class="notification-template-head ui-panel__head">
                            <div>
                                <h4><?= htmlspecialchars((string) $accountTemplate['label']) ?></h4>
                                <p><?= htmlspecialchars((string) $accountTemplate['description']) ?></p>
                                <div class="notification-template-meta">
                                    <span class="notif-badge <?= $enabledActive ? 'notif-badge-global' : 'notif-badge-user' ?>"
                                          data-notification-status-badge
                                          data-active-label="Şablon aktif"
                                          data-inactive-label="Şablon kapalı"
                                          data-active-icon="bi-envelope-check"
                                          data-inactive-icon="bi-envelope-slash">
                                        <i class="bi <?= $enabledActive ? 'bi-envelope-check' : 'bi-envelope-slash' ?>"></i>
                                        <span data-notification-status-label><?= $enabledActive ? 'Şablon aktif' : 'Şablon kapalı' ?></span>
                                    </span>
                                    <?= admin_notification_route_badges('email', 'user') ?>
                                </div>
                            </div>
                            <div class="notification-channel-switches">
                                <label class="ui-admin-switch">
                                    <input type="checkbox" name="<?= htmlspecialchars($enabledKey) ?>" value="1" <?= $enabledActive ? 'checked' : '' ?> data-notification-status-toggle>
                                    <span class="ui-admin-switch-label">Aktif</span>
                                </label>
                            </div>
                        </div>

                        <div class="notification-template-body ui-panel__body">
                            <div class="is-wide">
                                <label class="ui-admin-form-label" for="<?= htmlspecialchars($subjectKey) ?>">E-posta Konusu</label>
                                <input id="<?= htmlspecialchars($subjectKey) ?>" name="<?= htmlspecialchars($subjectKey) ?>" class="ui-admin-form-control" maxlength="255" value="<?= htmlspecialchars($subjectValue) ?>" required>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label" for="<?= htmlspecialchars($bodyKey) ?>">HTML E-posta İçeriği</label>
                                <textarea id="<?= htmlspecialchars($bodyKey) ?>" name="<?= htmlspecialchars($bodyKey) ?>" class="ui-admin-form-control account-email-body" rows="10" required><?= htmlspecialchars($bodyValue) ?></textarea>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Değişkenler</label>
                                <div class="notification-template-token-list">
                                    <?php foreach ($accountEmailAllowedVariables as $variable): ?>
                                        <button type="button" class="notification-template-token account-email-token" data-token="{{<?= htmlspecialchars($variable) ?>}}">{{<?= htmlspecialchars($variable) ?>}}</button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="is-wide notification-variable-status" data-variable-status></div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label" for="account_email_test_recipient_<?= htmlspecialchars($accountTemplateKey) ?>">Test Alıcısı</label>
                                <input id="account_email_test_recipient_<?= htmlspecialchars($accountTemplateKey) ?>" name="account_email_test_recipient" class="ui-admin-form-control" type="email" value="<?= htmlspecialchars((string) ($_SESSION['_auth_user_email'] ?? '')) ?>" placeholder="test@domain.com">
                            </div>
                            <textarea class="ui-admin-hidden account-email-default-body"><?= htmlspecialchars((string) $accountTemplate['body']) ?></textarea>
                        </div>

                        <div class="notification-template-actions">
                            <span class="notif-help">Bu şablon hesap işlemlerinden direkt gönderilir; bildirim kuyruğunu beklemez.</span>
                            <div class="notification-template-actions-group">
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline account-email-reset" data-default-subject="<?= htmlspecialchars((string) $accountTemplate['subject']) ?>">
                                    <i class="bi bi-arrow-counterclockwise"></i> Varsayılana Dön
                                </button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline account-email-preview-button">
                                    <i class="bi bi-eye"></i> Önizle
                                </button>
                                <button type="submit" name="action" value="send_account_email_test" class="ui-admin-btn ui-admin-btn-outline">
                                    <i class="bi bi-send-check"></i> Test Gönder
                                </button>
                                <button type="submit" name="action" value="save_account_email_template" class="ui-admin-btn ui-admin-btn-primary">
                                    <i class="bi bi-save"></i> Kaydet
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($emailGroup === 'admin'): ?>
            <div class="notification-template-toolbar notification-channel-toolbar notification-admin-email-toolbar">
                <div>
                    <h3><i class="bi bi-shield-check"></i> Yönetici E-Posta Şablonları</h3>
                    <p>Yeni üye kaydı ve güvenlik yoğunluğu gibi yönetici hesaplarına giden e-postaları ayrı ayrı düzenleyin.</p>
                </div>
                <div class="notif-toolbar-badges">
                    <span class="notif-badge notif-badge-global" data-notification-status-group="admin-email" data-notification-status-count="active" data-notification-status-count-suffix=" aktif"><?= (int) $adminEmailStats['enabled'] ?> aktif</span>
                    <?= admin_notification_route_badges('email', 'admin') ?>
                </div>
            </div>

            <?= adminRenderStatCards([
                ['tone' => 'info', 'icon' => 'bi-envelope-paper', 'label' => 'Yönetici Şablonu', 'value' => number_format((int) $adminEmailStats['total'], 0, ',', '.')],
                ['tone' => 'success', 'icon' => 'bi-envelope-check', 'label' => 'Aktif', 'value' => number_format((int) $adminEmailStats['enabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'admin-email', 'data-notification-status-count' => 'active']],
                ['tone' => 'warning', 'icon' => 'bi-envelope-slash', 'label' => 'Kapalı', 'value' => number_format((int) $adminEmailStats['disabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'admin-email', 'data-notification-status-count' => 'inactive']],
            ], ['class' => 'notification-channel-summary notification-admin-email-summary', 'aria_label' => 'Yönetici e-posta şablon özeti']) ?>

            <div class="notification-template-grid notification-channel-grid admin-email-template-list ui-grid">
                <?php foreach ($adminEmailCatalog as $adminTemplateKey => $adminTemplate): ?>
                    <?php
                        $adminTemplateKey = (string) $adminTemplateKey;
                        $adminAnchor = 'admin-email-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $adminTemplateKey);
                        $enabledKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'enabled');
                        $subjectKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'subject');
                        $bodyKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'body');
                        $actionLabelKey = \App\Engine\Email\AdminEmailService::settingKey($adminTemplateKey, 'action_label');
                        $enabledActive = admin_notification_bool($adminSettings, $enabledKey, (string) ($adminTemplate['enabled'] ?? '1'));
                        $subjectValue = (string) ($adminSettings[$subjectKey] ?? $adminTemplate['subject']);
                        $bodyValue = \App\Engine\Email\AdminEmailService::bodyForEditor($adminTemplateKey, (string) ($adminSettings[$bodyKey] ?? $adminTemplate['body']));
                        $actionLabelValue = (string) ($adminSettings[$actionLabelKey] ?? $adminTemplate['action_label']);
                        $adminRequired = $adminEmailRequiredVariables[$adminTemplateKey] ?? [];
                    ?>
                    <form id="<?= htmlspecialchars($adminAnchor) ?>"
                          method="POST"
                          action="notifications.php?tab=email&amp;email_group=admin#<?= htmlspecialchars($adminAnchor) ?>"
                          class="notification-template-card notification-channel-card admin-email-template-card ui-card"
                          data-admin-email-card="<?= htmlspecialchars($adminTemplateKey) ?>"
                          data-notification-status-card
                          data-notification-status-group="admin-email"
                          data-variable-control="1"
                          data-variable-fields="<?= htmlspecialchars($subjectKey . ',' . $bodyKey . ',' . $actionLabelKey) ?>"
                          data-variable-allowed="<?= admin_notification_json_attr(array_keys($adminEmailAllowedVariables)) ?>"
                          data-variable-required="<?= admin_notification_json_attr($adminRequired) ?>"
                          data-variable-enforce-required="1">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="admin_email_template_key" value="<?= htmlspecialchars($adminTemplateKey) ?>">

                        <div class="notification-template-head ui-panel__head">
                            <div>
                                <h4><?= htmlspecialchars((string) $adminTemplate['label']) ?></h4>
                                <p><?= htmlspecialchars((string) $adminTemplate['description']) ?></p>
                                <div class="notification-template-meta">
                                    <span class="notif-badge <?= $enabledActive ? 'notif-badge-global' : 'notif-badge-user' ?>"
                                          data-notification-status-badge
                                          data-active-label="Şablon aktif"
                                          data-inactive-label="Şablon kapalı"
                                          data-active-icon="bi-envelope-check"
                                          data-inactive-icon="bi-envelope-slash">
                                        <i class="bi <?= $enabledActive ? 'bi-envelope-check' : 'bi-envelope-slash' ?>"></i>
                                        <span data-notification-status-label><?= $enabledActive ? 'Şablon aktif' : 'Şablon kapalı' ?></span>
                                    </span>
                                    <?= admin_notification_route_badges('email', 'admin') ?>
                                </div>
                            </div>
                            <div class="notification-channel-switches">
                                <label class="ui-admin-switch">
                                    <input type="checkbox" name="<?= htmlspecialchars($enabledKey) ?>" value="1" <?= $enabledActive ? 'checked' : '' ?> data-notification-status-toggle>
                                    <span class="ui-admin-switch-label">Aktif</span>
                                </label>
                            </div>
                        </div>

                        <div class="notification-template-body ui-panel__body">
                            <div class="is-wide">
                                <label class="ui-admin-form-label" for="<?= htmlspecialchars($subjectKey) ?>">E-posta Konusu</label>
                                <input id="<?= htmlspecialchars($subjectKey) ?>" name="<?= htmlspecialchars($subjectKey) ?>" class="ui-admin-form-control" maxlength="255" value="<?= htmlspecialchars($subjectValue) ?>" required>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label" for="<?= htmlspecialchars($bodyKey) ?>">E-posta İçeriği</label>
                                <textarea id="<?= htmlspecialchars($bodyKey) ?>" name="<?= htmlspecialchars($bodyKey) ?>" class="ui-admin-form-control admin-email-body" rows="8" required><?= htmlspecialchars($bodyValue) ?></textarea>
                            </div>
                            <div>
                                <label class="ui-admin-form-label" for="<?= htmlspecialchars($actionLabelKey) ?>">Buton Metni</label>
                                <input id="<?= htmlspecialchars($actionLabelKey) ?>" name="<?= htmlspecialchars($actionLabelKey) ?>" class="ui-admin-form-control" maxlength="80" value="<?= htmlspecialchars($actionLabelValue) ?>">
                            </div>
                            <div>
                                <label class="ui-admin-form-label" for="admin_email_test_recipient_<?= htmlspecialchars($adminTemplateKey) ?>">Test Alıcısı</label>
                                <input id="admin_email_test_recipient_<?= htmlspecialchars($adminTemplateKey) ?>" name="admin_email_test_recipient" class="ui-admin-form-control" type="email" value="<?= htmlspecialchars((string) ($_SESSION['_auth_user_email'] ?? '')) ?>" placeholder="test@domain.com">
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Değişkenler</label>
                                <div class="notification-template-token-list">
                                    <?php foreach ($adminEmailAllowedVariables as $variable => $description): ?>
                                        <button type="button" class="notification-template-token admin-email-token" data-token="{{<?= htmlspecialchars((string) $variable) ?>}}" title="<?= htmlspecialchars((string) $description) ?>">{{<?= htmlspecialchars((string) $variable) ?>}}</button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="is-wide notification-variable-status" data-variable-status></div>
                            <textarea class="ui-admin-hidden admin-email-default-body"><?= htmlspecialchars((string) $adminTemplate['body']) ?></textarea>
                        </div>

                        <div class="notification-template-actions">
                            <span class="notif-help">Bu grup admin hesaplarına giden otomatik e-postaları yönetir.</span>
                            <div class="notification-template-actions-group">
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline admin-email-reset" data-default-subject="<?= htmlspecialchars((string) $adminTemplate['subject']) ?>" data-default-action-label="<?= htmlspecialchars((string) $adminTemplate['action_label']) ?>">
                                    <i class="bi bi-arrow-counterclockwise"></i> Varsayılana Dön
                                </button>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline admin-email-preview-button">
                                    <i class="bi bi-eye"></i> Önizle
                                </button>
                                <button type="submit" name="action" value="send_admin_email_test" class="ui-admin-btn ui-admin-btn-outline">
                                    <i class="bi bi-send-check"></i> Test Gönder
                                </button>
                                <button type="submit" name="action" value="save_admin_email_template" class="ui-admin-btn ui-admin-btn-primary">
                                    <i class="bi bi-save"></i> Kaydet
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($emailGroup === 'events'): ?>
            <div class="notification-template-toolbar notification-channel-toolbar notification-event-email-toolbar">
                <div>
                    <h3><i class="bi bi-envelope-check"></i> Olay E-Posta Şablonları</h3>
                    <p>Yorum, bahsetme, favori konu ve moderasyon olaylarından çıkan kuyruklu e-posta metinlerini yönetin.</p>
                </div>
                <div class="notif-toolbar-badges">
                    <span class="notif-badge notif-badge-global"><?= (int) count($notificationTemplates) ?> kayıt</span>
                    <?= admin_notification_route_badges('email', 'user') ?>
                </div>
            </div>

            <?= adminRenderStatCards([
                ['tone' => 'info', 'icon' => 'bi-check2-circle', 'label' => 'Aktif Kayıt', 'value' => number_format((int) $emailTemplateStats['active'], 0, ',', '.')],
                ['tone' => 'success', 'icon' => 'bi-envelope-check', 'label' => 'E-Posta Açık', 'value' => number_format((int) $emailTemplateStats['enabled'], 0, ',', '.'), 'attrs' => ['data-notification-status-group' => 'event-email', 'data-notification-status-count' => 'active']],
                ['tone' => 'warning', 'icon' => 'bi-envelope-exclamation', 'label' => 'Metni Eksik', 'value' => number_format((int) $emailTemplateStats['missing'], 0, ',', '.')],
            ], ['class' => 'notification-channel-summary', 'aria_label' => 'E-posta bildirim özeti']) ?>

            <div class="notification-template-grid notification-channel-grid ui-grid">
                <?php foreach ($notificationTemplates as $template): ?>
                    <?php
                        $templateKey = (string) $template['template_key'];
                        $anchor = admin_notification_template_anchor($templateKey);
                        $emailErrors = notificationTemplateEmailCopyErrors($template);
                        $emailReady = $emailErrors === [];
                        $emailControlsDisabled = !$emailTemplateSchemaReady;
                        $emailTestDisabled = $emailControlsDisabled || !$currentAdminEmailRecipient;
                        $variables = array_values((array) ($template['variables'] ?? []));
                        $emailRequired = admin_notification_required_notification_variables($templateKey, 'email');
                    ?>
                    <form id="<?= htmlspecialchars($anchor) ?>"
                          method="POST"
                          action="notifications.php?tab=email&amp;email_group=events#<?= htmlspecialchars($anchor) ?>"
                          class="notification-template-card notification-channel-card ui-card <?= !$emailReady ? 'is-email-missing' : '' ?>"
                          data-live-template-preview="1"
                          data-channel-preview="email"
                          data-template-key="<?= htmlspecialchars($templateKey) ?>"
                          data-notification-status-card
                          data-notification-status-group="event-email"
                          data-variable-control="1"
                          data-variable-fields="email_subject_template,email_body_template,email_link_template,email_preview_template"
                          data-variable-allowed="<?= admin_notification_json_attr(array_keys($allowedTemplateVariables)) ?>"
                          data-variable-required="<?= admin_notification_json_attr($emailRequired) ?>"
                          data-variable-enforce-required="conditional"
                          data-variable-required-toggle="email_enabled">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="channel" value="email">
                        <input type="hidden" name="template_key" value="<?= htmlspecialchars($templateKey) ?>">
                        <input type="hidden" name="in_app_enabled" value="<?= (int) ($template['in_app_enabled'] ?? 1) ?>">
                        <input type="hidden" name="title_template" value="<?= htmlspecialchars((string) ($template['title_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="message_template" value="<?= htmlspecialchars((string) ($template['message_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="link_template" value="<?= htmlspecialchars((string) ($template['link_template'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="notification-template-head ui-panel__head">
                            <div>
                                <h4><?= htmlspecialchars((string) $template['name']) ?></h4>
                                <p><?= htmlspecialchars((string) ($template['description'] ?? '')) ?></p>
                                <div class="notification-template-meta">
                                    <span class="notif-badge <?= $emailReady ? 'notif-badge-global' : 'notif-badge-user' ?>">
                                        <i class="bi <?= $emailReady ? 'bi-envelope-check' : 'bi-envelope-exclamation' ?>"></i>
                                        <?= $emailReady ? 'E-posta metni hazır' : 'E-posta metni eksik' ?>
                                    </span>
                                    <span class="notif-badge <?= (int) ($template['is_active'] ?? 1) === 1 ? 'notif-badge-global' : 'notif-badge-user' ?>"
                                          data-notification-status-badge
                                          data-active-label="Aktif"
                                          data-inactive-label="Pasif"
                                          data-active-icon="bi-envelope-check"
                                          data-inactive-icon="bi-envelope-slash">
                                        <i class="bi <?= (int) ($template['is_active'] ?? 1) === 1 ? 'bi-envelope-check' : 'bi-envelope-slash' ?>"></i>
                                        <span data-notification-status-label><?= (int) ($template['is_active'] ?? 1) === 1 ? 'Aktif' : 'Pasif' ?></span>
                                    </span>
                                    <?= admin_notification_route_badges('email', 'user') ?>
                                </div>
                            </div>
                            <div class="notification-channel-switches">
                                <input type="hidden" name="is_active" value="0">
                                <label class="ui-admin-switch">
                                    <input type="checkbox" name="is_active" value="1" <?= (int) ($template['is_active'] ?? 1) === 1 ? 'checked' : '' ?> data-notification-status-toggle>
                                    <span class="ui-admin-switch-label">Aktif</span>
                                </label>
                                <input type="hidden" name="email_enabled" value="0">
                                <label class="ui-admin-switch">
                                    <input type="checkbox" name="email_enabled" value="1" <?= (int) ($template['email_enabled'] ?? 0) === 1 ? 'checked' : '' ?> <?= $emailControlsDisabled ? 'disabled' : '' ?> data-notification-email-toggle>
                                    <span class="ui-admin-switch-label">E-Posta Gönder</span>
                                </label>
                            </div>
                        </div>

                        <div class="notification-template-body ui-panel__body">
                            <div>
                                <label class="ui-admin-form-label">Metin Adı</label>
                                <input type="text" name="name" class="ui-admin-form-control" required maxlength="160" value="<?= htmlspecialchars((string) $template['name']) ?>">
                            </div>
                            <div>
                                <label class="ui-admin-form-label">Bildirim Tipi</label>
                                <select name="type" class="ui-admin-form-control">
                                    <?php foreach (admin_notification_types() as $typeKey => $typeInfo): ?>
                                        <option value="<?= htmlspecialchars($typeKey) ?>" <?= (string) $template['type'] === $typeKey ? 'selected' : '' ?>><?= htmlspecialchars($typeInfo['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Açıklama</label>
                                <textarea name="description" class="ui-admin-form-control" rows="2"><?= htmlspecialchars((string) ($template['description'] ?? '')) ?></textarea>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">E-Posta Konusu</label>
                                <input type="text" name="email_subject_template" class="ui-admin-form-control" maxlength="255" value="<?= htmlspecialchars((string) ($template['email_subject_template'] ?? '')) ?>" <?= $emailControlsDisabled ? 'disabled' : '' ?>>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">Önizleme Metni</label>
                                <input type="text" name="email_preview_template" class="ui-admin-form-control" maxlength="255" value="<?= htmlspecialchars((string) ($template['email_preview_template'] ?? '')) ?>" <?= $emailControlsDisabled ? 'disabled' : '' ?>>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">E-Posta Gövdesi</label>
                                <textarea name="email_body_template" class="ui-admin-form-control" rows="6" <?= $emailControlsDisabled ? 'disabled' : '' ?>><?= htmlspecialchars((string) ($template['email_body_template'] ?? '')) ?></textarea>
                            </div>
                            <div class="is-wide">
                                <label class="ui-admin-form-label">E-Posta Linki</label>
                                <input type="text" name="email_link_template" class="ui-admin-form-control" maxlength="1024" value="<?= htmlspecialchars((string) ($template['email_link_template'] ?? '')) ?>" <?= $emailControlsDisabled ? 'disabled' : '' ?>>
                            </div>
                            <div>
                                <label class="ui-admin-form-label">Değişkenler</label>
                                <div class="notification-template-token-list">
                                    <?php foreach ($variables as $variable): ?>
                                        <span class="notification-template-token" title="<?= htmlspecialchars($allowedTemplateVariables[$variable] ?? '') ?>">{{<?= htmlspecialchars((string) $variable) ?>}}</span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="is-wide notification-variable-status" data-variable-status></div>
                            <?php if (!$emailReady): ?>
                                <div class="is-wide notification-email-warning"><i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars(implode(' ', $emailErrors)) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="notification-template-actions">
                            <span class="notif-help">Test e-postası doğrudan admin hesabınıza gönderilir. Otomatik gönderimler e-posta kuyruğunu kullanır.</span>
                            <div class="notification-template-actions-group">
                                <?php if (!empty($template['is_default'])): ?>
                                    <button type="submit" name="action" value="reset_template" class="ui-admin-btn ui-admin-btn-outline" formnovalidate <?= $emailControlsDisabled ? 'disabled' : '' ?>>
                                        <i class="bi bi-arrow-counterclockwise"></i> Varsayılana Dön
                                    </button>
                                <?php else: ?>
                                    <button type="submit" name="action" value="delete_template" class="ui-admin-btn ui-admin-btn-danger" formnovalidate>
                                        <i class="bi bi-trash"></i> Sil
                                    </button>
                                <?php endif; ?>
                                <button type="button" class="ui-admin-btn ui-admin-btn-outline" data-notification-preview-open>
                                    <i class="bi bi-eye"></i> Önizle
                                </button>
                                <button type="submit" name="action" value="send_email_test" class="ui-admin-btn ui-admin-btn-outline" <?= $emailTestDisabled ? 'disabled' : '' ?>>
                                    <i class="bi bi-envelope-check"></i> Test E-Postası
                                </button>
                                <button type="submit" name="action" value="save_template" class="ui-admin-btn ui-admin-btn-primary" <?= $emailControlsDisabled ? 'disabled' : '' ?>>
                                    <i class="bi bi-save"></i> Kaydet
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>


</div>

<div class="notification-preview-modal ui-admin-modal-overlay" id="notificationPreviewModal" hidden aria-hidden="true">
    <div class="notification-preview-backdrop" data-notification-preview-close data-ui-modal-close></div>
    <section class="notification-preview-dialog ui-admin-modal-shell ui-modal-shell ui-panel" role="dialog" aria-modal="true" aria-labelledby="notificationPreviewTitle">
        <header class="notification-preview-modal-head ui-modal__head ui-panel__head">
            <div>
                <span class="notification-preview-channel" data-notification-preview-channel>Önizleme</span>
                <h3 id="notificationPreviewTitle">Bildirim Önizlemesi</h3>
            </div>
            <button type="button" class="ui-admin-detail-close" data-notification-preview-close data-ui-modal-close aria-label="Önizlemeyi kapat">
                <i class="bi bi-x-lg"></i>
            </button>
        </header>
        <div class="notification-preview-modal-body ui-modal__body ui-panel__body">
            <div class="notification-template-preview notification-preview-modal-content" data-notification-preview-content></div>
        </div>
    </section>
</div>

<script type="application/json" id="adminNotificationsPageData"><?= json_encode([
    'editorDrawer' => $notificationDrawerMode,
    'composerTemplates' => $composerTemplatePayload,
    'templatePreviewPayloads' => $templatePreviewPayloads,
    'accountEmailPreviewPayload' => $accountEmailPreviewPayload,
    'adminEmailPreviewPayload' => $adminEmailPreviewPayload,
    'bulkEmail' => [
        'api' => $bulkEmailApiEndpoint,
        'csrf' => $csrfToken,
        'eligibleCount' => $bulkEmailEligibleCount,
        'activeCampaign' => $bulkEmailActiveCampaign,
        'workerEnabled' => $bulkEmailWorkerEnabled,
        'batchSize' => $bulkEmailBatchSize,
        'maxAttempts' => $bulkEmailMaxAttempts,
        'canDispatch' => $bulkEmailCanDispatch,
        'queueSnapshot' => $bulkEmailQueueSnapshot,
        'cronSnapshot' => $bulkEmailCronSnapshot,
    ],
    'typeMeta' => admin_notification_types(),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}' ?></script>
<?php if ($tab === 'rules'): ?>
<dialog id="notificationEditorDrawer" class="notification-editor-drawer" aria-labelledby="notificationEditorDrawerTitle">
    <section class="notification-editor-drawer-shell">
        <header class="notification-editor-drawer-head">
            <div><small>Bildirim içeriği</small><h2 id="notificationEditorDrawerTitle">İçeriği düzenle</h2></div>
            <button type="button" class="ui-admin-btn ui-admin-btn-ghost ui-admin-btn-sm" data-editor-drawer-close aria-label="Düzenleme panelini kapat" autofocus><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
        <div class="notification-editor-drawer-loading" role="status" data-editor-drawer-loading>İçerik yükleniyor…</div>
        <iframe class="notification-editor-drawer-frame" title="Bildirim içeriğini düzenle" data-editor-drawer-frame></iframe>
    </section>
</dialog>
<?php endif; ?>
<script src="<?= asset_url('admin/assets/notifications-page.js', $baseUri) ?>" defer></script>

<?php require_once __DIR__ . '/footer.php'; ?>
