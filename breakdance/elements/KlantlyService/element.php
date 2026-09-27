<?php
/**
 * Breakdance element: Klantly serviceverzoeken (inline serviceformulier).
 *
 * @package Klantly
 */

namespace KlantlyBreakdance;

use function Breakdance\Elements\c;

defined('ABSPATH') || exit;

require_once __DIR__ . '/../../element-base.php';

class KlantlyService extends KlantlyElementBase {

    /**
     * Bewust 'FormIcon': de iconenset van Breakdance is niet gedocumenteerd, en
     * dit is een naam waarvan we ZEKER weten dat hij bestaat (KlantlyConfigurator
     * gebruikt hem al). Een onbekende naam geeft een leeg vakje in de
     * elementenbrowser.
     */
    static function uiIcon() {
        return 'FormIcon';
    }

    static function name() {
        return __('Klantly service requests', 'klantly');
    }

    static function className() {
        return 'klantly-bd-service';
    }

    static function template() {
        return file_get_contents(__DIR__ . '/html.twig');
    }

    static function contentControls() {
        return [c(
            'settings',
            __('Settings', 'klantly'),
            [
                c(
                    'max_width',
                    __('Maximum width', 'klantly'),
                    [],
                    ['type' => 'text', 'layout' => 'inline', 'placeholder' => '640px'],
                    false,
                    false,
                    []
                ),
                c(
                    'align',
                    __('Alignment', 'klantly'),
                    [],
                    [
                        'type' => 'dropdown',
                        'layout' => 'inline',
                        'items' => [
                            ['value' => '',     'text' => __('Centered', 'klantly')],
                            ['value' => 'left', 'text' => __('Left', 'klantly')],
                        ],
                    ],
                    false,
                    false,
                    []
                ),
                c(
                    'note',
                    '',
                    [],
                    [
                        'type' => 'alert_box',
                        'layout' => 'vertical',
                        'alertBoxOptions' => [
                            'type' => 'info',
                            'text' => __('The floating button is managed in Klantly; the language is a setting of the Klantly plugin.', 'klantly'),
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
