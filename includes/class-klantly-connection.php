<?php
/**
 * Manages the Klantly API connection and transient cache.
 *
 * All persistence of connection data lives HERE (store_connection_data), so the
 * OAuth popup flow, the server-side exchange fallback, the hourly sync cron,
 * the push-refresh and the settings-page freshness check all write the exact
 * same set of options — after the exact same validation. There is deliberately
 * NO manual refresh button: sync is always automatic. Remote URLs are pinned to the Klantly host before they are
 * stored: a tampered response must never become a permanent site-wide script.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Connection {

    private const CACHE_KEY = 'klantly_connection';
    private const CACHE_TTL = 6 * HOUR_IN_SECONDS;

    /** Consecutive refresh failures (used by Site Health + admin notice). */
    public const FAILURES_OPTION = 'klantly_sync_failures';

    /** Fingerprint of the last stored widget config — cache purges only on change. */
    private const FINGERPRINT_OPTION = 'klantly_connection_fingerprint';

    /** Toegestane plaatsen voor een zwevende knop (servicewidget). */
    public const WIDGET_POSITIONS = ['bottom-right', 'bottom-left', 'top-right', 'top-left'];

    /** Na een mislukte refresh even niet opnieuw proberen (houdt admin-pagina's snel). */
    private const BACKOFF_KEY = 'klantly_refresh_backoff';
    private const BACKOFF_TTL = 2 * MINUTE_IN_SECONDS;

    /**
     * The transient path ↔ permanent option mirror, in ONE place. The mirrors
     * keep widgets working after the 6-hour transient expires; a pairing that
     * only exists in a developer's head fails silently exactly then.
     *
     * path (dot-notation into the connection payload) => option name.
     */
    private const MIRRORS = [
        'chat_widget.script_url'               => 'klantly_chat_script_url',
        'chat_widget.hash'                     => 'klantly_chat_hash',
        'appointment_widget.script_url'        => 'klantly_appt_script_url',
        'appointment_widget.widget_reference'  => 'klantly_appt_reference',
        'service_widget.script_url'            => 'klantly_service_script_url',
        'service_widget.widget_reference'      => 'klantly_service_reference',
        'newsletter_signup.script_url'         => 'klantly_newsletter_script_url',
        'newsletter_signup.form_reference'     => 'klantly_newsletter_reference',
        'tracking_token'                       => 'klantly_tracking_token',
    ];

    public static function get(): ?array {
        $cached = get_transient(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }
        return null;
    }

    /**
     * Read a connection value with its permanent-option fallback: the live
     * transient wins, the mirror option keeps widgets alive after expiry.
     */
    public static function remembered(string $path): string {
        $value = self::get_value(...explode('.', $path));
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $option = self::MIRRORS[$path] ?? null;

        return $option ? (string) get_option($option, '') : '';
    }

    /**
     * Fetch fresh connection data from Klantly and persist it.
     */
    public static function connect(): bool {
        $client = new Klantly_Api_Client();
        if (!$client->is_configured()) {
            self::log('connect() aborted: no credentials');
            return false;
        }

        $data = $client->connect(home_url(), get_bloginfo('name'), KLANTLY_VERSION);

        if (!$data || empty($data['company'])) {
            self::log('connect() failed: API returned null or missing company');
            self::record_failure();
            set_transient(self::BACKOFF_KEY, 1, self::BACKOFF_TTL);
            return false;
        }

        delete_transient(self::BACKOFF_KEY);
        self::store_connection_data($data);
        return true;
    }

    /**
     * Zorg dat de configuratie vers is: ouder dan $max_age (of afwezig) → nu
     * opnieuw ophalen. De instellingenpagina toont hiermee ALTIJD de actuele
     * platforminstellingen, zonder knop. Een korte backoff na een mislukte
     * poging voorkomt dat een onbereikbare API elke paginalading 15 s ophoudt.
     */
    public static function ensure_fresh(int $max_age = MINUTE_IN_SECONDS): bool {
        if (!self::has_credentials()) {
            return false;
        }

        $data = self::get();
        $age  = $data ? time() - (int) ($data['_fetched_at'] ?? 0) : PHP_INT_MAX;

        if ($age <= $max_age) {
            return true;
        }

        if (get_transient(self::BACKOFF_KEY)) {
            return (bool) $data; // net mislukt: draai op de bestaande data
        }

        return self::connect() || (bool) $data;
    }

    /**
     * Store credentials received from the OAuth exchange (server-side or via
     * the popup JS fallback).
     */
    public static function store_credentials(string $api_key, string $api_secret): void {
        // autoload=false: secrets have no business in the alloptions cache
        // that loads on every front-end request.
        update_option('klantly_api_key', $api_key, false);
        update_option('klantly_api_secret', $api_secret, false);
        delete_option(self::FAILURES_OPTION);
    }

    /**
     * Server-side OAuth exchange: token → credentials → connection data.
     * State validation happens in the caller (it owns the transient).
     */
    public static function exchange(string $token): bool {
        $client      = new Klantly_Api_Client();
        $credentials = $client->exchange_token($token);

        if (!$credentials || empty($credentials['api_key']) || empty($credentials['api_secret'])) {
            self::log('exchange failed: no valid credentials returned');
            return false;
        }

        self::store_credentials($credentials['api_key'], $credentials['api_secret']);

        // Credentials stored = success. The widget-config fetch is best-effort;
        // if it fails the sync cron picks it up.
        self::connect();

        self::log('exchange succeeded');
        return true;
    }

    /**
     * Is deze host van Klantly zelf?
     *
     * Klantly draait op MEERDERE subdomeinen: de API op app.klantly.com, maar de
     * configurator-embed (`embed_script_url` / `embed_host`) op een eigen
     * subdomein — configurator.klantly.com. Alleen de API-host toestaan maakte
     * `embed-runtime.js` leeg, waarmee ingesloten formulieren sitebreed niet
     * meer mountten. Toegestaan is daarom: exact de API-host, óf een zusterhost
     * onder hetzelfde OUDERdomein (app.klantly.com → *.klantly.com).
     *
     * Het ouderdomein wordt alleen afgeleid bij ≥ 3 labels, zodat een
     * tweeledige basis (klantly.com) nooit "elke .com-host" zou toestaan.
     * Afwijkende opstellingen (eigen CDN-host) kunnen bijhaken op het filter
     * `klantly_allowed_script_hosts`.
     */
    public static function host_is_klantly(string $host): bool {
        $host = strtolower(trim($host));
        if ($host === '') {
            return false;
        }

        $base_host = strtolower((string) (wp_parse_url(KLANTLY_DEFAULT_API_BASE)['host'] ?? ''));
        if ($base_host === '') {
            return false;
        }

        $allowed_hosts = [$base_host];

        $labels = explode('.', $base_host);
        $parent = count($labels) >= 3 ? implode('.', array_slice($labels, 1)) : '';

        /**
         * Extra hosts waarvan scripts geladen mogen worden (naast de API-host en
         * zusterdomeinen). Alleen gebruiken voor hosts die je zelf beheert.
         *
         * @param array  $allowed_hosts Exacte hostnamen.
         * @param string $base_host     De host uit KLANTLY_DEFAULT_API_BASE.
         */
        $allowed_hosts = (array) apply_filters('klantly_allowed_script_hosts', $allowed_hosts, $base_host);

        foreach ($allowed_hosts as $allowed) {
            if (strcasecmp($host, (string) $allowed) === 0) {
                return true;
            }
        }

        return $parent !== '' && (
            strcasecmp($host, $parent) === 0
            || substr($host, -strlen('.' . $parent)) === '.' . $parent
        );
    }

    /**
     * A remote URL is only accepted when it points at a Klantly host (see
     * host_is_klantly). These URLs end up as <script src> on every front-end
     * page — esc_url() alone would still accept any attacker-chosen https host.
     */
    public static function allowed_remote_url($url): string {
        $url = esc_url_raw((string) $url, ['http', 'https']);
        if ($url === '') {
            return '';
        }

        $base   = wp_parse_url(KLANTLY_DEFAULT_API_BASE);
        $target = wp_parse_url($url);

        if (empty($target['host']) || empty($base['host'])) {
            return '';
        }

        if (!self::host_is_klantly((string) $target['host'])) {
            self::log('rejected remote url outside the Klantly domain: ' . $url);
            return '';
        }

        // https verplicht, tenzij de API-basis zelf http is (lokale dev-override).
        if (($target['scheme'] ?? '') !== 'https' && ($base['scheme'] ?? '') === 'https') {
            self::log('rejected non-https remote url: ' . $url);
            return '';
        }

        return $url;
    }

    /**
     * Persist connection data: the 6-hour transient for fast reads, plus
     * permanent option mirrors so widgets keep working after cache expiry
     * and without the API being reachable.
     *
     * Every URL is pinned to the Klantly host and every name sanitized BEFORE
     * storage — this method also receives the browser-fallback blob, so it must
     * never trust its input.
     */
    public static function store_connection_data(array $data): void {
        if (empty($data['company'])) {
            return;
        }

        $data = self::sanitize_connection_data($data);
        $data['_fetched_at'] = time(); // voedt ensure_fresh(); geen API-veld

        set_transient(self::CACHE_KEY, $data, self::CACHE_TTL);
        delete_option(self::FAILURES_OPTION);

        foreach (self::MIRRORS as $path => $option) {
            $value = $data;
            foreach (explode('.', $path) as $key) {
                $value = is_array($value) ? ($value[$key] ?? null) : null;
            }
            if (is_string($value) && $value !== '') {
                update_option($option, $value, false);
            }
        }

        if (!empty($data['appointment_widget']['config'])) {
            update_option('klantly_appt_config', wp_json_encode($data['appointment_widget']['config']), false);
        }
        // Mirror Klantly's widget on/off state. The appointment widget is
        // controlled entirely from Klantly — the plugin just follows it.
        update_option('klantly_appt_enabled', !empty($data['appointment_widget']['enabled']) ? '1' : '0', false);

        // Servicewidget: de positie en de knopschakelaar zitten bij dit blok niet in
        // een eigen `config`-object maar los in de payload, dus die stellen we hier
        // samen tot dezelfde soort optie als klantly_appt_config.
        if (isset($data['service_widget']) && is_array($data['service_widget'])) {
            update_option('klantly_service_config', wp_json_encode([
                'position'      => $data['service_widget']['position'] ?? 'bottom-right',
                'popup_enabled' => !isset($data['service_widget']['popup_enabled']) || !empty($data['service_widget']['popup_enabled']),
            ]), false);
            update_option('klantly_service_enabled', !empty($data['service_widget']['enabled']) ? '1' : '0', false);
        }

        // Nieuwsbrief-inschrijfformulier: alleen aan/uit. Ontbreekt het blok (een
        // oudere Klantly die het nog niet meestuurt), dan blijft de optie zoals hij
        // was — en die begint op uit, dus er verschijnt nooit een formulier dat
        // Klantly niet kent.
        if (isset($data['newsletter_signup']) && is_array($data['newsletter_signup'])) {
            update_option('klantly_newsletter_enabled', !empty($data['newsletter_signup']['enabled']) ? '1' : '0', false);
        }

        if (!empty($data['configurator']['forms'])) {
            update_option('klantly_configurator_forms', wp_json_encode($data['configurator']['forms']), false);
        }
        if (!empty($data['configurator']['catalogs'])) {
            update_option('klantly_configurator_catalogs', wp_json_encode($data['configurator']['catalogs']), false);
        }
        if (!empty($data['configurator']['widget_settings'])) {
            update_option('klantly_configurator_widget', wp_json_encode($data['configurator']['widget_settings']), false);
        }

        // Page caches only flush when the PUBLIC widget output actually changed.
        // The 6-hour sync used to purge the customer's entire page cache four
        // times a day for identical data — a sitewide cold cache for nothing.
        $fingerprint = md5(wp_json_encode([
            $data['chat_widget'] ?? null,
            $data['appointment_widget'] ?? null,
            $data['service_widget'] ?? null,
            $data['newsletter_signup'] ?? null,
            $data['configurator'] ?? null,
            $data['tracking_token'] ?? null,
        ]));

        if ($fingerprint !== (string) get_option(self::FINGERPRINT_OPTION, '')) {
            update_option(self::FINGERPRINT_OPTION, $fingerprint, false);
            Klantly_Settings::flush_site_cache();
        }
    }

    /**
     * Normalize and validate the remote payload before anything is stored.
     */
    private static function sanitize_connection_data(array $data): array {
        // Script-URL's: host-gepind of leeg — nooit een vreemde host persisteren.
        if (isset($data['chat_widget']['script_url'])) {
            $data['chat_widget']['script_url'] = self::allowed_remote_url($data['chat_widget']['script_url']);
        }
        if (isset($data['chat_widget']['hash'])) {
            $data['chat_widget']['hash'] = sanitize_text_field((string) $data['chat_widget']['hash']);
        }
        if (isset($data['appointment_widget']['script_url'])) {
            $data['appointment_widget']['script_url'] = self::allowed_remote_url($data['appointment_widget']['script_url']);
        }
        if (isset($data['appointment_widget']['widget_reference'])) {
            $data['appointment_widget']['widget_reference'] = sanitize_text_field((string) $data['appointment_widget']['widget_reference']);
        }
        if (isset($data['appointment_widget']['booking_url'])) {
            $data['appointment_widget']['booking_url'] = esc_url_raw((string) $data['appointment_widget']['booking_url'], ['http', 'https']);
        }

        // Servicewidget: dezelfde behandeling als de afspraakwidget. De referentie
        // is een publieke sleutel van 64 hex-tekens (sha256) en wordt daarom op dat
        // formaat gecontroleerd in plaats van alleen ontdaan van markup — hij komt
        // ook uit het browser-fallback-blob en landt in een data-attribuut.
        if (isset($data['service_widget']['script_url'])) {
            $data['service_widget']['script_url'] = self::allowed_remote_url($data['service_widget']['script_url']);
        }
        if (isset($data['service_widget']['widget_reference'])) {
            $reference = strtolower(trim(sanitize_text_field((string) $data['service_widget']['widget_reference'])));
            $data['service_widget']['widget_reference'] = preg_match('/^[a-f0-9]{16,64}$/', $reference) ? $reference : '';
        }
        if (isset($data['service_widget']['position'])) {
            $position = sanitize_text_field((string) $data['service_widget']['position']);
            $data['service_widget']['position'] = in_array($position, self::WIDGET_POSITIONS, true) ? $position : 'bottom-right';
        }
        foreach (['enabled', 'popup_enabled'] as $flag) {
            if (isset($data['service_widget'][$flag])) {
                $data['service_widget'][$flag] = (bool) $data['service_widget'][$flag];
            }
        }
        // Nieuwsbrief-inschrijfformulier: script-URL host-gepind, de referentie op
        // FORMAAT gecontroleerd (24 kleine letters en cijfers; ruimer toegestaan
        // voor als Klantly hem ooit verlengt). Hij landt in een data-attribuut en
        // komt ook uit het browser-fallback-blob.
        if (isset($data['newsletter_signup']['script_url'])) {
            $data['newsletter_signup']['script_url'] = self::allowed_remote_url($data['newsletter_signup']['script_url']);
        }
        if (isset($data['newsletter_signup']['form_reference'])) {
            $reference = strtolower(trim(sanitize_text_field((string) $data['newsletter_signup']['form_reference'])));
            $data['newsletter_signup']['form_reference'] = preg_match('/^[a-z0-9]{16,64}$/', $reference) ? $reference : '';
        }
        if (isset($data['newsletter_signup']['enabled'])) {
            $data['newsletter_signup']['enabled'] = (bool) $data['newsletter_signup']['enabled'];
        }
        if (isset($data['tracking_token'])) {
            $data['tracking_token'] = sanitize_text_field((string) $data['tracking_token']);
        }
        if (isset($data['company']['logo_url'])) {
            $data['company']['logo_url'] = esc_url_raw((string) $data['company']['logo_url'], ['http', 'https']);
        }

        // Configurator: embed-script en host gepind; namen ontdaan van markup —
        // ze landen als labels in de blok-editor, Elementor en WPBakery.
        if (isset($data['configurator']['widget_settings']) && is_array($data['configurator']['widget_settings'])) {
            $w = &$data['configurator']['widget_settings'];
            if (isset($w['embed_script_url'])) {
                $w['embed_script_url'] = self::allowed_remote_url($w['embed_script_url']);
            }
            if (isset($w['embed_host'])) {
                $w['embed_host'] = self::allowed_remote_url($w['embed_host']);
            }
            unset($w);
        }
        foreach (['forms', 'catalogs'] as $listKey) {
            if (!isset($data['configurator'][$listKey]) || !is_array($data['configurator'][$listKey])) {
                continue;
            }
            foreach ($data['configurator'][$listKey] as &$item) {
                if (!is_array($item)) {
                    continue;
                }
                foreach (['id', 'name', 'title', 'language'] as $field) {
                    if (isset($item[$field])) {
                        $item[$field] = sanitize_text_field((string) $item[$field]);
                    }
                }
            }
            unset($item);
        }

        return $data;
    }

    public static function refresh(): bool {
        delete_transient(self::CACHE_KEY);
        return self::connect();
    }

    public static function disconnect(): void {
        delete_transient(self::CACHE_KEY);
        delete_transient(self::BACKOFF_KEY);
        delete_option(self::FAILURES_OPTION);
        delete_option(self::FINGERPRINT_OPTION);
    }

    public static function is_connected(): bool {
        if (!empty(self::get())) {
            return true;
        }
        // Fallback: credentials exist but transient expired or was never set
        return self::has_credentials();
    }

    public static function has_credentials(): bool {
        return !empty(get_option('klantly_api_key')) && !empty(get_option('klantly_api_secret'));
    }

    public static function get_value(string ...$keys) {
        $data = self::get();
        if (!$data) {
            return null;
        }
        foreach ($keys as $key) {
            if (!isset($data[$key])) {
                return null;
            }
            $data = $data[$key];
        }
        return $data;
    }

    public static function record_failure(): void {
        $failures = (int) get_option(self::FAILURES_OPTION, 0);
        update_option(self::FAILURES_OPTION, $failures + 1, false);
    }

    public static function failure_count(): int {
        return (int) get_option(self::FAILURES_OPTION, 0);
    }

    private static function log(string $message): void {
        if (get_option('klantly_debug')) {
            error_log('[Klantly] ' . $message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with the klantly_debug option on
        }
    }
}
