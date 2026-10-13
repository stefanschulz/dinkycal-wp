/**
 * Editor side of dinkycal/event: pick one event (searchable), live preview of its card.
 *
 * No-build block: plain ES5 via wp.element.createElement.
 */
(function (blocks, element, serverSideRender, i18n, blockEditor, components, data) {
    var el = element.createElement;
    var __ = i18n.__;
    var useSelect = data.useSelect;
    var useState = element.useState;
    var InspectorControls = blockEditor.InspectorControls;
    var useBlockProps = blockEditor.useBlockProps;
    var PanelBody = components.PanelBody;
    var ComboboxControl = components.ComboboxControl;
    var SelectControl = components.SelectControl;
    var ToggleControl = components.ToggleControl;

    function label(record) {
        var title = record.title && record.title.rendered ? record.title.rendered : __('(no title)', 'dinkycal');
        var textarea = document.createElement('textarea');
        textarea.innerHTML = title; // decode entities such as &amp;
        return textarea.value;
    }

    blocks.registerBlockType('dinkycal/event', {
        edit: function (props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var blockProps = useBlockProps();
            var searchState = useState('');
            var search = searchState[0];
            var setSearch = searchState[1];

            var records = useSelect(function (select) {
                var query = { per_page: 20, status: 'publish', orderby: 'date', order: 'desc' };
                if (search) {
                    query.search = search;
                }
                return select('core').getEntityRecords('postType', 'dinkycal_event', query);
            }, [search]);

            var selected = useSelect(function (select) {
                return attributes.eventId ? select('core').getEntityRecord('postType', 'dinkycal_event', attributes.eventId) : null;
            }, [attributes.eventId]);

            var options = (records || []).map(function (record) {
                return { value: record.id, label: label(record) };
            });

            if (selected && !options.some(function (option) { return option.value === selected.id; })) {
                options.unshift({ value: selected.id, label: label(selected) });
            }

            function toggle(name, text) {
                return el(ToggleControl, {
                    label: text,
                    checked: !!attributes[name],
                    onChange: function (value) {
                        var change = {};
                        change[name] = value;
                        setAttributes(change);
                    }
                });
            }

            var preview = attributes.eventId
                ? el(serverSideRender, {
                    block: 'dinkycal/event',
                    attributes: attributes,
                    EmptyResponsePlaceholder: function () {
                        return el('p', { className: 'dinkycal-placeholder' }, __('This event is not public (draft, trashed or deleted). The page shows nothing here.', 'dinkycal'));
                    }
                })
                : el('p', { className: 'dinkycal-placeholder' }, __('Choose an event in the sidebar.', 'dinkycal'));

            return el(
                element.Fragment,
                null,
                el(
                    InspectorControls,
                    null,
                    el(
                        PanelBody,
                        { title: __('Event', 'dinkycal'), initialOpen: true },
                        el(ComboboxControl, {
                            label: __('Event', 'dinkycal'),
                            help: __('Type to search the title.', 'dinkycal'),
                            value: attributes.eventId || null,
                            options: options,
                            onFilterValueChange: function (value) { setSearch(value); },
                            onChange: function (value) { setAttributes({ eventId: value ? parseInt(value, 10) : 0 }); }
                        }),
                        toggle('showPerformers', __('Show performers', 'dinkycal')),
                        toggle('showImage', __('Show featured image', 'dinkycal')),
                        toggle('showDetailsLink', __('Show "Info" link', 'dinkycal')),
                        el(SelectControl, {
                            label: __('Heading level of the title', 'dinkycal'),
                            value: String(attributes.headingLevel),
                            options: ['2', '3', '4', '5'].map(function (level) { return { label: 'H' + level, value: level }; }),
                            onChange: function (value) { setAttributes({ headingLevel: parseInt(value, 10) }); }
                        })
                    )
                ),
                el('div', blockProps, preview)
            );
        },
        save: function () {
            return null;
        }
    });
}(window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.i18n, window.wp.blockEditor, window.wp.components, window.wp.data));
