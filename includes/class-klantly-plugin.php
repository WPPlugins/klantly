<?php
/**
 * Main plugin bootstrap class.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Plugin {

    /**
     * Alignment for the blocks that embed a Klantly form in the page.
     *
     * Without 'align' the editor shows no Wide/Full width buttons at all, so a
     * block sits in the theme's content column with no way out. These are
     * DYNAMIC blocks (they have a render_callback), which means WordPress does
     * not wrap their output: the chosen alignment only reaches the page because
     * the render callback adds get_block_wrapper_attributes() itself — see
     * Klantly_Embed::wrapper_attributes(). Both buttons also need the theme to
     * allow wide alignment: block themes do that through theme.json, a classic
     * theme needs add_theme_support('align-wide'). Without it Gutenberg hides
     * wide AND full, whatever a block declares here.
     *
     * 'className' => false drops the generated `wp-block-*` class, so a block
     * without an alignment renders exactly the markup it rendered before.
     */
    private const EMBED_BLOCK_SUPPORTS = [
        'align'     => ['wide', 'full'],
        'className' => false,
    ];

    private static ?Klantly_Plugin $instance = null;

    public static function get_instance(): Klantly_Plugin {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('plugins_loaded', [$this, 'init']);
    }

    public function init(): void {
        // GEEN load_plugin_textdomain(): sinds WordPress 4.6 laadt WordPress de
        // vertalingen zelf op het moment dat de eerste string wordt vertaald, op
        // basis van het Text Domain-kopveld. Ze komen als taalpakket van
        // translate.wordpress.org naar `wp-content/languages/plugins/` — de plugin
        // levert zelf GEEN .mo mee (review-eis 1.3.2), en daarom is er ook geen
        // `Domain Path`-kopveld meer: dat wees naar een map die niet in de zip zit.

        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-api-client.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-connection.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-settings.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-embed.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-chat-widget.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-appointment.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-service.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-newsletter.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-configurator.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-tracker.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-stats-widget.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-sync.php';
        require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-site-health.php';

        new Klantly_Settings();
        new Klantly_Chat_Widget();
        new Klantly_Appointment();  // registers wp_footer hook for the floating booking button
        new Klantly_Service();      // registers wp_footer hook for the floating service-request button
        new Klantly_Newsletter();   // registers wp_footer hook for newsletter-form.js (only on pages with a form)
        new Klantly_Configurator(); // registers wp_footer hook for embed-runtime.js
        new Klantly_Tracker();
        new Klantly_Stats_Widget();
        new Klantly_Sync();         // hourly sync cron + push-refresh REST endpoint
        // Geen eigen updater: de plugin wordt via WordPress.org bijgewerkt (richtlijn 8 van de
        // pluginbibliotheek verbiedt updates van een andere bron).
        new Klantly_Site_Health();

        $this->register_shortcodes();
        $this->register_blocks();
        $this->maybe_load_elementor();
        $this->maybe_load_wpbakery();
        $this->maybe_load_breakdance();
        $this->register_rest_routes();

        // Footer, prioriteit 101/102: ná alle widget-injecties, zodat we wéten of
        // er Klantly-uitvoer op deze pagina staat. De widgets mounten toch pas via
        // JS, dus CSS in de footer is ruim op tijd — en pagina's zonder Klantly
        // dragen geen stijl, geen script en geen extra optie-queries.
        add_action('wp_footer', [$this, 'inject_theme_isolation_css'], 101);
    }

    /**
     * Of er op de huidige pagina überhaupt Klantly-uitvoer staat.
     */
    private function page_has_klantly_output(): bool {
        return Klantly_Chat_Widget::is_injected()
            || Klantly_Configurator::has_output()
            || Klantly_Appointment::has_output()
            || Klantly_Service::has_output()
            || Klantly_Newsletter::has_output();
    }

    /**
     * Small CSS reset that prevents common theme rules from distorting Klantly
     * widgets. Scoped STRICTLY to Klantly containers: the nw-* widget roots
     * (owned by the Klantly embed scripts, incl. de .nw-cfg-host die
     * embed-runtime.js op zijn popup-container zet), the .klantly-embed
     * wrappers this plugin renders around its own divs, and the two buttons
     * this plugin renders itself. Generic attributes such as [data-form-id] of
     * [data-widget-container] are deliberately NOT matched bare — other plugins
     * use those names too, and unstyling someone else's images broke layouts.
     *
     * TWEE soorten bescherming, met een verschillende aanleiding:
     *
     * 1. `img`/`svg`: thema's zetten `max-width: 100%` op elke afbeelding, wat
     *    onze iconen indeukt.
     * 2. `::before`/`::after`: een thema dat op ÉLKE knop een icoon plakt, plakt
     *    dat ook op de onze. Betrapt op intragarden.nl:
     *    `button:after { content: "\f061"; font-family: Font Awesome 5 Pro;
     *    position: absolute; right: 22px }` zette een pijl dwars over de
     *    chatknop en over de configurator-knop van deze plugin. Zulke regels zijn
     *    in WordPress-thema's heel gewoon, dus dit is geen incident.
     *
     * Waarom dit alléén de chat en onze eigen knoppen raakt: de
     * configurator-embed en de afspraakwidget renderen in een SHADOW ROOT en zijn
     * daarmee van nature afgeschermd — de selectors hieronder komen daar niet
     * binnen en hoeven dat ook niet. De chatwidget staat in de light DOM en zet
     * al zijn stijl inline, en juist pseudo-elementen zijn inline niet te zetten.
     *
     * GEVOLG voor toekomstige wijzigingen: binnen deze containers mag geen enkele
     * Klantly-stijl op CSS-gegenereerde inhoud leunen — render een echt element.
     * Vandaag doet geen van de drie bundels dat (gecontroleerd).
     */
    public function inject_theme_isolation_css(): void {
        if (is_admin() || !$this->page_has_klantly_output()) {
            return;
        }
        ob_start();
        ?>
        /* Klantly: prevent theme CSS from distorting widget icons.
           Spiegel van dezelfde reset in widget/themeArmor.js van de hoofdapp —
           bewust dubbel, want geen van beide kan weten of de ander er is.

           ICONEN hard (ze zetten nooit hun eigen max), AFBEELDINGEN zacht: een
           foto die een klant in de chat stuurt staat op "max-width:100%;
           max-height:180px" om in de bubbel te passen, en een !important in een
           stylesheet wint van een inline stijl. Met !important werd zo'n foto op
           zijn volle maat getoond (900x600 gemeten) en knalde hij uit het paneel.
           Zonder !important wint onze eigen inline max, en deze regel wint nog
           steeds van de kale `img { max-width: 100% }` van een thema.

           En geen `height: auto`: alles wat wij tekenen zet zijn maat inline, dus
           het beschermt niets meer en het zou een width/height-attribuut stil
           overrulen. */
        [class*="nw-chat"] svg,
        [id*="nw-chat"] svg,
        [class*="nw-appointment"] svg,
        .nw-widget-root svg,
        .nw-cfg-host svg,
        .klantly-embed svg {
            max-width: none !important;
            max-height: none !important;
        }
        [class*="nw-chat"] img,
        [id*="nw-chat"] img,
        [class*="nw-appointment"] img,
        .nw-widget-root img,
        .nw-cfg-host img,
        .klantly-embed img {
            max-width: none;
            max-height: none;
        }
        /* Klantly: no theme-generated icons inside our widgets and buttons */
        [class*="nw-chat"]::before,[class*="nw-chat"]::after,
        [class*="nw-chat"] *::before,[class*="nw-chat"] *::after,
        [id*="nw-chat"]::before,[id*="nw-chat"]::after,
        [id*="nw-chat"] *::before,[id*="nw-chat"] *::after,
        .nw-widget-root::before,.nw-widget-root::after,
        .nw-widget-root *::before,.nw-widget-root *::after,
        .klantly-cfg-button::before,.klantly-cfg-button::after,
        .klantly-cfg-close::before,.klantly-cfg-close::after {
            content: none !important;
        }
        /* Klantly: a fixed size stays a fixed size, whatever the theme pads */
        [class*="nw-chat"],[class*="nw-chat"] *,
        [id*="nw-chat"],[id*="nw-chat"] *,
        .nw-widget-root,.nw-widget-root *,
        .klantly-cfg-button,.klantly-cfg-close {
            box-sizing: border-box !important;
        }
        /* Klantly: theme button padding must not inflate our round buttons.
           DELIBERATELY without !important — that would beat the INLINE padding
           the chat widget sets on its own buttons. A class selector already wins
           from the theme's bare `button`; see widget/themeArmor.js. */
        [class*="nw-chat"] button,
        [id*="nw-chat"] button,
        .nw-widget-root button,
        .klantly-cfg-close {
            padding: 0;
        }
        [class*="nw-chat"] button,
        [id*="nw-chat"] button,
        .nw-widget-root button,
        .klantly-cfg-button,.klantly-cfg-close {
            min-width: 0 !important;
            min-height: 0 !important;
            text-transform: none !important;
            letter-spacing: normal !important;
        }
        <?php
        self::print_inline_style('klantly-theme-isolation', (string) ob_get_clean());
    }

    /**
     * Print CSS op dit moment, via de enqueue-API in plaats van een rauwe <style>-tag
     * (vereiste van de WordPress.org-review). Een lege handle + wp_add_inline_style, en
     * wp_print_styles() drukt hem direct af — ook in wp_footer, na het printen van de
     * gewone stijlen. Het id wordt "{$handle}-inline-css".
     */
    public static function print_inline_style(string $handle, string $css): void {
        wp_register_style($handle, false, [], KLANTLY_VERSION);
        wp_add_inline_style($handle, $css);
        wp_print_styles($handle);
    }

    private function register_shortcodes(): void {
        add_shortcode('klantly_appointment', ['Klantly_Appointment', 'shortcode']);
        add_shortcode('klantly_service', ['Klantly_Service', 'shortcode']);
        add_shortcode('klantly_newsletter', ['Klantly_Newsletter', 'shortcode']);
        add_shortcode('klantly_configurator', ['Klantly_Configurator', 'shortcode']);
        add_shortcode('klantly_configurator_button', ['Klantly_Configurator', 'shortcode_button']);
        add_shortcode('klantly_chat', [$this, 'shortcode_chat']);
    }

    public function shortcode_chat(array $atts): string {
        $atts = shortcode_atts(['show' => 'true'], $atts);
        // Marks the current page for chat injection when global is off
        if (filter_var($atts['show'], FILTER_VALIDATE_BOOLEAN)) {
            Klantly_Chat_Widget::force_show_on_page();
        }
        return '';
    }

    private function register_blocks(): void {
        add_action('init', [$this, 'register_gutenberg_blocks']);
    }

    public function register_gutenberg_blocks(): void {
        if (!function_exists('register_block_type')) {
            return;
        }

        // Register shared editor script for all blocks
        wp_register_script(
            'klantly-blocks',
            KLANTLY_PLUGIN_URL . 'assets/js/blocks.build.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components'],
            KLANTLY_VERSION,
            false
        );
        $forms_json   = get_option('klantly_configurator_forms',    '[]');
        $catalogs_json= get_option('klantly_configurator_catalogs', '[]');
        $widget_json  = get_option('klantly_configurator_widget',   '{}');
        $appt_cfg     = get_option('klantly_appt_config',           '{}');
        $appt_ref     = get_option('klantly_appt_reference',        '');
        $svc_cfg      = get_option('klantly_service_config',        '{}');
        $svc_ref      = get_option('klantly_service_reference',     '');

        wp_localize_script('klantly-blocks', 'klantlyBlocks', [
            'logoUrl'  => KLANTLY_PLUGIN_URL . 'assets/images/klantly-mark.png',
            'forms'    => json_decode($forms_json,    true) ?: [],
            'catalogs' => json_decode($catalogs_json, true) ?: [],
            'widget'   => json_decode($widget_json,   true) ?: null,
            'appt'     => [
                'reference'   => $appt_ref,
                'config'      => json_decode($appt_cfg, true) ?: (object)[],
                'defaultLang' => get_option('klantly_appointment_default_lang', 'auto'),
            ],
            'service'  => [
                'reference'   => $svc_ref,
                'config'      => json_decode($svc_cfg, true) ?: (object)[],
                'defaultLang' => get_option('klantly_service_default_lang', 'auto'),
            ],
            'newsletter' => [
                'reference'   => get_option('klantly_newsletter_reference', ''),
                'enabled'     => (bool) get_option('klantly_newsletter_enabled', 0),
                'defaultLang' => get_option('klantly_newsletter_default_lang', 'auto'),
            ],
            'i18n'     => $this->block_strings(),
        ]);

        register_block_type('klantly/chat-widget', [
            'editor_script'   => 'klantly-blocks',
            'render_callback' => [$this, 'render_chat_block'],
            'attributes'      => [
                'show_on_this_page' => ['type' => 'boolean', 'default' => true],
            ],
        ]);

        register_block_type('klantly/appointment-widget', [
            'editor_script'   => 'klantly-blocks',
            'render_callback' => ['Klantly_Appointment', 'render_block'],
            'supports'        => self::EMBED_BLOCK_SUPPORTS,
            'attributes'      => [
                // Inline only — language and the floating button are plugin-wide settings.
                'max_width' => ['type' => 'string', 'default' => '100%'],
            ],
        ]);

        register_block_type('klantly/service-widget', [
            'editor_script'   => 'klantly-blocks',
            'render_callback' => ['Klantly_Service', 'render_block'],
            'attributes'      => [
                // Inline only — language and the floating button are plugin-wide settings.
                'max_width' => ['type' => 'string', 'default' => ''],
                'align'     => ['type' => 'string', 'default' => ''],
            ],
        ]);

        register_block_type('klantly/newsletter-signup', [
            'editor_script'   => 'klantly-blocks',
            'render_callback' => ['Klantly_Newsletter', 'render_block'],
            'attributes'      => [
                // Inline only — design, texts and on/off are managed in Klantly.
                'max_width' => ['type' => 'string', 'default' => ''],
                'align'     => ['type' => 'string', 'default' => ''],
            ],
        ]);

        register_block_type('klantly/configurator-form', [
            'editor_script'   => 'klantly-blocks',
            'render_callback' => ['Klantly_Configurator', 'render_block'],
            'supports'        => self::EMBED_BLOCK_SUPPORTS,
            'attributes'      => [
                // Matches what the editor script actually saves.
                'embed_value'  => ['type' => 'string', 'default' => ''],
                'language'     => ['type' => 'string', 'default' => ''],
                'show_menu'    => ['type' => 'boolean', 'default' => false],
                'show_footer'  => ['type' => 'boolean', 'default' => false],
                'show_reviews' => ['type' => 'boolean', 'default' => false],
            ],
        ]);

        register_block_type('klantly/configurator-button', [
            'editor_script'   => 'klantly-blocks',
            'render_callback' => ['Klantly_Configurator', 'render_button_block'],
            'attributes'      => [
                'embed_value' => ['type' => 'string', 'default' => ''],
                'text'        => ['type' => 'string', 'default' => ''],
                'color'       => ['type' => 'string', 'default' => '#2563eb'],
                'language'    => ['type' => 'string', 'default' => ''],
            ],
        ]);
    }

    /**
     * Translatable strings for the block editor UI, passed alongside the data
     * so they live in the same .po files as the PHP strings.
     */
    private function block_strings(): array {
        return [
            'chatTitle'        => __('Chat widget', 'klantly'),
            'chatToggle'       => __('Show chat on this page', 'klantly'),
            'chatDesc'         => __('The chat button appears in the bottom corner via automatic injection.', 'klantly'),
            'apptTitle'        => __('Appointment booking', 'klantly'),
            'apptSettings'     => __('Settings', 'klantly'),
            'apptMaxWidth'     => __('Maximum width', 'klantly'),
            /* translators: %s: language code or "auto" */
            'apptNote'         => __('Places the booking form here. The floating button is managed in the plugin settings. Language setting: %s.', 'klantly'),
            'svcTitle'         => __('Service requests', 'klantly'),
            'svcSettings'      => __('Settings', 'klantly'),
            'svcMaxWidth'      => __('Maximum width', 'klantly'),
            'svcAlign'         => __('Alignment', 'klantly'),
            'svcAlignCenter'   => __('Centered', 'klantly'),
            'svcAlignLeft'     => __('Left', 'klantly'),
            /* translators: %s: language code or "auto" */
            'svcNote'          => __('Places the service-request form here. The floating button is managed in Klantly. Language setting: %s.', 'klantly'),
            'nlTitle'          => __('Newsletter signup', 'klantly'),
            'nlSettings'       => __('Settings', 'klantly'),
            'nlMaxWidth'       => __('Maximum width', 'klantly'),
            'nlAlign'          => __('Alignment', 'klantly'),
            'nlAlignCenter'    => __('Centered', 'klantly'),
            'nlAlignLeft'      => __('Left', 'klantly'),
            /* translators: %s: language code or "auto" */
            'nlNote'           => __('Places the newsletter signup form here. Design and texts are managed in Klantly. Language setting: %s.', 'klantly'),
            'nlOff'            => __('The form is switched off in Klantly, so visitors see nothing here.', 'klantly'),
            'cfgTitle'         => __('Configurator', 'klantly'),
            'cfgChoose'        => __('Choose an element', 'klantly'),
            'cfgChooseOption'  => __('— Choose an element —', 'klantly'),
            'cfgEmpty'         => __('No elements found. Refresh the connection.', 'klantly'),
            'cfgHeightNote'    => __('The height is determined automatically by the configurator.', 'klantly'),
            'cfgShowReviews'   => __('Show customer reviews', 'klantly'),
            'cfgShowMenu'      => __('Show company menu', 'klantly'),
            'cfgShowFooter'    => __('Show company footer', 'klantly'),
            'cfgPickInPanel'   => __('Choose an element in the settings panel →', 'klantly'),
            'cfgShortcode'     => __('Shortcode:', 'klantly'),
            'formPrefix'       => __('Form:', 'klantly'),
            'catalogPrefix'    => __('Catalog:', 'klantly'),
            'btnTitle'         => __('Configurator button', 'klantly'),
            'btnText'          => __('Button text', 'klantly'),
            'btnTextDefault'   => __('Configure and get a quote', 'klantly'),
            'btnColor'         => __('Button color', 'klantly'),
            'btnDesc'          => __('A button that opens the chosen form full-screen when clicked.', 'klantly'),
        ];
    }

    public function render_chat_block(array $attributes): string {
        if (!empty($attributes['show_on_this_page'])) {
            Klantly_Chat_Widget::force_show_on_page();
        }
        return '';
    }

    private function maybe_load_elementor(): void {
        add_action('elementor/widgets/register', function ($widgets_manager) {
            require_once KLANTLY_PLUGIN_DIR . 'elementor/class-klantly-elementor-loader.php';
            Klantly_Elementor_Loader::register($widgets_manager);
        });

        add_action('elementor/elements/categories_registered', function ($elements_manager) {
            $elements_manager->add_category('klantly', [
                'title' => 'Klantly',
                'icon'  => 'eicon-plug',
            ]);
        });
    }

    private function maybe_load_wpbakery(): void {
        // vc_before_init fires only when WPBakery (Visual Composer) is active.
        add_action('vc_before_init', function () {
            require_once KLANTLY_PLUGIN_DIR . 'wpbakery/class-klantly-wpbakery.php';
            Klantly_WPBakery::register();
        });
    }

    /**
     * Breakdance. De loader hangt zichzelf op `breakdance_loaded` (die alleen
     * met Breakdance actief afgaat) en op `template_redirect` voor de
     * pagina-detectie; de elementklassen zelf worden uitsluitend door
     * Breakdance geladen, dus zonder Breakdance gebeurt hier niets.
     */
    private function maybe_load_breakdance(): void {
        require_once KLANTLY_PLUGIN_DIR . 'breakdance/class-klantly-breakdance.php';
        Klantly_Breakdance::init();
    }

    private function register_rest_routes(): void {
        add_action('rest_api_init', function () {
            // Proxy endpoint for Gutenberg block editor to fetch configurator forms
            register_rest_route('klantly/v1', '/forms', [
                'methods'             => 'GET',
                'callback'            => ['Klantly_Configurator', 'rest_get_forms'],
                'permission_callback' => function () {
                    return current_user_can('edit_posts');
                },
            ]);
        });
    }

    public static function activate(): void {
        // The sync cron is (re)scheduled from Klantly_Sync::ensure_scheduled()
        // on the next admin request, so nothing to do here.
    }

    public static function deactivate(): void {
        delete_transient('klantly_connection');
        delete_transient('klantly_stats_cache');
        delete_transient('klantly_forms_cache');
        delete_transient('klantly_update_info');
        wp_clear_scheduled_hook('klantly_sync_connection');
    }
}
