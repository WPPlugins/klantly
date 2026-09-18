<?php
/**
 * Site Health integration (Tools → Site Health → Status).
 *
 * One direct test that answers the support question "is this site actually
 * talking to Klantly?" without anyone having to open the plugin screen.
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

class Klantly_Site_Health {

    public function __construct() {
        add_filter('site_status_tests', [$this, 'register_tests']);
    }

    public function register_tests(array $tests): array {
        $tests['direct']['klantly_connection'] = [
            'label' => __('Klantly connection', 'klantly'),
            'test'  => [$this, 'test_connection'],
        ];
        return $tests;
    }

    public function test_connection(): array {
        $result = [
            'label'       => __('Your website is connected to Klantly', 'klantly'),
            'status'      => 'good',
            'badge'       => ['label' => 'Klantly', 'color' => 'blue'],
            'description' => '<p>' . esc_html__('The Klantly connection is active and configuration syncs automatically.', 'klantly') . '</p>',
            'actions'     => sprintf(
                '<a href="%s">%s</a>',
                esc_url(admin_url('admin.php?page=klantly')),
                esc_html__('Open the Klantly settings', 'klantly')
            ),
            'test'        => 'klantly_connection',
        ];

        if (!Klantly_Connection::has_credentials()) {
            $result['label'] = __('Your website is not connected to Klantly', 'klantly');
            $result['status'] = 'recommended';
            $result['description'] = '<p>' . esc_html__('Without a connection the chat widget, appointment booking and configurator stay disabled. Connect the site via the Klantly settings page.', 'klantly') . '</p>';
            return $result;
        }

        $failures = Klantly_Connection::failure_count();
        if ($failures >= 3) {
            $result['label'] = __('The Klantly connection is failing', 'klantly');
            $result['status'] = 'critical';
            $result['description'] = '<p>' . sprintf(
                /* translators: %d: number of consecutive failed sync attempts */
                esc_html__('The last %d synchronization attempts failed. Widgets keep running on stored settings, but changes made in Klantly no longer reach this site. Reconnect via the Klantly settings page.', 'klantly'),
                $failures
            ) . '</p>';
            return $result;
        }

        if (empty(Klantly_Connection::get())) {
            // Credentials present but no fresh connection data — the next cron
            // run (or a manual refresh) restores this; only worth a hint.
            $result['label'] = __('Klantly connection data is stale', 'klantly');
            $result['status'] = 'recommended';
            $result['description'] = '<p>' . esc_html__('The cached Klantly configuration expired. It refreshes automatically every hour, on every push from Klantly, and whenever the Klantly settings page is opened.', 'klantly') . '</p>';
        }

        return $result;
    }
}
