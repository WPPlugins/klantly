<?php
/**
 * Renders the Klantly newsletter signup form.
 *
 * Embed structure (from newsletter-form.js):
 *
 *   <script src=".../newsletter-form.js"
 *           data-nw-newsletter="{reference}"
 *           data-lang="nl" defer></script>
 *
 *   <div data-newsletter-form="{reference}"
 *        data-lang="nl"></div>
 *
 * The script mounts every <div data-newsletter-form> on the page. There is NO
 * floating button: a signup form is something a visitor finds in the page (a
 * footer, a blog post), not something that follows them around. So the script
 * only loads on pages that actually contain a form.
 *
 * The mount div carries the reference and the language ITSELF, next
 * to the attributes on the script tag. That is deliberate: an optimisation
 * plugin that merges our script into its own bundle throws the tag — and its
 * data attributes — away (Hummingbird did exactly that to the configurator
 * runtime, see DEVELOPMENT.md rule 11). A div in the page content survives
 * that, so the form keeps working.
 *
 * The div does NOT say which server the form comes from. The script knows the
 * address of Klantly itself (the server writes it into newsletter-form.js) and
 * ignores a host on the page: anyone who may put a div in a post — an author, a
 * contributor — could otherwise point the form at a server of their own and
 * have its HTML rendered on the site.
 *
 * Built the same way as Klantly_Service on purpose: a fix in one is easy to
 * carry over to the other.
 *
 * The form itself (design, texts, on/off) is managed entirely in Klantly. The
 * plugin mirrors the on/off state in klantly_newsletter_enabled.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Newsletter {

    public const SUPPORTED_LANGS = ['nl', 'en', 'de', 'fr'];

    /** Script-handle; ook de sleutel waarop optimalisatieplugins hem herkennen. */
    private const HANDLE = 'klantly-newsletter';

    private static bool $needs_inline = false;  // a signup form is on the page

    /** Extra attributen voor de script-tag, gezet bij het enqueuen. */
    private static array $script_attributes = [];

    /**
     * Markeer dat deze pagina een inschrijfformulier bevat — zie
     * Klantly_Configurator::mark_needs_runtime() voor het waarom.
     */
    public static function mark_needs_inline(): void {
        self::$needs_inline = true;
    }

    /**
     * Of er op deze pagina nieuwsbrief-uitvoer staat (voor de gedeelde footer-CSS).
     */
    public static function has_output(): bool {
        return self::$needs_inline || !empty(self::$script_attributes);
    }

    public function __construct() {
        // Prioriteit 1, net als de servicewidget: shortcodes/blokken hebben de
        // inline-vlag dan al gezet en de footer-scripts worden pas op 20 geprint.
        add_action('wp_footer', [__CLASS__, 'enqueue_footer_script'], 1);
        add_filter('script_loader_tag', [__CLASS__, 'filter_script_tag'], 10, 2);
    }

    // ── Footer injection ──────────────────────────────────────────────

    public static function enqueue_footer_script(): void {
        if (is_admin() || !self::$needs_inline) {
            return; // no form on this page: nothing loads
        }

        if (!self::is_active()) {
            return;
        }

        [$reference, $script_url] = self::credentials();

        self::$script_attributes = [
            'data-nw-newsletter' => $reference,
            'data-lang'          => self::resolve_lang(''),
        ];

        wp_enqueue_script(self::HANDLE, $script_url, [], KLANTLY_VERSION, true);
    }

    /**
     * De loader leest zijn configuratie uit data-attributen op de eigen tag.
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

    // ── Render (signup form via shortcode/block/Elementor/…) ──────────

    public static function render(array $atts = [], bool $from_block = false): string {
        if (!self::is_configured()) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly newsletter signup: not configured. Refresh the connection.', 'klantly') . '</p>';
            }
            return '';
        }

        // Uit in Klantly: de link en het script geven daar "niet gevonden", dus een
        // bezoeker zou een lege plek zien. Niets renderen; een redacteur ziet waarom.
        if (!self::is_enabled()) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly newsletter signup: the form is switched off in Klantly → Newsletters → Signup form.', 'klantly') . '</p>';
            }
            return '';
        }

        // The actual <script> is injected in the footer; we only mark the page.
        self::$needs_inline = true;

        [$reference] = self::credentials();

        // Géén style-attribuut van onze kant: breedte en uitlijning gaan als
        // gevalideerde data-attributen mee en het script zet ze zelf op de div.
        $attrs = sprintf(' data-newsletter-form="%s"', esc_attr($reference));

        $attrs .= sprintf(' data-lang="%s"', esc_attr(self::resolve_lang('')));

        $max_width = self::sanitize_max_width($atts['max_width'] ?? '');
        $align     = self::sanitize_align($atts['align'] ?? '');
        if ($max_width !== '') {
            $attrs .= sprintf(' data-max-width="%s"', esc_attr($max_width));
        }
        if ($align !== '') {
            $attrs .= sprintf(' data-align="%s"', esc_attr($align));
        }

        // Bewust ZONDER blokuitlijning: dit blok heeft een eigen `align`-attribuut
        // (links/midden), net als het serviceblok. Zie Klantly_Plugin::EMBED_BLOCK_SUPPORTS.
        return '<div ' . Klantly_Embed::wrapper_attributes()
            . '><div' . $attrs . '></div></div>' . "\n";
    }

    /**
     * A maximum width is a single CSS length, nothing else — dezelfde strikte
     * regex als Klantly_Service::sanitize_max_width().
     */
    private static function sanitize_max_width($value): string {
        $value = strtolower(trim(sanitize_text_field((string) $value)));

        return preg_match('/^\d+(\.\d+)?(px|%|em|rem|vw|ch)$/', $value) ? $value : '';
    }

    /**
     * Uitlijning: alleen de twee waarden die het formulier kent.
     */
    private static function sanitize_align($value): string {
        $value = strtolower(trim(sanitize_text_field((string) $value)));

        return in_array($value, ['center', 'left'], true) ? $value : '';
    }

    /**
     * Resolve the effective language. Empty = the plugin's default; 'auto'
     * resolves the language of the current page (Polylang/WPML/locale).
     */
    private static function resolve_lang($lang): string {
        $lang = sanitize_text_field((string) ($lang ?? ''));
        if ($lang === '') {
            $lang = (string) get_option('klantly_newsletter_default_lang', 'auto');
        }
        if ($lang === 'auto' || $lang === '') {
            $lang = self::detect_page_lang();
        }
        return in_array($lang, self::SUPPORTED_LANGS, true) ? $lang : 'nl';
    }

    /**
     * Language of the current page — bewust GEEN tweede implementatie, zie
     * Klantly_Service::detect_page_lang().
     */
    public static function detect_page_lang(): string {
        if (class_exists('Klantly_Appointment')) {
            return Klantly_Appointment::detect_page_lang();
        }

        return substr((string) get_locale(), 0, 2);
    }

    public static function shortcode($atts): string {
        $atts = shortcode_atts([
            'max_width' => '',
            'align'     => '',
        ], is_array($atts) ? $atts : [], 'klantly_newsletter');

        return self::render($atts);
    }

    public static function render_block(array $attributes): string {
        return self::render($attributes);
    }

    // ── Helpers ───────────────────────────────────────────────────────

    private static function credentials(): array {
        return [
            Klantly_Connection::remembered('newsletter_signup.form_reference'),
            Klantly_Connection::remembered('newsletter_signup.script_url'),
        ];
    }

    private static function is_configured(): bool {
        [$reference, $script_url] = self::credentials();
        return $reference && $script_url;
    }

    /** Staat het formulier aan in Klantly? (gespiegeld bij elke sync) */
    public static function is_enabled(): bool {
        return (bool) get_option('klantly_newsletter_enabled', 0);
    }

    /** Voor de instellingenpagina en de enqueue: kan het formulier nu laden? */
    public static function is_active(): bool {
        return self::is_configured() && self::is_enabled();
    }
}
