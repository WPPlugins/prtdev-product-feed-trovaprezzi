<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Plugin
{
    private static ?PRTDFT_Plugin $instance = null;
    public const CORRECT_API_BASE_URL = 'https://www.prtdev.com/tp_woocommerce/api/';
    public const PLUGIN_BASENAME = 'prtdev-product-feed-trovaprezzi/prtdev-product-feed-trovaprezzi.php';
    private const REGEN_OPTION = 'prtdft_regenerate_on_next_load';
    private const REGEN_AFTER_BILLING_OPTION = 'prtdft_regenerate_after_billing_activation';
    private const REGEN_ERROR_OPTION = 'prtdft_last_regeneration_error';
    private const LOCK_OPTION = 'prtdft_installation_locked';
    private const LOCK_REASON_OPTION = 'prtdft_installation_lock_reason';

    public static function instance(): PRTDFT_Plugin
    {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    public static function activate(): void
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];

        $settings = array_merge([
            'api_base_url' => self::CORRECT_API_BASE_URL,
            'shop_id' => '',
            'api_token' => '',
            'utm_source' => 'Trovaprezzi',
            'feed_txt_url' => '',
            'feed_xml_url' => '',
            'connected' => 'no',
            'registered_domain' => '',
            'last_sync_at' => '',
            'config_prompt' => '',
            'rules_json' => '[]',
            'ai_summary' => '',
            'ai_warnings_json' => '[]',
            'ai_last_result_json' => '',
        ], $settings);

        $currentApi = rtrim((string)($settings['api_base_url'] ?? ''), '/');
        if ($currentApi === '' || $currentApi === 'https://www.prtdev.com/api') {
            $settings['api_base_url'] = self::CORRECT_API_BASE_URL;
        }

        update_option('prtdft_settings', $settings);
        if ((string)($settings['connected'] ?? 'no') === 'yes' && (string)($settings['shop_id'] ?? '') !== '') {
            update_option(self::REGEN_OPTION, '1');
            update_option(self::REGEN_AFTER_BILLING_OPTION, '1');
        }

        update_option(self::LOCK_OPTION, '0', false);
        delete_option(self::LOCK_REASON_OPTION);
    }

    public static function deactivate(): void
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return;

        $apiBaseUrl = isset($settings['api_base_url']) ? trim((string)$settings['api_base_url']) : self::CORRECT_API_BASE_URL;
        if ($apiBaseUrl === '' || rtrim($apiBaseUrl, '/') === 'https://www.prtdev.com/api') $apiBaseUrl = self::CORRECT_API_BASE_URL;
        $apiBaseUrl = trailingslashit($apiBaseUrl);

        $shopId = (string)($settings['shop_id'] ?? '');
        $apiToken = (string)($settings['api_token'] ?? '');
        if ($shopId === '' || $apiToken === '') return;

        wp_remote_post($apiBaseUrl . 'unregister.php', [
            'timeout' => 15,
            'blocking' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Token' => $apiToken,
                'X-Site-Domain' => self::current_domain(),
            ],
            'body' => wp_json_encode([
                'shop_id' => $shopId,
                'reason' => 'plugin_deactivated',
                'domain' => self::current_domain(),
                'site_url' => home_url('/'),
            ]),
        ]);
    }

    public static function dispatch_feed_regeneration_async(?array $settings = null): array
    {
        if (!is_array($settings)) $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return ['success' => false, 'message' => 'Impostazioni plugin non valide.'];
        if (self::is_installation_locked()) return ['success' => false, 'message' => 'Installazione bloccata per mismatch dominio.'];

        $connected = (string)($settings['connected'] ?? 'no');
        $shopId = (string)($settings['shop_id'] ?? '');
        $apiBaseUrl = isset($settings['api_base_url']) ? trim((string)$settings['api_base_url']) : self::CORRECT_API_BASE_URL;

        if ($apiBaseUrl === '' || rtrim($apiBaseUrl, '/') === 'https://www.prtdev.com/api') $apiBaseUrl = self::CORRECT_API_BASE_URL;
        $apiBaseUrl = trailingslashit($apiBaseUrl);

        if ($connected !== 'yes' || $shopId === '') {
            return ['success' => false, 'message' => 'Negozio non collegato.'];
        }

        PRTDFT_Billing::clear_cache();
        if (!PRTDFT_Billing::is_subscription_active(true)) {
            update_option(self::REGEN_AFTER_BILLING_OPTION, '1');
            return ['success' => false, 'pending' => true, 'message' => 'Feed in attesa di abbonamento o abilitazione account.'];
        }

        delete_option(self::REGEN_AFTER_BILLING_OPTION);
        $response = wp_remote_post($apiBaseUrl . 'generate_feed.php', [
            'timeout' => 15,
            'blocking' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Token' => (string)($settings['api_token'] ?? ''),
                'X-Site-Domain' => self::current_domain(),
            ],
            'body' => wp_json_encode([
                'shop_id' => $shopId,
                'domain' => self::current_domain(),
                'site_url' => home_url('/'),
            ]),
        ]);

        if (is_wp_error($response)) {
            $message = $response->get_error_message();
            update_option(self::REGEN_ERROR_OPTION, $message, false);
            return ['success' => false, 'message' => $message];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $json = json_decode($body, true);

        if ($code >= 200 && $code < 300 && is_array($json) && !empty($json['success'])) {
            $settings['last_sync_at'] = current_time('mysql');
            update_option('prtdft_settings', $settings, false);
            delete_option(self::REGEN_ERROR_OPTION);
            return ['success' => true, 'message' => 'Rigenerazione feed avviata.'];
        }

        $message = is_array($json) && !empty($json['message']) ? (string) $json['message'] : 'La generazione feed non e stata avviata correttamente.';
        update_option(self::REGEN_ERROR_OPTION, $message, false);
        return ['success' => false, 'message' => $message];
    }

    private function __construct()
    {
        $this->migrate_settings();
        $this->enforce_domain_binding();
        $this->maybe_dispatch_regeneration_after_reactivation();
        $this->maybe_dispatch_regeneration_after_billing_activation();
        add_action('admin_notices', [$this, 'render_lock_notice']);
        new PRTDFT_Admin();
        new PRTDFT_Billing_Admin();
        new PRTDFT_Tracker();
        new PRTDFT_REST();
        new PRTDFT_Remote_Settings_Sync();
    }

    private function migrate_settings(): void
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];
        $changed = false;
        $currentApi = rtrim((string)($settings['api_base_url'] ?? ''), '/');
        if ($currentApi === '' || $currentApi === 'https://www.prtdev.com/api') {
            $settings['api_base_url'] = self::CORRECT_API_BASE_URL;
            $changed = true;
        }
        foreach (['config_prompt'=>'', 'rules_json'=>'[]', 'ai_summary'=>'', 'ai_warnings_json'=>'[]', 'ai_last_result_json'=>''] as $k=>$v) {
            if (!isset($settings[$k])) { $settings[$k] = $v; $changed = true; }
        }
        if (!isset($settings['registered_domain'])) { $settings['registered_domain'] = ''; $changed = true; }
        if ($changed) update_option('prtdft_settings', $settings);
    }

    public static function normalize_domain(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (!preg_match('#^https?://#i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        $host = (string) wp_parse_url($value, PHP_URL_HOST);
        if ($host === '') {
            $host = preg_replace('#^https?://#i', '', $value);
            $host = explode('/', $host)[0] ?? '';
        }

        $host = strtolower(trim($host));
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }

        return $host;
    }

    public static function current_domain(): string
    {
        return self::normalize_domain(home_url('/'));
    }

    public static function is_installation_locked(): bool
    {
        return get_option(self::LOCK_OPTION, '0') === '1';
    }

    private function enforce_domain_binding(): void
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return;

        if ((string)($settings['connected'] ?? 'no') !== 'yes') {
            update_option(self::LOCK_OPTION, '0', false);
            delete_option(self::LOCK_REASON_OPTION);
            return;
        }

        $registeredDomain = self::normalize_domain((string)($settings['registered_domain'] ?? ''));
        $currentDomain = self::current_domain();

        if ($registeredDomain === '') {
            $settings['registered_domain'] = $currentDomain;
            update_option('prtdft_settings', $settings, false);
            update_option(self::LOCK_OPTION, '0', false);
            delete_option(self::LOCK_REASON_OPTION);
            return;
        }

        if ($currentDomain === '' || !hash_equals($registeredDomain, $currentDomain)) {
            update_option(self::LOCK_OPTION, '1', false);
            update_option(self::LOCK_REASON_OPTION, 'Il plugin e registrato per ' . $registeredDomain . ' e non puo funzionare su ' . ($currentDomain !== '' ? $currentDomain : 'un dominio non valido') . '.', false);
            return;
        }

        update_option(self::LOCK_OPTION, '0', false);
        delete_option(self::LOCK_REASON_OPTION);
    }

    public function render_lock_notice(): void
    {
        if (!current_user_can('manage_woocommerce') || !self::is_installation_locked()) return;

        $reason = (string) get_option(self::LOCK_REASON_OPTION, 'Installazione bloccata per mismatch dominio.');
        echo '<div class="notice notice-error"><p>' . esc_html($reason) . ' Tutte le funzioni remote su prtdev.com sono bloccate.</p></div>';
    }

    private function maybe_dispatch_regeneration_after_reactivation(): void
    {
        if (get_option(self::REGEN_OPTION) !== '1') return;
        delete_option(self::REGEN_OPTION);
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return;
        self::dispatch_feed_regeneration_async($settings);
    }

    private function maybe_dispatch_regeneration_after_billing_activation(): void
    {
        if (get_option(self::REGEN_AFTER_BILLING_OPTION) !== '1') return;
        if (!PRTDFT_Billing::is_subscription_active()) return;
        delete_option(self::REGEN_AFTER_BILLING_OPTION);
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return;
        self::dispatch_feed_regeneration_async($settings);
    }
}
