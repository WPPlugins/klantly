<?php
/**
 * Breakdance element: Klantly configurator-knop (opent het formulier schermvullend).
 *
 * @package Klantly
 */

namespace KlantlyBreakdance;

use function Breakdance\Elements\c;

defined('ABSPATH') || exit;

require_once __DIR__ . '/../../element-base.php';

class KlantlyConfiguratorButton extends KlantlyElementBase {

    static function uiIcon() {
        return 'ButtonIcon';
    }

    static function name() {
        return __('Klantly configurator button', 'klantly');
    }

    static function className() {
        return 'klantly-bd-configurator-button';
    }

    static function template() {
        return file_get_contents(__DIR__ . '/html.twig');
    }

    /**
     * Vult de knoptekst bij het toevoegen alvast in de taal van de beheerder.
     * Twig kan `__()` niet aanroepen, dus zonder dit zou de standaardtekst in
     * de template altijd Engels zijn.
     */
    static function defaultProperties() {
        return [
            'content' => [
                'element' => [
                    'text' => __('Configure and get a quote', 'klantly'),
                ],
            ],
        ];
    }

    static function contentControls() {
        return [c(
            'element',
            __('Button', 'klantly'),
            [
                c(
                    'item',
                    __('Choose a form or catalog', 'klantly'),
                    [],
                    [
                        'type' => 'dropdown',
                        'layout' => 'vertical',
                        'items' => self::element_items(),
                        'placeholder' => __('— Choose an element —', 'klantly'),
                    ],
                    false,
                    false,
                    []
                ),
                c(
                    'text',
                    __('Button text', 'klantly'),
                    [],
                    [
                        'type' => 'text',
                        'layout' => 'vertical',
                        'placeholder' => __('Configure and get a quote', 'klantly'),
                    ],
                    false,
                    false,
                    []
                ),
                c(
                    'language',
                    __('Language', 'klantly'),
                    [],
                    [
                        'type' => 'dropdown',
                        'layout' => 'inline',
                        'items' => [
                            ['value' => '',   'text' => __('Automatic (language of the page)', 'klantly')],
                            ['value' => 'nl', 'text' => 'Nederlands'],
                            ['value' => 'en', 'text' => 'English'],
                            ['value' => 'de', 'text' => 'Deutsch'],
                            ['value' => 'fr', 'text' => 'Français'],
                        ],
                    ],
                    false,
                    false,
                    []
                ),
            ],
            ['type' => 'section', 'layout' => 'vertical'],
            false,
            false,
            []
        )];
    }
}
