<?php
/**
 * Breakdance page builder integration.
 *
 * Breakdance-elementen zijn PHP-klassen met een TWIG-template: de markup wordt
 * door Twig gerenderd, en Twig kan geen PHP aanroepen. Onze widgets hebben
 * echter server-side werk nodig — `embed-runtime.js` respectievelijk
 * `appointment-widget.js`/`service-widget.js` worden alleen ge-enqueued wanneer er
 * een embed op de pagina staat.
 *
 * Daarom is de volgorde omgedraaid: op `template_redirect` (ruim vóór de
 * Breakdance-render) kijken we of de opgevraagde pagina een Klantly-element
 * bevat, en zetten we dezelfde markers die de shortcodes en blokken ook zetten.
 * De enqueue-logica blijft daarmee ÉÉN implementatie voor alle builders.
 *
 * Elementregistratie volgt de officiële boilerplate (soflyy/breakdance-custom-elements):
 * `registerSaveLocation()` op `breakdance_loaded` met prioriteit 9. Alles is
 * gegate op `function_exists`, zodat een wijziging in de Breakdance-API hooguit
 * betekent dat de elementen niet verschijnen — nooit een fatale fout op een
 * klantsite.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Breakdance {

    /** Namespace van onze elementklassen; ook de naald in de pagina-detectie. */
    public const NAMESPACE_PREFIX = 'KlantlyBreakdance';

    public static function init(): void {
        add_action('breakdance_loaded', [__CLASS__, 'register_elements'], 9);
        // De pagina-inspectie zelf hangt aan Klantly_Configurator::detect_page_embeds()
        // (één scan voor alle vormen van insluiten); die roept inspect_page_content() aan.
    }

    /**
     * Meld onze elementenmap aan bij Breakdance.
     */
    public static function register_elements(): void {
        if (!function_exists('\\Breakdance\\ElementStudio\\registerSaveLocation')
            || !function_exists('\\Breakdance\\Util\\getDirectoryPathRelativeToPluginFolder')) {
            return;
        }

        // Een toekomstige Breakdance-versie mag de signatuur van deze functie
        // wijzigen zonder dat dat de site van een klant onderuit haalt: dan
        // verschijnen onze elementen simpelweg niet.
        try {
            \Breakdance\ElementStudio\registerSaveLocation(
                \Breakdance\Util\getDirectoryPathRelativeToPluginFolder(__DIR__) . '/elements',
                self::NAMESPACE_PREFIX,
                'element',
                'Klantly',
                false
            );
        } catch (\Throwable $e) {
            if (get_option('klantly_debug')) {
                error_log('[Klantly] Breakdance-elementen registreren mislukt: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with the klantly_debug option on
            }
        }
    }

    /**
     * Staan onze Breakdance-elementen in de opbouw van deze pagina?
     *
     * Breakdance-elementen renderen via Twig en kunnen dus geen PHP aanroepen,
     * terwijl `embed-runtime.js`, `appointment-widget.js` en `service-widget.js` alleen
     * ge-enqueued worden als er een embed op de pagina staat. Daarom kijken we vóór de
     * render in de opgeslagen opbouw en zetten we dezelfde markers als de
     * shortcodes.
     *
     * De tekst komt van Klantly_Configurator::detect_page_embeds() — dat is de
     * enige plek die post_content en post-meta leest. De sleutelnaam van
     * Breakdance is niet gedocumenteerd en kan wijzigen, dus we zoeken op onze
     * eigen namespace in plaats van op een vaste sleutel; vindt hij niets, dan
     * gedraagt de pagina zich als voorheen.
     *
     * @param array<int, string> $haystacks post_content plus alle meta-waarden
     */
    public static function inspect_page_content(array $haystacks): void {
        $found = [];

        foreach ($haystacks as $value) {
            if (strpos($value, self::NAMESPACE_PREFIX) === false) {
                continue;
            }
            foreach (['KlantlyConfigurator', 'KlantlyConfiguratorButton', 'KlantlyAppointment', 'KlantlyService', 'KlantlyNewsletter'] as $element) {
                if (isset($found[$element])) {
                    continue;
                }
                // De slug staat in JSON en daar is de backslash geescaped, vandaar
                // een of twee. De lookahead is nodig omdat `KlantlyConfigurator`
                // een prefix is van `KlantlyConfiguratorButton`.
                $pattern = '/' . preg_quote(self::NAMESPACE_PREFIX, '/') . '\\\\{1,2}' . $element . '(?![A-Za-z])/';
                if (preg_match($pattern, $value)) {
                    $found[$element] = true;
                }
            }
        }

        if (!$found) {
            return;
        }

        if (isset($found['KlantlyConfigurator']) || isset($found['KlantlyConfiguratorButton'])) {
            Klantly_Configurator::mark_needs_runtime(isset($found['KlantlyConfiguratorButton']));
        }
        if (isset($found['KlantlyAppointment'])) {
            Klantly_Appointment::mark_needs_inline();
        }
        if (isset($found['KlantlyService'])) {
            Klantly_Service::mark_needs_inline();
        }
        if (isset($found['KlantlyNewsletter'])) {
            Klantly_Newsletter::mark_needs_inline();
        }
    }

    /**
     * Keuzelijst-items voor de element-dropdowns, in het formaat dat Breakdance
     * verwacht (`['value' => ..., 'text' => ...]`). Voedt zich uit dezelfde bron
     * als Gutenberg, Elementor en WPBakery.
     *
     * @return array<int, array{value: string, text: string}>
     */
    public static function element_dropdown_items(): array {
        if (!class_exists('Klantly_Configurator')) {
            return [];
        }

        $items = [];
        foreach (Klantly_Configurator::element_items() as $item) {
            $items[] = ['value' => $item['value'], 'text' => $item['label']];
        }

        return $items;
    }
}
