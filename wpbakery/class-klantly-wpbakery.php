<?php
/**
 * WPBakery Page Builder (Visual Composer) integration.
 *
 * WPBakery elements ARE shortcodes — vc_map() only adds the editor UI. The actual
 * rendering is done by the existing Klantly shortcode handlers, so there is no
 * duplicate render logic here.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_WPBakery {

    /**
     * Register all elements. Hooked to 'vc_before_init'.
     */
    public static function register(): void {
        if (!function_exists('vc_map')) {
            return;
        }

        self::map_appointment();
        self::map_service();
        self::map_newsletter();
        self::map_configurator();
        self::map_configurator_button();
        self::map_chat();
    }

    private static function map_appointment(): void {
        vc_map([
            'name'        => __('Klantly appointment booking', 'klantly'),
            'base'        => 'klantly_appointment',
            'category'    => 'Klantly',
            'icon'        => 'icon-wpb-eicon-calendar',
            'description' => __('Booking form in this spot.', 'klantly'),
            'params'      => [
                [
                    'type'        => 'textfield',
                    'heading'     => __('Maximum width', 'klantly'),
                    'param_name'  => 'max_width',
                    'value'       => '100%',
                    'description' => sprintf(
                        /* translators: %s: language code or "auto" */
                        __('For example 100%% or 640px. Language setting: %s.', 'klantly'),
                        strtoupper((string) get_option('klantly_appointment_default_lang', 'auto'))
                    ),
                ],
            ],
        ]);
    }

    private static function map_service(): void {
        vc_map([
            'name'        => __('Klantly service requests', 'klantly'),
            'base'        => 'klantly_service',
            'category'    => 'Klantly',
            'icon'        => 'icon-wpb-eicon-tools',
            'description' => __('Service request form in this spot.', 'klantly'),
            'params'      => [
                [
                    'type'        => 'textfield',
                    'heading'     => __('Maximum width', 'klantly'),
                    'param_name'  => 'max_width',
                    'value'       => '',
                    'description' => sprintf(
                        /* translators: %s: language code or "auto" */
                        __('For example 640px or 100%%. Language setting: %s.', 'klantly'),
                        strtoupper((string) get_option('klantly_service_default_lang', 'auto'))
                    ),
                ],
                [
                    'type'       => 'dropdown',
                    'heading'    => __('Alignment', 'klantly'),
                    'param_name' => 'align',
                    'value'      => [
                        __('Centered', 'klantly') => '',
                        __('Left', 'klantly')     => 'left',
                    ],
                ],
            ],
        ]);
    }

    private static function map_newsletter(): void {
        vc_map([
            'name'        => __('Klantly newsletter signup', 'klantly'),
            'base'        => 'klantly_newsletter',
            'category'    => 'Klantly',
            'icon'        => 'icon-wpb-eicon-mail',
            'description' => __('Newsletter signup form in this spot.', 'klantly'),
            'params'      => [
                [
                    'type'        => 'textfield',
                    'heading'     => __('Maximum width', 'klantly'),
                    'param_name'  => 'max_width',
                    'value'       => '',
                    'description' => sprintf(
                        /* translators: %s: language code or "auto" */
                        __('For example 480px or 100%%. Language setting: %s.', 'klantly'),
                        strtoupper((string) get_option('klantly_newsletter_default_lang', 'auto'))
                    ),
                ],
                [
                    'type'       => 'dropdown',
                    'heading'    => __('Alignment', 'klantly'),
                    'param_name' => 'align',
                    'value'      => [
                        __('Centered', 'klantly') => '',
                        __('Left', 'klantly')     => 'left',
                    ],
                ],
            ],
        ]);
    }

    private static function map_configurator(): void {
        // Build the forms + catalogs dropdown from stored connection data.
        $options = Klantly_Configurator::element_options();

        vc_map([
            'name'        => __('Klantly configurator', 'klantly'),
            'base'        => 'klantly_configurator',
            'category'    => 'Klantly',
            'icon'        => 'icon-wpb-eicon-form-horizontal',
            'description' => __('Embed a form or catalog.', 'klantly'),
            'params'      => [
                [
                    'type'        => 'dropdown',
                    'heading'     => __('Element', 'klantly'),
                    'param_name'  => 'element',
                    'value'       => $options,
                    'description' => empty($options) || count($options) <= 1
                        ? __('No elements found. Refresh the connection in Klantly.', 'klantly')
                        : __('Choose a form or catalog.', 'klantly'),
                ],
                [
                    'type'       => 'checkbox',
                    'heading'    => __('Show customer reviews', 'klantly'),
                    'param_name' => 'show_reviews',
                    'value'      => ['' => '1'],
                ],
                [
                    'type'       => 'checkbox',
                    'heading'    => __('Show company menu', 'klantly'),
                    'param_name' => 'show_menu',
                    'value'      => ['' => '1'],
                ],
                [
                    'type'       => 'checkbox',
                    'heading'    => __('Show company footer', 'klantly'),
                    'param_name' => 'show_footer',
                    'value'      => ['' => '1'],
                ],
                [
                    'type'       => 'dropdown',
                    'heading'    => __('Language', 'klantly'),
                    'param_name' => 'language',
                    'value'      => [
                        __('Automatic (language of the page)', 'klantly') => '',
                        'Nederlands' => 'nl', 'English' => 'en', 'Deutsch' => 'de', 'Français' => 'fr',
                    ],
                ],
            ],
        ]);
    }

    private static function map_configurator_button(): void {
        $options = Klantly_Configurator::element_options();

        vc_map([
            'name'        => __('Klantly configurator button', 'klantly'),
            'base'        => 'klantly_configurator_button',
            'category'    => 'Klantly',
            'icon'        => 'icon-wpb-eicon-button',
            'description' => __('A button that opens the chosen form full-screen when clicked.', 'klantly'),
            'params'      => [
                [
                    'type'       => 'dropdown',
                    'heading'    => __('Element', 'klantly'),
                    'param_name' => 'element',
                    'value'      => $options,
                ],
                [
                    'type'       => 'textfield',
                    'heading'    => __('Button text', 'klantly'),
                    'param_name' => 'text',
                    'value'      => '',
                ],
                [
                    'type'       => 'colorpicker',
                    'heading'    => __('Button color', 'klantly'),
                    'param_name' => 'color',
                    'value'      => '#2563eb',
                ],
                [
                    'type'       => 'dropdown',
                    'heading'    => __('Language', 'klantly'),
                    'param_name' => 'language',
                    'value'      => [
                        __('Automatic (language of the page)', 'klantly') => '',
                        'Nederlands' => 'nl', 'English' => 'en', 'Deutsch' => 'de', 'Français' => 'fr',
                    ],
                ],
            ],
        ]);
    }

    private static function map_chat(): void {
        vc_map([
            'name'        => __('Klantly chat widget', 'klantly'),
            'base'        => 'klantly_chat',
            'category'    => 'Klantly',
            'icon'        => 'icon-wpb-eicon-chat',
            'description' => __('Activates the chat on this page.', 'klantly'),
            'params'      => [
                [
                    'type'        => 'checkbox',
                    'heading'     => __('Show chat on this page', 'klantly'),
                    'param_name'  => 'show',
                    'value'       => ['' => 'true'],
                    'std'         => 'true',
                ],
            ],
        ]);
    }
}
