/*
 * BN Taxi admin shell
 *
 * Every admin page still renders its own old-style navbar (menu button,
 * flash messages, "Add new ..." buttons). This script lifts the useful
 * parts of that navbar into the shared top bar so all pages line up the
 * same way, then hides the old navbar (CSS already hides it on load).
 *
 * Elements are moved, not copied, so their forms, ids and event
 * handlers keep working.
 */
(function () {
    'use strict';

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    ready(function () {
        var sidebar = document.getElementById('sidebar');
        var toggle = document.getElementById('admSidebarToggle');
        var actions = document.getElementById('admTopActions');
        var flash = document.getElementById('admFlash');
        var content = document.querySelector('body > .wrapper > #content');

        // ----- Menu toggle --------------------------------------------
        if (toggle && sidebar) {
            toggle.addEventListener('click', function () {
                sidebar.classList.toggle('active');
            });
        }

        if (!content || !actions || !flash) {
            return;
        }

        // ----- Move the page's own navbar into the top bar ------------
        var navs = Array.prototype.filter.call(
            content.querySelectorAll(':scope > nav.navbar'),
            function (nav) { return nav.querySelector('#sidebarCollapse'); }
        );

        navs.forEach(function (nav) {
            var holder = nav.querySelector(':scope > .container-fluid') || nav;

            Array.prototype.slice.call(holder.children).forEach(function (el) {
                if (el.id === 'sidebarCollapse' || el.matches('[data-toggle="collapse"]')) {
                    return; // the shared top bar has its own menu button
                }

                if (el.matches('.alert')) {
                    flash.appendChild(el);
                    return;
                }

                // Wrappers that only hold flash messages
                var alerts = el.querySelectorAll('.alert');
                var hasControls = el.querySelector('a, button:not(.close), form, input, select');
                if (alerts.length && !el.querySelector('form') && (!hasControls || hasControls.closest('.alert'))) {
                    Array.prototype.forEach.call(alerts, function (a) { flash.appendChild(a); });
                    return;
                }
                if (!alerts.length && !hasControls && !el.textContent.trim()) {
                    return; // empty spacer
                }

                actions.appendChild(el);
            });

            nav.style.display = 'none';
        });

        // ----- Flash messages printed inside the page body -----------
        // Simple create/edit pages print session alerts above their form;
        // pull top-level ones up so every page shows them in one place.
        var inner = content.querySelector(':scope > .wrapper > #content');
        if (inner) {
            Array.prototype.forEach.call(
                inner.querySelectorAll(':scope > .alert.alert-dismissible'),
                function (a) { flash.appendChild(a); }
            );
        }
    });
})();
