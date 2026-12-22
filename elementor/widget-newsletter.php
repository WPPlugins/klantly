<?php
/**
 * Elementor widget: Klantly newsletter signup (inschrijfformulier nieuwsbrief).
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Newsletter_Widget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'klantly-newsletter';
    }

    public function get_title(): string {
        return __('Klantly newsletter signup', 'klantly');
    }

    public function get_icon(): string {
        return 'eicon-mail';
    }

    public function get_categories(): array {
        return ['klantly'];
    }

    public function get_keywords(): array {
        return ['klantly', 'newsletter', 'nieuwsbrief', 'inschrijven', 'signup', 'subscribe', 'e-mail'];
    }

    protected function register_controls(): void {
        $this->start_controls_section('settings', [
            'label' => __('Settings', 'klantly'),
        ]);

        $this->add_control('max_width', [
            'label'       => __('Maximum width', 'klantly'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => '',
            'placeholder' => '480px',
            // A single CSS length; anything else is dropped on render and the form
            // keeps its own default width.
            'description' => '480px &middot; 100% &middot; 30rem',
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
                    __('Places the newsletter signup form here. Design and texts are managed in Klantly. Language setting: %s.', 'klantly'),
                    strtoupper((string) get_option('klantly_newsletter_default_lang', 'auto'))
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
            echo '<strong>Klantly</strong> — ' . esc_html__('newsletter signup form', 'klantly');
            echo '</div>';
            return;
        }

        $html = Klantly_Newsletter::render([
            'max_width' => $s['max_width'] ?? '',
            'align'     => $s['align'] ?? '',
        ]);
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- max_width and align are validated against a whitelist and esc_attr'd inside Klantly_Newsletter::render().
    }
}
