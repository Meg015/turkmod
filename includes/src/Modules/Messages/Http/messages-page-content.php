<?php

declare(strict_types=1);

use App\Modules\Messages\Services\MessageService;

$messagesBaseUrl = routePublicStaticUrl('messages');
$pageTitle = 'Mesajlar';
$metaDescription = 'Uyelere ozel birebir mesajlasma alani.';
$userId = (int) ($_SESSION['_auth_user_id'] ?? 0);

if ($userId <= 0) {
    $loginUrl = routePublicStaticUrl('login');
    $redirectTarget = (string) ($_SERVER['REQUEST_URI'] ?? $messagesBaseUrl);
    header('Location: ' . $loginUrl . '?redirect=' . rawurlencode($redirectTarget));
    exit;
}

$pdo = requireDatabaseConnection($pdo ?? null);
$service = new MessageService();
$messagesReady = $service->isSchemaReady($pdo);
$messagesUnavailableMessage = $service->unavailableMessage();

$errorMessage = function_exists('get_flash') ? (string) (get_flash('error') ?? '') : '';
$successMessage = function_exists('get_flash') ? (string) (get_flash('success') ?? '') : '';
$activeThreadId = max(0, (int) ($_GET['thread'] ?? 0));
$targetUserFromQuery = max(0, (int) ($_GET['with'] ?? 0));

if (!$messagesReady && $errorMessage === '') {
    $errorMessage = $messagesUnavailableMessage;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$messagesReady) {
        $errorMessage = $messagesUnavailableMessage;
    } else {
        $action = trim((string) ($_POST['action'] ?? ''));
        if (!verify_csrf_token((string) ($_POST['_token'] ?? ''))) {
            $errorMessage = 'Guvenlik dogrulamasi basarisiz oldu.';
        } else {
            if ($action === 'send') {
                $postedThreadId = max(0, (int) ($_POST['thread_id'] ?? 0));
                $result = $service->sendMessageToThread(
                    $pdo,
                    $userId,
                    $postedThreadId,
                    (string) ($_POST['body'] ?? ''),
                    rtrim((string) ($baseUri ?? ''), '/'),
                );
                if (!empty($result['success'])) {
                    if (function_exists('flash')) {
                        flash('success', 'Mesaj gonderildi.');
                    }
                    header('Location: ' . $messagesBaseUrl . '?thread=' . (int) ($result['thread_id'] ?? 0));
                    exit;
                }

                $errorMessage = (string) ($result['message'] ?? 'Mesaj gonderilemedi.');
                $activeThreadId = $postedThreadId;
            } elseif ($action === 'start') {
                $targetUserId = max(0, (int) ($_POST['target_user_id'] ?? 0));
                $result = $service->sendMessage(
                    $pdo,
                    $userId,
                    $targetUserId,
                    (string) ($_POST['body'] ?? ''),
                    rtrim((string) ($baseUri ?? ''), '/'),
                );
                if (!empty($result['success'])) {
                    if (function_exists('flash')) {
                        flash('success', 'Yeni sohbet baslatildi.');
                    }
                    header('Location: ' . $messagesBaseUrl . '?thread=' . (int) ($result['thread_id'] ?? 0));
                    exit;
                }

                $errorMessage = (string) ($result['message'] ?? 'Sohbet baslatilamadi.');
            }
        }
    }
}

if ($messagesReady && $targetUserFromQuery > 0) {
    $threadId = $service->getOrCreateThreadByUser($pdo, $userId, $targetUserFromQuery);
    if ($threadId > 0) {
        $activeThreadId = $threadId;
    } elseif ($errorMessage === '') {
        $errorMessage = 'Sohbet acilamadi.';
    }
}

$activeThreadPayload = $messagesReady && $activeThreadId > 0
    ? $service->openThread($pdo, $userId, $activeThreadId, rtrim((string) ($baseUri ?? ''), '/'))
    : null;
if ($activeThreadId > 0 && $activeThreadPayload === null && $errorMessage === '') {
    $errorMessage = 'Secilen sohbet bulunamadi.';
}

$threads = $messagesReady
    ? $service->listThreads($pdo, $userId, 80, rtrim((string) ($baseUri ?? ''), '/'))
    : [];
