<?php
$eventsRuntimeSettings = array_merge([
    'apiBaseUrl' => eventsPublicUrl('api'),
    'pollingInterval' => max(5, (int)($config['frontend_toast_polling_interval'] ?? 15)) * 1000,
    'animationsEnabled' => !isset($config['frontend_animations_enabled']) || $config['frontend_animations_enabled'] === 'true',
    'soundsEnabled' => !isset($config['frontend_sounds_enabled']) || $config['frontend_sounds_enabled'] === 'true',
], $wheelFrontendSettings ?? []);
?>
<script type="application/json" id="eventsRuntimeSettings"<?= function_exists('appCspNonceAttr') ? appCspNonceAttr() : '' ?>><?= json_encode($eventsRuntimeSettings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script src="<?= eventsGetAssetUrl('/events/assets/js/events.js', 'js') ?>" defer></script>
