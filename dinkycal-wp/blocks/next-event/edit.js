/**
 * Editor side of dinkycal/next-event.
 *
 * No-build block: plain ES5 via wp.element.createElement. The card is rendered on the server; the editor
 * shows that live preview, or a hint when there is no upcoming event (the page then shows nothing).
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

    blocks.registerBlockType('dinkycal/next-event', {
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

            function toggle(name, label) {
                return el(ToggleControl, {
                    label: label,
                    checked: !!attributes[name],
                    onChange: function (value) {
                        var change = {};
                        change[name] = value;
                        setAttributes(change);
                    }
                });
            }

            return el(
                element.Fragment,
                null,
                el(
                    InspectorControls,
                    null,
                    el(
                        PanelBody,
                        { title: __('Next event', 'dinkycal'), initialOpen: true },
                        el(TextControl, {
                            label: __('Label above the card', 'dinkycal'),
                            help: __('Leave empty for "Next event".', 'dinkycal'),
                            value: attributes.label,
                            onChange: function (value) { setAttributes({ label: value }); }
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
                        toggle('showPerformers', __('Show performers', 'dinkycal')),
                        toggle('showDetailsLink', __('Show "Details" button', 'dinkycal')),
                        el(SelectControl, {
                            label: __('Heading level of the title', 'dinkycal'),
                            value: String(attributes.headingLevel),
                            options: ['2', '3', '4', '5'].map(function (level) { return { label: 'H' + level, value: level }; }),
                            onChange: function (value) { setAttributes({ headingLevel: parseInt(value, 10) }); }
                        })
                    )
                ),
                el(
                    'div',
                    blockProps,
                    el(serverSideRender, {
                        block: 'dinkycal/next-event',
                        attributes: attributes,
                        EmptyResponsePlaceholder: function () {
                            return el('p', { className: 'dinkycal-placeholder' }, __('There is no upcoming event. The page shows nothing here until there is one.', 'dinkycal'));
                        }
                    })
                )
            );
        },
        save: function () {
            return null;
        }
    });
}(window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.i18n, window.wp.blockEditor, window.wp.components, window.wp.data));
