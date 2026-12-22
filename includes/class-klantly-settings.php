<?php
/**
 * Admin settings page and AJAX handlers.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Settings {

    public function __construct() {
        add_action('admin_menu',            [$this, 'add_menu']);
        add_action('admin_init',            [$this, 'handle_oauth_callback']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_klantly_get_pages',          [$this, 'ajax_get_pages']);
        add_action('wp_ajax_klantly_initiate_connect',   [$this, 'ajax_initiate_connect']);
        add_action('wp_ajax_klantly_store_credentials',  [$this, 'ajax_store_credentials']);
        add_action('wp_ajax_klantly_disconnect',         [$this, 'ajax_disconnect']);
        add_action('wp_ajax_klantly_save_settings',      [$this, 'ajax_save_settings']);
    }

    public function add_menu(): void {
        // Path-based SVG — <text> elements don't render in CSS background-image SVGs (Chrome).
        // The four blocks of the Klantly mark, monochrome: WordPress recolours the fill
        // to match the admin colour scheme. The round stroke softens the corners like the logo.
        $icon = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">' .
            '<g fill="black" stroke="black" stroke-width="0.8" stroke-linejoin="round">' .
            '<path d="M2.5 4.4H11L2.7 12.6z"/>' .
            '<path d="M8.7 10.7L14.9 4.2H21.6L15.5 10.7z"/>' .
            '<path d="M2.5 16.4L6.9 12.1H14L6.6 19.8H2.5z"/>' .
            '<path d="M11.6 17.2L15 13.8L21.6 19.6L21.4 19.8H14z"/>' .
            '</g></svg>'
        );

        // Below Settings (80), with a decimal so we don't land on the exact
        // slot another plugin already claimed.
        add_menu_page(
            'Klantly',
            'Klantly',
            'manage_options',
            'klantly',
            [$this, 'render_page'],
            $icon,
            80.7
        );
    }

    /**
     * De OAuth-state is per gebruiker: twee tegelijk verbindende admins mogen
     * elkaars flow niet kunnen breken.
     */
    private static function state_key(): string {
        return 'klantly_connect_state_' . get_current_user_id();
    }

    /**
     * Handle the OAuth callback: ?klantly_exchange=...&state=...
     *
     * The exchange is done SERVER-SIDE first (WordPress → Klantly): that keeps
     * credentials out of the browser entirely. Only when the server cannot
     * reach Klantly (e.g. a local dev setup where PHP can't resolve the API
     * host) does the popup fall back to a browser-driven exchange.
     */
    public function handle_oauth_callback(): void {
        // Geen nonce: dit is de terugkeer van Klantly na de OAuth-autorisatie. De CSRF-bescherming
        // is de `state`-parameter, die hieronder met hash_equals tegen de per-gebruiker opgeslagen
        // waarde wordt gecontroleerd — het standaardpatroon voor een OAuth-callback.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if (
            !is_admin()
            || !current_user_can('manage_options')
            || empty($_GET['page']) || $_GET['page'] !== 'klantly'
            || empty($_GET['klantly_exchange'])
            || empty($_GET['state'])
        ) {
            return;
        }

        $token = sanitize_text_field(wp_unslash($_GET['klantly_exchange']));
        $state = sanitize_text_field(wp_unslash($_GET['state']));
        $popup = !empty($_GET['popup']);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        // State per GEBRUIKER, en pas verwijderen NA een geslaagde vergelijking:
        // met een gedeelde, vooraf verbrande state kon één vervalst verzoek
        // (of een tweede gelijktijdig verbindende admin) de echte callback een
        // state_mismatch bezorgen. Een mislukte gok laat de state staan; het
        // transient verloopt sowieso na 10 minuten.
        $state_key = self::state_key();
        $stored_state = get_transient($state_key);

        if (!$stored_state || !hash_equals($stored_state, $state)) {
            if ($popup) {
                $this->render_popup_page(['error' => 'state_mismatch']);
            } else {
                wp_safe_redirect(add_query_arg(['page' => 'klantly', 'klantly_connected' => '0'], admin_url('admin.php')));
            }
            exit;
        }

        delete_transient($state_key); // geldig gebruikt → nu pas single-use maken

        // Server-side exchange. The token is single-use: if this succeeds the
        // browser fallback is unnecessary; if it fails on a network error the
        // token is still valid and the popup JS can redeem it instead.
        $exchanged = Klantly_Connection::exchange($token);

        if ($popup) {
            if ($exchanged) {
                $this->render_popup_page(['success' => true]);
            } else {
                $this->render_popup_page([
                    'exchange_url' => KLANTLY_DEFAULT_API_BASE . '/api/wordpress/v1/exchange/' . rawurlencode($token),
                    'connect_url'  => KLANTLY_DEFAULT_API_BASE . '/api/wordpress/v1/connect',
                    'ajax_url'     => admin_url('admin-ajax.php'),
                    'nonce'        => wp_create_nonce('klantly_store_credentials'),
                    'site_url'     => home_url(),
                    'site_name'    => get_bloginfo('name'),
                    'plugin_ver'   => KLANTLY_VERSION,
                ]);
            }
            exit;
        }

        // Non-popup fallback (popup blocked): the server-side exchange decides.
        wp_safe_redirect(add_query_arg(
            ['page' => 'klantly', 'klantly_connected' => $exchanged ? '1' : '0'],
            admin_url('admin.php')
        ));
        exit;
    }

    private function render_popup_page(array $data): void {
        $has_error   = !empty($data['error']);
        $has_success = !empty($data['success']);
        ?><!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <?php ob_start(); ?>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: -apple-system, BlinkMacSystemFont, sans-serif;
                       display: flex; align-items: center; justify-content: center;
                       min-height: 100vh; background: #f5f5f7; }
                .box { text-align: center; padding: 40px 32px; }
                .icon { font-size: 40px; margin-bottom: 14px; }
                .title { font-size: 15px; font-weight: 600; color: #111827; margin-bottom: 6px; }
                .sub { font-size: 13px; color: #6b7280; }
                .spinner { width: 32px; height: 32px; border: 3px solid #dbeafe;
                           border-top-color: #2563eb; border-radius: 50%;
                           animation: spin .7s linear infinite; margin: 0 auto 14px; }
                @keyframes spin { to { transform: rotate(360deg); } }
            <?php Klantly_Plugin::print_inline_style('klantly-connect-popup', (string) ob_get_clean()); ?>
        </head>
        <body>
        <?php if ($has_error): ?>
        <div class="box">
            <div class="icon">❌</div>
            <div class="title"><?php esc_html_e('Connection failed', 'klantly'); ?></div>
            <div class="sub"><?php esc_html_e('Close this window and try again.', 'klantly'); ?></div>
        </div>
        <?php elseif ($has_success): ?>
        <div class="box">
            <div class="icon">✅</div>
            <div class="title"><?php esc_html_e('Connected!', 'klantly'); ?></div>
            <div class="sub"><?php esc_html_e('This window closes automatically.', 'klantly'); ?></div>
        </div>
        <?php ob_start(); ?>
        // De popup en de instellingenpagina zijn allebei wp-admin: zelfde origin.
        try { window.opener && window.opener.postMessage('klantly_connected', window.location.origin); } catch (e) {}
        setTimeout(function () { window.close(); }, 1200);
        <?php wp_print_inline_script_tag((string) ob_get_clean()); ?>
        <?php else: ?>
        <div class="box" id="state-loading">
            <div class="spinner"></div>
            <div class="title" id="step-label"><?php esc_html_e('Step 1/3: redeeming token…', 'klantly'); ?></div>
        </div>
        <div class="box" id="state-success" style="display:none">
            <div class="icon">✅</div>
            <div class="title"><?php esc_html_e('Connected!', 'klantly'); ?></div>
            <div class="sub"><?php esc_html_e('This window closes automatically.', 'klantly'); ?></div>
        </div>
        <div class="box" id="state-error" style="display:none">
            <div class="icon">❌</div>
            <div class="title"><?php esc_html_e('Connection failed', 'klantly'); ?></div>
            <pre id="error-detail" style="font-size:11px;color:#6b7280;white-space:pre-wrap;text-align:left;margin-top:10px;background:#f9fafb;padding:10px;border-radius:6px;max-width:460px;word-break:break-all;"></pre>
        </div>
        <?php ob_start(); ?>
        (function(){
            // Eén patroon voor alle inline JS in de plugin: waarden met
            // wp_json_encode op het injectiepunt — geen losse esc_js-regels
            // tientallen regels boven de echo waar ze bij horen.
            var exchangeUrl = <?php echo wp_json_encode($data['exchange_url'] ?? ''); ?>;
            var connectUrl  = <?php echo wp_json_encode($data['connect_url']  ?? ''); ?>;
            var ajaxUrl     = <?php echo wp_json_encode($data['ajax_url']     ?? ''); ?>;
            var nonce       = <?php echo wp_json_encode($data['nonce']        ?? ''); ?>;
            var siteUrl     = <?php echo wp_json_encode($data['site_url']     ?? ''); ?>;
            var siteName    = <?php echo wp_json_encode($data['site_name']    ?? ''); ?>;
            var pluginVer   = <?php echo wp_json_encode($data['plugin_ver']   ?? ''); ?>;

            var i18nStep1   = <?php echo wp_json_encode(__('Step 1/3: redeeming token…',        'klantly')); ?>;
            var i18nStep2   = <?php echo wp_json_encode(__('Step 2/3: fetching connection data…', 'klantly')); ?>;
            var i18nStep3   = <?php echo wp_json_encode(__('Step 3/3: saving in WordPress…',    'klantly')); ?>;

            var log = [];

            // Collected for the on-screen error report only — no console output.
            function dbg(msg) {
                log.push(msg);
            }

            function step(label) {
                var el = document.getElementById('step-label');
                if (el) el.textContent = label;
                dbg(label);
            }

            function show(id) {
                ['state-loading','state-success','state-error'].forEach(function(s){
                    document.getElementById(s).style.display = s === id ? '' : 'none';
                });
            }

            function fail(msg) {
                dbg('FAIL: ' + msg);
                // Bewust ZONDER de exchange-URL: die bevat een mogelijk nog
                // geldig single-use token en hoort niet op het scherm.
                document.getElementById('error-detail').textContent =
                    msg + '\n\n--- debug log ---\n' + log.join('\n');
                show('state-error');
            }

            dbg('popup started (browser fallback)');

            var apiKey, apiSecret, connectionData;

            // Step 1: Exchange token → credentials
            step(i18nStep1);
            fetch(exchangeUrl, { method: 'POST', headers: { 'Accept': 'application/json' } })
            .then(function(r) {
                dbg('exchange response status=' + r.status);
                if (!r.ok) throw new Error('Step 1 failed: exchange HTTP ' + r.status);
                return r.json();
            })
            .then(function(creds) {
                if (!creds.api_key || !creds.api_secret) throw new Error('Step 1 failed: no api_key/api_secret in response');
                apiKey    = creds.api_key;
                apiSecret = creds.api_secret;

                // Step 2: Fetch connection config from Klantly
                step(i18nStep2);
                return fetch(connectUrl, {
                    method: 'POST',
                    headers: {
                        'Accept':              'application/json',
                        'Content-Type':        'application/json',
                        'X-Api-Key':           apiKey,
                        'X-Api-Secret':        apiSecret,
                        'X-WP-Site':           siteUrl,
                        'X-WP-Site-Name':      siteName,
                        'X-WP-Plugin-Version': pluginVer
                    },
                    body: '{}'
                });
            })
            .then(function(r) {
                dbg('connect response status=' + r.status);
                if (!r.ok) { dbg('connect non-OK, proceeding without config'); connectionData = null; return null; }
                return r.json();
            })
            .then(function(data) {
                connectionData = data;

                // Step 3: Store in WordPress via AJAX
                step(i18nStep3);
                var body = new URLSearchParams({
                    action:          'klantly_store_credentials',
                    _ajax_nonce:     nonce,
                    api_key:         apiKey,
                    api_secret:      apiSecret,
                    connection_data: connectionData ? JSON.stringify(connectionData) : ''
                });
                return fetch(ajaxUrl, { method: 'POST', body: body });
            })
            .then(function(r) {
                dbg('ajax store status=' + r.status);
                return r.json();
            })
            .then(function(res) {
                if (!res || !res.success) throw new Error('Step 3 failed: ' + JSON.stringify(res));
                show('state-success');
                try { window.opener && window.opener.postMessage('klantly_connected', window.location.origin); } catch(e){}
                setTimeout(function(){ window.close(); }, 1200);
            })
            .catch(function(err) {
                fail(err.message);
            });
        })();
        <?php wp_print_inline_script_tag((string) ob_get_clean()); ?>
        <?php endif; ?>
        </body>
        </html>
        <?php
    }

    public function enqueue_assets(string $hook): void {
        if ($hook !== 'toplevel_page_klantly') {
            return;
        }

        wp_enqueue_style('klantly-admin', KLANTLY_PLUGIN_URL . 'assets/css/admin.css', [], KLANTLY_VERSION);
        wp_enqueue_script('klantly-admin', KLANTLY_PLUGIN_URL . 'assets/js/admin-settings.js', ['jquery'], KLANTLY_VERSION, true);
        // No API credentials in here: everything that talks to Klantly goes
        // through server-side AJAX handlers.
        wp_localize_script('klantly-admin', 'klantlyAdmin', [
            'nonce'     => wp_create_nonce('klantly_admin'),
            'ajaxurl'   => admin_url('admin-ajax.php'),
            'connected' => Klantly_Connection::is_connected(),
            'i18n'      => [
                'connect'       => __('Connect with Klantly', 'klantly'),
                'busy'          => __('Working…', 'klantly'),
                'confirmDisconnect' => __('Are you sure you want to remove the connection?', 'klantly'),
                'saving'        => __('Saving…', 'klantly'),
                'saved'         => __('✓ Saved', 'klantly'),
                'saveFailed'    => __('Saving failed', 'klantly'),
                'save'          => __('Save changes', 'klantly'),
                'copied'        => __('Copied!', 'klantly'),
                'loading'       => __('Loading…', 'klantly'),
            ],
        ]);
    }

    public function ajax_initiate_connect(): void {
        check_ajax_referer('klantly_admin');
        if (!current_user_can('manage_options')) {
            wp_send_json_error( 'unauthorized', 403 );
        }

        // Generate state token (valid 10 min), scoped to THIS admin
        $state = wp_generate_password(32, false);
        set_transient(self::state_key(), $state, 600);

        // Build with http_build_query so the callback URL (which contains & and ?)
        // is properly percent-encoded and not misinterpreted as extra parameters.
        $authorize_url = KLANTLY_DEFAULT_API_BASE . '/wordpress/authorize?' . http_build_query([
            'state'     => $state,
            'callback'  => admin_url('admin.php') . '?' . http_build_query(['page' => 'klantly', 'popup' => '1']),
            'site_url'  => home_url(),
            'site_name' => get_bloginfo('name'),
        ]);

        wp_send_json_success(['url' => $authorize_url]);
    }

    /**
     * Receive credentials from the popup JS fallback and store them.
     * Only used when the SERVER could not reach Klantly during the exchange.
     */
    public function ajax_store_credentials(): void {
        check_ajax_referer('klantly_store_credentials');
        if (!current_user_can('manage_options')) {
            wp_send_json_error( 'unauthorized', 403 );
        }

        $api_key    = sanitize_text_field(wp_unslash($_POST['api_key']    ?? ''));
        $api_secret = sanitize_text_field(wp_unslash($_POST['api_secret'] ?? ''));

        if (empty($api_key) || empty($api_secret)) {
            wp_send_json_error('missing_credentials');
        }

        Klantly_Connection::store_credentials($api_key, $api_secret);

        // Nu de credentials er zijn: de configuratie SERVER-SIDE ophalen, zodat
        // hij geverifieerd van Klantly komt en niet uit de browser van de admin.
        if (Klantly_Connection::connect()) {
            wp_send_json_success();
        }

        // Laatste redmiddel (dev-omgevingen waar PHP de API-host niet bereikt):
        // het browser-blob — dat door dezelfde sanitizer + host-allowlist gaat
        // als elke andere payload (store_connection_data vertrouwt zijn invoer
        // nooit). Use wp_unslash only — sanitize_text_field corrupts JSON.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every field is sanitized and host-pinned in Klantly_Connection::store_connection_data().
        $raw = wp_unslash($_POST['connection_data'] ?? '');
        if ($raw) {
            $connection = json_decode($raw, true);
            if (is_array($connection)) {
                Klantly_Connection::store_connection_data($connection);
            }
        }

        wp_send_json_success();
    }

    public function ajax_get_pages(): void {
        check_ajax_referer('klantly_admin');
        if (!current_user_can('manage_options')) {
            wp_send_json_error( 'unauthorized', 403 );
        }

        // Pages AND posts: the chat scope matches any singular content, so the
        // picker should offer more than just pages.
        $pages = get_pages(['sort_column' => 'post_title', 'sort_order' => 'ASC', 'post_status' => 'publish']);
        $result = array_map(fn($p) => ['id' => $p->ID, 'title' => $p->post_title], $pages);

        $posts = get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC']);
        foreach ($posts as $post) {
            /* translators: %s: post title — marks blog posts in the page picker */
            $result[] = ['id' => $post->ID, 'title' => sprintf(__('%s (post)', 'klantly'), $post->post_title)];
        }

        wp_send_json_success($result);
    }

    public function ajax_disconnect(): void {
        check_ajax_referer('klantly_admin');
        if (!current_user_can('manage_options')) {
            wp_send_json_error( 'unauthorized', 403 );
        }
        delete_option('klantly_api_key');
        delete_option('klantly_api_secret');
        Klantly_Connection::disconnect();
        Klantly_Sync::unschedule();
        wp_send_json_success();
    }

    public function ajax_save_settings(): void {
        check_ajax_referer('klantly_admin');
        if (!current_user_can('manage_options')) {
            wp_send_json_error( 'unauthorized', 403 );
        }

        // Per veld: hoe een waarde genormaliseerd wordt. Alleen velden die in de
        // POST ZITTEN worden opgeslagen — een veld dat niet gerenderd is (bv. de
        // afspraaktaal op een site zonder afsprakenfunctie) werd anders bij elke
        // opslag naar '0' geklobberd. Checkboxes stuurt de admin-JS altijd
        // expliciet mee als '1' of '0'.
        $fields = [
            'klantly_chat_enabled'             => fn ($v) => $v === '1' ? '1' : '0',
            'klantly_chat_scope'               => fn ($v) => in_array($v, ['all', 'specific', 'exclude'], true) ? $v : 'all',
            'klantly_chat_pages'               => fn ($v) => implode(',', array_filter(array_map('intval', explode(',', $v)))),
            'klantly_appointment_default_lang' => fn ($v) => in_array($v, ['auto', 'nl', 'en', 'de', 'fr'], true) ? $v : 'auto',
            'klantly_service_default_lang'     => fn ($v) => in_array($v, ['auto', 'nl', 'en', 'de', 'fr'], true) ? $v : 'auto',
            'klantly_newsletter_default_lang'  => fn ($v) => in_array($v, ['auto', 'nl', 'en', 'de', 'fr'], true) ? $v : 'auto',
            'klantly_track_pageviews'          => fn ($v) => $v === '1' ? '1' : '0',
            'klantly_track_visitor_id'         => fn ($v) => $v === '1' ? '1' : '0',
            'klantly_dashboard_widget'         => fn ($v) => $v === '1' ? '1' : '0',
            'klantly_stats_period'             => fn ($v) => in_array((int) $v, [7, 30, 90], true) ? (string) (int) $v : '30',
            'klantly_debug'                    => fn ($v) => $v === '1' ? '1' : '0',
        ];

        // Settings that affect the public-facing widget output (cached in page HTML).
        $cache_affecting = [
            'klantly_chat_enabled', 'klantly_chat_scope', 'klantly_chat_pages',
            'klantly_appointment_default_lang', 'klantly_service_default_lang',
            'klantly_newsletter_default_lang',
            'klantly_track_pageviews', 'klantly_track_visitor_id',
        ];
        $changed_output = false;

        foreach ($fields as $field => $normalize) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }

            $new = $normalize(sanitize_text_field(wp_unslash($_POST[$field])));

            $old = (string) get_option($field, '');
            if ($new !== $old && in_array($field, $cache_affecting, true)) {
                $changed_output = true;
            }
            update_option($field, $new);
        }

        // Clear page caches so the new widget output (e.g. language) is shown
        // immediately instead of after the next edit.
        if ($changed_output) {
            self::flush_site_cache();
        }

        wp_send_json_success();
    }

    /**
     * Best-effort PAGE-cache purge across the common WordPress caching plugins.
     * Each call is guarded so an inactive plugin is simply skipped.
     *
     * Deliberately does NOT call wp_cache_flush(): that empties the site-wide
     * OBJECT cache (Redis/Memcached), including every other plugin's data —
     * far too heavy for a widget-setting change.
     */
    public static function flush_site_cache(): void {
        // LiteSpeed Cache
        do_action('litespeed_purge_all'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of another cache plugin

        // WP Rocket
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        // W3 Total Cache
        if (function_exists('w3tc_flush_posts')) {
            w3tc_flush_posts();
        } elseif (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }

        // WP Super Cache
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }

        // WP Fastest Cache
        if (!empty($GLOBALS['wp_fastest_cache']) && method_exists($GLOBALS['wp_fastest_cache'], 'deleteCache')) {
            $GLOBALS['wp_fastest_cache']->deleteCache(true);
        }

        // SiteGround Optimizer
        if (function_exists('sg_cachepress_purge_cache')) {
            sg_cachepress_purge_cache();
        }

        // Cache Enabler
        do_action('cache_enabler_clear_complete_cache'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of another cache plugin

        // Autoptimize (CSS/JS cache)
        if (class_exists('autoptimizeCache') && method_exists('autoptimizeCache', 'clearall')) {
            autoptimizeCache::clearall();
        }

        // Hummingbird: de paginacache én de samengevoegde JS/CSS. Die laatste bevatte op
        // intragarden.nl een bevroren kopie van embed-runtime.js zonder zijn data-attributen,
        // waardoor de configurator daar niet laadde. clear_cache(false) gooit alleen de
        // bestanden weg en start een nieuwe scan; de instellingen van de site blijven staan.
        do_action('wphb_clear_page_cache'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of another cache plugin
        if (class_exists('\Hummingbird\Core\Utils') && method_exists('\Hummingbird\Core\Utils', 'get_module')) {
            $minify = \Hummingbird\Core\Utils::get_module('minify');
            if (is_object($minify) && method_exists($minify, 'clear_cache')) {
                $minify->clear_cache(false);
            }
        }

        // Elementor (rendered-element cache)
        if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }
    }

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'klantly' ) );
        }

        // GEEN vernieuwknop: het openen van deze pagina IS de verversing. De
        // korte backoff in ensure_fresh() voorkomt dat een onbereikbare API de
        // pagina bij elke lading 15 s ophoudt.
        Klantly_Connection::ensure_fresh(MINUTE_IN_SECONDS);

        $connected  = Klantly_Connection::is_connected();
        $connection = Klantly_Connection::get();

        // Strikte '1'/'0'-vergelijking, en het groene succes alleen wanneer de
        // ECHTE status het bevestigt — de banner was via de URL te spoofen en
        // 'klantly_connected=false' castte naar true.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag; success is only shown when the real connection state confirms it.
        $flag = isset($_GET['klantly_connected']) ? sanitize_text_field(wp_unslash($_GET['klantly_connected'])) : null;
        $just_connected = null;
        if ($flag === '1' && $connected) {
            $just_connected = true;
        } elseif ($flag === '0') {
            $just_connected = false;
        }

        include KLANTLY_PLUGIN_DIR . 'templates/admin-settings.php';
    }
}
