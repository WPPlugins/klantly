<?php
/**
 * Elementor widget: Klantly configurator.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Configurator_Widget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'klantly-configurator';
    }

    public function get_title(): string {
        return __('Klantly configurator', 'klantly');
    }

    public function get_icon(): string {
        return 'eicon-form-horizontal';
    }

    public function get_categories(): array {
        return ['klantly'];
    }

    public function get_keywords(): array {
        return ['klantly', 'configurator', 'formulier', 'form', 'catalogus', 'catalog'];
    }

    protected function register_controls(): void {
        $this->start_controls_section('settings', [
            'label' => __('Element', 'klantly'),
        ]);

        $options = Klantly_Configurator::element_choices();

        if (count($options) <= 1) {
            $this->add_control('no_elements', [
                'type' => \Elementor\Controls_Manager::RAW_HTML,
                'raw'  => '<span style="color:#9ca3af;font-size:12px;">'
                          . esc_html__('No elements found. Refresh the connection in the Klantly plugin settings.', 'klantly')
                          . '</span>',
            ]);
        }

        // Combined value: 'form:{id}' or 'catalog:{id}'
        $this->add_control('element', [
            'label'   => __('Choose a form or catalog', 'klantly'),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'options' => $options,
            'default' => '',
        ]);

        $this->add_control('show_reviews', [
            'label'        => __('Show customer reviews', 'klantly'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => '',
            'return_value' => 'yes',
        ]);

        $this->add_control('show_menu', [
            'label'        => __('Show company menu', 'klantly'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => '',
            'return_value' => 'yes',
        ]);

        $this->add_control('show_footer', [
            'label'        => __('Show company footer', 'klantly'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => '',
            'return_value' => 'yes',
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
        $s   = $this->get_settings_for_display();
        $val = $s['element'] ?? '';

        // Editor preview placeholder.
        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
            $label = $val ? Klantly_Configurator::element_label($val) : __('Choose a form or catalog →', 'klantly');
            echo '<div style="background:#faf5ff;border:1px dashed #7c3aed;padding:14px;border-radius:6px;text-align:center;color:#6d28d9;font-size:13px;">';
            echo '<strong>Klantly</strong> — ' . esc_html($label);
            echo '</div>';
            return;
        }

        $atts = [
            'show_reviews' => ($s['show_reviews'] ?? '') === 'yes' ? '1' : '',
            'show_menu'    => ($s['show_menu']    ?? '') === 'yes' ? '1' : '',
            'show_footer'  => ($s['show_footer']  ?? '') === 'yes' ? '1' : '',
            'language'     => (string) ($s['language'] ?? ''),
        ];

        [$type, $id] = Klantly_Configurator::parse_embed_value((string) $val);
        if (!$id) {
            return;
        }

        $atts[$type === 'catalog' ? 'catalog_id' : 'form_id'] = $id;
        $html = Klantly_Configurator::render($type, $atts);
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped inside Klantly_Configurator::render().
    }

}
