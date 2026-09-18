<?php
/**
 * Breakdance element: Klantly configurator (formulier of catalogus).
 *
 * @package Klantly
 */

namespace KlantlyBreakdance;

use function Breakdance\Elements\c;

defined('ABSPATH') || exit;

require_once __DIR__ . '/../../element-base.php';

class KlantlyConfigurator extends KlantlyElementBase {

    static function uiIcon() {
        return 'FormIcon';
    }

    static function name() {
        return __('Klantly configurator', 'klantly');
    }

    static function className() {
        return 'klantly-bd-configurator';
    }

    static function template() {
        return file_get_contents(__DIR__ . '/html.twig');
    }

    static function contentControls() {
        return [c(
            'element',
            __('Element', 'klantly'),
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
                    'show_reviews',
                    __('Show customer reviews', 'klantly'),
                    [],
                    ['type' => 'toggle', 'layout' => 'inline'],
                    false,
                    false,
                    []
                ),
                c(
                    'show_menu',
                    __('Show company menu', 'klantly'),
                    [],
                    ['type' => 'toggle', 'layout' => 'inline'],
                    false,
                    false,
                    []
                ),
                c(
                    'show_footer',
                    __('Show company footer', 'klantly'),
                    [],
                    ['type' => 'toggle', 'layout' => 'inline'],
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
