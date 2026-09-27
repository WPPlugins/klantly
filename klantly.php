<?php
/**
 * Plugin Name: Klantly
 * Description: Connect your WordPress website to Klantly: chat widget, appointment booking, service requests, configurator and statistics — without copying embed codes.
 * Version:     1.4.0
 * Author:      Klantly
 * Author URI:  https://www.klantly.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: klantly
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

/**
 * @package Klantly
 */

defined('ABSPATH') || exit;

define('KLANTLY_VERSION', '1.4.0');
define('KLANTLY_PLUGIN_FILE', __FILE__);
define('KLANTLY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KLANTLY_PLUGIN_URL', plugin_dir_url(__FILE__));

// Production API endpoint. Override for staging/development by defining
// KLANTLY_API_BASE in wp-config.php, e.g.:
//   define('KLANTLY_API_BASE', 'http://localhost:8000');
define('KLANTLY_DEFAULT_API_BASE', defined('KLANTLY_API_BASE') ? KLANTLY_API_BASE : 'https://app.klantly.com');

require_once KLANTLY_PLUGIN_DIR . 'includes/class-klantly-plugin.php';

register_activation_hook(__FILE__, ['Klantly_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['Klantly_Plugin', 'deactivate']);

Klantly_Plugin::get_instance();
