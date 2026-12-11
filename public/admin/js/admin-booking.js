/*
 * Shared helpers for the admin booking + payment-link pages:
 * toasts, a promise-based confirm dialog, button loaders and JSON requests.
 * Exposed as window.NB.
 */
(function () {
    'use strict';

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content
        || (document.querySelector('input[name="_token"]') || {}).value || '';

    function el(tag, cls, html) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (html !== undefined) e.innerHTML = html;
        return e;
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* ---- toasts ------------------------------------------------------ */
    var stack;
    function toast(message, type, ms) {
        if (!stack) {
            stack = el('div', 'nb-toasts');
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }
        var t = el('div', 'nb-toast ' + (type || ''));
        t.setAttribute('role', type === 'err' ? 'alert' : 'status');
        t.innerHTML = '<span>' + esc(message) + '</span><button type="button" aria-label="Dismiss">&times;</button>';
        var close = function () { if (t.parentNode) t.parentNode.removeChild(t); };
        t.querySelector('button').addEventListener('click', close);
        stack.appendChild(t);
        setTimeout(close, ms || (type === 'err' ? 8000 : 4500));
    }

    /* ---- confirm dialog ---------------------------------------------- */
    // NB.confirm({title, text, confirm, tone: 'primary'|'warn'|'danger', icon, input: {placeholder, required}})
    // resolves to false, or true / the entered text.
    function confirmBox(opts) {
        return new Promise(function (resolve) {
            var tone = opts.tone || 'primary';
            var modal = el('div', 'nb-modal show');
            modal.setAttribute('role', 'dialog');
            modal.setAttribute('aria-modal', 'true');
            modal.innerHTML =
                '<div class="nb-modal-box"><div class="nb-modal-b">' +
                '<div class="mi ' + (tone === 'primary' ? '' : tone) + '"><i class="fas ' + esc(opts.icon || 'fa-question') + '"></i></div>' +
                '<h4>' + esc(opts.title) + '</h4><p>' + esc(opts.text || '') + '</p>' +
                (opts.input ? '<textarea data-no-richtext class="nb-input" rows="3" maxlength="500" placeholder="' + esc(opts.input.placeholder || '') + '"></textarea><div class="nb-err">Please fill this in.</div>' : '') +
                '</div><div class="nb-modal-f nb-page">' +
                '<button type="button" class="nb-btn ghost" data-no>Cancel</button>' +
                '<button type="button" class="nb-btn ' + (tone === 'danger' ? 'danger' : 'primary') + '" data-yes>' + esc(opts.confirm || 'Confirm') + '</button>' +
                '</div></div>';
            document.body.appendChild(modal);
            var input = modal.querySelector('textarea');
            var done = function (v) {
                document.removeEventListener('keydown', onKey);
                modal.parentNode.removeChild(modal);
                resolve(v);
            };
            var onKey = function (e) { if (e.key === 'Escape') done(false); };
            document.addEventListener('keydown', onKey);
            modal.addEventListener('click', function (e) { if (e.target === modal) done(false); });
            modal.querySelector('[data-no]').addEventListener('click', function () { done(false); });
            modal.querySelector('[data-yes]').addEventListener('click', function () {
                if (input) {
                    var v = input.value.trim();
                    if (opts.input.required && !v) {
                        modal.querySelector('.nb-err').classList.add('show');
                        input.focus();
                        return;
                    }
                    done(v);
                } else {
                    done(true);
                }
            });
            (input || modal.querySelector('[data-yes]')).focus();
        });
    }

    /* ---- buttons ----------------------------------------------------- */
    function busy(btn, on) {
        if (!btn) return;
        if (on) {
            if (!btn.querySelector('.spin')) btn.insertBefore(el('span', 'spin'), btn.firstChild);
            btn.classList.add('is-loading');
            btn.disabled = true;
        } else {
            btn.classList.remove('is-loading');
            btn.disabled = false;
        }
    }

    function overlay(text) {
        var o = document.querySelector('.nb-busy');
        if (!o) {
            o = el('div', 'nb-busy', '<div class="ring"></div><div class="tx"></div>');
            document.body.appendChild(o);
        }
        o.querySelector('.tx').textContent = text || 'Working…';
        o.classList.add('show');
        return function () { o.classList.remove('show'); };
    }

    /* ---- requests ---------------------------------------------------- */
    // Resolves to {status, data}; network failures resolve with status 0.
    function request(url, body, method) {
        var opts = {
            method: method || 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin'
        };
        if (body !== undefined && opts.method !== 'GET') {
            if (body instanceof FormData) {
                opts.body = body;
            } else {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(body || {});
            }
        }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (data) {
                if (r.status === 419) data.message = 'Your session has expired. Please reload the page and try again.';
                return { status: r.status, data: data };
            });
        }, function () {
            return { status: 0, data: { message: 'Could not reach the server. Check your connection and try again.' } };
        });
    }

    function money(v) {
        return '£' + Number(v || 0).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    window.NB = { toast: toast, confirm: confirmBox, busy: busy, overlay: overlay, request: request, esc: esc, money: money, csrf: csrf };
})();
