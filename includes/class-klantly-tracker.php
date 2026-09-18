<?php
/**
 * Front-end page view tracker (opt-in by the site administrator).
 *
 * Consent: the tracker integrates with the WP Consent API (used by Complianz,
 * CookieYes, Cookiebot and others via bridge plugins).
 *
 *   - The anonymous page view (session-scoped id, no cookie) requires the
 *     'statistics-anonymous' category.
 *   - The persistent visitor cookie (klantly_vid, 365 days) requires the
 *     stricter 'statistics' category.
 *
 * Without a consent plugin the API is absent and both default to allowed —
 * identical to the old behaviour, and the site owner's own responsibility, as
 * it is for any analytics tool. With a consent plugin, the beacon waits for
 * the visitor's choice (and fires late if consent arrives late).
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Tracker {

    public function __construct() {
        add_action('wp_footer', [$this, 'inject'], 99);
    }

    public function inject(): void {
        if (is_admin() || !get_option('klantly_track_pageviews')) {
            return;
        }

        // Prefer the live transient, fall back to the persisted option so tracking
        // keeps working after the 6-hour connection cache expires.
        $tracking_token = Klantly_Connection::remembered('tracking_token');
        if (!$tracking_token) {
            return;
        }

        $api_base      = rtrim(KLANTLY_DEFAULT_API_BASE, '/');
        $track_visitor = (bool) get_option('klantly_track_visitor_id', false);
        $endpoint      = $api_base . '/api/wordpress/v1/t/' . rawurlencode($tracking_token);

        $js = '
        (function(){
            var endpoint = ' . wp_json_encode($endpoint) . ';
            var trackVisitor = ' . ($track_visitor ? 'true' : 'false') . ';
            var sent = false;

            function hasConsent(category) {
                // WP Consent API (window.wp_has_consent). Absent = no consent
                // plugin installed = allowed, like any analytics snippet.
                if (typeof window.wp_has_consent !== "function") return true;
                return window.wp_has_consent(category);
            }

            function getCookie(name) {
                var match = document.cookie.match(new RegExp("(^| )" + name + "=([^;]+)"));
                return match ? decodeURIComponent(match[2]) : null;
            }

            function setCookie(name, value, days) {
                var expires = new Date(Date.now() + days * 864e5).toUTCString();
                var secure = location.protocol === "https:" ? "; Secure" : "";
                document.cookie = name + "=" + encodeURIComponent(value) + "; expires=" + expires + "; path=/; SameSite=Lax" + secure;
            }

            function generateId() {
                return Math.random().toString(36).slice(2) + Date.now().toString(36);
            }

            function firstParam(params, names) {
                for (var i = 0; i < names.length; i++) {
                    var v = params.get(names[i]);
                    if (v) return names[i] + ":" + v.slice(0, 200);
                }
                return null;
            }

            function send() {
                if (sent || !hasConsent("statistics-anonymous")) return;
                sent = true;

                var sid = sessionStorage.getItem("klantly_sid") || generateId();
                sessionStorage.setItem("klantly_sid", sid);

                var vid = null;
                if (trackVisitor && hasConsent("statistics")) {
                    vid = getCookie("klantly_vid") || generateId();
                    setCookie("klantly_vid", vid, 365);
                }

                var params = new URLSearchParams(location.search);
                var payload = JSON.stringify({
                    page_url:     location.href,
                    page_title:   document.title,
                    referrer:     document.referrer,
                    session_id:   sid,
                    visitor_id:   vid,
                    utm_source:   params.get("utm_source"),
                    utm_medium:   params.get("utm_medium"),
                    utm_campaign: params.get("utm_campaign"),
                    click_id:     firstParam(params, ["fbclid", "gclid", "ttclid", "msclkid"])
                });

                // GEEN sendBeacon: die verstuurt altijd mét credentials, en dan
                // weigert de browser een CORS-respons met wildcard-origin. De
                // beacon vuurt bij het laden (niet bij unload), dus een gewone
                // fetch volstaat; credentials omit = er reist nooit een cookie
                // van de bezoeker naar Klantly mee.
                fetch(endpoint, {
                    method: "POST",
                    body: payload,
                    headers: {"Content-Type": "application/json"},
                    credentials: "omit",
                    mode: "cors",
                    keepalive: true
                }).catch(function () {});
            }

            send();
            if (!sent) {
                // Consent plugin present but no consent yet — fire once the
                // visitor accepts (wp_listen_for_consent_change contract).
                document.addEventListener("wp_listen_for_consent_change", function () { send(); });
            }
        })();';

        wp_print_inline_script_tag($js, ['id' => 'klantly-tracker']);
    }
}
