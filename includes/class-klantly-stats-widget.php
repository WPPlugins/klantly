<?php
/**
 * Dashboard statistics widget.
 *
 * Renders a placeholder immediately and fetches the numbers via AJAX: the old
 * synchronous version could hold the entire wp-admin dashboard hostage for up
 * to 15 seconds when the stats cache was cold and the API was slow.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Stats_Widget {

    public function __construct() {
        if (!get_option('klantly_dashboard_widget', true)) {
            return;
        }

        add_action('wp_dashboard_setup', [$this, 'register']);
        add_action('wp_ajax_klantly_get_stats', [$this, 'ajax_get_stats']);
    }

    public function register(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'klantly_stats_widget',
            __('Klantly statistics', 'klantly'),
            [$this, 'render']
        );
    }

    public function render(): void {
        if (!Klantly_Connection::is_connected()) {
            echo '<p>' . esc_html__('Not connected to Klantly. Configure the plugin via the Klantly menu.', 'klantly') . '</p>';
            return;
        }

        $config = [
            'nonce'   => wp_create_nonce('klantly_admin'),
            'ajaxurl' => admin_url('admin-ajax.php'),
            'i18n'    => [
                'pageViews'      => __('Page views', 'klantly'),
                'visitors'       => __('Unique visitors', 'klantly'),
                'conversations'  => __('Chat conversations', 'klantly'),
                'leads'          => __('Configurator leads', 'klantly'),
                'appointments'   => __('Appointments', 'klantly'),
                'topPages'       => __('Top pages', 'klantly'),
                'topSources'     => __('Traffic sources', 'klantly'),
                'recentLeads'    => __('Recent leads', 'klantly'),
                /* translators: %d: number of days */
                'period'         => __('Last %d days', 'klantly'),
                'refresh'        => __('Refresh', 'klantly'),
                'busy'           => __('Working…', 'klantly'),
                'openKlantly'    => __('Open Klantly', 'klantly'),
                'error'          => __('Could not load statistics. Check the connection.', 'klantly'),
            ],
            'dashboardUrl' => KLANTLY_DEFAULT_API_BASE . '/dashboard',
        ];
        ?>
        <div class="klantly-stats" id="klantly-stats-widget-body">
            <p class="klantly-stats-loading"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span><?php esc_html_e('Loading statistics…', 'klantly'); ?></p>
        </div>
        <?php
        $js = '
        (function () {
            var cfg = ' . wp_json_encode($config) . ';
            var box = document.getElementById("klantly-stats-widget-body");
            if (!box) return;

            function esc(s) {
                // Óók quotes: deze helper wordt in attribuut-context gebruikt en
                // textContent→innerHTML laat aanhalingstekens ongemoeid.
                return String(s == null ? "" : s).replace(/[&<>"\']/g, function (c) {
                    return { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "\'": "&#39;" }[c];
                });
            }

            function statCell(number, label) {
                return "<div class=\"klantly-stat\"><span class=\"klantly-stat-number\">" + esc(number) +
                       "</span><span class=\"klantly-stat-label\">" + esc(label) + "</span></div>";
            }

            function listBlock(title, rows) {
                if (!rows || !rows.length) return "";
                var html = "<h4>" + esc(title) + "</h4><ul class=\"klantly-top-pages\">";
                rows.forEach(function (r) {
                    html += "<li><span class=\"klantly-page-url\">" + esc(r[0]) + "</span>" +
                            "<span class=\"klantly-page-views\">" + esc(r[1]) + "</span></li>";
                });
                return html + "</ul>";
            }

            function renderStats(s) {
                var days = parseInt(String(s.period || "").replace(/\D/g, ""), 10) || 30;
                var html = "<div class=\"klantly-stats-grid\">" +
                    statCell(s.page_views || 0, cfg.i18n.pageViews) +
                    statCell(s.unique_visitors || 0, cfg.i18n.visitors) +
                    statCell(s.chat_conversations || 0, cfg.i18n.conversations) +
                    statCell(s.configurator_leads || 0, cfg.i18n.leads) +
                    (typeof s.appointments !== "undefined" ? statCell(s.appointments, cfg.i18n.appointments) : "") +
                    "</div>";

                html += listBlock(cfg.i18n.topPages, (s.top_pages || []).map(function (p) { return [p.url, p.views]; }));
                html += listBlock(cfg.i18n.topSources, (s.top_sources || []).map(function (p) { return [p.source, p.views]; }));
                html += listBlock(cfg.i18n.recentLeads, (s.recent_leads || []).map(function (l) {
                    var when = l.created_at ? new Date(l.created_at).toLocaleDateString() : "";
                    return [(l.quote_number ? l.quote_number + " — " : "") + (l.customer_name || ""), when];
                }));

                // Bewust NIET s.links uit de API: een href in wp-admin hoort van
                // de server-side constante te komen, niet uit een remote respons
                // (schema-injectie via javascript:-URLs).
                html += "<p class=\"klantly-stats-footer\">" +
                    esc(cfg.i18n.period.replace("%d", days)) + "&nbsp;|&nbsp;" +
                    "<a href=\"#\" id=\"klantly-stats-refresh\">" + esc(cfg.i18n.refresh) + "</a>&nbsp;|&nbsp;" +
                    "<a href=\"" + esc(cfg.dashboardUrl) + "\" target=\"_blank\" rel=\"noopener\">" + esc(cfg.i18n.openKlantly) + "</a></p>";

                box.innerHTML = html;

                var refresh = document.getElementById("klantly-stats-refresh");
                if (refresh) refresh.addEventListener("click", function (e) {
                    e.preventDefault();
                    refresh.textContent = cfg.i18n.busy;
                    load(true);
                });
            }

            function load(fresh) {
                var body = new URLSearchParams({ action: "klantly_get_stats", _ajax_nonce: cfg.nonce });
                if (fresh) body.set("fresh", "1");
                fetch(cfg.ajaxurl, { method: "POST", body: body })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success && res.data) { renderStats(res.data); }
                        else { box.innerHTML = "<p>" + esc(cfg.i18n.error) + "</p>"; }
                    })
                    .catch(function () { box.innerHTML = "<p>" + esc(cfg.i18n.error) + "</p>"; });
            }

            load(false);
        })();';

        wp_print_inline_script_tag($js, ['id' => 'klantly-stats-widget-js']);
    }

    public function ajax_get_stats(): void {
        check_ajax_referer('klantly_admin');
        if (!current_user_can('manage_options')) {
            wp_send_json_error( 'unauthorized', 403 );
        }

        if (!empty($_POST['fresh'])) {
            delete_transient('klantly_stats_cache');
        }

        $stats = $this->get_stats();

        if (!$stats) {
            wp_send_json_error('unavailable');
        }

        wp_send_json_success($stats);
    }

    private function get_stats(): ?array {
        $cached = get_transient('klantly_stats_cache');
        if (is_array($cached)) {
            return $cached;
        }

        $days   = (int) get_option('klantly_stats_period', 30);
        $client = new Klantly_Api_Client();
        $data   = $client->get_stats($days);

        if ($data) {
            set_transient('klantly_stats_cache', $data, 15 * MINUTE_IN_SECONDS);
        }

        return $data;
    }
}
