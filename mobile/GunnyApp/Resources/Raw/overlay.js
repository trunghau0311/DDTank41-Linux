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
    'fxczb'.split('').forEach(function (c) {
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
        '#gunny-pad:not(.ingame):not(.edit) .g{display:none}' +
        '#gunny-pad .b{position:absolute;transform:translate(-50%,-50%);pointer-events:auto;touch-action:none;display:flex;' +
        'align-items:center;justify-content:center;flex-direction:column;box-sizing:border-box;border-radius:50%;color:#fff;' +
        'font-weight:bold;text-shadow:0 1px 2px #000;background:rgba(20,26,38,.55);border:2px solid rgba(255,255,255,.55);line-height:1}' +
        '#gunny-pad .b.on{background:rgba(255,204,77,.75);border-color:#ffcc4d;color:#1d2433;text-shadow:none}' +
        // --g: size of the key's group (arrows, actions, 1-8), set while arranging
        '#gunny-pad .dpad{--g:var(--sd,1)}#gunny-pad .act{--g:var(--sa,1)}#gunny-pad .nums{--g:var(--sn,1)}' +
        '#gunny-pad .b small{font-size:calc(10px*var(--s)*var(--g));font-weight:normal;margin-top:2px}' +
        '#gunny-pad .dpad .b{width:calc(52px*var(--s)*var(--g));height:calc(52px*var(--s)*var(--g));border-radius:14px;font-size:calc(24px*var(--s)*var(--g))}' +
        '#gunny-pad .act .b{width:calc(48px*var(--s)*var(--g));height:calc(48px*var(--s)*var(--g));font-size:calc(16px*var(--s)*var(--g))}' +
        '#gunny-pad .act .b.fire{width:calc(90px*var(--s)*var(--g));height:calc(90px*var(--s)*var(--g));font-size:calc(20px*var(--s)*var(--g));' +
        'background:rgba(190,40,40,.6);border-color:rgba(255,160,160,.8)}' +
        '#gunny-pad .nums .b{width:calc(36px*var(--s)*var(--g));height:calc(36px*var(--s)*var(--g));border-radius:10px;font-size:calc(15px*var(--s)*var(--g))}' +
        '#gunny-pad.nonums .nums{display:none}' +
        '#gunny-pad.edit .b{border-style:dashed;border-color:#ffcc4d}';

    var root = null;
    var held = [];          // release functions of the pressed buttons
    var keys = [];          // the key elements
    var pos = {};           // id -> [x, y]: centre as a fraction of the screen, set by dragging (not saved yet)
    var vertical = false;   // the 1-8 keys in a column
    var editing = false;    // arranging: touching a key drags it instead of pressing it
    var sizes = { dpad: 1, act: 1, nums: 1 };  // size of each group, times the general key size
    var SIZE_VAR = { dpad: '--sd', act: '--sa', nums: '--sn' };

    // default centres in pad units from a bottom corner: [x, y, corner]
    var DEF = {
        up: [88, 142, 'L'], left: [34, 88, 'L'], right: [142, 88, 'L'], down: [88, 34, 'L'],
        space: [53, 53, 'R'], f: [128, 32, 'R'], c: [128, 82, 'R'], x: [128, 132, 'R'], z: [78, 132, 'R'], b: [28, 132, 'R']
    };

    function unit() { return parseFloat(root.style.getPropertyValue('--s')) || 1; }
    function clamp(v) { return Math.max(0.02, Math.min(0.98, v)); }

    /** Default centre of a key as a fraction of the screen: 1-8 in a row at the top centre (between the wind and the map). */
    function defaultPos(id, W, H, u) {
        var n = /^d(\d)$/.exec(id);
        u *= n ? sizes.nums : DEF[id][2] === 'L' ? sizes.dpad : sizes.act;
        if (n) {
            var k = +n[1] - 4.5;
            return vertical ? [24 * u / W, 0.5 + k * 40 * u / H] : [0.5 + k * 40 * u / W, 24 * u / H];
        }
        var d = DEF[id];
        return [(d[2] === 'L' ? d[0] * u : W - d[0] * u) / W, (H - d[1] * u) / H];
    }

    function current(id, W, H, u) {
        var saved = CFG.layout && CFG.layout.keys;
        return pos[id] || (saved && saved[id]) || defaultPos(id, W, H, u);
    }

    function place() {
        if (!root) return;
        var W = window.innerWidth, H = window.innerHeight, u = unit();
        if (!W || !H) return;
        keys.forEach(function (b) {
            var p = current(b.__id, W, H, u);
            b.style.left = Math.round(clamp(p[0]) * W) + 'px';
            b.style.top = Math.round(clamp(p[1]) * H) + 'px';
        });
    }

    // grp: keys of the same group move together (arrows, 1-8); null: the key moves alone
    function button(parent, label, sub, k, repeatKey, cls, id, grp) {
        var b = document.createElement('div');
        b.className = 'b' + (cls ? ' ' + cls : '');
        b.textContent = label;
        b.__id = id;
        b.__grp = grp;
        keys.push(b);
        if (sub) {
            var s = document.createElement('small');
            s.textContent = sub;
            b.appendChild(s);
        }
        var pointers = {}, count = 0, delay = null, timer = null, drag = null;
        function release() {
            pointers = {}; count = 0;
            clearTimeout(delay); clearInterval(timer);
            b.classList.remove('on');
            send(k, 'keyup');
            var i = held.indexOf(release);
            if (i >= 0) held.splice(i, 1);
        }
        function startDrag(e) {
            var W = window.innerWidth, H = window.innerHeight, u = unit();
            var members = grp ? keys.filter(function (o) { return o.__grp === grp; }) : [b];
            drag = { x: e.clientX, y: e.clientY, W: W, H: H, start: members.map(function (o) { return [o.__id, current(o.__id, W, H, u)]; }) };
            try { b.setPointerCapture(e.pointerId); } catch (x) { }
        }
        function move(e) {
            if (!drag) return;
            e.preventDefault();
            var dx = (e.clientX - drag.x) / drag.W, dy = (e.clientY - drag.y) / drag.H;
            drag.start.forEach(function (s) {  // the whole group stops at the screen edge, keeping its shape
                dx = Math.max(0.02 - s[1][0], Math.min(0.98 - s[1][0], dx));
                dy = Math.max(0.02 - s[1][1], Math.min(0.98 - s[1][1], dy));
            });
            drag.start.forEach(function (s) { pos[s[0]] = [s[1][0] + dx, s[1][1] + dy]; });
            place();
        }
        function down(e) {
            e.preventDefault();
            e.stopPropagation();
            if (editing) { startDrag(e); return; }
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
            if (drag) { drag = null; return; }
            if (!pointers[e.pointerId]) return;
            e.preventDefault();
            delete pointers[e.pointerId];
            if (--count <= 0) release();
        }
        b.addEventListener('pointerdown', down);
        b.addEventListener('pointermove', move);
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

        var d = group('dpad');
        button(d, '▲', '', KEYS.up, true, '', 'up', 'dpad');
        button(d, '◀', '', KEYS.left, true, '', 'left', 'dpad');
        button(d, '▶', '', KEYS.right, true, '', 'right', 'dpad');
        button(d, '▼', '', KEYS.down, true, '', 'down', 'dpad');

        var a = group('act');
        button(a, 'BẮN', 'Space', KEYS.space, true, 'fire', 'space', null);
        button(a, 'F', 'Bay', KEYS.f, false, '', 'f', null);
        button(a, 'C', '', KEYS.c, false, '', 'c', null);
        button(a, 'X', '', KEYS.x, false, '', 'x', null);
        button(a, 'Z', '', KEYS.z, false, '', 'z', null);
        button(a, 'B', 'POW', KEYS.b, false, '', 'b', null);

        var nums = group('nums');
        for (var i = 1; i <= 8; i++) {
            button(nums, String(i), '', KEYS['d' + i], false, '', 'd' + i, 'nums');
        }
        configure(CFG);
    }

    function releaseAll() {
        held.slice().forEach(function (r) { r(); });
    }

    /** Key size: the user's scale times the screen's (phones in landscape are only ~360-430 px high), 20% up. */
    function size() {
        if (!root) return;
        var h = Math.min(window.innerWidth, window.innerHeight) || 480;
        var auto = Math.max(0.7, Math.min(1.2, h / 480)) * 1.2;
        root.style.setProperty('--s', String((CFG.scale || 1) * auto));
        place();
    }

    function configure(c) {
        CFG = c || {};
        window.__gunnyCfg = CFG;
        pos = {};
        vertical = !!(CFG.layout && CFG.layout.vertical);
        editing = false;
        var saved = (CFG.layout && CFG.layout.sizes) || {};
        Object.keys(sizes).forEach(function (g) { sizes[g] = +saved[g] || 1; });
        if (!root) return;
        root.classList.remove('edit');
        Object.keys(sizes).forEach(function (g) { root.style.setProperty(SIZE_VAR[g], String(sizes[g])); });
        size();
        root.style.opacity = String(CFG.opacity || 0.7);
        root.style.display = CFG.controls === false ? 'none' : '';
        root.classList.toggle('nonums', CFG.numbers === false);
        if (CFG.controls === false) releaseAll();
        fit();
    }

    // ---- arranging (called by the app: menu "Bố trí phím") ----
    function edit(on) {
        releaseAll();
        editing = !!on;
        if (!root) return;
        root.classList.toggle('edit', editing);
        if (editing) root.style.display = '';
    }

    /** Turns the 1-8 keys between a row and a column, starting at key 1. */
    function rotateNums() {
        if (!root) return;
        var W = window.innerWidth, H = window.innerHeight, u = unit();
        var first = current('d1', W, H, u), i, step = 40 * u * sizes.nums;
        vertical = !vertical;
        for (i = 1; i <= 8; i++) {
            pos['d' + i] = vertical ? [first[0], first[1] + (i - 1) * step / H] : [first[0] + (i - 1) * step / W, first[1]];
        }
        var axis = vertical ? 1 : 0, over = pos.d8[axis] - 0.98;  // back onto the screen
        if (over > 0) for (i = 1; i <= 8; i++) pos['d' + i][axis] -= over;
        place();
    }

    function resetLayout() {
        pos = {};
        vertical = false;
        CFG.layout = null;
        Object.keys(sizes).forEach(function (g) { sizes[g] = 1; root.style.setProperty(SIZE_VAR[g], '1'); });
        place();
    }

    /** Size of a group ('dpad', 'act', 'nums'); the arrows and 1-8 spread with their keys, about the group's centre. */
    function setSize(g, v) {
        if (!root || !sizes[g] || !(v > 0) || v === sizes[g]) return;
        var W = window.innerWidth, H = window.innerHeight, u = unit();
        var members = keys.filter(function (b) { return b.parentNode.classList.contains(g); });
        var at = members.map(function (b) { return current(b.__id, W, H, u); });
        if (g !== 'act') {
            var cx = 0, cy = 0, r = v / sizes[g];
            at.forEach(function (p) { cx += p[0] / at.length; cy += p[1] / at.length; });
            at = at.map(function (p) { return [cx + (p[0] - cx) * r, cy + (p[1] - cy) * r]; });
            [0, 1].forEach(function (a) {  // a group grown at the screen edge moves back onto it, keeping its shape
                var lo = Math.min.apply(null, at.map(function (p) { return p[a]; }));
                var hi = Math.max.apply(null, at.map(function (p) { return p[a]; }));
                var shift = lo < 0.02 ? 0.02 - lo : hi > 0.98 ? 0.98 - hi : 0;
                at.forEach(function (p) { p[a] += shift; });
            });
        }
        members.forEach(function (b, i) { pos[b.__id] = at[i]; });
        sizes[g] = v;
        root.style.setProperty(SIZE_VAR[g], String(v));
        place();
    }

    /** The arranged layout for the app to keep, base64 of {vertical, keys: {id: [x, y]}} (fractions of the screen). */
    function layout() {
        var W = window.innerWidth, H = window.innerHeight, u = unit(), out = {};
        keys.forEach(function (b) {
            var p = current(b.__id, W, H, u);
            out[b.__id] = [Math.round(clamp(p[0]) * 10000) / 10000, Math.round(clamp(p[1]) * 10000) / 10000];
        });
        return btoa(JSON.stringify({ vertical: vertical, sizes: sizes, keys: out }));
    }

    window.__gunny = {
        configure: configure, releaseAll: releaseAll, fit: fit,
        edit: edit, rotateNums: rotateNums, resetLayout: resetLayout, layout: layout, setSize: setSize
    };
    window.addEventListener('blur', releaseAll);
    document.addEventListener('visibilitychange', function () { if (document.hidden) releaseAll(); });
    window.addEventListener('resize', fit);
    window.addEventListener('resize', size);
    if (document.body) build(); else document.addEventListener('DOMContentLoaded', build);
    // the game page (iframe, Ruffle player) appears after this page has loaded
    setInterval(fit, 1500);
})();
