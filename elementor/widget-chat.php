<?php
/**
 * Elementor widget: Klantly chat.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Elementor_Chat_Widget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'klantly-chat';
    }

    public function get_title(): string {
        return __('Klantly chat widget', 'klantly');
    }

    public function get_icon(): string {
        return 'eicon-chat';
    }

    public function get_categories(): array {
        return ['klantly'];
    }

    public function get_keywords(): array {
        return ['klantly', 'chat', 'widget', 'support'];
    }

    protected function register_controls(): void {
        $this->start_controls_section('settings', [
            'label' => __('Chat widget', 'klantly'),
        ]);

        $this->add_control('show_on_this_page', [
            'label'        => __('Show chat on this page', 'klantly'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'label_on'     => __('Yes', 'klantly'),
            'label_off'    => __('No', 'klantly'),
            'return_value' => 'yes',
        ]);

        $this->end_controls_section();
    }

    protected function render(): void {
        $settings = $this->get_settings_for_display();

        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
            echo '<div style="background:#f0f4ff;border:1px dashed #4a90d9;padding:12px;border-radius:4px;text-align:center;">';
            echo '<strong>Klantly Chat</strong> — ' . esc_html__('The chat widget appears in the bottom corner of the page.', 'klantly');
            echo '</div>';
            return;
        }

        if ('yes' === ($settings['show_on_this_page'] ?? 'yes')) {
            Klantly_Chat_Widget::force_show_on_page();
        }
    }
}
