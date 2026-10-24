<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Billing
{
    private const STATUS_TRANSIENT_PREFIX = 'prtdft_billing_status_';
    private const PROFILE_TRANSIENT_PREFIX = 'prtdft_billing_profile_';

    public static function status(bool $force = false): array
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) {
            return ['success' => false, 'subscription' => ['status' => 'inactive', 'can_generate_feed' => false]];
        }

        $shopId = (string)($settings['shop_id'] ?? '');
        $connected = (string)($settings['connected'] ?? 'no') === 'yes';
        if (!$connected || $shopId === '') {
            return ['success' => false, 'subscription' => ['status' => 'inactive', 'can_generate_feed' => false]];
        }

        $cacheKey = self::STATUS_TRANSIENT_PREFIX . md5($shopId);
        if (!$force) {
            $cached = get_transient($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $result = PRTDFT_API::post('subscription_status.php', ['shop_id' => $shopId], true);
        if (is_array($result)) {
            set_transient($cacheKey, $result, 60);
            return $result;
        }

        return ['success' => false, 'subscription' => ['status' => 'inactive', 'can_generate_feed' => false]];
    }

    public static function profile(bool $force = false): array
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return ['success' => false, 'profile' => null, 'is_completed' => false];

        $shopId = (string)($settings['shop_id'] ?? '');
        $connected = (string)($settings['connected'] ?? 'no') === 'yes';
        if (!$connected || $shopId === '') {
            return ['success' => false, 'profile' => null, 'is_completed' => false];
        }

        $cacheKey = self::PROFILE_TRANSIENT_PREFIX . md5($shopId);
        if (!$force) {
            $cached = get_transient($cacheKey);
            if (is_array($cached)) return $cached;
        }

        $result = PRTDFT_API::post('get_fiscal_profile.php', ['shop_id' => $shopId], true);
        if (is_array($result)) {
            set_transient($cacheKey, $result, 60);
            return $result;
        }
        return ['success' => false, 'profile' => null, 'is_completed' => false];
    }

    public static function clear_cache(): void
    {
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return;
        $shopId = (string)($settings['shop_id'] ?? '');
        if ($shopId === '') return;
        delete_transient(self::STATUS_TRANSIENT_PREFIX . md5($shopId));
        delete_transient(self::PROFILE_TRANSIENT_PREFIX . md5($shopId));
    }

    public static function can_configure(bool $force = false): bool
    {
        $status = self::status($force);
        return !empty($status['success']) && !empty($status['can_configure']);
    }

    public static function is_subscription_active(bool $force = false): bool
    {
        $status = self::status($force);
        return !empty($status['success']) && !empty($status['subscription']['can_generate_feed']);
    }

    public static function is_fiscal_profile_completed(bool $force = false): bool
    {
        $status = self::status($force);
        return !empty($status['success']) && !empty($status['fiscal_profile_completed']);
    }
}
