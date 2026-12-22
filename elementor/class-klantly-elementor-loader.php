<?php
/**
 * Elementor widget loader for Klantly.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Loader {

    public static function register($widgets_manager): void {
        require_once KLANTLY_PLUGIN_DIR . 'elementor/widget-appointment.php';
        require_once KLANTLY_PLUGIN_DIR . 'elementor/widget-service.php';
        require_once KLANTLY_PLUGIN_DIR . 'elementor/widget-newsletter.php';
        require_once KLANTLY_PLUGIN_DIR . 'elementor/widget-configurator.php';
        require_once KLANTLY_PLUGIN_DIR . 'elementor/widget-configurator-button.php';
        require_once KLANTLY_PLUGIN_DIR . 'elementor/widget-chat.php';

        $widgets = [
            new Klantly_Elementor_Appointment_Widget(),
            new Klantly_Elementor_Service_Widget(),
            new Klantly_Elementor_Newsletter_Widget(),
            new Klantly_Elementor_Configurator_Widget(),
            new Klantly_Elementor_Configurator_Button_Widget(),
            new Klantly_Elementor_Chat_Widget(),
        ];

        foreach ($widgets as $widget) {
            // Elementor 3.5+ uses register(); older versions use register_widget_type().
            if (method_exists($widgets_manager, 'register')) {
                $widgets_manager->register($widget);
            } elseif (method_exists($widgets_manager, 'register_widget_type')) {
                $widgets_manager->register_widget_type($widget);
            }
        }
    }
}
