<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

$prtdft_settings = get_option('prtdft_settings', []);
if (!is_array($prtdft_settings)) $prtdft_settings = [];

$prtdft_api_base_url = isset($prtdft_settings['api_base_url']) ? trim((string)$prtdft_settings['api_base_url']) : 'https://www.prtdev.com/tp_woocommerce/api/';
if ($prtdft_api_base_url === '' || rtrim($prtdft_api_base_url, '/') === 'https://www.prtdev.com/api') $prtdft_api_base_url = 'https://www.prtdev.com/tp_woocommerce/api/';
$prtdft_api_base_url = trailingslashit($prtdft_api_base_url);

$prtdft_shop_id = (string)($prtdft_settings['shop_id'] ?? '');
$prtdft_api_token = (string)($prtdft_settings['api_token'] ?? '');

if ($prtdft_shop_id !== '' && $prtdft_api_token !== '') {
    wp_remote_post($prtdft_api_base_url . 'unregister.php', [
        'timeout' => 15,
        'blocking' => true,
        'headers' => [
            'Content-Type' => 'application/json',
            'X-API-Token' => $prtdft_api_token,
        ],
        'body' => wp_json_encode([
            'shop_id' => $prtdft_shop_id,
            'reason' => 'plugin_uninstalled',
            'domain' => home_url(),
        ]),
    ]);
}

delete_option('prtdft_settings');
delete_option('prtdft_regenerate_on_next_load');
