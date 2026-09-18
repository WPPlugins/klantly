<?php
/**
 * Elementor widget: Klantly appointment booking.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Appointment_Widget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'klantly-appointment';
    }

    public function get_title(): string {
        return __('Klantly appointment booking', 'klantly');
    }

    public function get_icon(): string {
        return 'eicon-calendar';
    }

    public function get_categories(): array {
        return ['klantly'];
    }

    public function get_keywords(): array {
        return ['klantly', 'afspraak', 'appointment', 'booking'];
    }

    protected function register_controls(): void {
        $this->start_controls_section('settings', [
            'label' => __('Settings', 'klantly'),
        ]);

        $this->add_control('max_width', [
            'label'       => __('Maximum width', 'klantly'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => '100%',
            'placeholder' => '100%',
            // A single CSS length; anything else falls back to 100% on render.
            'description' => '100% &middot; 640px &middot; 40rem',
        ]);

        // Language is a plugin-wide setting — not configurable per widget.
        $this->add_control('info_note', [
            'type' => \Elementor\Controls_Manager::RAW_HTML,
            'raw'  => sprintf(
                '<span style="color:#6b7280;font-size:12px;line-height:1.5;display:block;">%s</span>',
                esc_html(sprintf(
                    /* translators: %s: language code */
                    __('Places the booking form here. The floating button is managed in the plugin settings. Language setting: %s.', 'klantly'),
                    strtoupper((string) get_option('klantly_appointment_default_lang', 'auto'))
                ))
            ),
        ]);

        $this->end_controls_section();
    }

    protected function render(): void {
        $s = $this->get_settings_for_display();

        // Editor preview: show a placeholder instead of mounting the live widget.
        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
            echo '<div style="background:#f0fdf4;border:1px dashed #16a34a;padding:14px;border-radius:6px;text-align:center;color:#15803d;font-size:13px;">';
            echo '<strong>Klantly</strong> — ' . esc_html__('booking form', 'klantly');
            echo '</div>';
            return;
        }

        $html = Klantly_Appointment::render([
            'mode'      => 'inline',
            'max_width' => $s['max_width'] ?? '100%',
        ]);
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- max_width is sanitized and esc_attr'd inside Klantly_Appointment::render().
    }
}
