<?php
/**
 * Elementor widget: Klantly configurator button (opens the form full-screen).
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Configurator_Button_Widget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'klantly-configurator-button';
    }

    public function get_title(): string {
        return __('Klantly configurator button', 'klantly');
    }

    public function get_icon(): string {
        return 'eicon-button';
    }

    public function get_categories(): array {
        return ['klantly'];
    }

    public function get_keywords(): array {
        return ['klantly', 'configurator', 'button', 'knop', 'cta'];
    }

    protected function register_controls(): void {
        $this->start_controls_section('settings', [
            'label' => __('Button', 'klantly'),
        ]);

        $options = Klantly_Configurator::element_choices();

        $this->add_control('element', [
            'label'   => __('Choose a form or catalog', 'klantly'),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'options' => $options,
            'default' => '',
        ]);

        $this->add_control('text', [
            'label'       => __('Button text', 'klantly'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => __('Configure and get a quote', 'klantly'),
            'default'     => '',
        ]);

        $this->add_control('color', [
            'label'   => __('Button color', 'klantly'),
            'type'    => \Elementor\Controls_Manager::COLOR,
            'default' => '#2563eb',
        ]);

        $this->add_control('language', [
            'label'   => __('Language', 'klantly'),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'options' => [
                ''   => __('Automatic (language of the page)', 'klantly'),
                'nl' => 'Nederlands',
                'en' => 'English',
                'de' => 'Deutsch',
                'fr' => 'Français',
            ],
            'default' => '',
        ]);

        $this->end_controls_section();
    }

    protected function render(): void {
        $s = $this->get_settings_for_display();

        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
            $text = $s['text'] ?: __('Configure and get a quote', 'klantly');
            printf(
                '<div style="text-align:center;"><span style="display:inline-block;background:%s;color:#fff;font-weight:600;font-size:15px;padding:12px 26px;border-radius:10px;">%s</span></div>',
                esc_attr($s['color'] ?: '#2563eb'),
                esc_html($text)
            );
            return;
        }

        $html = Klantly_Configurator::render_button([
            'embed_value' => (string) ($s['element'] ?? ''),
            'text'        => (string) ($s['text'] ?? ''),
            'color'       => (string) ($s['color'] ?? ''),
            'language'    => (string) ($s['language'] ?? ''),
        ]);
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped inside Klantly_Configurator::render_button().
    }
}
