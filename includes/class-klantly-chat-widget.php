<?php
/**
 * Injects the Klantly chat widget using an interaction-first loading strategy.
 *
 * The chat script is NOT loaded on page parse — it is deferred until the first
 * user interaction (scroll / mousemove / touchstart / keydown). If no interaction
 * occurs, a fallback fires ~3 seconds after the window 'load' event. This keeps
 * the chat completely out of the critical rendering path and improves Core Web
 * Vitals (LCP, TBT, CLS) without any visible delay for actual visitors.
 *
 * Page scoping:
 *   - all      → every page
 *   - specific → only the selected pages/posts
 *   - exclude  → every page except the selected ones
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Chat_Widget {

    private static bool $force_show = false;
    private static bool $injected   = false;

    public function __construct() {
        add_action('wp_head', [$this, 'inject_preconnect'], 1);
        add_action('wp_footer', [$this, 'inject'], 99);
    }

    public static function force_show_on_page(): void {
        self::$force_show = true;
    }

    /**
     * Whether the chat loader was printed on the current page. The stacking
     * helper in Klantly_Plugin only runs when this is true — no chat, nothing
     * to keep out of the configurator's way.
     */
    public static function is_injected(): bool {
        return self::$injected;
    }

    /**
     * Hint the browser to open a connection to the Klantly host early,
     * so the script fetch is faster once the lazy loader fires. Only when the
     * chat is actually configured — inject() would anders later bailen en dan
     * was de speculatieve TLS-verbinding voor elke bezoeker voor niets.
     */
    public function inject_preconnect(): void {
        if (!$this->should_inject() || !$this->script_config()) {
            return;
        }

        $api_base = rtrim(KLANTLY_DEFAULT_API_BASE, '/');
        $origin   = wp_parse_url($api_base, PHP_URL_SCHEME) . '://' . wp_parse_url($api_base, PHP_URL_HOST);

        printf('<link rel="preconnect" href="%s" crossorigin>' . "\n", esc_url($origin));
        printf('<link rel="dns-prefetch" href="%s">' . "\n", esc_url($origin));
    }

    public function inject(): void {
        if (self::$injected || !$this->should_inject()) {
            return;
        }

        $config = $this->script_config();
        if (!$config) {
            return;
        }
        [$script_url, $hash] = $config;

        self::$injected = true;

        // Interaction-first: load the script only when the visitor actually
        // interacts with the page (or after a ~3-second idle fallback).
        // This prevents the chat bundle from blocking LCP/TBT.
        $js = '
        (function(){
            var src  = ' . wp_json_encode($script_url) . ';
            var hash = ' . wp_json_encode($hash) . ';
            var done = false;

            function load() {
                if (done) return;
                done = true;
                var s = document.createElement("script");
                s.src = src;
                // The widget bundle is an ES module (uses import) — must be type=module,
                // otherwise the browser throws "Cannot use import statement outside a module".
                s.type = "module";
                s.setAttribute("data-nw-chat", hash);
                document.head.appendChild(s);
            }

            ["scroll","mousemove","touchstart","keydown","pointerdown"].forEach(function(e) {
                document.addEventListener(e, load, {once: true, passive: true});
            });

            // Idle fallback — robust even when the load event already fired
            // (e.g. cached pages).
            if (document.readyState === "complete") {
                setTimeout(load, 3000);
            } else {
                window.addEventListener("load", function() {
                    setTimeout(load, 3000);
                }, {once: true});
            }
        })();';

        wp_print_inline_script_tag($js, ['id' => 'klantly-chat-loader']);
    }

    /**
     * @return array{0: string, 1: string}|null [script_url, hash] of null als de
     *                                          chat (nog) niet geconfigureerd is.
     */
    private function script_config(): ?array {
        $script_url = Klantly_Connection::remembered('chat_widget.script_url');
        $hash       = Klantly_Connection::remembered('chat_widget.hash');

        return ($script_url && $hash) ? [$script_url, $hash] : null;
    }

    private function should_inject(): bool {
        if (is_admin()) {
            return false;
        }

        $enabled = (bool) get_option('klantly_chat_enabled', true);
        if (!$enabled && !self::$force_show) {
            return false;
        }

        if (self::$force_show) {
            return true;
        }

        return $this->is_allowed_on_page();
    }

    private function is_allowed_on_page(): bool {
        $scope = (string) get_option('klantly_chat_scope', 'all');
        if ($scope === 'all') {
            return true;
        }

        // get_queried_object_id() also resolves outside the loop; get_the_ID()
        // returned false on archives, which silently broke the page match.
        $current = (int) get_queried_object_id();
        $pages   = array_filter(array_map('intval', explode(',', (string) get_option('klantly_chat_pages', ''))));
        $listed  = $current > 0 && in_array($current, $pages, true);

        if ($scope === 'exclude') {
            return !$listed;
        }

        // 'specific'
        return $listed;
    }
}
