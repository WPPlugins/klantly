<?php
/**
 * Breakdance element: Klantly afsprakenboeking (inline boekingsformulier).
 *
 * @package Klantly
 */

namespace KlantlyBreakdance;

use function Breakdance\Elements\c;

defined('ABSPATH') || exit;

require_once __DIR__ . '/../../element-base.php';

class KlantlyAppointment extends KlantlyElementBase {

    static function uiIcon() {
        return 'CalendarIcon';
    }

    static function name() {
        return __('Klantly appointment booking', 'klantly');
    }

    static function className() {
        return 'klantly-bd-appointment';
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
                    ['type' => 'text', 'layout' => 'inline', 'placeholder' => '100%'],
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
                            'text' => __('The floating button and the language are managed in the Klantly plugin settings.', 'klantly'),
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
