<?php
/**
 * Renders the Klantly service-request widget (serviceverzoeken).
 *
 * Embed structure (from service-widget/boot.js):
 *
 *   <script src=".../service-widget.js"
 *           data-nw-service="{reference}"
 *           data-lang="nl"
 *           data-mode="popup|inline" defer></script>
 *
 * The script reads its own data-mode:
 *   - It ALWAYS mounts inline <div data-service-widget> elements.
 *   - In "popup" mode it ALSO creates the floating button (if enabled in Klantly).
 *
 * So one single script per page is enough. The actual injection is deferred to
 * wp_footer so we know — by then — whether the page has inline embeds and/or the
 * site-wide floating button toggle is on. Identical to Klantly_Appointment; the
 * two widgets are deliberately built the same way, so a fix in one is easy to
 * carry over to the other.
 *
 * The floating button is controlled entirely from Klantly (the work-orders
 * module + service intake + the widget toggle). The plugin mirrors that state
 * via the klantly_service_enabled option, and the button's own on/off state via
 * klantly_service_config (popup_enabled). Inline embeds (shortcode/block) always
 * render regardless.
 *
 * Language: the default plugin setting is 'auto' — resolve the language of the
 * CURRENT page via Polylang/WPML (or the site locale), so a German page gets the
 * German service form without any per-page configuration. A fixed language
 * (nl/en/de/fr) can still be chosen in the plugin settings.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Service {

    public const SUPPORTED_LANGS = ['nl', 'en', 'de', 'fr'];

    /** Script-handle; ook de sleutel waarop optimalisatieplugins hem herkennen. */
    private const HANDLE = 'klantly-service';

    private static bool $needs_inline = false;  // an inline embed is on the page

    /** Extra attributen voor de script-tag, gezet bij het enqueuen. */
    private static array $script_attributes = [];

    /**
     * Markeer dat deze pagina een inline serviceformulier bevat — zie
     * Klantly_Configurator::mark_needs_runtime() voor het waarom.
     */
    public static function mark_needs_inline(): void {
        self::$needs_inline = true;
    }

    /**
     * Of er op deze pagina service-uitvoer staat (voor de gedeelde footer-CSS).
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

        // De zwevende knop volgt Klantly: de widget zelf (service_widget.enabled,
        // gespiegeld in klantly_service_enabled) ÉN de knopschakelaar daarbinnen
        // (popup_enabled uit klantly_service_config). Staat de knop uit en is er
        // ook geen inline blok, dan laadt er op deze pagina niets.
        $popup_enabled = (bool) get_option('klantly_service_enabled', 0) && self::popup_enabled();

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
            'data-nw-service' => $reference,
            'data-lang'       => self::resolve_lang(''),
            'data-mode'       => $popup_enabled ? 'popup' : 'inline',
        ];

        wp_enqueue_script(self::HANDLE, $script_url, [], KLANTLY_VERSION, true);
    }

    /**
     * De boot-loader leest zijn configuratie uit data-attributen op de eigen tag.
     */
    public static function filter_script_tag(string $tag, string $handle): string {
        if ($handle !== self::HANDLE || !self::$script_attributes) {
            return $tag;
        }

        $attrs = ' defer';
        foreach (self::$script_attributes as $name => $value) {
            $attrs .= sprintf(' %s="%s"', $name, esc_attr($value));
        }

        return str_replace(' src=', $attrs . ' src=', $tag);
    }

    // ── Render (inline service form via shortcode/block/Elementor) ────

    public static function render(array $atts = []): string {
        if (!self::is_configured()) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly service requests: not configured. Refresh the connection.', 'klantly') . '</p>';
            }
            return '';
        }

        // Always inline — embeds the service form here. The actual <script> is
        // injected in the footer; we only mark the page so it loads.
        self::$needs_inline = true;

        // De widget leest breedte en uitlijning van de MOUNT-div zelf
        // (data-max-width / data-align in boot.js) en zet ze daar op de style.
        // Daarom géén style-attribuut uit onze kant: een gevalideerde
        // CSS-lengte als data-attribuut kan per definitie geen extra
        // declaraties meesmokkelen.
        $max_width = self::sanitize_max_width($atts['max_width'] ?? '');
        $align     = self::sanitize_align($atts['align'] ?? '');

        $attrs = '';
        if ($max_width !== '') {
            $attrs .= sprintf(' data-max-width="%s"', esc_attr($max_width));
        }
        if ($align !== '') {
            $attrs .= sprintf(' data-align="%s"', esc_attr($align));
        }

        // Bewust ZONDER blokuitlijning: dit blok heeft een eigen `align`-attribuut
        // (links/midden) dat zijn eigen render gebruikt, en de uitlijnknoppen van de
        // editor zouden naar diezelfde naam schrijven. Zie Klantly_Plugin::EMBED_BLOCK_SUPPORTS.
        return '<div ' . Klantly_Embed::wrapper_attributes()
            . '><div data-service-widget' . $attrs . '></div></div>' . "\n";
    }

    /**
     * A maximum width is a single CSS length, nothing else.
     *
     * Dezelfde strikte regex als Klantly_Appointment::sanitize_max_width():
     * esc_attr() laat puntkomma's staan, dus "640px;background:url(...)" zou
     * anders extra declaraties meesmokkelen. Alles wat geen kaal getal met een
     * bekende eenheid is, valt hier weg — de widget gebruikt dan zijn eigen
     * standaardbreedte (640px).
     */
    private static function sanitize_max_width($value): string {
        // CSS units are case-insensitive, so '640PX' is a valid width, not an attack.
        $value = strtolower(trim(sanitize_text_field((string) $value)));

        return preg_match('/^\d+(\.\d+)?(px|%|em|rem|vw|ch)$/', $value) ? $value : '';
    }

    /**
     * Uitlijning: alleen de twee waarden die de widget kent.
     */
    private static function sanitize_align($value): string {
        $value = strtolower(trim(sanitize_text_field((string) $value)));

        return in_array($value, ['center', 'left'], true) ? $value : '';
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
            $lang = (string) get_option('klantly_service_default_lang', 'auto');
        }
        if ($lang === 'auto' || $lang === '') {
            $lang = self::detect_page_lang();
        }
        return in_array($lang, self::SUPPORTED_LANGS, true) ? $lang : 'nl';
    }

    /**
     * Language of the current page: Polylang → WPML → site locale.
     *
     * Bewust GEEN tweede implementatie: Klantly_Appointment doet exact hetzelfde
     * en wordt altijd naast deze klasse geladen. Twee kopieën zouden bij een
     * nieuwe meertaligheidsplugin uit elkaar gaan lopen.
     */
    public static function detect_page_lang(): string {
        if (class_exists('Klantly_Appointment')) {
            return Klantly_Appointment::detect_page_lang();
        }

        return substr((string) get_locale(), 0, 2);
    }

    public static function shortcode(array $atts): string {
        // No mode/lang attributes — inline placement, language follows the plugin setting.
        $atts = shortcode_atts([
            'max_width' => '',
            'align'     => '',
        ], $atts, 'klantly_service');

        return self::render($atts);
    }

    public static function render_block(array $attributes): string {
        return self::render($attributes);
    }

    // ── Helpers ───────────────────────────────────────────────────────

    private static function credentials(): array {
        return [
            Klantly_Connection::remembered('service_widget.widget_reference'),
            Klantly_Connection::remembered('service_widget.script_url'),
        ];
    }

    private static function is_configured(): bool {
        [$reference, $script_url] = self::credentials();
        return $reference && $script_url;
    }

    /**
     * Staat de zwevende knop aan in Klantly?
     *
     * Ontbreekt de gespiegelde configuratie (een oudere connect-respons die het
     * veld nog niet meestuurde), dan geldt hij als AAN — dan bepaalt
     * klantly_service_enabled alleen of de knop laadt, net als bij de
     * afspraakwidget.
     */
    private static function popup_enabled(): bool {
        $config = json_decode((string) get_option('klantly_service_config', '{}'), true);

        if (!is_array($config) || !array_key_exists('popup_enabled', $config)) {
            return true;
        }

        return (bool) $config['popup_enabled'];
    }

    /**
     * Positie van de zwevende knop, voor weergave op de instellingenpagina.
     * De widget bepaalt zijn eigen plaatsing; de plugin toont hem alleen.
     */
    public static function popup_position(): string {
        $config   = json_decode((string) get_option('klantly_service_config', '{}'), true);
        $position = is_array($config) ? (string) ($config['position'] ?? '') : '';

        // Dezelfde lijst als de sanitizer bij het OPSLAAN gebruikt — één bron.
        return in_array($position, Klantly_Connection::WIDGET_POSITIONS, true)
            ? $position
            : 'bottom-right';
    }

    /**
     * Voor de instellingenpagina: is de zwevende knop op dit moment actief?
     */
    public static function floating_button_active(): bool {
        return (bool) get_option('klantly_service_enabled', 0) && self::popup_enabled();
    }
}
