/* Klantly Gutenberg Blocks */
(function (blocks, element, blockEditor, components) {
    var el = element.createElement;
    var registerBlock  = blocks.registerBlockType;
    var InspectorControls = blockEditor.InspectorControls;
    var PanelBody     = components.PanelBody;
    var SelectControl = components.SelectControl;
    var TextControl   = components.TextControl;
    var ToggleControl = components.ToggleControl;

    var data     = window.klantlyBlocks || {};
    var LOGO     = data.logoUrl  || '';
    var FORMS    = data.forms    || [];
    var CATALOGS = data.catalogs || [];
    var APPT     = data.appt     || {};
    var SERVICE  = data.service  || {};
    var NEWSLETTER = data.newsletter || {};
    var T        = data.i18n     || {};

    function t(key, fallback) {
        return T[key] || fallback;
    }

    function Logo() {
        return LOGO ? el('img', {
            src: LOGO, width: 20, height: 20,
            style: { borderRadius: '5px', verticalAlign: 'middle', marginRight: '6px' }
        }) : null;
    }

    function Placeholder(props) {
        return el('div', {
            style: {
                background: '#eff6ff', border: '2px dashed #bfdbfe',
                borderRadius: '8px', padding: '20px 20px 16px', color: '#1e40af'
            }
        },
            el('div', { style: { fontWeight: '700', fontSize: '13px', marginBottom: '8px', display: 'flex', alignItems: 'center' } },
                el(Logo), props.title
            ),
            el('div', { style: { fontSize: '12px', color: '#3730a3', lineHeight: '1.5' } }, props.desc)
        );
    }

    function itemLabel(item) {
        return item.name || item.title || item.id || '?';
    }

    // Popup widget is handled automatically by embed-runtime.js — not a selectable block element
    function buildEmbedOptions() {
        var options = [{ label: t('cfgChooseOption', '— Choose an element —'), value: '' }];
        FORMS.forEach(function (f) {
            options.push({ label: '📋 ' + itemLabel(f), value: 'form:' + f.id });
        });
        CATALOGS.forEach(function (c) {
            options.push({ label: '🗂 ' + itemLabel(c), value: 'catalog:' + c.id });
        });
        return options;
    }

    function selectedLabelFor(val) {
        if (val.indexOf('form:') === 0) {
            var id = val.replace('form:', '');
            var f = FORMS.find(function (x) { return x.id === id; });
            return '📋 ' + (f ? itemLabel(f) : id);
        }
        if (val.indexOf('catalog:') === 0) {
            var cid = val.replace('catalog:', '');
            var c = CATALOGS.find(function (x) { return x.id === cid; });
            return '🗂 ' + (c ? itemLabel(c) : cid);
        }
        return '';
    }

    /* ══ Chat Widget ══════════════════════════════════════════════════ */
    registerBlock('klantly/chat-widget', {
        title: 'Klantly — ' + t('chatTitle', 'Chat widget'),
        category: 'widgets',
        icon: el('svg', { viewBox: '0 0 24 24' }, el('path', { fill: '#2563eb', d: 'M5 2h3.5v8L14 2h4.5L12 11l7 11h-4.5L9 13v9H5V2z' })),
        attributes: { show_on_this_page: { type: 'boolean', default: true } },
        edit: function (props) {
            return el('div', {},
                el(InspectorControls, {},
                    el(PanelBody, { title: t('chatTitle', 'Chat widget'), initialOpen: true },
                        el(ToggleControl, {
                            label: t('chatToggle', 'Show chat on this page'),
                            checked: props.attributes.show_on_this_page,
                            onChange: function (v) { props.setAttributes({ show_on_this_page: v }); }
                        })
                    )
                ),
                el(Placeholder, {
                    title: t('chatTitle', 'Chat widget'),
                    desc: t('chatDesc', 'The chat button appears via automatic injection.')
                })
            );
        },
        save: function () { return null; }
    });

    /* ══ Appointment Widget ═══════════════════════════════════════════ */
    registerBlock('klantly/appointment-widget', {
        title: 'Klantly — ' + t('apptTitle', 'Appointment booking'),
        category: 'widgets',
        icon: el('svg', { viewBox: '0 0 24 24' }, el('path', { fill: '#16a34a', d: 'M19 3h-1V1h-2v2H8V1H6v2H5C3.9 3 3 3.9 3 5v16c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 18H5V8h14v13zM7 10h5v5H7z' })),
        // Wide/Full width buttons in the toolbar. The PHP render callback emits
        // the matching wrapper class; see Klantly_Embed::wrapper_attributes().
        // className: false keeps the markup of an unaligned block unchanged.
        supports: { align: ['wide', 'full'], className: false },
        attributes: {
            // Always inline (embeds the booking form here). The floating popup button
            // is a site-wide setting in the plugin, not a per-block option.
            // Language is a plugin-wide setting, resolved live at render time.
            max_width: { type: 'string', default: '100%' }
        },
        edit: function (props) {
            var a = props.attributes;
            var defLang = (APPT && APPT.defaultLang) || 'auto';

            return el('div', {},
                el(InspectorControls, {},
                    el(PanelBody, { title: t('apptSettings', 'Settings'), initialOpen: true },
                        el(TextControl, {
                            label: t('apptMaxWidth', 'Maximum width'),
                            // A single CSS length; anything else falls back to 100% on render.
                            help: '100% \u00b7 640px \u00b7 40rem',
                            placeholder: '100%',
                            value: a.max_width,
                            onChange: function (v) { props.setAttributes({ max_width: v }); }
                        }),
                        el('p', { style: { fontSize: '12px', color: '#6b7280', marginTop: '8px', lineHeight: '1.5' } },
                            t('apptNote', 'Places the booking form here. Language setting: %s.').replace('%s', defLang.toUpperCase())
                        )
                    )
                ),
                el(Placeholder, {
                    title: t('apptTitle', 'Appointment booking'),
                    desc: el('span', {}, t('cfgShortcode', 'Shortcode:'), ' ', el('code', {}, '[klantly_appointment]'))
                })
            );
        },
        save: function () { return null; }
    });

    /* ══ Service requests (inline form) ══════════════════════════════ */
    registerBlock('klantly/service-widget', {
        title: 'Klantly — ' + t('svcTitle', 'Service requests'),
        category: 'widgets',
        icon: el('svg', { viewBox: '0 0 24 24' }, el('path', { fill: '#ea580c', d: 'M22.7 19l-9.1-9.1c.9-2.3.4-5-1.5-6.9-2-2-5-2.4-7.4-1.3L9 6 6 9 1.6 4.7C.4 7.1.9 10.1 2.9 12.1c1.9 1.9 4.6 2.4 6.9 1.5l9.1 9.1c.4.4 1 .4 1.4 0l2.3-2.3c.5-.4.5-1.1.1-1.4z' })),
        attributes: {
            // Always inline (embeds the service-request form here). The floating popup
            // button is managed in Klantly, not per block.
            // Language is a plugin-wide setting, resolved live at render time.
            max_width: { type: 'string', default: '' },
            align:     { type: 'string', default: '' }
        },
        edit: function (props) {
            var a = props.attributes;
            var defLang = (SERVICE && SERVICE.defaultLang) || 'auto';

            return el('div', {},
                el(InspectorControls, {},
                    el(PanelBody, { title: t('svcSettings', 'Settings'), initialOpen: true },
                        el(TextControl, {
                            label: t('svcMaxWidth', 'Maximum width'),
                            // A single CSS length; anything else is dropped on render and the
                            // widget keeps its own default width.
                            help: '640px \u00b7 100% \u00b7 40rem',
                            placeholder: '640px',
                            value: a.max_width,
                            onChange: function (v) { props.setAttributes({ max_width: v }); }
                        }),
                        el(SelectControl, {
                            label: t('svcAlign', 'Alignment'),
                            value: a.align || '',
                            options: [
                                { label: t('svcAlignCenter', 'Centered'), value: '' },
                                { label: t('svcAlignLeft',   'Left'),     value: 'left' }
                            ],
                            onChange: function (v) { props.setAttributes({ align: v }); }
                        }),
                        el('p', { style: { fontSize: '12px', color: '#6b7280', marginTop: '8px', lineHeight: '1.5' } },
                            t('svcNote', 'Places the service-request form here. Language setting: %s.').replace('%s', defLang.toUpperCase())
                        )
                    )
                ),
                el(Placeholder, {
                    title: t('svcTitle', 'Service requests'),
                    desc: el('span', {}, t('cfgShortcode', 'Shortcode:'), ' ', el('code', {}, '[klantly_service]'))
                })
            );
        },
        save: function () { return null; }
    });

    /* ══ Newsletter signup (inline form) ═════════════════════════════ */
    registerBlock('klantly/newsletter-signup', {
        title: 'Klantly — ' + t('nlTitle', 'Newsletter signup'),
        category: 'widgets',
        icon: el('svg', { viewBox: '0 0 24 24' }, el('path', { fill: '#2563eb', d: 'M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4.2-8 5-8-5V6l8 5 8-5v2.2z' })),
        attributes: {
            // Design, texts and on/off are managed in Klantly, not per block.
            // Language is a plugin-wide setting, resolved live at render time.
            max_width: { type: 'string', default: '' },
            align:     { type: 'string', default: '' }
        },
        edit: function (props) {
            var a = props.attributes;
            var defLang = (NEWSLETTER && NEWSLETTER.defaultLang) || 'auto';
            var off = NEWSLETTER && NEWSLETTER.enabled === false;

            return el('div', {},
                el(InspectorControls, {},
                    el(PanelBody, { title: t('nlSettings', 'Settings'), initialOpen: true },
                        el(TextControl, {
                            label: t('nlMaxWidth', 'Maximum width'),
                            // A single CSS length; anything else is dropped on render and the
                            // form keeps its own default width.
                            help: '480px \u00b7 100% \u00b7 30rem',
                            placeholder: '480px',
                            value: a.max_width,
                            onChange: function (v) { props.setAttributes({ max_width: v }); }
                        }),
                        el(SelectControl, {
                            label: t('nlAlign', 'Alignment'),
                            value: a.align || '',
                            options: [
                                { label: t('nlAlignCenter', 'Centered'), value: '' },
                                { label: t('nlAlignLeft',   'Left'),     value: 'left' }
                            ],
                            onChange: function (v) { props.setAttributes({ align: v }); }
                        }),
                        el('p', { style: { fontSize: '12px', color: '#6b7280', marginTop: '8px', lineHeight: '1.5' } },
                            t('nlNote', 'Places the newsletter signup form here. Design and texts are managed in Klantly. Language setting: %s.').replace('%s', defLang.toUpperCase())
                        )
                    )
                ),
                el(Placeholder, {
                    title: t('nlTitle', 'Newsletter signup'),
                    desc: el('span', {},
                        off ? el('strong', { style: { display: 'block', marginBottom: '4px' } }, t('nlOff', 'The form is switched off in Klantly, so visitors see nothing here.')) : null,
                        t('cfgShortcode', 'Shortcode:'), ' ', el('code', {}, '[klantly_newsletter]')
                    )
                })
            );
        },
        save: function () { return null; }
    });

    /* ══ Configurator (inline embed) ═════════════════════════════════ */
    registerBlock('klantly/configurator-form', {
        title: 'Klantly — ' + t('cfgTitle', 'Configurator'),
        category: 'widgets',
        icon: el('svg', { viewBox: '0 0 24 24' }, el('path', { fill: '#7c3aed', d: 'M12 15.5A3.5 3.5 0 018.5 12 3.5 3.5 0 0112 8.5a3.5 3.5 0 013.5 3.5 3.5 3.5 0 01-3.5 3.5m7.43-2.92c.04-.36.07-.73.07-1.08s-.03-.73-.07-1.08l2.27-1.79c.2-.16.26-.44.13-.67l-2.16-3.74c-.12-.22-.39-.3-.61-.22l-2.69 1.08c-.56-.43-1.16-.78-1.83-1.04L14 3.39c-.04-.24-.26-.39-.5-.39h-3c-.24 0-.46.15-.5.39L9.57 5.04c-.67.26-1.27.62-1.83 1.04L5.05 5a.48.48 0 00-.61.22L2.28 8.96a.47.47 0 00.13.67l2.27 1.79c-.04.35-.07.72-.07 1.08s.03.73.07 1.08l-2.27 1.79c-.2.16-.26.44-.13.67l2.16 3.74c.12.22.39.3.61.22l2.69-1.08c.56.43 1.16.78 1.83 1.04l.41 1.65c.04.24.26.39.5.39h3c.24 0 .46-.15.5-.39l.41-1.65c.67-.26 1.27-.62 1.83-1.04l2.69 1.08c.22.08.49 0 .61-.22l2.16-3.74c.12-.23.07-.51-.13-.67l-2.27-1.79z' })),
        // Wide/Full width buttons in the toolbar. The PHP render callback emits
        // the matching wrapper class; see Klantly_Embed::wrapper_attributes().
        // className: false keeps the markup of an unaligned block unchanged.
        supports: { align: ['wide', 'full'], className: false },
        attributes: {
            embed_value:  { type: 'string', default: '' },
            language:     { type: 'string', default: '' },
            show_menu:    { type: 'boolean', default: false },
            show_footer:  { type: 'boolean', default: false },
            show_reviews: { type: 'boolean', default: false }
        },
        edit: function (props) {
            var a   = props.attributes;
            var val = a.embed_value || '';
            var embedOptions = buildEmbedOptions();

            return el('div', {},
                el(InspectorControls, {},
                    el(PanelBody, { title: t('cfgChoose', 'Choose an element'), initialOpen: true },
                        embedOptions.length > 1
                            ? el(SelectControl, {
                                label: t('cfgChoose', 'Choose an element'),
                                value: val,
                                options: embedOptions,
                                onChange: function (v) { props.setAttributes({ embed_value: v }); }
                              })
                            : el('p', { style: { fontSize: '12px', color: '#9ca3af' } },
                                t('cfgEmpty', 'No elements found. Refresh the connection.')
                              ),
                        el(ToggleControl, {
                            label: t('cfgShowReviews', 'Show customer reviews'),
                            checked: !!a.show_reviews,
                            onChange: function (v) { props.setAttributes({ show_reviews: v }); }
                        }),
                        el(ToggleControl, {
                            label: t('cfgShowMenu', 'Show company menu'),
                            checked: !!a.show_menu,
                            onChange: function (v) { props.setAttributes({ show_menu: v }); }
                        }),
                        el(ToggleControl, {
                            label: t('cfgShowFooter', 'Show company footer'),
                            checked: !!a.show_footer,
                            onChange: function (v) { props.setAttributes({ show_footer: v }); }
                        }),
                        el('p', { style: { fontSize: '12px', color: '#9ca3af', margin: '4px 0' } },
                            t('cfgHeightNote', 'The height is determined automatically by the configurator.')
                        )
                    )
                ),
                val
                    ? el(Placeholder, {
                        title: t('cfgTitle', 'Configurator') + ' — ' + selectedLabelFor(val),
                        desc: ''
                      })
                    : el(Placeholder, {
                        title: t('cfgTitle', 'Configurator'),
                        desc: t('cfgPickInPanel', 'Choose an element in the settings panel →')
                      })
            );
        },
        save: function () { return null; }
    });

    /* ══ Configurator button (opens full-screen overlay) ═════════════ */
    registerBlock('klantly/configurator-button', {
        title: 'Klantly — ' + t('btnTitle', 'Configurator button'),
        category: 'widgets',
        icon: el('svg', { viewBox: '0 0 24 24' }, el('path', { fill: '#7c3aed', d: 'M20 6H4c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2zm0 10H4V8h16v8z' })),
        attributes: {
            embed_value: { type: 'string', default: '' },
            text:        { type: 'string', default: '' },
            color:       { type: 'string', default: '#2563eb' }
        },
        edit: function (props) {
            var a = props.attributes;
            var embedOptions = buildEmbedOptions();
            var label = a.text || t('btnTextDefault', 'Configure and get a quote');

            return el('div', {},
                el(InspectorControls, {},
                    el(PanelBody, { title: t('btnTitle', 'Configurator button'), initialOpen: true },
                        embedOptions.length > 1
                            ? el(SelectControl, {
                                label: t('cfgChoose', 'Choose an element'),
                                value: a.embed_value || '',
                                options: embedOptions,
                                onChange: function (v) { props.setAttributes({ embed_value: v }); }
                              })
                            : el('p', { style: { fontSize: '12px', color: '#9ca3af' } },
                                t('cfgEmpty', 'No elements found. Refresh the connection.')
                              ),
                        el(TextControl, {
                            label: t('btnText', 'Button text'),
                            value: a.text,
                            placeholder: t('btnTextDefault', 'Configure and get a quote'),
                            onChange: function (v) { props.setAttributes({ text: v }); }
                        }),
                        el(TextControl, {
                            label: t('btnColor', 'Button color'),
                            value: a.color,
                            onChange: function (v) { props.setAttributes({ color: v }); }
                        }),
                        el('p', { style: { fontSize: '12px', color: '#6b7280', marginTop: '6px' } },
                            t('btnDesc', 'A button that opens the chosen form full-screen when clicked.')
                        )
                    )
                ),
                el('div', { style: { textAlign: 'center' } },
                    el('span', {
                        style: {
                            display: 'inline-block', background: a.color || '#2563eb', color: '#fff',
                            fontWeight: '600', fontSize: '15px', padding: '12px 26px', borderRadius: '10px'
                        }
                    }, label)
                )
            );
        },
        save: function () { return null; }
    });

}(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components));
