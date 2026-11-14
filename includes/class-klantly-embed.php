<?php
/**
 * Shared wrapper markup for everything Klantly embeds in a page.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

final class Klantly_Embed {

    /**
     * The attributes for the outer `.klantly-embed` element.
     *
     * A DYNAMIC block (one with a render_callback) gets no wrapper from
     * WordPress: the `alignfull` class the editor stores for the visitor lives
     * in the block attributes only, and reaches the page when — and only when —
     * the render callback runs get_block_wrapper_attributes() itself. So every
     * render_block() passes $from_block = true, and the shortcode, Elementor,
     * Breakdance and WPBakery paths pass nothing: their markup stays exactly as
     * it was. Blocks without an alignment keep the old markup too, because the
     * blocks opt out of the generated `wp-block-*` class.
     *
     * The flag is not just tidiness. get_block_wrapper_attributes() reads
     * WP_Block_Supports::$block_to_render, which is null outside a block render,
     * so calling it from a shortcode throws a PHP 8 warning and returns nothing
     * useful. Only a render callback may ask for it.
     *
     * @param bool   $from_block Called from a block render callback.
     * @param string $style      Inline CSS, unescaped.
     */
    public static function wrapper_attributes(bool $from_block = false, string $style = ''): string {
        if ($from_block && function_exists('get_block_wrapper_attributes')) {
            $extra = ['class' => 'klantly-embed'];
            if ($style !== '') {
                $extra['style'] = $style;
            }

            return get_block_wrapper_attributes($extra);
        }

        return 'class="klantly-embed"'
            . ($style !== '' ? sprintf(' style="%s"', esc_attr($style)) : '');
    }
}
