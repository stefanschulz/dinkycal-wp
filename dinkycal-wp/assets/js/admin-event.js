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

    var config = window.dinkycalEvent || {};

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

    // Tabs of the event form; without JavaScript all sections are shown.
    function initTabs() {
        var nav = document.querySelector('[data-dinkycal-tabs]');

        if (!nav) {
            return;
        }

        var links = nav.querySelectorAll('a');

        function show(active) {
            links.forEach(function (link) {
                var on = link === active;
                var panel = document.querySelector(link.getAttribute('href'));

                link.classList.toggle('nav-tab-active', on);
                link.setAttribute('aria-current', on ? 'true' : 'false');
                panel.hidden = !on;
            });
            // The description editor measures itself again when its tab comes back.
            window.dispatchEvent(new window.Event('resize'));
        }

        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                show(link);
            });
        });
        show(links[0]);
    }

    document.addEventListener('DOMContentLoaded', function () {
        initNotice();
        initTabs();
    });
}());
