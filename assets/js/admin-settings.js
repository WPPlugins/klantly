/* global klantlyAdmin, jQuery */
(function ($) {
    'use strict';

    var nonce   = klantlyAdmin.nonce;
    var ajaxurl = klantlyAdmin.ajaxurl;
    var i18n    = klantlyAdmin.i18n || {};

    // ── Tab navigation ───────────────────────────────────────────────────
    function activatePanel(name) {
        $('.kl-nav-item').removeClass('is-active');
        $('.kl-nav-item[data-panel="' + name + '"]').addClass('is-active');
        $('.kl-panel').removeClass('is-active');
        $('.kl-panel[data-panel="' + name + '"]').addClass('is-active');
        // Remember last panel
        try { localStorage.setItem('klantly_panel', name); } catch (e) {}
    }

    $(document).on('click', '.kl-nav-item', function () {
        activatePanel($(this).data('panel'));
    });

    // Overview cards jump to their panel
    $(document).on('click', '.kl-overview-card', function () {
        var target = $(this).data('goto');
        if (target) activatePanel(target);
    });

    // Restore last active panel on load
    (function restorePanel() {
        var saved;
        try { saved = localStorage.getItem('klantly_panel'); } catch (e) {}
        if (saved && $('.kl-nav-item[data-panel="' + saved + '"]').length) {
            activatePanel(saved);
        }
    })();

    // ── Connect with Klantly (popup) ─────────────────────────────────────
    var connectPopup = null;
    var connectPollTimer = null;

    function openConnectPopup(url) {
        var w = 540, h = 680;
        var left = Math.max(0, (screen.width  - w) / 2);
        var top  = Math.max(0, (screen.height - h) / 2);
        connectPopup = window.open(
            url,
            'klantly_connect',
            'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top +
            ',toolbar=0,menubar=0,location=0,status=0,scrollbars=1,resizable=1'
        );

        // Poll: if the user closed the popup manually without completing,
        // reload so the page reflects whatever state we ended up in.
        connectPollTimer = setInterval(function () {
            if (connectPopup && connectPopup.closed) {
                clearInterval(connectPollTimer);
                connectPopup = null;
                // Reload the parent page whenever the popup closes —
                // this is the reliable fallback when postMessage doesn't arrive.
                window.location.reload();
            }
        }, 500);
    }

    // Listen for the popup's postMessage on success/failure
    window.addEventListener('message', function (event) {
        // De popup is onze eigen wp-admin-pagina: alleen berichten van exact
        // dezelfde origin tellen (het commentaar beloofde dit al, de check
        // ontbrak).
        if (event.origin !== window.location.origin) return;
        if (event.data === 'klantly_connected') {
            clearInterval(connectPollTimer);
            if (connectPopup && !connectPopup.closed) connectPopup.close();
            connectPopup = null;
            window.location.reload();
        }
        if (event.data === 'klantly_connect_failed') {
            clearInterval(connectPollTimer);
            if (connectPopup && !connectPopup.closed) connectPopup.close();
            connectPopup = null;
            $('#kl-connect-btn').prop('disabled', false);
            $('#kl-connect-spinner').hide();
            $('#kl-connect-btn span:last-child').text(i18n.connect || 'Connect with Klantly');
            $('#kl-connect-waiting').hide();
            $('#kl-connect-error').show();
        }
    });

    $(document).on('click', '#kl-connect-btn', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $('#kl-connect-spinner').show();
        $('#kl-connect-btn span:last-child').text(i18n.busy || 'Working…');
        $('#kl-connect-error').hide();

        $.post(ajaxurl, { action: 'klantly_initiate_connect', _ajax_nonce: nonce }, function (res) {
            if (res.success && res.data && res.data.url) {
                $('#kl-connect-waiting').show();
                openConnectPopup(res.data.url);
            } else {
                $btn.prop('disabled', false);
                $('#kl-connect-spinner').hide();
                $('#kl-connect-btn span:last-child').text(i18n.connect || 'Connect with Klantly');
            }
        }).fail(function () {
            $btn.prop('disabled', false);
            $('#kl-connect-spinner').hide();
            $('#kl-connect-btn span:last-child').text(i18n.connect || 'Connect with Klantly');
        });
    });

    // ── Page picker: load pages and toggle visibility ────────────────
    var pagesLoaded = false;

    function loadPages() {
        if (pagesLoaded) return;
        pagesLoaded = true;

        var $select   = $('#kl-page-multiselect');
        var $hidden   = $('#kl-chat-pages-hidden');
        var selected  = ($hidden.val() || '').split(',').map(function(v){ return v.trim(); }).filter(Boolean);

        $.post(ajaxurl, { action: 'klantly_get_pages', _ajax_nonce: nonce }, function(res) {
            var pages = (res.success && res.data) ? res.data : [];
            $select.empty();
            $.each(pages, function(_, p) {
                var $opt = $('<option>').val(p.id).text(p.title);
                if (selected.indexOf(String(p.id)) !== -1) $opt.prop('selected', true);
                $select.append($opt);
            });
        });
    }

    function updateHiddenFromMultiselect() {
        var ids = $('#kl-page-multiselect').val() || [];
        $('#kl-chat-pages-hidden').val(ids.join(','));
    }

    function togglePagePicker() {
        var scope = $('#klantly_chat_scope').val();
        // Both 'specific' and 'exclude' use the page list.
        if (scope === 'specific' || scope === 'exclude') {
            $('#kl-page-picker-wrap').show();
            loadPages();
        } else {
            $('#kl-page-picker-wrap').hide();
        }
    }

    $('#klantly_chat_scope').on('change', togglePagePicker);
    $(document).on('change', '#kl-page-multiselect', updateHiddenFromMultiselect);

    // Init on page load
    togglePagePicker();

    // ── Disconnect ────────────────────────────────────────────────────────
    $(document).on('click', '#kl-disconnect-btn', function () {
        if (!window.confirm(i18n.confirmDisconnect || 'Are you sure you want to remove the connection?')) return;

        $.post(ajaxurl, { action: 'klantly_disconnect', _ajax_nonce: nonce }, function () {
            window.location.reload();
        });
    });

    // ── Save settings ─────────────────────────────────────────────────────
    $(document).on('click', '#kl-save-btn', function () {
        var $btn    = $(this);
        var $status = $('#kl-save-status');

        $btn.prop('disabled', true).text(i18n.saving || 'Saving…');
        $status.removeClass('saved error').hide();

        var data = { action: 'klantly_save_settings', _ajax_nonce: nonce };

        // Collect all form fields
        $('#kl-settings-form').find('input, select').each(function () {
            var el = $(this);
            var name = el.attr('name');
            if (!name) return;

            if (el.is('[type=checkbox]')) {
                data[name] = el.is(':checked') ? '1' : '0';
            } else {
                data[name] = el.val();
            }
        });

        $.post(ajaxurl, data, function (res) {
            if (res.success) {
                $status.addClass('saved').text(i18n.saved || '✓ Saved').show();
                setTimeout(function () { $status.fadeOut(); }, 2500);
            } else {
                $status.addClass('error').text(i18n.saveFailed || 'Saving failed').show();
            }
        }).fail(function () {
            $status.addClass('error').text(i18n.saveFailed || 'Saving failed').show();
        }).always(function () {
            $btn.prop('disabled', false).text(i18n.save || 'Save changes');
        });
    });

    // ── Copy shortcode ────────────────────────────────────────────────────
    $(document).on('click', '.kl-copy-btn', function () {
        var $btn  = $(this);
        var text  = $btn.closest('.kl-shortcode').find('code').text();

        navigator.clipboard.writeText(text).then(function () {
            var orig = $btn.text();
            $btn.addClass('copied').text(i18n.copied || 'Copied!');
            setTimeout(function () { $btn.removeClass('copied').text(orig); }, 2000);
        });
    });

    // ── Auto-dismiss notices ───────────────────────────────────────────────
    setTimeout(function () {
        $('.kl-notice[data-auto-dismiss]').fadeOut(400);
    }, 4000);

}(jQuery));
