<?php
/**
 * Klantly API client.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Api_Client {

    private string $api_base = KLANTLY_DEFAULT_API_BASE;
    private string $api_key;
    private string $api_secret;

    public function __construct() {
        $this->api_key    = (string) get_option('klantly_api_key', '');
        $this->api_secret = (string) get_option('klantly_api_secret', '');
    }

    public function is_configured(): bool {
        return !empty($this->api_key) && !empty($this->api_secret);
    }

    /**
     * Exchange a one-time token (from the OAuth flow) for API credentials.
     * This call does NOT require an existing API key.
     */
    public function exchange_token(string $token): ?array {
        $url   = $this->api_base . '/api/wordpress/v1/exchange/' . rawurlencode($token);
        $debug = (bool) get_option('klantly_debug');

        $response = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json'],
            'body'    => '',
        ]);

        if (is_wp_error($response)) {
            if ($debug) {
                error_log('[Klantly] exchange_token wp_error: ' . $response->get_error_message()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with the klantly_debug option on
            }
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        if ($debug) {
            error_log('[Klantly] exchange_token status=' . $code); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with the klantly_debug option on
        }

        $data = json_decode($body, true);

        if ($code === 200 && !empty($data['api_key'])) {
            return $data;
        }

        return null;
    }

    /**
     * POST /api/wordpress/v1/connect
     */
    public function connect(string $site_url, string $site_name = '', string $plugin_version = KLANTLY_VERSION): ?array {
        return $this->post('/api/wordpress/v1/connect', [], [
            'X-WP-Site'           => $site_url,
            'X-WP-Site-Name'      => $site_name,
            'X-WP-Plugin-Version' => $plugin_version,
        ]);
    }

    /**
     * GET /api/wordpress/v1/stats
     */
    public function get_stats(int $days = 30): ?array {
        return $this->get('/api/wordpress/v1/stats', ['days' => $days]);
    }

    private function get(string $path, array $params = [], array $extra_headers = []): ?array {
        if (!$this->is_configured()) {
            return null;
        }

        $url = $this->api_base . $path;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => array_merge($this->auth_headers(), $extra_headers),
        ]);

        return $this->parse_response($response, $path);
    }

    private function post(string $path, array $body = [], array $extra_headers = []): ?array {
        if (!$this->is_configured()) {
            return null;
        }

        $response = wp_remote_post($this->api_base . $path, [
            'timeout' => 15,
            'headers' => array_merge($this->auth_headers(), ['Content-Type' => 'application/json'], $extra_headers),
            'body'    => wp_json_encode($body),
        ]);

        return $this->parse_response($response, $path);
    }

    private function auth_headers(): array {
        return [
            'X-Api-Key'    => $this->api_key,
            'X-Api-Secret' => $this->api_secret,
            'Accept'       => 'application/json',
        ];
    }

    private function parse_response($response, string $path): ?array {
        if (is_wp_error($response)) {
            if (get_option('klantly_debug')) {
                error_log('Klantly API error [' . $path . ']: ' . $response->get_error_message()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with the klantly_debug option on
            }
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code >= 200 && $code < 300 && is_array($data)) {
            return $data;
        }

        if (get_option('klantly_debug')) {
            error_log('Klantly API [' . $path . '] status=' . $code . ' body=' . $body); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with the klantly_debug option on
        }

        return null;
    }
}
