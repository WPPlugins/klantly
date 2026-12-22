<?php
/**
 * Uninstall routine for Klantly.
 *
 * Multisite-bewust: de opties, transients en de sync-cron leven per site, dus
 * bij een netwerk-uninstall lopen we alle sites langs — anders bleven de
 * plaintext API-credentials en de cron op elke subsite onbeperkt staan.
 *
 * @package Klantly
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

function klantly_uninstall_site(): void {
    $options = [
        // Credentials & connection
        'klantly_api_key',
        'klantly_api_secret',
        'klantly_tracking_token',
        'klantly_sync_failures',
        'klantly_connection_fingerprint',
        'klantly_caches_flushed_for',
        // Chat
        'klantly_chat_enabled',
        'klantly_chat_scope',
        'klantly_chat_pages',
        'klantly_chat_script_url',
        'klantly_chat_hash',
        // Appointments
        'klantly_appointment_default_lang',
        'klantly_appt_script_url',
        'klantly_appt_reference',
        'klantly_appt_config',
        'klantly_appt_enabled',
        // Service requests
        'klantly_service_default_lang',
        'klantly_service_script_url',
        'klantly_service_reference',
        'klantly_service_config',
        'klantly_service_enabled',
        // Newsletter signup
        'klantly_newsletter_default_lang',
        'klantly_newsletter_script_url',
        'klantly_newsletter_reference',
        'klantly_newsletter_enabled',
        // Configurator
        'klantly_configurator_height',
        'klantly_configurator_forms',
        'klantly_configurator_catalogs',
        'klantly_configurator_widget',
        'klantly_manual_form_id',
        // Tracking & stats
        'klantly_track_pageviews',
        'klantly_track_visitor_id',
        'klantly_dashboard_widget',
        'klantly_stats_period',
        // Misc (incl. legacy sleutels van oudere versies)
        'klantly_api_base_url',
        'klantly_debug',
    ];

    foreach ($options as $option) {
        delete_option($option);
    }

    delete_transient('klantly_connection');
    delete_transient('klantly_stats_cache');
    delete_transient('klantly_connect_state');
    delete_transient('klantly_update_info');
    delete_transient('klantly_push_refresh_lock');

    wp_clear_scheduled_hook('klantly_sync_connection');

    // Legacy opruiming (pre-1.2-installaties): per-gebruiker states en de
    // embed-transients van een verwijderde cachelaag.
    global $wpdb;
    // Er is geen core-functie die opties op VOORVOEGSEL verwijdert; eenmalig bij het verwijderen
    // van de plugin, dus caching heeft hier geen zin.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_klantly_embed_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_klantly_embed_' ) . '%',
        $wpdb->esc_like( '_transient_klantly_connect_state' ) . '%',
        $wpdb->esc_like( '_transient_timeout_klantly_connect_state' ) . '%'
    ) );
}

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $klantly_site_id) {
        switch_to_blog((int) $klantly_site_id);
        klantly_uninstall_site();
        restore_current_blog();
    }
} else {
    klantly_uninstall_site();
}
