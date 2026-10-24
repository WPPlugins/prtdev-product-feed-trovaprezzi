<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Remote_Settings_Sync
{
    private const LAST_SYNC_OPTION = 'prtdft_last_remote_settings_sync';
    private const LAST_VERSION_OPTION = 'prtdft_last_reported_plugin_version';

    public function __construct()
    {
        add_action('update_option_prtdft_settings', [$this, 'handle_settings_update'], 10, 3);
        add_action('admin_init', [$this, 'maybe_sync_after_update_or_periodic']);
    }

    public function handle_settings_update($oldValue, $value, $option): void
    {
        if ($option !== 'prtdft_settings') {
            return;
        }

        $this->sync('settings_updated');
    }

    public function maybe_sync_after_update_or_periodic(): void
    {
        if (!is_admin() || !current_user_can('manage_woocommerce')) {
            return;
        }

        $currentVersion = defined('PRTDFT_PLUGIN_VERSION') ? (string) PRTDFT_PLUGIN_VERSION : '';
        $lastReportedVersion = (string) get_option(self::LAST_VERSION_OPTION, '');

        if ($currentVersion !== '' && $currentVersion !== $lastReportedVersion) {
            if ($this->sync('plugin_updated')) {
                update_option(self::LAST_VERSION_OPTION, $currentVersion, false);
            }
            return;
        }

        $last = (int) get_option(self::LAST_SYNC_OPTION, 0);
        if ($last > 0 && ($last + 6 * HOUR_IN_SECONDS) > time()) {
            return;
        }

        $this->sync('heartbeat');
    }

    public function sync(string $eventType = 'manual'): bool
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) {
            return false;
        }

        $connected = (string) ($settings['connected'] ?? 'no') === 'yes';
        $shopId = (string) ($settings['shop_id'] ?? '');
        $apiToken = (string) ($settings['api_token'] ?? '');

        if (!$connected || $shopId === '' || $apiToken === '') {
            return false;
        }

        if (!PRTDFT_Billing::can_configure()) return false;

        $payloadSettings = $settings;
        unset($payloadSettings['api_token']);

        $currentVersion = defined('PRTDFT_PLUGIN_VERSION') ? (string) PRTDFT_PLUGIN_VERSION : '';

        $payload = [
            'shop_id' => $shopId,
            'event_type' => $eventType,
            'settings_json' => $payloadSettings,
            'rules_json' => (string) ($settings['rules_json'] ?? '[]'),
            'config_prompt' => (string) ($settings['config_prompt'] ?? ''),
            'ai_summary' => (string) ($settings['ai_summary'] ?? ''),
            'plugin_version' => $currentVersion,
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
        ];

        $result = PRTDFT_API::post('save_settings_snapshot.php', $payload, true);

        if (!empty($result['success'])) {
            update_option(self::LAST_SYNC_OPTION, time(), false);

            if ($currentVersion !== '') {
                update_option(self::LAST_VERSION_OPTION, $currentVersion, false);
            }

            return true;
        }

        return false;
    }
}
