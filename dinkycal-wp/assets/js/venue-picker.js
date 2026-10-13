/**
 * DinkyCal WP - searchable venue select and "use as venue" (vanilla JS, no build).
 *
 * Without this script the plain <select> keeps working. With it:
 * - a search field filters the venues by name or the start of the address
 *   (in the browser for up to 300 venues, otherwise via AJAX)
 * - "Use as venue" turns the free-text name/address into a venue, or reuses an
 *   existing venue with the same name and address
 */
(function () {
    'use strict';

    var texts = window.dinkycalVenuePicker || {};

    function label(venue) {
        if (!venue.address) {
            return venue.title;
        }
        var short = venue.address.length > 45 ? venue.address.slice(0, 44) + '…' : venue.address;
        return venue.title + ' – ' + short;
    }

    function init(root) {
        var select = root.querySelector('select');
        var searchWrap = root.querySelector('[data-dinkycal-venue-search]');
        var search = searchWrap && searchWrap.querySelector('input');
        var status = root.querySelector('[data-dinkycal-venue-status]');
        var noJsHint = root.querySelector('[data-dinkycal-no-js]');
        var useAjax = root.getAttribute('data-ajax') === '1';
        var nonce = root.getAttribute('data-nonce');
        var ajaxUrl = root.getAttribute('data-ajax-url');
        var venues = [];

        try {
            venues = JSON.parse(root.getAttribute('data-venues') || '[]');
        } catch (e) {
            venues = [];
        }

        if (!select || !search) {
            return;
        }

        searchWrap.hidden = false;
        if (noJsHint) {
            noJsHint.hidden = true;
        }

        function announce(count) {
            if (!status) {
                return;
            }
            if (count === 0) {
                status.textContent = texts.foundNone || '';
            } else if (count === 1) {
                status.textContent = texts.foundOne || '';
            } else {
                status.textContent = (texts.found || '%d').replace('%d', String(count));
            }
        }

        // Rebuild the options: "none", the selected venue (always kept), then the matches.
        function render(list) {
            var selectedId = select.value;
            var selectedText = select.options[select.selectedIndex] ? select.options[select.selectedIndex].textContent : '';
            var seen = {};

            select.innerHTML = '';
            var none = document.createElement('option');
            none.value = '0';
            none.textContent = texts.none || '';
            select.appendChild(none);

            function add(id, text) {
                if (seen[id]) {
                    return;
                }
                seen[id] = true;
                var option = document.createElement('option');
                option.value = String(id);
                option.textContent = text;
                select.appendChild(option);
            }

            if (selectedId && selectedId !== '0') {
                add(selectedId, selectedText);
            }

            list.forEach(function (venue) {
                add(venue.id, label(venue));
            });

            select.value = selectedId || '0';
            announce(list.length);
        }

        function filterLocal(term) {
            term = term.trim().toLowerCase();
            if (term === '') {
                return venues;
            }
            return venues.filter(function (venue) {
                return venue.title.toLowerCase().indexOf(term) !== -1 || (venue.address || '').toLowerCase().indexOf(term) === 0;
            });
        }

        var timer = null;
        var requestId = 0;

        function searchRemote(term) {
            var current = ++requestId;
            var url = ajaxUrl + '?action=dinkycal_venue_search&nonce=' + encodeURIComponent(nonce) + '&term=' + encodeURIComponent(term);

            window.fetch(url, { credentials: 'same-origin' })
                .then(function (response) { return response.json(); })
                .then(function (json) {
                    if (current === requestId && json && json.success) {
                        render(json.data);
                    }
                })
                .catch(function () {});
        }

        search.addEventListener('input', function () {
            if (useAjax) {
                window.clearTimeout(timer);
                timer = window.setTimeout(function () { searchRemote(search.value); }, 250);
            } else {
                render(filterLocal(search.value));
            }
        });

        // Enter in the search field must not submit the post form.
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });

        // "Use as venue".
        var adopt = document.querySelector('[data-dinkycal-adopt-venue]');
        var nameField = document.getElementById('dinkycal-location');
        var addressField = document.getElementById('dinkycal-address');

        if (adopt && nameField && addressField) {
            adopt.hidden = false;

            adopt.addEventListener('click', function () {
                if (nameField.value.trim() === '') {
                    announceText(texts.needName || '');
                    nameField.focus();
                    return;
                }

                var body = new window.URLSearchParams();
                body.set('action', 'dinkycal_venue_adopt');
                body.set('nonce', nonce);
                body.set('name', nameField.value);
                body.set('address', addressField.value);

                adopt.disabled = true;

                window.fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
                    .then(function (response) { return response.json(); })
                    .then(function (json) {
                        adopt.disabled = false;

                        if (!json || !json.success) {
                            announceText((json && json.data && json.data.message) || texts.error || '');
                            return;
                        }

                        var venue = json.data;
                        var exists = false;
                        Array.prototype.forEach.call(select.options, function (option) {
                            if (option.value === String(venue.id)) {
                                exists = true;
                            }
                        });
                        if (!exists) {
                            var option = document.createElement('option');
                            option.value = String(venue.id);
                            option.textContent = venue.label;
                            select.appendChild(option);
                            venues.push({ id: venue.id, title: venue.title, address: venue.address });
                        }
                        select.value = String(venue.id);
                        nameField.value = '';
                        addressField.value = '';
                        announceText(venue.message);
                        select.focus();
                    })
                    .catch(function () {
                        adopt.disabled = false;
                        announceText(texts.error || '');
                    });
            });
        }

        function announceText(text) {
            if (status) {
                status.textContent = text;
            }
            if (text && window.wp && window.wp.data && window.wp.data.dispatch('core/notices')) {
                window.wp.data.dispatch('core/notices').createNotice('info', text, { type: 'snackbar', isDismissible: true });
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-dinkycal-venue-picker]').forEach(init);
    });
}());
