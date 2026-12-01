/*
 * Sia Immigration newsletter — subscribe form + popup for the website (served by the CRM).
 * On siaimmigration.com:
 *   <div id="sia-newsletter"></div>                         ← footer form appears here
 *   <script src="https://siaimmigration.com/nl/widget.js" data-popup="1" data-popup-delay="20" async></script>
 * data-popup="0" turns the popup off; data-popup-delay = seconds before it opens (shown once every 14 days,
 * never again after subscribing). Nothing is subscribed until the person clicks the link in the email.
 * On the form div: data-theme="dark" (dark footer), data-title="" (no heading), data-source="...".
 * Captcha (Google reCAPTCHA or Cloudflare Turnstile) comes from the CRM's form-token answer.
 */
(function () {
    'use strict';
    var C = __CFG__;
    if (window.SiaNewsletterLoaded) { return; }
    window.SiaNewsletterLoaded = true;
    var me = document.currentScript || (function () { var s = document.getElementsByTagName('script'); return s[s.length - 1]; })();
    var opt = function (n, d) { var v = me && me.getAttribute('data-' + n); return v === null || v === undefined || v === '' ? d : v; };
    var store = {
        get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
    };

    var css = '' +
        '.sianl{font-family:Arial,Helvetica,sans-serif;color:#1f2430;max-width:460px;box-sizing:border-box}' +
        '.sianl *{box-sizing:border-box}' +
        '.sianl h3{margin:0 0 6px;font-size:20px;line-height:1.25;color:inherit}' +
        '.sianl p.sianl-sub{margin:0 0 12px;font-size:14px;line-height:1.5;opacity:.85}' +
        '.sianl input[type=text],.sianl input[type=email]{width:100%;padding:12px 13px;font-size:15px;border:1px solid #cfd4da;border-radius:8px;margin:0 0 9px;background:#fff;color:#1f2430}' +
        '.sianl label.sianl-ok{display:flex;gap:8px;align-items:flex-start;font-size:12.5px;line-height:1.45;margin:2px 0 11px;cursor:pointer;opacity:.9}' +
        '.sianl label.sianl-ok input{margin-top:2px;flex-shrink:0}' +
        '.sianl button.sianl-go{width:100%;background:#79B63C;color:#fff;border:0;border-radius:8px;padding:13px 16px;font-size:16px;font-weight:700;cursor:pointer}' +
        '.sianl button.sianl-go:disabled{opacity:.6;cursor:wait}' +
        '.sianl .sianl-msg{font-size:14px;line-height:1.5;margin-top:10px}' +
        '.sianl .sianl-msg.err{color:#d63c45}.sianl .sianl-msg.good{color:#3d7a14;font-weight:700}' +
        '.sianl .sianl-hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;opacity:0}' +
        '.sianl .sianl-ts{margin:0 0 10px;min-height:0}' +
        '.sianl.dark{color:#fff}.sianl.dark p.sianl-sub,.sianl.dark label.sianl-ok,.sianl.dark .sianl-foot{color:#d7dbe0;opacity:1}' +
        '.sianl.dark .sianl-foot a{color:#F5B51B}.sianl.dark .sianl-msg.err{color:#ff8a8f}.sianl.dark .sianl-msg.good{color:#a6e07a}' +
        '.sianl .sianl-foot{font-size:11.5px;opacity:.7;margin-top:9px}.sianl .sianl-foot a{color:inherit;font-size:inherit;text-decoration:underline}' +
        '.sianl-ov{position:fixed;inset:0;background:rgba(20,24,33,.55);z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px}' +
        '.sianl-box{background:#fff;border-radius:14px;max-width:440px;width:100%;padding:26px 24px 20px;position:relative;box-shadow:0 20px 60px rgba(0,0,0,.25)}' +
        '.sianl-box:before{content:"";position:absolute;left:0;right:0;top:0;height:6px;border-radius:14px 14px 0 0;background:linear-gradient(90deg,#79B63C 0 33%,#F5B51B 33% 66%,#F15B62 66%)}' +
        '.sianl-x{position:absolute;right:10px;top:10px;border:0;background:transparent;font-size:24px;line-height:1;cursor:pointer;color:#6b7280;padding:4px 8px}';
    var st = document.createElement('style');
    st.appendChild(document.createTextNode(css));
    (document.head || document.documentElement).appendChild(st);

    var tsLoading = null;
    function turnstile(cb) {
        if (window.turnstile) { cb(); return; }
        if (!tsLoading) {
            tsLoading = [];
            window.sianlTsReady = function () { var l = tsLoading; tsLoading = []; l.forEach(function (f) { f(); }); };
            var s = document.createElement('script');
            s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=sianlTsReady&render=explicit';
            s.async = true;
            document.head.appendChild(s);
        }
        tsLoading.push(cb);
    }
    // Google reCAPTCHA v2. The website home page may already load api.js itself — then we use that copy.
    var rcWaiting = null;
    function recaptcha(cb) {
        var ready = function () { return window.grecaptcha && typeof window.grecaptcha.render === 'function'; };
        if (ready()) { (window.grecaptcha.ready || function (f) { f(); })(cb); return; }
        if (rcWaiting) { rcWaiting.push(cb); return; }
        rcWaiting = [cb];
        if (!document.querySelector('script[src*="recaptcha/api.js"]')) {
            var s = document.createElement('script');
            s.src = 'https://www.google.com/recaptcha/api.js?render=explicit';
            s.async = true;
            document.head.appendChild(s);
        }
        var tries = 0, t = setInterval(function () {
            if (ready()) {
                clearInterval(t);
                var l = rcWaiting; rcWaiting = null;
                (window.grecaptcha.ready || function (f) { f(); })(function () { l.forEach(function (f) { f(); }); });
            } else if (++tries > 150) { clearInterval(t); } // 30 s
        }, 200);
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    // title: null = default heading, '' = no heading (e.g. the footer has its own). theme: 'dark' for dark backgrounds.
    function mount(el, source, title, theme) {
        el.innerHTML = '<form class="sianl' + (theme === 'dark' ? ' dark' : '') + '" novalidate>' +
            (title === '' ? '' : '<h3>' + esc(title || 'Subscribe to our newsletter') + '</h3>') +
            '<p class="sianl-sub">Canadian immigration news, draw results and tips — about once a month.</p>' +
            '<input type="text" name="first_name" maxlength="100" placeholder="First name (optional)" autocomplete="given-name">' +
            '<input type="email" name="email" maxlength="191" placeholder="Your email address" autocomplete="email" required>' +
            '<input type="text" name="website" class="sianl-hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
            '<label class="sianl-ok"><input type="checkbox" name="consent" value="1"> <span>Yes, I agree to receive the Sia Immigration newsletter by email. I can unsubscribe at any time.</span></label>' +
            '<div class="sianl-ts"></div>' +
            '<button type="submit" class="sianl-go">Subscribe</button>' +
            '<div class="sianl-msg" role="status"></div>' +
            '<div class="sianl-foot">We send a confirmation email first. <a href="' + esc(C.unsub) + '" target="_blank" rel="noopener">Unsubscribe from all</a></div>' +
            '</form>';
        var f = el.querySelector('form'), msg = f.querySelector('.sianl-msg'), btn = f.querySelector('.sianl-go');
        var token = '', tsId = null, rcId = null, kind = '';
        var say = function (t, cls) { msg.className = 'sianl-msg ' + (cls || ''); msg.textContent = t; };
        var resetCaptcha = function () {
            try {
                if (kind === 'recaptcha' && rcId !== null) { window.grecaptcha.reset(rcId); }
                if (kind === 'turnstile' && tsId !== null && window.turnstile) { window.turnstile.reset(tsId); }
            } catch (e) { /* ignore */ }
        };
        var loadToken = function () {
            return fetch(C.api + 'form-token', { credentials: 'omit', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
                token = j.t || '';
                var box = f.querySelector('.sianl-ts');
                kind = j.captcha || (j.site_key ? 'turnstile' : '');
                if (kind === 'recaptcha' && rcId === null) {
                    recaptcha(function () {
                        if (rcId !== null) { return; }
                        rcId = window.grecaptcha.render(box, {
                            sitekey: j.site_key, theme: theme === 'dark' ? 'dark' : 'light',
                            size: (f.clientWidth || 320) < 304 ? 'compact' : 'normal'
                        });
                    });
                } else if (kind === 'turnstile' && tsId === null) {
                    turnstile(function () { tsId = window.turnstile.render(box, { sitekey: j.site_key, theme: theme === 'dark' ? 'dark' : 'light' }); });
                }
            }).catch(function () { say('The form could not load. Please try again later.', 'err'); });
        };
        loadToken();
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var email = f.email.value.trim();
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { say('Please enter a valid email address.', 'err'); f.email.focus(); return; }
            if (!f.consent.checked) { say('Please tick the box to agree to receive our newsletter.', 'err'); return; }
            var body = new URLSearchParams();
            body.append('email', email);
            body.append('first_name', f.first_name.value.trim());
            body.append('consent', '1');
            body.append('website', f.website.value);
            body.append('source', source);
            body.append('nl_t', token);
            if (kind === 'recaptcha') {
                var rc = rcId !== null && window.grecaptcha ? window.grecaptcha.getResponse(rcId) : '';
                if (!rc) { say('Please tick "I\'m not a robot".', 'err'); return; }
                body.append('g-recaptcha-response', rc);
            }
            var tsInput = f.querySelector('[name="cf-turnstile-response"]');
            if (tsInput) { body.append('cf-turnstile-response', tsInput.value); }
            btn.disabled = true; say('Sending…');
            fetch(C.api + 'subscribe', { method: 'POST', body: body, credentials: 'omit' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    btn.disabled = false;
                    if (j.ok) {
                        store.set('sianl_done', '1');
                        f.querySelectorAll('input,label,button,.sianl-ts').forEach(function (n) { n.style.display = 'none'; });
                        say(j.message, 'good');
                    } else {
                        say(j.error || 'Something went wrong. Please try again.', 'err');
                        resetCaptcha(); // a captcha answer works only once
                        if (/expired|reload/i.test(j.error || '')) { loadToken(); }
                    }
                })
                .catch(function () { btn.disabled = false; resetCaptcha(); say('Could not reach the server. Please try again.', 'err'); });
        });
    }

    // Footer / page form(s)
    var mountAll = function () {
        Array.prototype.forEach.call(document.querySelectorAll('#sia-newsletter, [data-sia-newsletter]'), function (el) {
            if (el.getAttribute('data-sianl-done')) { return; }
            el.setAttribute('data-sianl-done', '1');
            mount(el, el.getAttribute('data-source') || 'website_footer', el.getAttribute('data-title'), el.getAttribute('data-theme'));
        });
    };
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', mountAll); } else { mountAll(); }

    // Popup: after N seconds, at most once every 14 days, never after subscribing.
    if (opt('popup', '1') === '1' && !store.get('sianl_done')) {
        var last = parseInt(store.get('sianl_seen') || '0', 10);
        if (!last || Date.now() - last > 14 * 86400000) {
            setTimeout(function () {
                if (store.get('sianl_done')) { return; }
                store.set('sianl_seen', String(Date.now()));
                var ov = document.createElement('div');
                ov.className = 'sianl-ov';
                ov.innerHTML = '<div class="sianl-box" role="dialog" aria-modal="true" aria-label="Subscribe to our newsletter"><button type="button" class="sianl-x" aria-label="Close">&times;</button><div class="sianl-in"></div></div>';
                document.body.appendChild(ov);
                var close = function () { if (ov.parentNode) { ov.parentNode.removeChild(ov); } document.removeEventListener('keydown', onKey); };
                var onKey = function (e) { if (e.key === 'Escape') { close(); } };
                ov.querySelector('.sianl-x').addEventListener('click', close);
                ov.addEventListener('click', function (e) { if (e.target === ov) { close(); } });
                document.addEventListener('keydown', onKey);
                mount(ov.querySelector('.sianl-in'), 'website_popup', 'Stay updated on Canadian immigration');
            }, Math.max(3, parseInt(opt('popup-delay', '20'), 10) || 20) * 1000);
        }
    }
})();
