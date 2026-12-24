/**
 * DinkyCal WP - event edit screen enhancements (vanilla JS, no build).
 *
 * Everything works without this script; it only adds comfort:
 * - repeatable info-link rows (add / remove)
 * - the custom notice text field only shows when a notice is selected
 * - block editor: reload after saving an event that has no date or category, so the server-side
 *   "back to draft" and its message become visible
 */
(function () {
    'use strict';

    var config = window.dinkycalEvent || { maxLinks: 8, blockEditor: false };

    function initLinks() {
        var container = document.querySelector('[data-dinkycal-links]');
        var template = document.getElementById('dinkycal-link-template');
        var addButton = document.querySelector('[data-dinkycal-add-link]');

        if (!container || !template || !addButton) {
            return;
        }

        var nextIndex = container.querySelectorAll('.dinkycal-link-row').length;

        function rows() {
            return container.querySelectorAll('.dinkycal-link-row');
        }

        function refresh() {
            addButton.hidden = rows().length >= config.maxLinks;
            rows().forEach(function (row) {
                var remove = row.querySelector('.dinkycal-remove');
                if (remove) {
                    remove.hidden = false;
                }
            });
        }

        addButton.addEventListener('click', function () {
            if (rows().length >= config.maxLinks) {
                return;
            }
            var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
            var holder = document.createElement('div');
            holder.innerHTML = html;
            var row = holder.firstElementChild;
            container.appendChild(row);
            refresh();
            var input = row.querySelector('input');
            if (input) {
                input.focus();
            }
        });

        container.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof Element) || !target.matches('[data-dinkycal-remove-link]')) {
                return;
            }
            var row = target.closest('.dinkycal-link-row');
            if (!row) {
                return;
            }
            // Keep one (empty) row so the form always offers an input.
            if (rows().length === 1) {
                row.querySelectorAll('input').forEach(function (input) {
                    input.value = '';
                });
            } else {
                row.remove();
            }
            refresh();
            addButton.focus();
        });

        refresh();
    }

    function initNotice() {
        var select = document.querySelector('[data-dinkycal-notice]');
        var textWrap = document.querySelector('[data-dinkycal-notice-text]');

        if (!select || !textWrap) {
            return;
        }

        var hint = document.createElement('p');
        hint.className = 'description dinkycal-cancelled-hint';
        hint.hidden = true;
        hint.setAttribute('role', 'status');
        hint.textContent = config.cancelledHint || '';
        textWrap.parentNode.insertBefore(hint, textWrap);

        function update() {
            textWrap.hidden = select.value === '';
            hint.hidden = select.value !== 'cancelled' || !config.cancelledHint;
        }

        select.addEventListener('change', update);
        update();
    }

    function initBlockEditorReload() {
        if (!config.blockEditor || !window.wp || !window.wp.data) {
            return;
        }

        var wasSaving = false;

        window.wp.data.subscribe(function () {
            var editor = window.wp.data.select('core/editor');
            if (!editor) {
                return;
            }

            var saving = editor.isSavingPost() && !editor.isAutosavingPost();
            var metaBoxes = window.wp.data.select('core/edit-post');
            var savingMetaBoxes = metaBoxes && metaBoxes.isSavingMetaBoxes ? metaBoxes.isSavingMetaBoxes() : false;

            if (wasSaving && !saving && !savingMetaBoxes) {
                var dateField = document.getElementById('dinkycal-date_from');
                var categoryField = document.getElementById('dinkycal-category');
                var status = editor.getCurrentPostAttribute('status');
                var noDate = dateField && dateField.value === '';
                var noCategory = categoryField && categoryField.options.length > 1 && categoryField.value === '0';

                if ((noDate || noCategory) && status === 'publish') {
                    window.location.reload();
                }
            }

            wasSaving = saving || savingMetaBoxes;
        });
    }

    /**
     * Venue screen: the block editor saves meta boxes in the background and does not reload, so messages
     * queued by the server (for example "possible duplicate") are fetched after saving and shown as snackbars.
     */
    function initPendingNotices() {
        if (!config.venueScreen || !window.wp || !window.wp.data) {
            return;
        }

        var wasSaving = false;

        window.wp.data.subscribe(function () {
            var editor = window.wp.data.select('core/editor');
            var editPost = window.wp.data.select('core/edit-post');
            if (!editor) {
                return;
            }

            var saving = (editor.isSavingPost() && !editor.isAutosavingPost()) || (editPost && editPost.isSavingMetaBoxes && editPost.isSavingMetaBoxes());

            if (wasSaving && !saving) {
                window.fetch(config.ajaxUrl + '?action=dinkycal_pending_notices&nonce=' + encodeURIComponent(config.noticesNonce), { credentials: 'same-origin' })
                    .then(function (response) { return response.json(); })
                    .then(function (json) {
                        if (json && json.success) {
                            json.data.forEach(function (notice) {
                                var level = notice.level === 'error' ? 'error' : (notice.level === 'warning' ? 'warning' : 'info');
                                window.wp.data.dispatch('core/notices').createNotice(level, notice.text, { isDismissible: true });
                            });
                        }
                    })
                    .catch(function () {});
            }

            wasSaving = !!saving;
        });
    }

    /**
     * The block editor hides classic admin notices: repeat ours (for example "saved as a draft") as editor notices.
     */
    function initPageNotices() {
        if (!config.blockEditor || !window.wp || !window.wp.data) {
            return;
        }

        document.querySelectorAll('.dinkycal-notice').forEach(function (element) {
            var level = ['error', 'warning', 'success'].find(function (name) {
                return element.classList.contains('notice-' + name);
            }) || 'info';

            window.wp.data.dispatch('core/notices').createNotice(level, element.textContent.trim(), { isDismissible: true });
        });
    }

    /**
     * The block editor keeps the meta boxes in a collapsed panel at the bottom. The event details are the
     * main form for editors, so make the panel open by default, with a height that leaves room for the
     * title and description. Only defaults: whatever the user chooses later is remembered by WordPress.
     */
    function initMetaBoxPanelDefaults() {
        if (!config.blockEditor || !window.wp || !window.wp.data) {
            return;
        }

        var preferences = window.wp.data.dispatch('core/preferences');

        if (!preferences || !preferences.setDefaults) {
            return;
        }

        preferences.setDefaults('core/edit-post', {
            metaBoxesMainIsOpen: true,
            metaBoxesMainOpenHeight: Math.max(320, Math.round(window.innerHeight * 0.45))
        });
    }

    initMetaBoxPanelDefaults();
    initPendingNotices();

    document.addEventListener('DOMContentLoaded', function () {
        initLinks();
        initNotice();
        initBlockEditorReload();
        initPageNotices();
    });
}());
