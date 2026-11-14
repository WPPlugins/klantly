<?php
/**
 * Renders Klantly configurator embeds.
 *
 * Embed structure (from the quotation app):
 *
 * Script (output once in wp_footer when a form/catalog is on the page):
 *   <script src="{configurator_url}/embed-runtime.js"
 *           data-host="{configurator_url}"
 *           data-widget-reference="{reference}" defer></script>
 *
 * Form embed:    <div data-form-id="FORM_ID"></div>
 * Catalog embed: <div data-form-catalog="CATALOG_ID"></div>
 *
 * Optional chrome attributes read by embed-runtime.js:
 *   data-language, data-show-menu, data-show-footer, data-show-reviews
 *
 * CTA button: renders a styled button plus a hidden full-screen overlay that
 * contains a regular inline embed. The embed mounts on page load (hidden), so
 * opening is instant; the overlay JS/CSS is printed once per page.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Configurator {

    /** Set to true as soon as any form/catalog shortcode/block renders on this page. */
    private static bool $needs_runtime = false;

    /**
     * De pagina bevat waarschijnlijk een configurator (shortcode, blok of Elementor-widget in de
     * opgeslagen inhoud). ALLEEN voor de preconnect in de <head>: of de runtime echt laadt,
     * beslist nog steeds de render ($needs_runtime). Een gemiste of onterechte hint kost hooguit
     * één ongebruikte verbinding.
     */
    private static bool $expects_runtime = false;

    /** Set to true when a CTA button is on the page (prints overlay JS/CSS once). */
    private static bool $needs_button_assets = false;

    /** Extra attributen voor de runtime-tag, gezet bij het enqueuen. */
    private static array $runtime_attributes = [];

    /** Of de embed-runtime op deze pagina is ge-enqueued. */
    private static bool $runtime_enqueued = false;

    /** Script-handle van de runtime; ook de sleutel waarop optimalisatieplugins hem herkennen. */
    private const HANDLE = 'klantly-embed-runtime';

    /** Laatste pluginversie waarvoor de caches na een update zijn geleegd. */
    private const FLUSHED_FOR_OPTION = 'klantly_caches_flushed_for';

    public function __construct() {
        // Enqueuen op prioriteit 1 (vóór wp_print_footer_scripts op 20); de
        // shortcode-/blokvlaggen zijn dan al gezet. Echte handle in plaats van
        // een rauwe tag, zodat performance-plugins hem kunnen beheren.
        add_action('template_redirect', [__CLASS__, 'detect_page_embeds']);
        add_action('wp_head', [__CLASS__, 'print_preconnect'], 1);
        add_action('wp_footer', [__CLASS__, 'maybe_enqueue_runtime'], 1);
        add_action('wp_footer', [__CLASS__, 'print_runtime_config'], 2);
        add_action('wp_footer', [__CLASS__, 'maybe_inject_button_assets'], 6);
        add_filter('script_loader_tag', [__CLASS__, 'filter_script_tag'], 10, 2);
        add_action('init', [__CLASS__, 'maybe_flush_after_update']);

        self::exclude_runtime_from_optimizers();
    }

    // ── Runtime injection ─────────────────────────────────────────────

    public static function maybe_enqueue_runtime(): void {
        if (is_admin()) return;

        $target = self::runtime_target(self::$needs_runtime);
        if (!$target) return;

        self::$runtime_attributes = array_filter([
            'data-host'             => $target['host'],
            'data-widget-reference' => $target['ref'],
        ]);
        self::$runtime_enqueued = true;

        wp_enqueue_script(self::HANDLE, $target['script_url'], [], KLANTLY_VERSION, true);
    }

    /**
     * Waar de runtime vandaan komt, of null als hij op deze pagina niet laadt. Eén beslissing voor
     * de preconnect in de <head> en de script-tag in de footer.
     *
     * @param bool $embed_on_page Er staat een formulier of catalogus op deze pagina.
     * @return array{script_url: string, host: string, ref: string}|null
     */
    private static function runtime_target(bool $embed_on_page): ?array {
        $widget = self::get_widget();
        if (!$widget) return null;

        // Load the embed runtime when:
        //   a) the widget (side button) is enabled in Klantly — must appear on every page, OR
        //   b) an inline form/catalog embed is present on this specific page.
        if (empty($widget['enabled']) && !$embed_on_page) return null;

        // Host en URL zijn bij OPSLAG al aan de Klantly-host gepind
        // (Klantly_Connection::allowed_remote_url); een lege host betekent een
        // afgekeurde waarde en dan hoort er ook geen runtime te laden.
        $script_url = rtrim((string) ($widget['embed_script_url'] ?? ''), '/');
        $host       = rtrim((string) ($widget['embed_host'] ?? ''), '/');

        // Zonder referentie laadt de runtime inline formulieren op hun formulier-id; alleen de
        // zwevende knop en catalogi hebben hem nodig. Dus niet meer weigeren op een lege ref.
        if (!$script_url || !$host) return null;

        return [
            'script_url' => $script_url,
            'host'       => $host,
            'ref'        => (string) ($widget['widget_external_reference'] ?? ''),
        ];
    }

    /**
     * Open the connections to the configurator host while the page is still loading.
     *
     * The runtime tag sits in the footer and is deferred, so without a hint the browser only
     * starts DNS + TLS towards the configurator once it gets there. Two hints, because the
     * browser keeps two separate connections to that host:
     *   - without `crossorigin`: the runtime script itself (a classic script tag);
     *   - with `crossorigin`:    everything the runtime fetches next (form data, the loader and
     *                            its chunks all go out without credentials).
     * Printed only on pages where the runtime will (most likely) load.
     */
    public static function print_preconnect(): void {
        if (is_admin()) return;

        $target = self::runtime_target(self::$needs_runtime || self::$expects_runtime);
        if (!$target) return;

        $script_origin = self::origin_of($target['script_url']);
        $host_origin   = self::origin_of($target['host']);

        if ($script_origin) {
            printf('<link rel="preconnect" href="%s">' . "\n", esc_url($script_origin));
        }
        if ($host_origin) {
            printf('<link rel="preconnect" href="%s" crossorigin>' . "\n", esc_url($host_origin));
        }
    }

    /** `https://host[:port]` of a URL, or '' when it is not an absolute http(s) URL. */
    private static function origin_of(string $url): string {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * De runtime leest host + referentie uit data-attributen op de eigen tag.
     *
     * Plus een reeks "niet optimaliseren"-markeringen. Een optimalisatieplugin die dit script
     * samenvoegt, verplaatst of uitstelt, haalt de data-attributen weg of laat de runtime pas na
     * een klik draaien: de configurator bleef dan leeg. Betrapt op intragarden.nl, waar
     * Hummingbird embed-runtime.js in een eigen lokale bundel had gezet.
     *   data-no-optimize / data-no-minify / data-no-defer  LiteSpeed Cache
     *   data-noptimize                                     Autoptimize
     *   nowprocket                                         WP Rocket (Delay JS)
     *   data-cfasync="false"                               Cloudflare Rocket Loader
     *   data-pagespeed-no-defer                            mod_pagespeed
     */
    public static function filter_script_tag(string $tag, string $handle): string {
        if ($handle !== self::HANDLE || !self::$runtime_attributes) {
            return $tag;
        }

        $attrs = ' defer data-no-optimize="1" data-no-minify="1" data-no-defer="1" data-noptimize="1"'
            . ' data-cfasync="false" data-pagespeed-no-defer nowprocket';
        foreach (self::$runtime_attributes as $name => $value) {
            $attrs .= sprintf(' %s="%s"', $name, esc_attr($value));
        }

        return str_replace(' src=', $attrs . ' src=', $tag);
    }

    /**
     * Dezelfde host + referentie óók als JSON in de pagina. Een optimalisatieplugin laat een
     * <script type="application/json"> met rust (het is geen JavaScript), dus de runtime vindt zijn
     * configuratie hier nog als zijn eigen tag is samengevoegd of herschreven.
     */
    public static function print_runtime_config(): void {
        if (!self::$runtime_enqueued || !self::$runtime_attributes) {
            return;
        }

        $config = array_filter([
            'host'      => self::$runtime_attributes['data-host'] ?? '',
            'reference' => self::$runtime_attributes['data-widget-reference'] ?? '',
        ]);

        wp_print_inline_script_tag(
            wp_json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
            ['type' => 'application/json', 'id' => 'klantly-embed-config']
        );
    }

    /**
     * Sluit de runtime uit bij de optimalisatieplugins die daar een filter voor hebben. De namen
     * zijn nagelopen in de broncode van die plugins (sep 2026); WP Rocket is commercieel en volgt
     * zijn gedocumenteerde filters. Een filter van een plugin die niet actief is, doet niets.
     */
    private static function exclude_runtime_from_optimizers(): void {
        $is_runtime = static function ($handle): bool {
            return $handle === self::HANDLE;
        };

        // Hummingbird: niet samenvoegen, niet minificeren.
        add_filter('wphb_dont_combine_handles', static function ($dont, $handle = '') use ($is_runtime) {
            return $is_runtime($handle) ? true : $dont;
        }, 10, 2);
        add_filter('wphb_combine_resource', static function ($combine, $handle = '') use ($is_runtime) {
            return $is_runtime($handle) ? false : $combine;
        }, 10, 2);
        add_filter('wphb_minify_resource', static function ($minify, $handle = '') use ($is_runtime) {
            return $is_runtime($handle) ? false : $minify;
        }, 10, 2);

        // LiteSpeed Cache (combineren/minificeren, uitstellen, gastmodus): lijsten van URL-delen.
        $append_to_list = static function ($list) {
            if (is_string($list)) {
                $list = preg_split('/[\r\n,]+/', $list) ?: [];
            }
            $list   = is_array($list) ? $list : [];
            $list[] = 'embed-runtime.js';
            return $list;
        };
        add_filter('litespeed_optimize_js_excludes', $append_to_list);
        add_filter('litespeed_optm_js_defer_exc', $append_to_list);
        add_filter('litespeed_optm_gm_js_exc', $append_to_list);

        // WP Rocket: minificeren/combineren, Delay JS en defer.
        add_filter('rocket_exclude_js', $append_to_list);
        add_filter('rocket_delay_js_exclusions', $append_to_list);
        add_filter('rocket_exclude_defer_js', $append_to_list);

        // Autoptimize: komma-gescheiden tekst.
        add_filter('autoptimize_filter_js_exclude', static function ($exclude) {
            $exclude = trim((string) $exclude);
            return ($exclude === '' ? '' : $exclude . ', ') . 'embed-runtime.js';
        });
    }

    /**
     * Na een plugin-update één keer de caches legen. Een optimalisatieplugin die de runtime al in
     * een eigen bundel had gezet, houdt die bundel anders gewoon aan — de uitsluitingen hierboven
     * gelden pas voor een NIEUWE bundel.
     */
    public static function maybe_flush_after_update(): void {
        if (get_option(self::FLUSHED_FOR_OPTION) === KLANTLY_VERSION || !Klantly_Connection::has_credentials()) {
            return;
        }

        // Eerst de markering, dan pas legen: gelijktijdige verzoeken legen zo hooguit één keer extra.
        update_option(self::FLUSHED_FOR_OPTION, KLANTLY_VERSION, true);
        Klantly_Settings::flush_site_cache();
    }

    /**
     * Embed-divs opsporen die NIET via onze shortcode of een van onze blokken
     * op de pagina zijn gezet.
     *
     * Iedereen kan de embed-div ook met de hand plaatsen — een Code Block in
     * Breakdance, het HTML-blok van Gutenberg, een code-module in Divi. Dan
     * draait er geen PHP van ons en zou `embed-runtime.js` dus nooit laden,
     * waardoor er een lege div op de pagina blijft staan. Deze scan draait vóór
     * de render en zet dezelfde markers als de shortcodes.
     *
     * Kosten blijven laag: `post_content` is al geladen, en de post-meta wordt
     * alleen doorlopen wanneer er een page builder actief is die zijn opbouw
     * daar bewaart (Breakdance).
     */
    public static function detect_page_embeds(): void {
        if (is_admin() || !is_singular()) {
            return;
        }

        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return;
        }

        $content   = (string) $post->post_content;
        $haystacks = [$content];

        if (did_action('breakdance_loaded')) {
            foreach (get_post_meta($post->ID) as $values) {
                foreach ((array) $values as $value) {
                    if (is_string($value)) {
                        $haystacks[] = $value;
                    }
                }
            }
        }

        // Shortcode (ook WPBakery), Gutenberg-blok of Elementor-widget in de opgeslagen inhoud: die
        // renderen pas ná de <head>. Alleen een hint voor de preconnect, zie $expects_runtime.
        if (strpos($content, '[klantly_configurator') !== false || strpos($content, 'wp:klantly/configurator-') !== false) {
            self::$expects_runtime = true;
        } elseif (did_action('elementor/loaded')) {
            $elementor_data = get_post_meta($post->ID, '_elementor_data', true);
            if (is_string($elementor_data) && strpos($elementor_data, '"widgetType":"klantly-configurator') !== false) {
                self::$expects_runtime = true;
            }
        }

        foreach ($haystacks as $haystack) {
            if (strpos($haystack, 'data-form-id') !== false || strpos($haystack, 'data-form-catalog') !== false) {
                self::mark_needs_runtime();
            }
            if (strpos($haystack, 'data-appointment-widget') !== false && class_exists('Klantly_Appointment')) {
                Klantly_Appointment::mark_needs_inline();
            }
            if (strpos($haystack, 'data-service-widget') !== false && class_exists('Klantly_Service')) {
                Klantly_Service::mark_needs_inline();
            }
        }

        // Onze eigen Breakdance-elementen staan als element-slug in de opbouw en
        // renderen hun div pas later (Twig), dus die herkent de scan hierboven
        // niet. De Breakdance-kant kijkt mee in DEZELFDE haystacks — één keer
        // post-meta lezen, twee consumenten.
        if (did_action('breakdance_loaded') && class_exists('Klantly_Breakdance')) {
            Klantly_Breakdance::inspect_page_content($haystacks);
        }
    }

    /**
     * Markeer dat deze pagina een configurator-embed bevat. Voor page builders
     * die hun eigen markup renderen (Breakdance rendert via Twig en kan geen
     * PHP aanroepen): de detectie gebeurt daar server-side vóór de render, en
     * de enqueue-logica hieronder blijft één implementatie voor iedereen.
     */
    public static function mark_needs_runtime(bool $with_button_assets = false): void {
        self::$needs_runtime = true;
        if ($with_button_assets) {
            self::$needs_button_assets = true;
        }
    }

    /**
     * Of er op deze pagina Klantly-uitvoer staat (voor de gedeelde footer-CSS).
     */
    public static function has_output(): bool {
        return self::$runtime_enqueued || self::$needs_runtime || self::$needs_button_assets;
    }

    // ── Public render API ─────────────────────────────────────────────

    /**
     * @param bool $from_block Called from the Gutenberg render callback, which is the only
     *                         path that may carry an alignment — see Klantly_Embed.
     */
    public static function render(string $type, array $atts = [], bool $from_block = false): string {
        switch ($type) {
            case 'catalog': return self::render_catalog($atts['catalog_id'] ?? '', $atts, $from_block);
            default:        return self::render_form($atts['form_id'] ?? '', $atts, $from_block);
        }
    }

    /**
     * Chrome/language attributes shared by form and catalog embeds.
     */
    private static function embed_attributes(array $atts): string {
        $out = '';

        $lang = sanitize_text_field((string) ($atts['language'] ?? ''));
        if ($lang !== '' && $lang !== 'auto') {
            $out .= sprintf(' data-language="%s"', esc_attr(substr($lang, 0, 5)));
        }
        foreach (['show_menu' => 'data-show-menu', 'show_footer' => 'data-show-footer', 'show_reviews' => 'data-show-reviews'] as $key => $attr) {
            if (!empty($atts[$key]) && filter_var($atts[$key], FILTER_VALIDATE_BOOLEAN)) {
                $out .= sprintf(' %s="1"', $attr);
            }
        }

        return $out;
    }

    private static function render_form(string $form_id, array $atts = [], bool $from_block = false): string {
        if (empty($form_id)) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly configurator: no form_id given.', 'klantly') . '</p>';
            }
            return '';
        }

        self::$needs_runtime = true;

        return sprintf(
            '<div %s><div data-form-id="%s"%s></div></div>' . "\n",
            Klantly_Embed::wrapper_attributes($from_block),
            esc_attr($form_id),
            self::embed_attributes($atts)
        );
    }

    private static function render_catalog(string $catalog_id, array $atts = [], bool $from_block = false): string {
        if (empty($catalog_id)) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly configurator: no catalog_id given.', 'klantly') . '</p>';
            }
            return '';
        }

        self::$needs_runtime = true;

        return sprintf(
            '<div %s><div data-form-catalog="%s"%s></div></div>' . "\n",
            Klantly_Embed::wrapper_attributes($from_block),
            esc_attr($catalog_id),
            self::embed_attributes($atts)
        );
    }

    // ── CTA button (opens a form/catalog in a full-screen overlay) ────

    public static function render_button(array $atts = []): string {
        $value = (string) ($atts['embed_value'] ?? '');
        if ($value === '' && !empty($atts['form_id'])) {
            $value = 'form:' . $atts['form_id'];
        }

        [$type, $id] = self::parse_embed_value($value);
        if (!$id) {
            if (current_user_can('edit_posts')) {
                return '<p style="color:#e53e3e;">' . esc_html__('Klantly button: choose a form or catalog first.', 'klantly') . '</p>';
            }
            return '';
        }

        self::$needs_runtime       = true;
        self::$needs_button_assets = true;

        $text = sanitize_text_field((string) ($atts['text'] ?? ''));
        if ($text === '') { // expliciete lege check: '0' is een geldige knoptekst
            $text = __('Configure and get a quote', 'klantly');
        }

        // Pagebuilders leveren hexkleuren vaak zonder '#': tolerant prefixen,
        // anders viel een geldige kleur stil terug op de standaard.
        $rawColor = trim((string) ($atts['color'] ?? ''));
        if ($rawColor !== '' && $rawColor[0] !== '#' && preg_match('/^([0-9a-fA-F]{3}){1,2}$/', $rawColor)) {
            $rawColor = '#' . $rawColor;
        }
        $color = sanitize_hex_color($rawColor) ?: '#2563eb';

        $embed_div = $type === 'catalog'
            ? sprintf('<div data-form-catalog="%s"%s></div>', esc_attr($id), self::embed_attributes($atts))
            : sprintf('<div data-form-id="%s"%s></div>', esc_attr($id), self::embed_attributes($atts));

        $overlay_id = 'klantly-cfg-overlay-' . substr(md5($value . wp_rand()), 0, 8);

        return sprintf(
            '<button type="button" class="klantly-cfg-button" data-klantly-open="%1$s" style="background:%2$s;">%3$s</button>' .
            '<div class="klantly-embed klantly-cfg-overlay" id="%1$s" hidden>' .
            '<div class="klantly-cfg-overlay-inner"><button type="button" class="klantly-cfg-close" aria-label="%4$s">&times;</button>%5$s</div>' .
            '</div>' . "\n",
            esc_attr($overlay_id),
            esc_attr($color),
            esc_html($text),
            esc_attr__('Close', 'klantly'),
            $embed_div
        );
    }

    /**
     * Overlay CSS + open/close JS — printed once, only on pages with a button.
     */
    public static function maybe_inject_button_assets(): void {
        if (is_admin() || !self::$needs_button_assets) {
            return;
        }
        ob_start();
        ?>
        .klantly-cfg-button { display:inline-block; border:0; cursor:pointer; color:#fff; font-weight:600;
            font-size:16px; line-height:1.2; padding:14px 28px; border-radius:10px;
            transition:filter .15s ease, transform .1s ease; }
        .klantly-cfg-button:hover { filter:brightness(1.08); }
        .klantly-cfg-button:active { transform:scale(.98); }
        .klantly-cfg-overlay { position:fixed; inset:0; z-index:2147483641; background:#fff; overflow-y:auto;
            -webkit-overflow-scrolling:touch; }
        .klantly-cfg-overlay-inner { position:relative; max-width:1200px; margin:0 auto; padding:52px 16px 32px; }
        .klantly-cfg-close { position:fixed; top:10px; right:14px; z-index:2147483642; border:0; cursor:pointer;
            width:38px; height:38px; border-radius:50%; background:#f1f5f9; color:#0f172a; font-size:24px;
            line-height:1; display:flex; align-items:center; justify-content:center; }
        .klantly-cfg-close:hover { background:#e2e8f0; }
        <?php
        Klantly_Plugin::print_inline_style('klantly-cfg-button-css', (string) ob_get_clean());
        $js = '
        (function(){
            var openOverlay = null;
            var prevBodyOverflow = "";

            /* Zwevende widgets van Klantly op dezelfde pagina. Spiegel van SITE_WIDGETS in
               de configurator (quotation-app resources/js/lib/siteWidgetStacking.ts). */
            var SITE_WIDGETS = ".nw-widget-root, .nw-appointment-wrapper, .nw-appointment-btn, #nw-appointment-widget";

            /*
             * Het publieke contract van de configurator-overlay, zodat de chat- en
             * afspraakwidget zich verbergen zolang deze overlay open staat:
             *
             *  1. de VLAG eerst. De chatlader is interaction-first, dus juist de klik die deze
             *     overlay opent laadt hem vaak net; die widget leest bij het starten de vlag en
             *     mist het signaal dat al voorbij is.
             *  2. de z-index verlagen als vangnet voor een oudere widgetbundel die het contract
             *     nog niet kent — zelfde waarden als lowerSiteWidgets()/restoreSiteWidgets().
             *     Bij het sluiten de bekende waarden terugzetten en niet removeProperty(): React
             *     schrijft zijn inline z-index niet opnieuw en de widget blijft dan zonder.
             *  3. het signaal voor wie al luistert.
             */
            function announceOverlay(open) {
                window.__NW_CONFIGURATOR_OVERLAY_OPEN = open;

                if (open) {
                    document.querySelectorAll(SITE_WIDGETS).forEach(function (el) {
                        el.style.setProperty("z-index", "2147483600", "important");
                    });
                } else {
                    document.querySelectorAll(".nw-widget-root").forEach(function (el) {
                        el.style.zIndex = "2147483647";
                    });
                    document.querySelectorAll(".nw-appointment-wrapper").forEach(function (el) {
                        el.style.zIndex = "2147483646";
                    });
                }

                window.dispatchEvent(new CustomEvent("nw-configurator-popup", { detail: { open: open } }));
            }

            function setOpen(overlay, open) {
                if (open) {
                    prevBodyOverflow = document.body.style.overflow;
                    document.body.style.overflow = "hidden";
                    overlay.hidden = false;
                    openOverlay = overlay;
                } else {
                    overlay.hidden = true;
                    document.body.style.overflow = prevBodyOverflow;
                    openOverlay = null;
                }
                announceOverlay(open);
            }

            document.addEventListener("click", function (e) {
                var btn = e.target.closest ? e.target.closest("[data-klantly-open]") : null;
                if (btn) {
                    var overlay = document.getElementById(btn.getAttribute("data-klantly-open"));
                    if (overlay) setOpen(overlay, true);
                    return;
                }
                var close = e.target.closest ? e.target.closest(".klantly-cfg-close") : null;
                if (close && openOverlay) setOpen(openOverlay, false);
            });

            document.addEventListener("keydown", function (e) {
                if (e.key === "Escape" && openOverlay) setOpen(openOverlay, false);
            });
        })();';

        wp_print_inline_script_tag($js, ['id' => 'klantly-cfg-button-js']);
    }

    // ── Shortcode handlers ────────────────────────────────────────────

    public static function shortcode(array $atts): string {
        $atts = shortcode_atts([
            'type'         => 'form',
            'form_id'      => '',
            'catalog_id'   => '',
            // Combined selector used by WPBakery: "form:{id}" or "catalog:{id}".
            'element'      => '',
            'language'     => '',
            'show_menu'    => '',
            'show_footer'  => '',
            'show_reviews' => '',
        ], $atts, 'klantly_configurator');

        // Resolve the combined "element" value into type + id.
        if (!empty($atts['element'])) {
            [$type, $id] = self::parse_embed_value($atts['element']);
            if ($id) {
                $atts['type'] = $type;
                $atts[$type === 'catalog' ? 'catalog_id' : 'form_id'] = $id;
            }
        }

        return self::render($atts['type'], $atts);
    }

    public static function shortcode_button(array $atts): string {
        $atts = shortcode_atts([
            'element'  => '',
            'form_id'  => '',
            'text'     => '',
            'color'    => '',
            'language' => '',
        ], $atts, 'klantly_configurator_button');

        if (!empty($atts['element'])) {
            $atts['embed_value'] = $atts['element'];
        }

        return self::render_button($atts);
    }

    /**
     * Parse "form:{id}" / "catalog:{id}" into [type, id].
     */
    public static function parse_embed_value(string $value): array {
        if (strpos($value, 'form:') === 0) {
            return ['form', substr($value, 5)];
        }
        if (strpos($value, 'catalog:') === 0) {
            return ['catalog', substr($value, 8)];
        }
        return ['form', ''];
    }

    /**
     * DE canonieke lijst van kiesbare elementen (formulieren + catalogi), als
     * platte items. Elke editor-integratie (Gutenberg, Elementor, WPBakery)
     * bouwt zijn keuzelijst hieruit — er bestond drie keer een eigen kopie met
     * een eigen naam-fallbackketen, en die dreven meteen uit elkaar.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function element_items(): array {
        $forms    = json_decode(get_option('klantly_configurator_forms',    '[]'), true) ?: [];
        $catalogs = json_decode(get_option('klantly_configurator_catalogs', '[]'), true) ?: [];

        $items = [];
        foreach ($forms as $f) {
            if (!empty($f['id'])) {
                $items[] = [
                    'value' => 'form:' . $f['id'],
                    /* translators: %s: form name */
                    'label' => sprintf(__('Form: %s', 'klantly'), $f['name'] ?? $f['title'] ?? $f['id']),
                ];
            }
        }
        foreach ($catalogs as $c) {
            if (!empty($c['id'])) {
                $items[] = [
                    'value' => 'catalog:' . $c['id'],
                    /* translators: %s: catalog name */
                    'label' => sprintf(__('Catalog: %s', 'klantly'), $c['name'] ?? $c['title'] ?? $c['id']),
                ];
            }
        }

        return $items;
    }

    /**
     * WPBakery-oriëntatie: [label => value], met de kies-placeholder voorop.
     */
    public static function element_options(): array {
        $options = [__('— Choose an element —', 'klantly') => ''];
        foreach (self::element_items() as $item) {
            $options[$item['label']] = $item['value'];
        }
        return $options;
    }

    /**
     * Elementor-oriëntatie: [value => label], met de kies-placeholder voorop.
     */
    public static function element_choices(): array {
        $options = ['' => __('— Choose an element —', 'klantly')];
        foreach (self::element_items() as $item) {
            $options[$item['value']] = $item['label'];
        }
        return $options;
    }

    /**
     * Label van één elementwaarde, voor editor-previews.
     */
    public static function element_label(string $value): string {
        foreach (self::element_items() as $item) {
            if ($item['value'] === $value) {
                return $item['label'];
            }
        }
        return $value;
    }

    // ── Gutenberg block render ────────────────────────────────────────

    public static function render_block(array $attributes): string {
        [$type, $id] = self::parse_embed_value((string) ($attributes['embed_value'] ?? ''));
        if (!$id) {
            return '';
        }

        $attributes[$type === 'catalog' ? 'catalog_id' : 'form_id'] = $id;
        return self::render($type, $attributes, true);
    }

    public static function render_button_block(array $attributes): string {
        return self::render_button($attributes);
    }

    // ── REST endpoint for block editor ───────────────────────────────

    public static function rest_get_forms(): WP_REST_Response {
        $forms = json_decode(get_option('klantly_configurator_forms', '[]'), true) ?: [];
        return new WP_REST_Response($forms, 200);
    }

    // ── Helper ───────────────────────────────────────────────────────

    private static function get_widget(): ?array {
        // Live transient eerst, de permanente optie-spiegel als vangnet — maar per VELD: een
        // transient met een lege runtime-URL (bijvoorbeeld uit de tijd dat 1.2.0 de
        // configurator-host weigerde) won vroeger in zijn geheel, en dan laadde de runtime
        // nergens, ook al stond de optie goed.
        $live   = Klantly_Connection::get_value('configurator', 'widget_settings');
        $stored = json_decode(get_option('klantly_configurator_widget', '{}'), true);

        $live   = is_array($live) ? $live : [];
        $stored = is_array($stored) ? $stored : [];

        $w = array_merge($stored, array_filter($live, static function ($value) {
            return $value !== '' && $value !== null;
        }));

        if (empty($w['embed_script_url']) && !empty($w['embed_host'])) {
            $w['embed_script_url'] = rtrim((string) $w['embed_host'], '/') . '/embed-runtime.js';
        }

        return !empty($w['embed_script_url']) ? $w : null;
    }
}
