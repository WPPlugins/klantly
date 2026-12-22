<?php
/**
 * Admin settings page template — Klantly-huisstijl (slate + accent).
 *
 * @package Klantly
 */

defined('ABSPATH') || exit;

// Deze template wordt geladen BINNEN Klantly_Settings::render_page(); de variabelen hieronder
// zijn dus lokaal aan die methode, geen globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

require_once __DIR__ . '/ui-helpers.php';

$features       = $connected ? ($connection['features']                           ?? []) : [];
$company        = $connected ? ($connection['company']                             ?? []) : [];
$appt           = $connected ? ($connection['appointment_widget']                  ?? []) : [];
$service        = $connected ? ($connection['service_widget']                      ?? []) : [];
$newsletter     = $connected ? ($connection['newsletter_signup']                   ?? []) : [];
$forms_raw      = $connected ? ($connection['configurator']['forms']               ?? []) : [];
$catalogs_raw   = $connected ? ($connection['configurator']['catalogs']            ?? []) : [];
$cfg_widget     = $connected ? ($connection['configurator']['widget_settings']     ?? null) : null;
// Fallback to persistent options if transient is empty
if (empty($forms_raw))    { $forms_raw    = json_decode(get_option('klantly_configurator_forms',    '[]'), true) ?: []; }
if (empty($catalogs_raw)) { $catalogs_raw = json_decode(get_option('klantly_configurator_catalogs', '[]'), true) ?: []; }
if (!$cfg_widget)         { $cfg_widget   = json_decode(get_option('klantly_configurator_widget',   '{}'), true) ?: null; }

$has_appt   = !empty($features['appointments']) || !empty($appt['widget_reference']);
// Net als bij de afspraken: ook tonen zodra de widget ooit is aangezet
// (`widget_reference`). `features['service']` wordt in Klantly pas waar als de
// widget AAN staat, en zonder die OR verdween dit paneel — met de taalinstelling
// erin — op het moment dat iemand de knop in Klantly uitzette.
$has_service = !empty($features['service']) || !empty($service['widget_reference']);
// Het inschrijfformulier: tonen zodra Klantly de module kent of er ooit een
// formulier is gesynchroniseerd — ook als het daar nu uit staat, anders verdwijnt
// de uitleg waarom er op de site niets verschijnt.
$has_newsletter = !empty($features['newsletter']) || !empty($newsletter['form_reference'])
    || (bool) Klantly_Connection::remembered('newsletter_signup.form_reference');
$newsletter_on  = Klantly_Newsletter::is_active();
$has_cfg    = !empty($features['configurator']);
$chat_scope = (string) get_option('klantly_chat_scope', 'all');
$chat_on    = (bool) get_option('klantly_chat_enabled', 1);
$appt_on    = (bool) get_option('klantly_appt_enabled', !empty($appt['enabled']));
$service_on = Klantly_Service::floating_button_active();
$service_pos = !empty($service['position']) ? (string) $service['position'] : Klantly_Service::popup_position();
$track_on   = (bool) get_option('klantly_track_pageviews');

// Feather-stijl iconenpaden voor de navigatie.
$icons = [
    'overview'     => 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
    'chat'         => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
    'appointments' => 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
    'service'      => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
    'newsletter'   => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 6l-10 7L2 6',
    'configurator' => 'M12 2 2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5',
    'stats'        => 'M18 20V10M12 20V4M6 20v-6',
    'advanced'     => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h0a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h0a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z',
];
?>

