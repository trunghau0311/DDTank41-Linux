// On-screen game pad of the Gunny app, injected into the web page by GamePage.
// The game runs in Ruffle (the Flash emulator of the website), in the playgame.aspx iframe of loading.htm.
// Ruffle listens to keydown/keyup on its window and uses them only while the player has focus, so the
// buttons focus the player and dispatch keyboard events (key + code, like a real keyboard) to that window.
// It also scales the 1000x600 game to the screen with a CSS transform (Ruffle maps the pointer with
// offsetX/offsetY, which the browser gives in the element's own, untransformed coordinates).
(function () {
    'use strict';
    var CFG = window.__gunnyCfg || {};
    if (window.__gunny) {
        window.__gunny.configure(CFG);
        return;
    }

    var KEYS = {
        up: { key: 'ArrowUp', code: 'ArrowUp', keyCode: 38 },
        down: { key: 'ArrowDown', code: 'ArrowDown', keyCode: 40 },
        left: { key: 'ArrowLeft', code: 'ArrowLeft', keyCode: 37 },
        right: { key: 'ArrowRight', code: 'ArrowRight', keyCode: 39 },
        space: { key: ' ', code: 'Space', keyCode: 32 }
    };
    'fxcvb'.split('').forEach(function (c) {
        KEYS[c] = { key: c, code: 'Key' + c.toUpperCase(), keyCode: c.toUpperCase().charCodeAt(0) };
    });
    for (var n = 1; n <= 8; n++) {
        KEYS['d' + n] = { key: String(n), code: 'Digit' + n, keyCode: 48 + n };
    }

    /** The Ruffle player in this page or in a same-origin iframe: {player, doc, win, frame}. */
    function findGame(doc, frame) {
        var p = doc.querySelector('ruffle-object, ruffle-embed, ruffle-player');
        if (p) return { player: p, doc: doc, win: doc.defaultView, frame: frame };
        var frames = doc.querySelectorAll('iframe, frame');
        for (var i = 0; i < frames.length; i++) {
            var d = null;
            try { d = frames[i].contentDocument; } catch (e) { }
            if (d) {
                var g = findGame(d, frame || frames[i]);
                if (g) return g;
            }
        }
        return null;
    }

    function focusGame(g) {
        try {
            if (g.doc.activeElement !== g.player || !g.doc.hasFocus()) {
                if (g.frame) g.win.focus();
                g.player.focus({ preventScroll: true });
            }
        } catch (e) { }
    }

    function send(k, type, repeat) {
        var g = findGame(document, null);
        if (!g) return;
        if (type === 'keydown') focusGame(g);
        var ev = new g.win.KeyboardEvent(type, {
            key: k.key, code: k.code, keyCode: k.keyCode, which: k.keyCode,
            repeat: !!repeat, bubbles: true, cancelable: true, composed: true
        });
        try {
            Object.defineProperty(ev, 'keyCode', { get: function () { return k.keyCode; } });
            Object.defineProperty(ev, 'which', { get: function () { return k.keyCode; } });
        } catch (e) { }
        g.win.dispatchEvent(ev);
    }

    /**
     * No phone keyboard in the game: Ruffle focuses its hidden text input (shadow DOM of the player) when a text
     * field of the game gets the focus (rooms, dungeons...); inputmode="none" makes the browser skip the keyboard.
     */
    function noKeyboard(g) {
        [g.doc, g.player.shadowRoot].forEach(function (root) {
            if (!root) return;
            if (!root.__gunnyNoKb) {  // inputs made later: set before the browser decides to show the keyboard
                root.__gunnyNoKb = true;
                root.addEventListener('focusin', function (e) {
                    var t = e.target;
                    if (t && /^(INPUT|TEXTAREA)$/.test(t.tagName)) t.setAttribute('inputmode', 'none');
                }, true);
            }
            root.querySelectorAll('input, textarea, [contenteditable]').forEach(function (e) {
                if (e.getAttribute('inputmode') !== 'none') e.setAttribute('inputmode', 'none');
            });
        });
    }

    // ---- fit the game to the screen ----
    function fit() {
        var g = findGame(document, null);
        if (!g) return;
        noKeyboard(g);
        var top = document;
        if (!top.querySelector('meta[name=viewport][data-gunny]')) {
            var old = top.querySelector('meta[name=viewport]');
            if (old) old.remove();
            var m = top.createElement('meta');
            m.name = 'viewport';
            m.content = 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover';
            m.setAttribute('data-gunny', '1');
            top.head.appendChild(m);
        }
        [top, g.doc].forEach(function (d) {
            var s = d.body && d.body.style;
            if (s) { s.margin = '0'; s.overflow = 'hidden'; s.background = '#000'; }
            if (d.documentElement) d.documentElement.style.overflow = 'hidden';
            if (d.defaultView) d.defaultView.onbeforeunload = null;  // no "leave the page?" question in the app
        });
        if (g.frame) {
            var fs = g.frame.style;
            fs.position = 'fixed'; fs.left = '0'; fs.top = '0'; fs.width = '100vw'; fs.height = '100vh';
            fs.border = '0'; fs.margin = '0'; fs.zIndex = '1';
        }
        // the page's bottom bar (volume, Flash Player link) would cover the game
        Array.prototype.forEach.call(g.doc.querySelectorAll('body > div'), function (d) {
            if (d.style.position === 'fixed' && /Standalone Flash Player/.test(d.textContent)) d.style.display = 'none';
        });
        var p = g.player;
        var W = parseInt(p.getAttribute('width'), 10) || 1000;
        var H = parseInt(p.getAttribute('height'), 10) || 600;
        var w = g.win.innerWidth, h = g.win.innerHeight;
        if (!w || !h) return;
        var sx = w / W, sy = h / H;
        if (!CFG.stretch) sx = sy = Math.min(sx, sy);
        var ps = p.style;
        ps.position = 'fixed';
        ps.left = Math.round((w - W * sx) / 2) + 'px';
        ps.top = Math.round((h - H * sy) / 2) + 'px';
        ps.width = W + 'px';
        ps.height = H + 'px';
        ps.margin = '0';
        ps.transformOrigin = '0 0';
        ps.transform = 'scale(' + sx + ',' + sy + ')';
        ps.zIndex = '10';
        if (!g.win.__gunnyResize) {
            g.win.__gunnyResize = true;
            g.win.addEventListener('resize', fit);
        }
        if (root) root.classList.add('ingame');
    }

    // ---- the pad ----
    var css = '' +
        '#gunny-pad{position:fixed;inset:0;pointer-events:none;z-index:2147483000;-webkit-user-select:none;user-select:none;' +
        '-webkit-touch-callout:none;font-family:Arial,sans-serif;--s:1}' +
        '#gunny-pad:not(.ingame) .g{display:none}' +
        '#gunny-pad .b{position:absolute;pointer-events:auto;touch-action:none;display:flex;align-items:center;justify-content:center;' +
        'flex-direction:column;box-sizing:border-box;border-radius:50%;color:#fff;font-weight:bold;text-shadow:0 1px 2px #000;' +
        'background:rgba(20,26,38,.55);border:2px solid rgba(255,255,255,.55);line-height:1}' +
        '#gunny-pad .b.on{background:rgba(255,204,77,.75);border-color:#ffcc4d;color:#1d2433;text-shadow:none}' +
        '#gunny-pad .b small{font-size:calc(10px*var(--s));font-weight:normal;margin-top:2px}' +
        '#gunny-pad .dpad .b{width:calc(52px*var(--s));height:calc(52px*var(--s));border-radius:14px;font-size:calc(24px*var(--s))}' +
        '#gunny-pad .act .b{width:calc(48px*var(--s));height:calc(48px*var(--s));font-size:calc(16px*var(--s))}' +
        '#gunny-pad .act .b.fire{width:calc(90px*var(--s));height:calc(90px*var(--s));font-size:calc(20px*var(--s));' +
        'background:rgba(190,40,40,.6);border-color:rgba(255,160,160,.8)}' +
        '#gunny-pad .nums .b{width:calc(36px*var(--s));height:calc(36px*var(--s));border-radius:10px;font-size:calc(15px*var(--s))}' +
        '#gunny-pad.nonums .nums{display:none}';

    var root = null;
    var held = [];  // release functions of the pressed buttons

    function button(parent, label, sub, k, repeatKey, cls, x, y, anchor) {
        var b = document.createElement('div');
        b.className = 'b' + (cls ? ' ' + cls : '');
        b.textContent = label;
        if (sub) {
            var s = document.createElement('small');
            s.textContent = sub;
            b.appendChild(s);
        }
        // x, y in "pad units" from the anchored corner (scaled with --s)
        b.style[anchor.h] = 'calc(' + x + 'px * var(--s) + env(safe-area-inset-' + anchor.h + ', 0px))';
        b.style[anchor.v] = 'calc(' + y + 'px * var(--s))';
        var pointers = {}, count = 0, delay = null, timer = null;
        function release() {
            pointers = {}; count = 0;
            clearTimeout(delay); clearInterval(timer);
            b.classList.remove('on');
            send(k, 'keyup');
            var i = held.indexOf(release);
            if (i >= 0) held.splice(i, 1);
        }
        function down(e) {
            e.preventDefault();
            e.stopPropagation();
            if (pointers[e.pointerId]) return;
            pointers[e.pointerId] = true;
            try { b.setPointerCapture(e.pointerId); } catch (x) { }
            if (count++ > 0) return;
            b.classList.add('on');
            held.push(release);
            send(k, 'keydown');
            if (repeatKey) {  // a held key repeats like a real keyboard
                delay = setTimeout(function () {
                    timer = setInterval(function () { send(k, 'keydown', true); }, 50);
                }, 350);
            }
            if (navigator.vibrate && CFG.vibrate) navigator.vibrate(12);
        }
        function up(e) {
            if (!pointers[e.pointerId]) return;
            e.preventDefault();
            delete pointers[e.pointerId];
            if (--count <= 0) release();
        }
        b.addEventListener('pointerdown', down);
        b.addEventListener('pointerup', up);
        b.addEventListener('pointercancel', up);
        b.addEventListener('lostpointercapture', up);
        // keep the focus in the game (touching a page element would move it away from the player)
        ['touchstart', 'touchmove', 'touchend', 'mousedown', 'contextmenu'].forEach(function (t) {
            b.addEventListener(t, function (e) { e.preventDefault(); }, { passive: false });
        });
        parent.appendChild(b);
        return b;
    }

    function group(cls) {
        var g = document.createElement('div');
        g.className = 'g ' + cls;
        root.appendChild(g);
        return g;
    }

    function build() {
        var st = document.createElement('style');
        st.textContent = css;
        document.head.appendChild(st);
        root = document.createElement('div');
        root.id = 'gunny-pad';
        document.body.appendChild(root);

        var BL = { h: 'left', v: 'bottom' }, BR = { h: 'right', v: 'bottom' }, TR = { h: 'right', v: 'top' };
        var d = group('dpad');
        // cross of 52-unit keys, 2 units apart
        button(d, '▲', '', KEYS.up, true, '', 62, 116, BL);
        button(d, '◀', '', KEYS.left, true, '', 8, 62, BL);
        button(d, '▶', '', KEYS.right, true, '', 116, 62, BL);
        button(d, '▼', '', KEYS.down, true, '', 62, 8, BL);

        // BẮN in the corner, the other keys in an L around it (a 152-unit square)
        var a = group('act');
        button(a, 'BẮN', 'Space', KEYS.space, true, 'fire', 8, 8, BR);
        button(a, 'F', 'Bay', KEYS.f, false, '', 104, 8, BR);
        button(a, 'C', '', KEYS.c, false, '', 104, 58, BR);
        button(a, 'X', '', KEYS.x, false, '', 104, 108, BR);
        button(a, 'V', '', KEYS.v, false, '', 54, 108, BR);
        button(a, 'B', 'POW', KEYS.b, false, '', 4, 108, BR);

        var nums = group('nums');
        for (var i = 8; i >= 1; i--) {
            button(nums, String(i), '', KEYS['d' + i], false, '', 8 + (8 - i) * 40, 6, TR);
        }
        configure(CFG);
    }

    function releaseAll() {
        held.slice().forEach(function (r) { r(); });
    }

    /** Key size: the user's scale times the screen's (phones in landscape are only ~360-430 px high). */
    function size() {
        if (!root) return;
        var h = Math.min(window.innerWidth, window.innerHeight) || 480;
        var auto = Math.max(0.7, Math.min(1.2, h / 480));
        root.style.setProperty('--s', String((CFG.scale || 1) * auto));
    }

    function configure(c) {
        CFG = c || {};
        window.__gunnyCfg = CFG;
        if (!root) return;
        size();
        root.style.opacity = String(CFG.opacity || 0.7);
        root.style.display = CFG.controls === false ? 'none' : '';
        root.classList.toggle('nonums', CFG.numbers === false);
        if (CFG.controls === false) releaseAll();
        fit();
    }

    window.__gunny = { configure: configure, releaseAll: releaseAll, fit: fit };
    window.addEventListener('blur', releaseAll);
    document.addEventListener('visibilitychange', function () { if (document.hidden) releaseAll(); });
    window.addEventListener('resize', fit);
    window.addEventListener('resize', size);
    if (document.body) build(); else document.addEventListener('DOMContentLoaded', build);
    // the game page (iframe, Ruffle player) appears after this page has loaded
    setInterval(fit, 1500);
})();