$activeThread = is_array($activeThreadPayload['thread'] ?? null) ? $activeThreadPayload['thread'] : null;
$activeMessages = is_array($activeThreadPayload['messages'] ?? null) ? $activeThreadPayload['messages'] : [];
$unreadTotal = $messagesReady ? $service->unreadCount($pdo, $userId) : 0;

$markedUnreadCount = (int) ($activeThreadPayload['marked_unread_count'] ?? 0);
if ($markedUnreadCount > 0 && $successMessage === '') {
    $successMessage = $markedUnreadCount . ' okunmamis mesaj okundu olarak isaretlendi.';
}

$successMsg = $successMessage;
$errorMsg = $errorMessage;

$csrfToken = csrf_token();
$messagesApiUrl = rtrim((string) ($baseUri ?? ''), '/') . '/api/messages.php';
$activeThreadId = $activeThread !== null ? (int) ($activeThread['thread_id'] ?? 0) : 0;

$pageCssFiles = array_values(array_unique(array_merge(
    $pageCssFiles ?? [],
    ['assets/css/messages-page.css'],
)));

require_once $projectRoot . '/includes/public-header.php';
?>

<?php if (!function_exists('usesPublicThemeRenderer') || !usesPublicThemeRenderer()): ?>
<div class="container public-container public-breadcrumb breadcrumb-container breadcrumb-container-spaced ui-container">
    <nav class="breadcrumb" aria-label="Sayfa yolu">
        <a href="<?= htmlspecialchars((string) ($baseUri ?? ''), ENT_QUOTES, 'UTF-8') ?>/index.php"><i class="bi bi-house-door" aria-hidden="true"></i> Ana Sayfa</a>
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
        <span>Mesajlar</span>
    </nav>
</div>
<?php endif; ?>

<section
    class="messages-shell"
    aria-label="Özel mesajlar"
    data-messages-view="<?= $activeThreadId > 0 && (isset($_GET['thread']) || isset($_GET['with'])) ? 'chat' : 'inbox' ?>"
    data-messages-root
    data-messages-api-url="<?= htmlspecialchars($messagesApiUrl, ENT_QUOTES, 'UTF-8') ?>"
    data-messages-url="<?= htmlspecialchars($messagesBaseUrl, ENT_QUOTES, 'UTF-8') ?>"
    data-messages-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
    data-active-thread-id="<?= (int) $activeThreadId ?>"
    data-current-user-id="<?= (int) $userId ?>"
