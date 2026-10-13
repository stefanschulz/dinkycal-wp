/**
 * Editor side of dinkycal/event-single: a placeholder (the real output depends on the event being shown).
 *
 * No-build block: plain ES5 via wp.element.createElement.
 */
(function (blocks, element, i18n, blockEditor) {
    var el = element.createElement;
    var __ = i18n.__;

    blocks.registerBlockType('dinkycal/event-single', {
        edit: function () {
            var blockProps = blockEditor.useBlockProps({ className: 'dinkycal-placeholder' });

            return el(
                'div',
                blockProps,
                el('strong', null, __('Event details', 'dinkycal')),
                el('p', null, __('Title, date, venue, performers, tickets, description and further events of the event are shown here.', 'dinkycal'))
            );
        },
        save: function () {
            return null;
        }
    });
}(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor));
