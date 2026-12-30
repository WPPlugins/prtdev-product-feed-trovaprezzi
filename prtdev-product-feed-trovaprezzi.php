<?php
/**
 * Plugin Name: Feed per Trovaprezzi
 * Description: Create and manage a WooCommerce product feed for Trovaprezzi with guided rules and optional synchronization to prtdev.com.
 * Version: 1.10.4
 * Author: PRT
 * Text Domain: prtdev-product-feed-trovaprezzi
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires Plugins: woocommerce
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/QueueIdle.php';
define('PRTDFT_PLUGIN_VERSION', '1.10.4');
define('PRTDFT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PRTDFT_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-plugin.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-api.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-rules.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-billing.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-settings-form.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-workspace-stats.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-workspace.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-admin.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-billing-admin.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-tracker.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-rest.php';
require_once PRTDFT_PLUGIN_DIR . 'includes/class-ftp-remote-settings-sync.php';

register_activation_hook(__FILE__, ['PRTDFT_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['PRTDFT_Plugin', 'deactivate']);

add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) return;
    PRTDFT_Plugin::instance();
    new PRTDFT_Workspace();
    new PRTDFT_Workspace_Stats();
});


register_activation_hook(__FILE__, function (): void {
    add_option('prtdft_do_activation_redirect', 1);
});

add_action('admin_init', function (): void {
    if (!is_admin() || !current_user_can('manage_woocommerce')) {
        return;
    }

    if (!get_option('prtdft_do_activation_redirect')) {
        return;
    }

    delete_option('prtdft_do_activation_redirect');

    if (wp_doing_ajax()) {
        return;
    }

    wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi'));
    exit;
});