<div id="klantly-app">

    <!-- Notices -->
    <?php if ($just_connected === true): ?>
        <div class="kl-notice kl-notice-success" data-auto-dismiss>
            <span class="kl-notice-dot"></span><?php esc_html_e('Successfully connected to Klantly!', 'klantly'); ?>
        </div>
    <?php elseif ($just_connected === false): ?>
        <div class="kl-notice kl-notice-error">
            <span class="kl-notice-dot"></span><?php esc_html_e('Connection failed. Please try again.', 'klantly'); ?>
        </div>
    <?php endif; ?>

    <?php if (!$connected): ?>

        <!-- ── NOT CONNECTED: hero ── -->
        <div class="kl-connect-card">
            <img src="<?php echo esc_url(KLANTLY_PLUGIN_URL . 'assets/images/klantly-mark.png'); ?>"
                 alt="Klantly" class="kl-connect-logo">
            <h2><?php esc_html_e('Connect your website to Klantly', 'klantly'); ?></h2>
            <p><?php esc_html_e('Click the button below, log in to Klantly and grant access. Everything is configured automatically.', 'klantly'); ?></p>
            <button id="kl-connect-btn" class="kl-btn kl-btn-primary kl-btn-lg">
                <span class="kl-spinner" id="kl-connect-spinner"></span>
                <span><?php esc_html_e('Connect with Klantly', 'klantly'); ?></span>
            </button>
            <div id="kl-connect-waiting" class="kl-connect-hint" style="display:none;">
                <?php esc_html_e('Authorization window opened — grant access in the Klantly window.', 'klantly'); ?>
            </div>
            <div id="kl-connect-error" class="kl-connect-error" style="display:none;">
                <?php esc_html_e('Connection failed. Please try again.', 'klantly'); ?>
            </div>
            <div class="kl-connect-version">Klantly v<?php echo esc_html(KLANTLY_VERSION); ?></div>
        </div>

    <?php else: ?>

        <!-- ── CONNECTED: header/status bar ── -->
        <div class="kl-status-card">
            <img src="<?php echo esc_url(!empty($company['logo_url']) ? $company['logo_url'] : KLANTLY_PLUGIN_URL . 'assets/images/klantly-mark.png'); ?>"
                 alt="<?php echo esc_attr($company['name'] ?? 'Klantly'); ?>"
                 class="kl-company-logo"
                 onerror="this.src='<?php echo esc_js(KLANTLY_PLUGIN_URL . 'assets/images/klantly-mark.png'); ?>'">

            <div class="kl-status-info">
                <div class="kl-company-name"><?php echo esc_html($company['name'] ?? 'Klantly'); ?></div>
                <div class="kl-status-meta">
                    <span class="kl-status-badge"><span class="kl-status-pulse"></span><?php esc_html_e('Connected', 'klantly'); ?></span>
                    <span class="kl-version-chip">v<?php echo esc_html(KLANTLY_VERSION); ?></span>
                </div>
            </div>

            <div class="kl-status-actions">
                <button id="kl-disconnect-btn" class="kl-btn kl-btn-danger-ghost"><?php esc_html_e('Disconnect', 'klantly'); ?></button>
            </div>
        </div>

        <!-- ── TWO-COLUMN LAYOUT: nav + panels ── -->
        <div id="kl-settings-form" class="kl-layout">

            <!-- Vertical navigation -->
            <nav class="kl-nav">
                <?php
                klantly_ui_nav_item('overview', __('Overview', 'klantly'), $icons['overview'], true);
                klantly_ui_nav_item('chat', __('Chat', 'klantly'), $icons['chat'], false, $chat_on);
                if ($has_appt) {
                    klantly_ui_nav_item('appointments', __('Appointments', 'klantly'), $icons['appointments'], false, $appt_on);
                }
                if ($has_service) {
                    klantly_ui_nav_item('service', __('Service requests', 'klantly'), $icons['service'], false, $service_on);
                }
                if ($has_newsletter) {
                    klantly_ui_nav_item('newsletter', __('Newsletter', 'klantly'), $icons['newsletter'], false, $newsletter_on);
                }
                if ($has_cfg) {
                    klantly_ui_nav_item('configurator', __('Configurator', 'klantly'), $icons['configurator']);
                }
                klantly_ui_nav_item('stats', __('Statistics', 'klantly'), $icons['stats'], false, $track_on);
                klantly_ui_nav_item('advanced', __('Advanced', 'klantly'), $icons['advanced']);
                ?>
            </nav>

            <!-- Panels -->
            <div class="kl-panels">

                <!-- ══ OVERVIEW ══ -->
                <section class="kl-panel is-active" data-panel="overview">
                    <h2 class="kl-panel-title"><?php esc_html_e('Overview', 'klantly'); ?></h2>
                    <p class="kl-panel-intro"><?php echo esc_html(sprintf(
                        /* translators: %s: company name */
                        __('%s is connected to Klantly. Below you can see which features are active.', 'klantly'),
                        $company['name'] ?? __('Your website', 'klantly')
                    )); ?></p>

                    <div class="kl-overview-grid">
                        <?php
                        klantly_ui_overview_card('chat', __('Chat widget', 'klantly'),
                            $chat_on ? __('Active', 'klantly') : __('Off', 'klantly'), $chat_on && !empty($features['chat']));
                        if ($has_appt) {
                            klantly_ui_overview_card('appointments', __('Appointments', 'klantly'),
                                $appt_on ? __('Active', 'klantly') : __('Off', 'klantly'), $appt_on);
                        }
                        if ($has_service) {
                            klantly_ui_overview_card('service', __('Service requests', 'klantly'),
                                $service_on ? __('Active', 'klantly') : __('Off', 'klantly'), $service_on);
                        }
                        if ($has_newsletter) {
                            klantly_ui_overview_card('newsletter', __('Newsletter', 'klantly'),
                                $newsletter_on ? __('Active', 'klantly') : __('Off', 'klantly'), $newsletter_on);
                        }
                        if ($has_cfg) {
                            klantly_ui_overview_card('configurator', __('Configurator', 'klantly'),
                                sprintf('%d %s', count($forms_raw), __('forms', 'klantly')), true);
                        }
                        klantly_ui_overview_card('stats', __('Statistics', 'klantly'),
                            $track_on ? __('Tracking on', 'klantly') : __('Tracking off', 'klantly'), $track_on);
                        ?>
                    </div>

                    <h3 class="kl-subhead"><?php esc_html_e('What loads on this website', 'klantly'); ?></h3>
                    <ul class="kl-load-list">
                        <?php
                        $chat_ready = (bool) Klantly_Connection::remembered('chat_widget.script_url');
                        klantly_ui_load_row(
                            __('Chat widget', 'klantly'),
                            $chat_on && $chat_ready,
                            !$chat_ready
                                ? __('Not configured in Klantly yet', 'klantly')
                                : ($chat_on ? __('Loads on your pages', 'klantly') : __('Switched off here', 'klantly'))
                        );

                        if ($has_appt) {
                            $appt_ready = (bool) Klantly_Connection::remembered('appointment_widget.script_url')
                                && (bool) Klantly_Connection::remembered('appointment_widget.widget_reference');
                            klantly_ui_load_row(
                                __('Floating appointment button', 'klantly'),
                                $appt_on && $appt_ready,
                                !$appt_ready
                                    ? __('Not configured in Klantly yet', 'klantly')
                                    : ($appt_on
                                        ? __('Loads on your pages', 'klantly')
                                        : __('Switched off in Klantly → Settings → Appointments → Widget', 'klantly'))
                            );
                        }

                        if ($has_service) {
                            $service_ready = (bool) Klantly_Connection::remembered('service_widget.script_url')
                                && (bool) Klantly_Connection::remembered('service_widget.widget_reference');
                            klantly_ui_load_row(
                                __('Floating service-request button', 'klantly'),
                                $service_on && $service_ready,
                                !$service_ready
                                    ? __('Not configured in Klantly yet', 'klantly')
                                    : ($service_on
                                        ? __('Loads on your pages', 'klantly')
                                        : __('Switched off in Klantly → Work orders → Settings → Service requests', 'klantly'))
                            );
                        }

                        if ($has_newsletter) {
                            $newsletter_ready = (bool) Klantly_Connection::remembered('newsletter_signup.script_url')
                                && (bool) Klantly_Connection::remembered('newsletter_signup.form_reference');
                            klantly_ui_load_row(
                                __('Newsletter signup form', 'klantly'),
                                $newsletter_on,
                                !$newsletter_ready
                                    ? __('Not configured in Klantly yet', 'klantly')
                                    : ($newsletter_on
                                        ? __('Loads on pages where you place the form', 'klantly')
                                        : __('Switched off in Klantly → Newsletters → Signup form', 'klantly'))
                            );
                        }

                        if ($has_cfg) {
                            $cfg_ready = !empty($cfg_widget['embed_script_url']) && !empty($cfg_widget['embed_host'])
                                && !empty($cfg_widget['widget_external_reference']);
                            $cfg_button_on = $cfg_ready && !empty($cfg_widget['enabled']);
                            klantly_ui_load_row(
                                __('Configurator forms and floating button', 'klantly'),
                                $cfg_ready,
                                !$cfg_ready
                                    ? __('Not configured in Klantly yet', 'klantly')
                                    : ($cfg_button_on
                                        ? __('Forms and the floating button load on your pages', 'klantly')
                                        : __('Forms load; the floating button is off in Klantly', 'klantly'))
                            );
                        }
                        ?>
                    </ul>

                    <div class="kl-tip">
                        <?php esc_html_e('Add widgets via the Gutenberg blocks (search for "Klantly"), Elementor widgets, or the shortcodes per feature. Settings changed in Klantly sync to this site automatically — hourly, on every change in Klantly, and each time you open this page.', 'klantly'); ?>
                    </div>
                </section>

                <!-- ══ CHAT ══ -->
                <section class="kl-panel" data-panel="chat">
                    <div class="kl-panel-head">
                        <h2 class="kl-panel-title"><?php esc_html_e('Chat widget', 'klantly'); ?></h2>
                        <label class="kl-toggle kl-toggle-bare">
                            <input type="checkbox" name="klantly_chat_enabled" value="1" <?php checked(1, get_option('klantly_chat_enabled', 1)); ?>>
                            <span class="kl-toggle-track"></span>
                        </label>
                    </div>
                    <p class="kl-panel-intro"><?php esc_html_e('The chat button appears automatically on your website.', 'klantly'); ?></p>

                    <div class="kl-field kl-field-narrow">
                        <label class="kl-label"><?php esc_html_e('Show on', 'klantly'); ?></label>
                        <select name="klantly_chat_scope" id="klantly_chat_scope" class="kl-select">
                            <option value="all"      <?php selected('all',      $chat_scope); ?>><?php esc_html_e('All pages', 'klantly'); ?></option>
                            <option value="specific" <?php selected('specific', $chat_scope); ?>><?php esc_html_e('Only selected pages', 'klantly'); ?></option>
                            <option value="exclude"  <?php selected('exclude',  $chat_scope); ?>><?php esc_html_e('All pages except selected', 'klantly'); ?></option>
                        </select>
                    </div>

                    <div class="kl-field" id="kl-page-picker-wrap"
                         style="<?php echo in_array($chat_scope, ['specific', 'exclude'], true) ? '' : 'display:none'; ?>;max-width:420px;">
                        <label class="kl-label"><?php esc_html_e('Select pages', 'klantly'); ?></label>
                        <select name="klantly_chat_pages_multi[]" id="kl-page-multiselect"
                                multiple size="7" class="kl-select kl-multiselect"
                                data-selected="<?php echo esc_attr(get_option('klantly_chat_pages', '')); ?>">
                            <option disabled><?php esc_html_e('Loading…', 'klantly'); ?></option>
                        </select>
                        <input type="hidden" name="klantly_chat_pages" id="kl-chat-pages-hidden"
                               value="<?php echo esc_attr(get_option('klantly_chat_pages', '')); ?>">
                        <div class="kl-desc"><?php esc_html_e('Hold Ctrl/Cmd to select multiple pages.', 'klantly'); ?></div>
                    </div>
                </section>

                <!-- ══ APPOINTMENTS ══ -->
                <?php if ($has_appt): ?>
                <section class="kl-panel" data-panel="appointments">
                    <h2 class="kl-panel-title"><?php esc_html_e('Appointment booking', 'klantly'); ?></h2>

                    <p class="kl-panel-intro">
                        <?php
                        echo $appt_on
                            ? esc_html__('The floating appointment button is on and appears across your website. Turn it on or off in Klantly → Settings → Appointments → Widget.', 'klantly')
                            : esc_html__('The floating appointment button is off. Turn it on or off in Klantly → Settings → Appointments → Widget.', 'klantly');
                        ?>
                    </p>

                    <div class="kl-field kl-field-narrow">
                        <label class="kl-label"><?php esc_html_e('Language', 'klantly'); ?></label>
                        <select name="klantly_appointment_default_lang" class="kl-select">
                            <option value="auto" <?php selected('auto', get_option('klantly_appointment_default_lang', 'auto')); ?>><?php esc_html_e('Automatic (language of the page)', 'klantly'); ?></option>
                            <?php foreach (['nl' => 'Nederlands', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français'] as $code => $label): ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($code, get_option('klantly_appointment_default_lang', 'auto')); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="kl-desc"><?php esc_html_e('Automatic follows WPML/Polylang or the site language.', 'klantly'); ?></div>
                    </div>

                    <div class="kl-embed-box">
                        <div class="kl-embed-title"><?php esc_html_e('Place the booking form', 'klantly'); ?></div>
                        <div class="kl-embed-desc"><?php esc_html_e('Use the Klantly block in Gutenberg/Elementor, or paste this shortcode:', 'klantly'); ?></div>
                        <?php klantly_ui_shortcode('[klantly_appointment]'); ?>
                    </div>

                    <?php if (!empty($appt['booking_url'])): ?>
                    <div class="kl-link-box">
                        <span class="kl-link-label"><?php esc_html_e('Direct booking page', 'klantly'); ?></span>
                        <a href="<?php echo esc_url($appt['booking_url']); ?>" target="_blank" class="kl-link"><?php echo esc_html($appt['booking_url']); ?> ↗</a>
                    </div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <!-- ══ SERVICE REQUESTS ══ -->
                <?php if ($has_service): ?>
                <section class="kl-panel" data-panel="service">
                    <h2 class="kl-panel-title"><?php esc_html_e('Service requests', 'klantly'); ?></h2>

                    <p class="kl-panel-intro">
                        <?php
                        echo $service_on
                            ? esc_html__('The floating service button is on and appears across your website. Turn it on or off in Klantly → Work orders → Settings → Service requests.', 'klantly')
                            : esc_html__('The floating service button is off. Turn it on or off in Klantly → Work orders → Settings → Service requests.', 'klantly');
                        ?>
                    </p>

                    <div class="kl-info-row">
                        <span class="kl-feature-pill <?php echo $service_on ? 'active' : ''; ?>">
                            <?php esc_html_e('Floating button', 'klantly'); ?> <?php echo $service_on ? esc_html__('active', 'klantly') : esc_html__('inactive', 'klantly'); ?>
                        </span>
                        <span class="kl-desc"><?php echo esc_html(sprintf(
                            /* translators: %s: corner of the screen, e.g. bottom-right */
                            __('Position: %s — managed in Klantly.', 'klantly'),
                            $service_pos
                        )); ?></span>
                    </div>

                    <div class="kl-field kl-field-narrow">
                        <label class="kl-label"><?php esc_html_e('Language', 'klantly'); ?></label>
                        <select name="klantly_service_default_lang" class="kl-select">
                            <option value="auto" <?php selected('auto', get_option('klantly_service_default_lang', 'auto')); ?>><?php esc_html_e('Automatic (language of the page)', 'klantly'); ?></option>
                            <?php foreach (['nl' => 'Nederlands', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français'] as $code => $label): ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($code, get_option('klantly_service_default_lang', 'auto')); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="kl-desc"><?php esc_html_e('Automatic follows WPML/Polylang or the site language.', 'klantly'); ?></div>
                    </div>

                    <div class="kl-embed-box">
                        <div class="kl-embed-title"><?php esc_html_e('Place the service-request form', 'klantly'); ?></div>
                        <div class="kl-embed-desc"><?php esc_html_e('Use the Klantly block in Gutenberg/Elementor, or paste this shortcode:', 'klantly'); ?></div>
                        <?php klantly_ui_shortcode('[klantly_service]'); ?>
                        <div class="kl-desc kl-mt-6">
                            <?php esc_html_e('Optional attributes: max_width (for example 640px) and align ("center" or "left").', 'klantly'); ?>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <!-- ══ NEWSLETTER ══ -->
                <?php if ($has_newsletter): ?>
                <section class="kl-panel" data-panel="newsletter">
                    <h2 class="kl-panel-title"><?php esc_html_e('Newsletter', 'klantly'); ?></h2>

                    <p class="kl-panel-intro">
                        <?php
                        echo $newsletter_on
                            ? esc_html__('The signup form is on. Place it on a page with the block or the shortcode below. Design, texts and on/off are managed in Klantly → Newsletters → Signup form.', 'klantly')
                            : esc_html__('The signup form is off, so nothing appears on your website. Turn it on in Klantly → Newsletters → Signup form.', 'klantly');
                        ?>
                    </p>

                    <div class="kl-info-row">
                        <span class="kl-feature-pill <?php echo $newsletter_on ? 'active' : ''; ?>">
                            <?php esc_html_e('Signup form', 'klantly'); ?> <?php echo $newsletter_on ? esc_html__('active', 'klantly') : esc_html__('inactive', 'klantly'); ?>
                        </span>
                        <span class="kl-desc"><?php esc_html_e('Visitors confirm their address through an email before they are subscribed.', 'klantly'); ?></span>
                    </div>

                    <div class="kl-field kl-field-narrow">
                        <label class="kl-label"><?php esc_html_e('Language', 'klantly'); ?></label>
                        <select name="klantly_newsletter_default_lang" class="kl-select">
                            <option value="auto" <?php selected('auto', get_option('klantly_newsletter_default_lang', 'auto')); ?>><?php esc_html_e('Automatic (language of the page)', 'klantly'); ?></option>
                            <?php foreach (['nl' => 'Nederlands', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français'] as $code => $label): ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($code, get_option('klantly_newsletter_default_lang', 'auto')); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="kl-desc"><?php esc_html_e('Automatic follows WPML/Polylang or the site language.', 'klantly'); ?></div>
                    </div>

                    <div class="kl-embed-box">
                        <div class="kl-embed-title"><?php esc_html_e('Place the newsletter signup form', 'klantly'); ?></div>
                        <div class="kl-embed-desc"><?php esc_html_e('Use the Klantly block in Gutenberg/Elementor, or paste this shortcode:', 'klantly'); ?></div>
                        <?php klantly_ui_shortcode('[klantly_newsletter]'); ?>
                        <div class="kl-desc kl-mt-6">
                            <?php esc_html_e('Optional attributes: max_width (for example 480px) and align ("center" or "left").', 'klantly'); ?>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <!-- ══ CONFIGURATOR ══ -->
                <?php if ($has_cfg): ?>
                <section class="kl-panel" data-panel="configurator">
                    <h2 class="kl-panel-title"><?php esc_html_e('Configurator', 'klantly'); ?></h2>

                    <?php if (!empty($cfg_widget) && !empty($cfg_widget['embed_script_url'])): ?>
                    <div class="kl-info-row">
                        <span class="kl-feature-pill <?php echo !empty($cfg_widget['enabled']) ? 'active' : ''; ?>">
                            <?php esc_html_e('Widget', 'klantly'); ?> <?php echo !empty($cfg_widget['enabled']) ? esc_html__('active', 'klantly') : esc_html__('inactive', 'klantly'); ?>
                        </span>
                        <span class="kl-desc"><?php esc_html_e('The embed script loads automatically when an element is on the page.', 'klantly'); ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($forms_raw)): ?>
                    <h3 class="kl-subhead"><?php esc_html_e('Forms', 'klantly'); ?></h3>
                    <div class="kl-element-list">
                        <?php foreach ($forms_raw as $form): ?>
                        <div class="kl-element">
                            <div class="kl-element-name">
                                <?php echo esc_html($form['name'] ?? $form['title'] ?? $form['id']); ?>
                                <?php if (!empty($form['language'])): ?>
                                    <span class="kl-lang-chip"><?php echo esc_html(strtoupper($form['language'])); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php
                            klantly_ui_shortcode(sprintf('[klantly_configurator form_id="%s"]', $form['id']));
                            klantly_ui_shortcode(sprintf('[klantly_configurator_button form_id="%s"]', $form['id']));
                            ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="kl-desc kl-mt-6">
                        <?php esc_html_e('The second shortcode renders a button that opens the form full-screen. Optional attributes: text, color, show_reviews, show_menu, show_footer, language.', 'klantly'); ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($catalogs_raw)): ?>
                    <h3 class="kl-subhead"><?php esc_html_e('Catalogs', 'klantly'); ?></h3>
                    <div class="kl-element-list">
                        <?php foreach ($catalogs_raw as $catalog): ?>
                        <div class="kl-element">
                            <div class="kl-element-name"><?php echo esc_html($catalog['name'] ?? $catalog['id']); ?></div>
                            <?php klantly_ui_shortcode(sprintf('[klantly_configurator type="catalog" catalog_id="%s"]', $catalog['id'])); ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (empty($forms_raw) && empty($catalogs_raw)): ?>
                    <p class="kl-empty"><?php esc_html_e('No elements found. Refresh the connection.', 'klantly'); ?></p>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <!-- ══ STATS ══ -->
                <section class="kl-panel" data-panel="stats">
                    <h2 class="kl-panel-title"><?php esc_html_e('Statistics & tracking', 'klantly'); ?></h2>

                    <?php
                    klantly_ui_toggle('klantly_track_pageviews', __('Track page views', 'klantly'),
                        __('Send anonymous page views to Klantly (opt-in). Respects the WP Consent API when a consent plugin is active.', 'klantly'), 0);
                    klantly_ui_toggle('klantly_track_visitor_id', __('Visitor cookie (klantly_vid)', 'klantly'),
                        __('Cross-session visitor recognition via an anonymous cookie. Only set with statistics consent when a consent plugin is active.', 'klantly'), 0);
                    klantly_ui_toggle('klantly_dashboard_widget', __('Dashboard statistics widget', 'klantly'),
                        __('Statistics on the WordPress dashboard', 'klantly'), 1);
                    ?>

                    <div class="kl-field kl-field-tiny kl-mt-14">
                        <label class="kl-label"><?php esc_html_e('Period', 'klantly'); ?></label>
                        <select name="klantly_stats_period" class="kl-select">
                            <?php foreach ([7 => __('7 days', 'klantly'), 30 => __('30 days', 'klantly'), 90 => __('90 days', 'klantly')] as $days => $label): ?>
                                <option value="<?php echo esc_attr( $days ); ?>" <?php selected($days, get_option('klantly_stats_period', 30)); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </section>

                <!-- ══ ADVANCED ══ -->
                <section class="kl-panel" data-panel="advanced">
                    <h2 class="kl-panel-title"><?php esc_html_e('Advanced', 'klantly'); ?></h2>
                    <?php
                    klantly_ui_toggle('klantly_debug', __('Debug mode', 'klantly'),
                        __('Log API errors to wp-content/debug.log', 'klantly'), 0);
                    ?>
                </section>

            </div><!-- /kl-panels -->
        </div><!-- /kl-layout -->

        <!-- Sticky save bar -->
        <div class="kl-save-bar">
            <button type="button" id="kl-save-btn" class="kl-btn kl-btn-primary"><?php esc_html_e('Save changes', 'klantly'); ?></button>
            <span id="kl-save-status" class="kl-save-status"></span>
        </div>

    <?php endif; ?>

</div><!-- /klantly-app -->
