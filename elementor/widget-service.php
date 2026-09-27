<?php
/**
 * Elementor widget: Klantly service requests (serviceverzoeken).
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Service_Widget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'klantly-service';
    }

    public function get_title(): string {
        return __('Klantly service requests', 'klantly');
    }

    public function get_icon(): string {
        return 'eicon-tools';
    }

    public function get_categories(): array {
        return ['klantly'];
    }

    public function get_keywords(): array {
        return ['klantly', 'service', 'serviceverzoek', 'storing', 'werkbon', 'support'];
    }

    protected function register_controls(): void {
        $this->start_controls_section('settings', [
            'label' => __('Settings', 'klantly'),
        ]);

        $this->add_control('max_width', [
            'label'       => __('Maximum width', 'klantly'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => '',
            'placeholder' => '640px',
            // A single CSS length; anything else is dropped on render and the widget
            // keeps its own default width.
            'description' => '640px &middot; 100% &middot; 40rem',
        ]);

        $this->add_control('align', [
            'label'   => __('Alignment', 'klantly'),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => '',
            'options' => [
                ''     => __('Centered', 'klantly'),
                'left' => __('Left', 'klantly'),
            ],
        ]);

        // Language is a plugin-wide setting — not configurable per widget.
        $this->add_control('info_note', [
            'type' => \Elementor\Controls_Manager::RAW_HTML,
            'raw'  => sprintf(
                '<span style="color:#6b7280;font-size:12px;line-height:1.5;display:block;">%s</span>',
                esc_html(sprintf(
                    /* translators: %s: language code or "auto" */
                    __('Places the service-request form here. The floating button is managed in Klantly. Language setting: %s.', 'klantly'),
                    strtoupper((string) get_option('klantly_service_default_lang', 'auto'))
                ))
            ),
        ]);

        $this->end_controls_section();
    }

    protected function render(): void {
        $s = $this->get_settings_for_display();

        // Editor preview: show a placeholder instead of mounting the live widget.
        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
            echo '<div style="background:#fff7ed;border:1px dashed #ea580c;padding:14px;border-radius:6px;text-align:center;color:#c2410c;font-size:13px;">';
            echo '<strong>Klantly</strong> — ' . esc_html__('service request form', 'klantly');
            echo '</div>';
            return;
        }

        $html = Klantly_Service::render([
            'max_width' => $s['max_width'] ?? '',
            'align'     => $s['align'] ?? '',
        ]);
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- max_width and align are validated against a whitelist and esc_attr'd inside Klantly_Service::render().
    }
}
