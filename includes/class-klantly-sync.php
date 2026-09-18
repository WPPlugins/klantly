<?php
/**
 * Keeps the local connection data in sync with Klantly.
 *
 * Two mechanisms, both feeding Klantly_Connection::refresh():
 *
 * 1. WP-Cron every hour. Without this, changes made in Klantly (widget
 *    toggled, new form) would only reach WordPress via a push or an admin
 *    opening the settings screen. There is deliberately NO manual refresh
 *    button: sync is always automatic (cron + push + a fresh fetch whenever
 *    the settings page renders).
 * 2. Push: Klantly POSTs to /wp-json/klantly/v1/refresh the moment widget
 *    settings change. The request is signed with an HMAC over the timestamp,
 *    keyed by the connection's API KEY (known to both sides, never exposed in
 *    page source — unlike the tracking token). The endpoint carries no payload;
 *    it only triggers WordPress to re-fetch its configuration over the
 *    authenticated API, rate-limited to one refresh per 30 seconds.
 *
 * Repeated failures raise a counter that drives the Site Health test and an
 * admin notice, so a revoked key no longer fails silently forever.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Sync {

    public const CRON_HOOK = 'klantly_sync_connection';

    public function __construct() {
        add_action(self::CRON_HOOK, [$this, 'run_sync']);
        add_action('admin_init', [$this, 'ensure_scheduled']);
        add_action('init', [$this, 'ensure_scheduled']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('admin_notices', [$this, 'maybe_show_failure_notice']);
    }

    /**
     * Schedule the sync as soon as credentials exist; unschedule when they are
     * gone (disconnect). admin_init keeps this self-healing without needing a
     * reactivation after updates — and migrates the old 6-hour schedule from
     * pre-1.2 installs to the hourly one.
     *
     * Hangt óók aan `init` (voorkant), want `admin_init` vuurt alleen als iemand
     * de beheeromgeving opent. Op een site waar dat maanden niet gebeurt bestond
     * de uurlijkse taak daardoor niet en stond de plugin stil op de instellingen
     * van het aansluitmoment. Het opruimen blijft wél aan de beheerkant: dat is
     * een schrijfactie en hoort niet op elk bezoekersverzoek te staan.
     */
    public function ensure_scheduled(): void {
        if (!Klantly_Connection::has_credentials()) {
            if (is_admin()) {
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
            return;
        }

        $event = function_exists('wp_get_scheduled_event') ? wp_get_scheduled_event(self::CRON_HOOK) : null;

        if ($event && ($event->schedule ?? '') !== 'hourly') {
            wp_clear_scheduled_hook(self::CRON_HOOK); // oude 6-uurs planning
            $event = null;
        }

        if (!$event && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK);
        }
    }

    public static function unschedule(): void {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    public function run_sync(): void {
        if (!Klantly_Connection::has_credentials()) {
            return;
        }
        Klantly_Connection::refresh();
    }

    // ── Push endpoint (Klantly → this site) ──────────────────────────

    public function register_rest_routes(): void {
        register_rest_route('klantly/v1', '/refresh', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle_push_refresh'],
            // Authentication is the HMAC signature, validated in the callback.
            'permission_callback' => '__return_true',
        ]);
    }

    public function handle_push_refresh(WP_REST_Request $request) {
        // HMAC-sleutel is de API-KEY: bij beide kanten bekend en nergens publiek.
        // De tracking-token was hier ongeschikt (staat in de paginabron van elke
        // getrackte pagina); het api_secret kent Klantly alleen gehasht.
        $key = (string) get_option('klantly_api_key', '');
        if (!$key || !Klantly_Connection::has_credentials()) {
            return new WP_REST_Response(['error' => 'not_connected'], 404);
        }

        $timestamp = (string) $request->get_header('X-Klantly-Timestamp');
        $signature = (string) $request->get_header('X-Klantly-Signature');

        if (!$timestamp || !$signature || abs(time() - (int) $timestamp) > 5 * MINUTE_IN_SECONDS) {
            return new WP_REST_Response(['error' => 'invalid_timestamp'], 403);
        }

        // De handtekening bindt methode, pad en site — een afgevangen exemplaar
        // is daarmee niet her te gebruiken voor een ander doel, en een replay
        // koopt hooguit één (toch al rate-gelimiteerde) refresh binnen 5 min.
        $message  = $timestamp . '|POST|/wp-json/klantly/v1/refresh|' . rtrim(home_url(), '/');
        $expected = hash_hmac('sha256', $message, $key);
        if (!hash_equals($expected, $signature)) {
            return new WP_REST_Response(['error' => 'invalid_signature'], 403);
        }

        // Rate limit: one refresh per 30 seconds, however often we get pinged.
        if (get_transient('klantly_push_refresh_lock')) {
            return new WP_REST_Response(['ok' => true, 'skipped' => 'rate_limited'], 200);
        }
        set_transient('klantly_push_refresh_lock', 1, 30);

        // DIRECT verversen, niet via WP-Cron.
        //
        // Dit liep hier eerst via `wp_schedule_single_event()` + `spawn_cron()`,
        // met `['ok' => true]` als antwoord. Op een site waar WP-Cron niet draait
        // — `DISABLE_WP_CRON`, een geblokkeerd loopback-verzoek, of een
        // paginacache waardoor PHP nauwelijks nog draait — gebeurde er dan NIETS,
        // terwijl Klantly een geslaagde push terugkreeg. Betrapt op een klantsite
        // die daardoor weken op de instellingen van het aansluitmoment bleef
        // staan: de zwevende configurator-knop was in Klantly aangezet, maar de
        // site had dat nooit opgehaald.
        //
        // Het is één HTTP-aanroep terug naar Klantly; die mag deze (getekende en
        // gelimiteerde) aanvraag best even ophouden. De ping aan de Klantly-kant
        // is best-effort met een korte timeout, dus een traag antwoord kost daar
        // niets — en PHP maakt de ververs af, ook als die timeout eerder valt.
        $refreshed = Klantly_Connection::refresh();

        if (!$refreshed) {
            // Lukte het nu niet (API onbereikbaar), dan blijft de geplande taak
            // het vangnet — op sites waar cron wél draait.
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::CRON_HOOK);
        }

        // Eerlijk antwoorden: Klantly kan nu zien of de push echt is geland.
        return new WP_REST_Response(['ok' => $refreshed, 'refreshed' => $refreshed], 200);
    }

    // ── Failure notice ───────────────────────────────────────────────

    public function maybe_show_failure_notice(): void {
        if (!current_user_can('manage_options') || Klantly_Connection::failure_count() < 3) {
            return;
        }
        printf(
            '<div class="notice notice-error"><p><strong>Klantly:</strong> %s <a href="%s">%s</a></p></div>',
            esc_html__('The connection with Klantly is failing repeatedly. Widgets keep running on stored settings, but changes made in Klantly no longer reach this site.', 'klantly'),
            esc_url(admin_url('admin.php?page=klantly')),
            esc_html__('Check the connection', 'klantly')
        );
    }
}
