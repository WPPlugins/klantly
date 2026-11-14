<?php
/**
 * Renders the Klantly appointment booking widget.
 *
 * Embed structure (from appointment-widget boot.js):
 *
 *   <script src=".../appointment-widget.js"
 *           data-nw-appointment="{reference}"
 *           data-lang="nl"
 *           data-mode="popup|inline" defer></script>
 *
 * The script reads its own data-mode:
 *   - It ALWAYS mounts inline <div data-appointment-widget> elements.
 *   - In "popup" mode it ALSO creates the floating button (if enabled in Klantly).
 *
 * So one single script per page is enough. The actual injection is deferred to
 * wp_footer so we know — by then — whether the page has inline embeds and/or the
 * site-wide floating button toggle is on.
 *
 * The floating button is controlled entirely from Klantly (widget_enabled).
 * The plugin mirrors that state via the klantly_appt_enabled option. Inline embeds
 * (shortcode/block) always render regardless.
 *
 * Language: the default plugin setting is 'auto' — resolve the language of the
 * CURRENT page via Polylang/WPML (or the site locale), so a German page gets the
 * German booking widget without any per-page configuration. A fixed language
 * (nl/en/de/fr) can still be chosen in the plugin settings.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Appointment {

    public const SUPPORTED_LANGS = ['nl', 'en', 'de', 'fr'];

    private static bool $needs_inline = false;  // an inline embed is on the page

    /** Extra attributen voor de script-tag, gezet bij het enqueuen. */
    private static array $script_attributes = [];

    /**
     * Markeer dat deze pagina een inline boekingsformulier bevat — zie
     * Klantly_Configurator::mark_needs_runtime() voor het waarom.
     */
    public static function mark_needs_inline(): void {
        self::$needs_inline = true;
    }

    /**
     * Of er op deze pagina afspraak-uitvoer staat (voor de gedeelde footer-CSS).
     */
    public static function has_output(): bool {
        return self::$needs_inline || !empty(self::$script_attributes);
    }

    public function __construct() {
        // Enqueuen op prioriteit 1: shortcodes/blokken hebben de inline-vlag dan
        // al gezet (die draaien tijdens the_content) en wp_print_footer_scripts
        // print pas op prioriteit 20. Een echte handle in plaats van een rauwe
        // <script>-tag, zodat performance-plugins (delay-JS, script managers)
        // dit script kunnen herkennen en beheren.
        add_action('wp_footer', [__CLASS__, 'enqueue_footer_script'], 1);
        add_filter('script_loader_tag', [__CLASS__, 'filter_script_tag'], 10, 2);
    }

    // ── Footer injection ──────────────────────────────────────────────

    public static function enqueue_footer_script(): void {
        if (is_admin()) {
            return;
        }

        // The site-wide floating button follows Klantly's widget_enabled state
        // (mirrored into klantly_appt_enabled on connect).
        $popup_enabled = (bool) get_option('klantly_appt_enabled', 0);

        if (!$popup_enabled && !self::$needs_inline) {
            return; // nothing to render on this page
        }

        [$reference, $script_url] = self::credentials();
        if (!$reference || !$script_url) {
            return;
        }

        // popup mode shows the floating button AND mounts any inline divs;
        // inline mode only mounts the divs (used when the floating button is off).
        self::$script_attributes = [
            'data-nw-appointment' => $reference,
            'data-lang'           => self::resolve_lang(''),
            'data-mode'           => $popup_enabled ? 'popup' : 'inline',
        ];

        wp_enqueue_script('klantly-appointment', $script_url, [], KLANTLY_VERSION, true);
    }

    /**
     * De boot-loader leest zijn configuratie uit data-attributen op de eigen tag.
     */
    public static function filter_script_tag(string $tag, string $handle): string {
        if ($handle !== 'klantly-appointment' || !self::$script_attributes) {
            return $tag;
        }

        $attrs = ' defer';
        foreach (self::$script_attributes as $name => $value) {
            $attrs .= sprintf(' %s="%s"', $name, esc_attr($value));
        }

        return str_replace(' src=', $attrs . ' src=', $tag);
    }

    // ── Render (inline booking form via shortcode/block/Elementor) ────

    /**
     * @param bool $from_block Called from the Gutenberg render callback, which is the only
     *                         path that may carry an alignment — see Klantly_Embed.
     */
    public static function render(array $atts = [], bool $from_block = false): string {
        if (!self::is_configured()) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly appointment booking: not configured. Refresh the connection.', 'klantly') . '</p>';
            }
            return '';
        }

        // Always inline — embeds the booking form here. The actual <script> is
        // injected in the footer; we only mark the page so it loads.
        self::$needs_inline = true;

        $max_width = self::sanitize_max_width($atts['max_width'] ?? '100%');
        $style = '';
        if ($max_width !== '' && $max_width !== '100%') {
            // Unescaped on purpose: Klantly_Embed escapes the whole attribute.
            $style = sprintf('max-width:%s;margin-left:auto;margin-right:auto;', $max_width);
        }

        return '<div ' . Klantly_Embed::wrapper_attributes($from_block, $style)
            . '><div data-appointment-widget></div></div>' . "\n";
    }

    /**
     * A maximum width is a single CSS length, nothing else.
     *
     * The value lands in a style attribute, and esc_attr() leaves semicolons
     * alone: "640px;background:url(...)" would smuggle extra declarations in.
     * Anything that is not a bare number plus a known unit falls back to 100%.
     */
    private static function sanitize_max_width($value): string {
        // CSS units are case-insensitive, so '640PX' is a valid width, not an attack.
        $value = strtolower(trim(sanitize_text_field((string) $value)));

        return preg_match('/^\d+(\.\d+)?(px|%|em|rem|vw|ch)$/', $value) ? $value : '100%';
    }

    /**
     * Resolve the effective language.
     * An empty value means "inherit the plugin's default" — resolved live, so
     * changing the default updates existing blocks without re-adding them.
     * 'auto' resolves the language of the current page (Polylang/WPML/locale).
     */
    private static function resolve_lang($lang): string {
        $lang = sanitize_text_field((string) ($lang ?? ''));
        if ($lang === '') {
            $lang = (string) get_option('klantly_appointment_default_lang', 'auto');
        }
        if ($lang === 'auto' || $lang === '') {
            $lang = self::detect_page_lang();
        }
        return in_array($lang, self::SUPPORTED_LANGS, true) ? $lang : 'nl';
    }

    /**
     * Language of the current page: Polylang → WPML → site locale.
     */
    public static function detect_page_lang(): string {
        if (function_exists('pll_current_language')) {
            $lang = (string) pll_current_language('slug');
            if ($lang !== '') {
                return substr($lang, 0, 2);
            }
        }

        if (defined('ICL_LANGUAGE_CODE') && ICL_LANGUAGE_CODE) {
            return substr((string) ICL_LANGUAGE_CODE, 0, 2);
        }

        return substr((string) get_locale(), 0, 2);
    }

    public static function shortcode(array $atts): string {
        // No mode/lang attributes — inline placement, language follows the plugin setting.
        $atts = shortcode_atts([
            'max_width' => '100%',
        ], $atts, 'klantly_appointment');

        return self::render($atts);
    }

    public static function render_block(array $attributes): string {
        return self::render($attributes, true);
    }

    // ── Helpers ───────────────────────────────────────────────────────

    private static function credentials(): array {
        return [
            Klantly_Connection::remembered('appointment_widget.widget_reference'),
            Klantly_Connection::remembered('appointment_widget.script_url'),
        ];
    }

    private static function is_configured(): bool {
        [$reference, $script_url] = self::credentials();
        return $reference && $script_url;
    }
}
