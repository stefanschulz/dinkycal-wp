/*
 * DinkyCal WP: venue field of the event form.
 *
 * The <select> carries the value and works without JavaScript. With it, a text field takes its place: a click opens
 * the list of all venues to browse, typing narrows it down. The free-text fields are only shown while no venue is
 * chosen; "Use as venue" turns them into a venue.
 */
(function () {
    'use strict';

    var texts = window.dinkycalVenuePicker || {};

    function init(root) {
        var select = root.querySelector('select');
        var wrap = root.querySelector('[data-dinkycal-venue-search]');
        var status = root.querySelector('[data-dinkycal-venue-status]');
        var input = wrap && wrap.querySelector('input');
        var list = wrap && wrap.querySelector('[role="listbox"]');
        var free = document.querySelector('[data-dinkycal-free-venue]');
        var shown = [];
        var active = -1;

        if (!select || !input || !list) {
            return;
        }

        function addresses() {
            try {
                return JSON.parse(root.getAttribute('data-venues') || '[]');
            } catch (error) {
                return [];
            }
        }

        var venues = addresses();

        root.querySelector('[data-dinkycal-venue-select]').hidden = true;
        wrap.hidden = false;

        function announce(text) {
            if (status) {
                status.textContent = text || '';
            }
        }

        function current() {
            return select.options[select.selectedIndex];
        }

        // Show the chosen venue in the field and the free text only when there is none.
        function sync() {
            input.value = '0' === select.value ? '' : current().textContent;

            if (free) {
                free.hidden = '0' !== select.value;
            }
        }

        function close() {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        }

        function mark(index) {
            var items = list.children;

            if (!items.length) {
                return;
            }

            active = (index + items.length) % items.length;
            Array.prototype.forEach.call(items, function (item, position) {
                item.setAttribute('aria-selected', position === active ? 'true' : 'false');
            });
            input.setAttribute('aria-activedescendant', items[active].id);
            items[active].scrollIntoView({ block: 'nearest' });
        }

        function choose(id) {
            select.value = String(id);
            sync();
            close();
            select.dispatchEvent(new window.Event('change', { bubbles: true }));
        }

        function open(term) {
            var needle = (term || '').trim().toLowerCase();

            shown = venues.filter(function (venue) {
                return '' === needle || -1 !== venue.title.toLowerCase().indexOf(needle) || -1 !== (venue.address || '').toLowerCase().indexOf(needle);
            });

            list.textContent = '';
            [{ id: 0, label: texts.none }].concat(shown).forEach(function (venue) {
                var item = document.createElement('li');

                item.id = 'dinkycal-venue-option-' + venue.id;
                item.setAttribute('role', 'option');
                item.setAttribute('data-id', String(venue.id));
                item.textContent = venue.label;
                list.appendChild(item);
            });

            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            active = -1;

            if ('' !== needle) {
                announce(0 === shown.length ? texts.foundNone : (1 === shown.length ? texts.foundOne : (texts.found || '').replace('%d', shown.length)));
                mark(shown.length ? 1 : 0);
            }
        }

        input.addEventListener('focus', function () {
            input.select();
        });
        input.addEventListener('click', function () {
            open('');
        });
        input.addEventListener('input', function () {
            open(input.value);
        });
        input.addEventListener('keydown', function (event) {
            if ('ArrowDown' === event.key || 'ArrowUp' === event.key) {
                event.preventDefault();
                if (list.hidden) {
                    open('');
                }
                mark(active + ('ArrowDown' === event.key ? 1 : -1));
            } else if ('Enter' === event.key) {
                event.preventDefault();
                if (!list.hidden && active >= 0) {
                    choose(list.children[active].getAttribute('data-id'));
                }
            } else if ('Escape' === event.key) {
                close();
                sync();
            }
        });
        // mousedown, not click: the field must not lose the focus first.
        list.addEventListener('mousedown', function (event) {
            event.preventDefault();

            var item = event.target.closest('[role="option"]');

            if (item) {
                choose(item.getAttribute('data-id'));
            }
        });
        input.addEventListener('blur', function () {
            close();
            sync();
        });

        sync();

        // "Use as venue".
        var adopt = document.querySelector('[data-dinkycal-adopt-venue]');
        var nameField = document.getElementById('dinkycal-location');
        var addressField = document.getElementById('dinkycal-address');

        if (!adopt || !nameField || !addressField) {
            return;
        }

        adopt.hidden = false;
        adopt.addEventListener('click', function () {
            if ('' === nameField.value.trim()) {
                announce(texts.needName);
                nameField.focus();
                return;
            }

            var body = new window.URLSearchParams();
            body.set('action', 'dinkycal_venue_adopt');
            body.set('nonce', root.getAttribute('data-nonce'));
            body.set('name', nameField.value);
            body.set('address', addressField.value);
            adopt.disabled = true;

            window.fetch(root.getAttribute('data-ajax-url'), { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (response) { return response.json(); })
                .then(function (json) {
                    adopt.disabled = false;

                    if (!json || !json.success) {
                        announce((json && json.data && json.data.message) || texts.error);
                        return;
                    }

                    var venue = json.data;

                    if (!select.querySelector('option[value="' + Number(venue.id) + '"]')) {
                        var option = document.createElement('option');

                        option.value = String(venue.id);
                        option.textContent = venue.label;
                        select.appendChild(option);
                        venues.push({ id: venue.id, title: venue.title, address: venue.address, label: venue.label });
                    }

                    nameField.value = '';
                    addressField.value = '';
                    choose(venue.id);
                    announce(venue.message);
                })
                .catch(function () {
                    adopt.disabled = false;
                    announce(texts.error);
                });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-dinkycal-venue-picker]').forEach(init);
    });
}());
