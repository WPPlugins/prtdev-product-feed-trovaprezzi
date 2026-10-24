<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_API
{
    public static function settings(): array
    {
        return get_option('prtdft_settings', []);
    }

    public static function base_url(): string
    {
        $settings = self::settings();
        $base = isset($settings['api_base_url']) ? trim((string)$settings['api_base_url']) : PRTDFT_Plugin::CORRECT_API_BASE_URL;
        if ($base === '' || rtrim($base, '/') === 'https://www.prtdev.com/api') $base = PRTDFT_Plugin::CORRECT_API_BASE_URL;
        return trailingslashit($base);
    }

    public static function post(string $endpoint, array $payload = [], bool $authenticated = true): array
    {
        $settings = self::settings();
        $headers = [
            'Content-Type' => 'application/json',
            'X-Site-Domain' => PRTDFT_Plugin::current_domain(),
        ];
        if ($authenticated && !empty($settings['api_token'])) $headers['X-API-Token'] = (string)$settings['api_token'];

        if ($authenticated && PRTDFT_Plugin::is_installation_locked()) {
            return ['success' => false, 'message' => 'Installazione bloccata: il plugin e registrato per un altro dominio.'];
        }

        $payload = array_merge([
            'site_url' => home_url('/'),
            'domain' => PRTDFT_Plugin::current_domain(),
        ], $payload);

        $url = self::base_url() . ltrim($endpoint, '/');
        $response = wp_remote_post($url, [
            'timeout' => 60,
            'headers' => $headers,
            'body' => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'message' => $response->get_error_message(), 'debug_url' => $url];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $json = json_decode($body, true);

        if (!is_array($json)) {
            return ['success' => false, 'message' => 'Risposta API non valida.', 'debug_url' => $url, 'debug_http_code' => $code, 'debug_body' => $body];
        }

        $json['debug_url'] = $url;
        $json['debug_http_code'] = $code;
        return $json;
    }
}