>
    <?php if ($successMessage !== ''): ?>
        <div class="messages-alert is-success" role="status">
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            <span><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="messages-alert is-error" role="alert">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <span><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <div class="messages-workspace">
        <aside class="messages-sidebar" aria-label="Sohbet listesi">
            <div class="messages-sidebar-head">
                <div class="messages-sidebar-title">
                    <h2>Sohbetler</h2>
                    <p>
                        <span data-messages-thread-count><?= number_format(count($threads), 0, ',', '.') ?></span> sohbet
                        <span aria-hidden="true">&middot;</span>
                        <span data-messages-unread-count><?= number_format($unreadTotal, 0, ',', '.') ?></span> okunmamış
                    </p>
                </div>
                <div class="messages-sidebar-actions">
                    <a href="<?= htmlspecialchars($messagesBaseUrl, ENT_QUOTES, 'UTF-8') ?>" class="messages-refresh-link" title="Yenile" aria-label="Sohbetleri yenile">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    </a>
                    <button class="messages-new-chat-btn" type="button" aria-label="Yeni Sohbet Başlat" data-messages-new-chat-toggle title="Yeni Mesaj">
                        <i class="bi bi-envelope-plus" aria-hidden="true"></i>
                        <span>Yeni mesaj</span>
                    </button>
                </div>
            </div>
            <div class="messages-sidebar-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" placeholder="Sohbetlerde ara..." aria-label="Sohbetlerde ara" autocomplete="off" data-messages-sidebar-search-input>
            </div>

            <div class="messages-bulk-actions" data-messages-bulk-actions hidden>
                <button type="button" data-messages-bulk-toggle aria-expanded="false" aria-controls="messages-bulk-controls"><i class="bi bi-check2-square" aria-hidden="true"></i> Sohbet seç</button>
                <div class="messages-bulk-controls" id="messages-bulk-controls" data-messages-bulk-controls hidden>
                    <label><input type="checkbox" data-messages-select-all> Görünenleri seç</label>
                    <button type="button" data-messages-bulk-delete disabled><i class="bi bi-trash3" aria-hidden="true"></i> Seçilenleri sil</button>
                    <span class="messages-bulk-count" data-messages-bulk-count aria-live="polite"></span>
                </div>
            </div>

            <div class="messages-no-results" data-messages-no-results role="status" hidden>
                <i class="bi bi-search" aria-hidden="true"></i>
                <strong>Sohbet bulunamadı</strong>
                <p>Farklı bir isim veya kelimeyle tekrar ara.</p>
            </div>

            <?php if ($threads === []): ?>
                <div class="messages-empty-state">
                    <i class="bi bi-inbox" aria-hidden="true"></i>
                    <strong>İlk sohbetini başlat</strong>
                    <p>Bir üyeye ulaşmak için Yeni mesaj butonunu kullanabilirsin.</p>
                </div>
            <?php else: ?>
                <div class="messages-thread-list" data-messages-thread-list>
                    <?php foreach ($threads as $threadItem): ?>
                        <?php
                        $threadItemId = (int) ($threadItem['thread_id'] ?? 0);
                        $isActive = $threadItemId > 0 && $threadItemId === $activeThreadId;
                        $unreadCount = (int) ($threadItem['unread_count'] ?? 0);
                        $threadUrl = (string) ($threadItem['thread_url'] ?? ($messagesBaseUrl . '?thread=' . $threadItemId));
                        $threadPresenceOnline = !empty($threadItem['with_user_is_online']);
                        $threadPresenceVisible = !array_key_exists('with_user_presence_visible', $threadItem) || !empty($threadItem['with_user_presence_visible']);
                        $threadPresenceClass = $threadPresenceOnline ? 'is-online' : 'is-offline';
                        $threadPresenceLabel = $threadPresenceOnline ? 'Çevrimiçi' : 'Çevrimdışı';
                        ?>
                        <div
                            class="messages-thread-row<?= $isActive ? ' is-active' : '' ?>"
                            data-thread-item
                            data-thread-id="<?= $threadItemId ?>"
                            data-with-user-id="<?= (int) ($threadItem['with_user_id'] ?? 0) ?>"
                        >
                            <a
                                href="<?= htmlspecialchars($threadUrl, ENT_QUOTES, 'UTF-8') ?>"
                                class="messages-thread-item<?= $isActive ? ' is-active' : '' ?>"
                                <?= $isActive ? 'aria-current="true"' : '' ?>
                            >
                            <span class="messages-avatar-presence messages-avatar-presence--thread">
                                <img
                                    src="<?= htmlspecialchars((string) ($threadItem['with_user_avatar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                    alt="<?= htmlspecialchars((string) ($threadItem['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?>"
                                    width="42"
                                    height="42"
                                    loading="lazy"
                                    data-ui-avatar-img
                                >
                                <?php if ($threadPresenceVisible): ?>
                                <span
                                    class="messages-presence-dot <?= $threadPresenceClass ?>"
                                    role="img"
                                    tabindex="0"
                                    aria-label="<?= htmlspecialchars($threadPresenceLabel, ENT_QUOTES, 'UTF-8') ?>"
                                    data-presence-tooltip="<?= htmlspecialchars($threadPresenceLabel, ENT_QUOTES, 'UTF-8') ?>"
                                    data-presence-label="<?= htmlspecialchars($threadPresenceLabel, ENT_QUOTES, 'UTF-8') ?>"
                                    data-presence-user-id="<?= (int) ($threadItem['with_user_id'] ?? 0) ?>"
                                    data-user-presence-dot
                                    data-messages-presence-indicator
                                    data-messages-thread-presence
                                ></span>
                                <?php endif; ?>
                            </span>
                            <span class="messages-thread-main">
                                <span class="messages-thread-topline">
                                    <strong><?= htmlspecialchars((string) ($threadItem['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <time datetime="<?= htmlspecialchars((string) ($threadItem['last_message_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) ($threadItem['last_message_at_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </time>
                                </span>
                                <span class="messages-thread-preview"><?= htmlspecialchars((string) ($threadItem['last_message_preview'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if (!empty($threadItem['last_message_is_mine'])): ?>
                                    <span class="messages-thread-read-state<?= !empty($threadItem['last_message_read']) ? ' is-read' : '' ?>">
                                        <?= !empty($threadItem['last_message_read']) ? 'Okundu' : 'Gönderildi' ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                            <?php if ($unreadCount > 0): ?>
                                <span class="messages-thread-unread"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
                            <?php endif; ?>
                            </a>
                            <input type="checkbox" class="messages-thread-checkbox" data-messages-thread-select hidden
                                   aria-label="<?= htmlspecialchars((string) ($threadItem['with_user_name'] ?? 'Kullanıcı'), ENT_QUOTES, 'UTF-8') ?> ile sohbeti seç">
                            <button
                                type="button"
                                class="messages-thread-delete"
                                data-messages-thread-delete
                                data-delete-thread-id="<?= $threadItemId ?>"
                                data-delete-thread-name="<?= htmlspecialchars((string) ($threadItem['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?>"
                                aria-label="<?= htmlspecialchars((string) ($threadItem['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?> ile sohbeti sil"
                                title="Sohbeti sil"
                            >
                                <i class="bi bi-trash3" aria-hidden="true"></i>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </aside>

        <section class="messages-panel" aria-label="Aktif sohbet">
            <?php if ($activeThread === null): ?>
                <div class="messages-empty-chat">
                    <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                    <h2>Sohbetlerin burada</h2>
                    <p>Listeden bir sohbet seç veya Yeni mesaj ile ilk adımı at.</p>
                </div>
            <?php else: ?>
                <header class="messages-panel-head" tabindex="-1">
                    <button type="button" class="messages-back" data-messages-back aria-label="Sohbet listesine dön" title="Sohbetlere dön">
                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    </button>
                    <?php
                    $peerProfileUrl = publicProfileUrl([
                        'id' => (int) ($activeThread['with_user_id'] ?? 0),
                        'name' => (string) ($activeThread['with_user_name'] ?? '')
                    ]);
                    $activePresenceOnline = !empty($activeThread['with_user_is_online']);
                    $activePresenceVisible = !array_key_exists('with_user_presence_visible', $activeThread) || !empty($activeThread['with_user_presence_visible']);
                    $activePresenceClass = $activePresenceOnline ? 'is-online' : 'is-offline';
                    $activePresenceLabel = $activePresenceOnline ? 'Çevrimiçi' : 'Çevrimdışı';
                    ?>
                    <a href="<?= htmlspecialchars($peerProfileUrl, ENT_QUOTES, 'UTF-8') ?>" class="messages-peer">
                        <span class="messages-avatar-presence messages-avatar-presence--peer">
                            <img
                                src="<?= htmlspecialchars((string) ($activeThread['with_user_avatar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars((string) ($activeThread['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?>"
                                width="46"
                                height="46"
                                loading="lazy"
                                data-ui-avatar-img
                            >
                            <?php if ($activePresenceVisible): ?>
                            <span
                                class="messages-presence-dot <?= $activePresenceClass ?>"
                                role="img"
                                tabindex="0"
                                aria-label="<?= htmlspecialchars($activePresenceLabel, ENT_QUOTES, 'UTF-8') ?>"
                                data-presence-tooltip="<?= htmlspecialchars($activePresenceLabel, ENT_QUOTES, 'UTF-8') ?>"
                                data-presence-label="<?= htmlspecialchars($activePresenceLabel, ENT_QUOTES, 'UTF-8') ?>"
                                data-presence-user-id="<?= (int) ($activeThread['with_user_id'] ?? 0) ?>"
                                data-user-presence-dot
                                data-messages-presence-indicator
                                data-messages-active-presence
                            ></span>
                            <?php endif; ?>
                        </span>
                        <div class="messages-peer-copy">
                            <strong><?= htmlspecialchars((string) ($activeThread['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?></strong>
                            <span>Profilini gör</span>
                        </div>
                    </a>
                </header>

                <div class="messages-stream" data-messages-stream>
                    <?php if ($activeMessages === []): ?>
                        <div class="messages-stream-empty">
                            <i class="bi bi-envelope-open" aria-hidden="true"></i>
                            <p>Henüz mesaj yok. Bir merhaba ile başlayabilirsin.</p>
                        </div>
                    <?php else: ?>
                        <?php
                        // Group messages: consecutive messages from same sender
                        $msgCount = count($activeMessages);
                        $prevSenderId = null;
                        $prevDate = null;
                        for ($i = 0; $i < $msgCount; $i++):
                            $msg = $activeMessages[$i];
                            $isMine = !empty($msg['is_mine']);
                            $senderId = (int) ($msg['sender_user_id'] ?? 0);
                            $isRead = !empty($msg['is_read_by_recipient']);

                            // Determine group position
                            $msgDate = date('Y-m-d', strtotime((string) ($msg['created_at'] ?? '')));
                            $nextDate = ($i + 1 < $msgCount)
                                ? date('Y-m-d', strtotime((string) ($activeMessages[$i + 1]['created_at'] ?? '')))
                                : null;
                            $nextSenderId = ($i + 1 < $msgCount)
                                ? (int) ($activeMessages[$i + 1]['sender_user_id'] ?? 0)
                                : null;
                            $isGroupStart = ($prevSenderId === null || $prevSenderId !== $senderId || $prevDate !== $msgDate);
                            $isGroupEnd = ($nextSenderId === null || $nextSenderId !== $senderId || $nextDate !== $msgDate);

                            // Date separator
                            if ($msgDate !== $prevDate && $msgDate !== '1970-01-01'):
                                $label = date('d.m.Y', strtotime($msgDate));
                        ?>
                            <div class="msg-date-separator">
                                <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endif; $prevDate = $msgDate; ?>

                            <?php
                            // Group classes
                            $groupClasses = 'msg';
                            $groupClasses .= $isMine ? ' is-mine' : ' is-theirs';
                            $groupClasses .= !empty($msg['is_deleted']) ? ' is-deleted' : '';
                            $showAvatar = !$isMine && ($isGroupEnd || (!$isGroupStart && !$isGroupEnd && $i === $msgCount - 1));
                            if ($isGroupStart) $groupClasses .= ' msg-group-first';
                            if ($isGroupEnd) $groupClasses .= ' msg-group-last';
                            if (!$isGroupStart && !$isGroupEnd) $groupClasses .= ' msg-group-middle';
                            ?>
                            <article class="<?= trim($groupClasses) ?>" data-message-id="<?= (int) ($msg['id'] ?? 0) ?>">
                                <?php if (!$isMine): ?>
                                <div class="msg-avatar">
                                    <?php if ($showAvatar): ?>
                                    <img
                                        src="<?= htmlspecialchars((string) ($activeThread['with_user_avatar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                        alt="<?= htmlspecialchars((string) ($activeThread['with_user_name'] ?? 'Kullanici'), ENT_QUOTES, 'UTF-8') ?>"
                                        width="32"
                                        height="32"
                                        loading="lazy"
                                        data-ui-avatar-img
                                    >
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <div class="msg-content">
                                    <div class="msg-body"><?= htmlspecialchars((string) ($msg['body'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php if ($isGroupEnd || $isMine): ?>
                                    <div class="msg-meta">
                                        <time datetime="<?= htmlspecialchars((string) ($msg['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars((string) ($msg['created_at_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                        </time>
                                        <?php if ($isMine): ?>
                                        <span class="msg-read-state<?= $isRead ? ' is-read' : '' ?>" role="img" aria-label="<?= $isRead ? 'Okundu' : 'Gönderildi' ?>"<?= $isRead && !empty($msg['read_at_label']) ? ' title="Görüldü: ' . htmlspecialchars((string)$msg['read_at_label'], ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
                                            <?php if ($isRead): ?>
                                                <i class="bi bi-check-all" aria-hidden="true"></i>
                                            <?php else: ?>
                                                <i class="bi bi-check" aria-hidden="true"></i>
                                            <?php endif; ?>
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isMine && empty($msg['is_deleted']) && time() - strtotime((string) ($msg['created_at'] ?? '')) <= 15 * 60): ?>
                                    <div class="msg-options dropdown">
                                        <button class="msg-options-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mesaj seçenekleri">
                                            <i class="bi bi-three-dots" aria-hidden="true"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><button class="dropdown-item" type="button" data-msg-action="edit"><i class="bi bi-pencil" aria-hidden="true"></i> Düzenle</button></li>
                                            <li><button class="dropdown-item text-danger" type="button" data-msg-action="delete"><i class="bi bi-trash" aria-hidden="true"></i> Sil</button></li>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php
                            $prevSenderId = $senderId;
                        endfor;
                        ?>
                    <?php endif; ?>
                </div>

                <form method="post" class="messages-composer" data-messages-send-form data-no-loading-state="true">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="send">
                    <input type="hidden" name="thread_id" value="<?= (int) $activeThreadId ?>" data-messages-thread-id>
                    <div class="messages-composer-inner">
                        <textarea class="messages-composer-textarea" name="body" rows="1" maxlength="4000" placeholder="Bir mesaj yazın..." aria-label="Mesajınız" aria-describedby="messages-composer-help" required></textarea>
                        <button type="submit" class="messages-submit"<?= $messagesReady ? '' : ' disabled aria-disabled="true"' ?> title="Gönder" aria-label="Mesajı gönder">
                            <i class="bi bi-send-fill" aria-hidden="true"></i>
                        </button>
                    </div>
                    <p class="messages-composer-help" id="messages-composer-help">Enter ile gönder <span aria-hidden="true">·</span> Shift + Enter ile yeni satır</p>
                </form>
            <?php endif; ?>
        </section>
    </div>
</section>

<!-- Modal overlay starting new chats -->
<?php
$retryNewChat = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && ($_POST['action'] ?? null) === 'start'
    && $errorMessage !== '';
$newChatRecipient = $retryNewChat && is_string($_POST['target_user_name'] ?? null) ? $_POST['target_user_name'] : '';
$newChatDraft = $retryNewChat && is_string($_POST['body'] ?? null) ? $_POST['body'] : '';
?>
<div class="messages-modal" id="newChatModal" role="dialog" aria-modal="true" aria-labelledby="newChatModalTitle"<?= $retryNewChat ? ' data-messages-retry' : '' ?> hidden aria-hidden="true">
    <div class="messages-modal-backdrop" data-messages-modal-close data-ui-modal-close></div>
    <div class="messages-modal-container ui-modal-shell ui-panel">
        <div class="messages-modal-header ui-modal__head ui-panel__head">
            <h3 id="newChatModalTitle">Yeni Mesaj</h3>
            <button type="button" class="messages-modal-close" data-messages-modal-close data-ui-modal-close aria-label="Kapat">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <form method="post" class="messages-start-form" data-messages-start-form>
            <div class="messages-modal-body ui-modal__body ui-panel__body">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="start">
                <input type="hidden" name="target_user_id" value="" data-messages-target-user-id>

                <?php if ($retryNewChat): ?>
                    <div class="messages-alert is-error" role="alert" data-messages-retry-error>
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
                <div class="messages-modal-field">
                    <label for="newChatSearch">Kullanıcı Ara</label>
                    <div class="messages-modal-search-wrapper">
                        <i class="bi bi-search"></i>
                        <input type="text" id="newChatSearch" name="target_user_name" value="<?= htmlspecialchars($newChatRecipient, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="off" placeholder="En az 2 harf yazın..." data-messages-user-search required>
                    </div>
                    <div class="messages-search-results" data-messages-search-results hidden></div>
                </div>

                <div class="messages-modal-field">
                    <label for="newChatMessage">Mesajınız</label>
                    <textarea id="newChatMessage" name="body" rows="4" maxlength="4000" placeholder="İlk mesajınızı buraya yazın..." required>
<?= htmlspecialchars($newChatDraft, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
                </div>

            </div>
            <div class="messages-modal-footer ui-modal__foot ui-panel__foot">
                <button type="submit" class="messages-modal-submit"<?= $messagesReady ? '' : ' disabled aria-disabled="true"' ?>>
                    <i class="bi bi-send-fill"></i>
                    <span>Sohbeti Başlat</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script src="<?= asset_url('assets/js/messages-page.js', $baseUri) ?>" defer></script>

<?php require_once $projectRoot . '/includes/public-footer.php'; ?>
