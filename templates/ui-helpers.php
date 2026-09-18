<?php
/**
 * Small render helpers for the admin settings template.
 *
 * The template had three hand-copied toggle blocks and four copies of the
 * shortcode row; one change to the markup meant editing them all. These
 * helpers are the single source for those fragments.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

/**
 * A labeled on/off toggle row.
 */
function klantly_ui_toggle(string $name, string $title, string $description, $default = 0): void {
    ?>
    <label class="kl-toggle">
        <input type="checkbox" name="<?php echo esc_attr($name); ?>" value="1" <?php checked(1, get_option($name, $default)); ?>>
        <span class="kl-toggle-track"></span>
        <span class="kl-toggle-label">
            <strong><?php echo esc_html($title); ?></strong>
            <span><?php echo esc_html($description); ?></span>
        </span>
    </label>
    <?php
}

/**
 * A copyable shortcode chip.
 */
function klantly_ui_shortcode(string $shortcode): void {
    ?>
    <div class="kl-shortcode">
        <code><?php echo esc_html($shortcode); ?></code>
        <button type="button" class="kl-copy-btn"><?php esc_html_e('Copy', 'klantly'); ?></button>
    </div>
    <?php
}

/**
 * One item in the vertical navigation. The dot shows the feature's on/off state.
 */
function klantly_ui_nav_item(string $panel, string $label, string $icon_path, bool $active = false, ?bool $dot = null): void {
    ?>
    <button type="button" class="kl-nav-item<?php echo $active ? ' is-active' : ''; ?>" data-panel="<?php echo esc_attr($panel); ?>">
        <svg class="kl-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="<?php echo esc_attr($icon_path); ?>"/>
        </svg>
        <span><?php echo esc_html($label); ?></span>
        <?php if ($dot !== null): ?>
            <span class="kl-nav-dot <?php echo $dot ? 'on' : ''; ?>"></span>
        <?php endif; ?>
    </button>
    <?php
}

/**
 * One feature card on the overview panel; clicking jumps to its panel.
 */
function klantly_ui_overview_card(string $goto, string $name, string $status, bool $active): void {
    ?>
    <div class="kl-overview-card <?php echo $active ? 'active' : ''; ?>" data-goto="<?php echo esc_attr($goto); ?>">
        <div class="kl-ov-name"><?php echo esc_html($name); ?></div>
        <div class="kl-ov-status"><?php echo esc_html($status); ?></div>
    </div>
    <?php
}

/**
 * Eén regel in het "wat laadt er op deze site"-blok.
 *
 * Zonder dit moest een beheerder raden waarom een widget niet verscheen: uit in
 * Klantly, of nog niet gesynchroniseerd? Beide zien er op de site hetzelfde uit.
 */
function klantly_ui_load_row(string $label, bool $ok, string $status): void {
    ?>
    <li class="kl-load-row">
        <span class="kl-load-dot <?php echo $ok ? 'on' : ''; ?>"></span>
        <span class="kl-load-label"><?php echo esc_html($label); ?></span>
        <span class="kl-load-status"><?php echo esc_html($status); ?></span>
    </li>
    <?php
}
