/**
 * Editor side of dinkycal/events.
 *
 * No-build block: plain ES5 via wp.element.createElement, no JSX/webpack. The block is rendered on the
 * server (see render.php); the editor shows that live preview plus the settings in the sidebar.
 */
(function (blocks, element, serverSideRender, i18n, blockEditor, components, data) {
    var el = element.createElement;
    var __ = i18n.__;
    var useSelect = data.useSelect;
    var InspectorControls = blockEditor.InspectorControls;
    var useBlockProps = blockEditor.useBlockProps;
    var PanelBody = components.PanelBody;
    var SelectControl = components.SelectControl;
    var TextControl = components.TextControl;
    var ToggleControl = components.ToggleControl;
    var RangeControl = components.RangeControl;

    blocks.registerBlockType('dinkycal/events', {
        edit: function (props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var blockProps = useBlockProps();

            var terms = useSelect(function (select) {
                return select('core').getEntityRecords('taxonomy', 'dinkycal_category', { per_page: 100 });
            }, []);

            var categoryOptions = [{ label: __('All categories', 'dinkycal'), value: '' }].concat(
                (terms || []).map(function (term) {
                    return { label: term.name, value: term.slug };
                })
            );

            function toggle(name, label, help) {
                return el(ToggleControl, {
                    label: label,
                    help: help,
                    checked: !!attributes[name],
                    onChange: function (value) {
                        var change = {};
                        change[name] = value;
                        setAttributes(change);
                    }
                });
            }

            var panels = [
                el(
                    PanelBody,
                    { key: 'content', title: __('Events', 'dinkycal'), initialOpen: true },
                    el(SelectControl, {
                        label: __('Show', 'dinkycal'),
                        value: attributes.scope,
                        options: [
                            { label: __('Upcoming events', 'dinkycal'), value: 'upcoming' },
                            { label: __('Past events (archive)', 'dinkycal'), value: 'past' }
                        ],
                        onChange: function (value) { setAttributes({ scope: value }); }
                    }),
                    el(SelectControl, {
                        label: __('Category', 'dinkycal'),
                        value: attributes.category,
                        options: categoryOptions,
                        onChange: function (value) { setAttributes({ category: value }); }
                    }),
                    toggle('clubOnly', __('Club events only', 'dinkycal')),
                    el(TextControl, {
                        label: __('Tag (address)', 'dinkycal'),
                        help: __('Only events with this tag, for example open-air.', 'dinkycal'),
                        value: attributes.tag,
                        onChange: function (value) { setAttributes({ tag: value }); }
                    }),
                    el(RangeControl, {
                        label: __('Number of events', 'dinkycal'),
                        value: attributes.limit,
                        min: 1,
                        max: 100,
                        onChange: function (value) { setAttributes({ limit: value || 5 }); }
                    })
                ),
                el(
                    PanelBody,
                    { key: 'display', title: __('Display', 'dinkycal'), initialOpen: false },
                    el(SelectControl, {
                        label: __('Layout', 'dinkycal'),
                        value: attributes.layout,
                        options: [
                            { label: __('List', 'dinkycal'), value: 'list' },
                            { label: __('Cards', 'dinkycal'), value: 'cards' }
                        ],
                        onChange: function (value) { setAttributes({ layout: value }); }
                    }),
                    toggle('groupByMonth', __('Group by month', 'dinkycal')),
                    toggle('showPerformers', __('Show performers', 'dinkycal')),
                    toggle('showImage', __('Show featured image', 'dinkycal')),
                    toggle('showDetailsLink', __('Show "Info" link', 'dinkycal'))
                ),
                el(
                    PanelBody,
                    { key: 'filters', title: __('Filters and pages', 'dinkycal'), initialOpen: false },
                    toggle('showFilter', __('Show filter links and date range', 'dinkycal')),
                    toggle('showSearch', __('Show search field', 'dinkycal')),
                    toggle('showPagination', __('Show page links', 'dinkycal'))
                )
            ];

            return el(
                element.Fragment,
                null,
                el(InspectorControls, null, panels),
                el('div', blockProps, el(serverSideRender, { block: 'dinkycal/events', attributes: attributes }))
            );
        },
        save: function () {
            return null;
        }
    });
}(window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.i18n, window.wp.blockEditor, window.wp.components, window.wp.data));
