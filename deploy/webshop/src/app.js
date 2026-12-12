// Shared script of the webshop pages: calls to api.php, messages, and the item browser
// (search by name or ID, category chips with pictures, icon grid, pages) used by the player and GM tabs.
'use strict';

function el(tag, attrs, children) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
        if (k === 'text') e.textContent = attrs[k];
        else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), attrs[k]);
        else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) e.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
}

/** GET for search (data = query object), POST with the CSRF token otherwise. Resolves with the JSON answer. */
function api(action, data, post) {
    var url = 'api.php?action=' + encodeURIComponent(action);
    var opts = { credentials: 'same-origin', headers: {} };
    if (post) {
        opts.method = 'POST';
        opts.headers['Content-Type'] = 'application/json';
        opts.headers['X-CSRF'] = window.APP.csrf;
        opts.body = JSON.stringify(data || {});
    } else if (data) {
        url += '&' + new URLSearchParams(data).toString();
    }
    return fetch(url, opts).then(function (r) {
        return r.json().catch(function () { return { error: 'Lỗi máy chủ (HTTP ' + r.status + ').' }; });
    }, function () { return { error: 'Không kết nối được webshop.' }; });
}

/** Shows a message in box (a .msg element), green when ok. */
function say(box, text, ok) {
    box.textContent = text;
    box.className = 'msg ' + (ok ? 'ok' : 'err');
    box.hidden = !text;
}

function icon(item, size) {
    var box = el('div', { class: 'icon' + (size ? ' ' + size : '') });
    if (item.icon) {
        var img = el('img', { src: item.icon, alt: '', loading: 'lazy' });
        img.onerror = function () { img.remove(); };
        box.appendChild(img);
    }
    return box;
}

/**
 * Item browser in root. opts.cats: [{id, name, icon}]; opts.card(item): the controls under an item
 * (an element), or opts.onPick(item): the whole card is clickable.
 */
function itemBrowser(root, opts) {
    var state = { q: '', cat: 0, page: 1 };
    var input = el('input', { type: 'search', placeholder: 'Tìm tên hoặc ID vật phẩm (vd. Cánh, Đá cường hóa, 11025)' });
    var chips = el('div', { class: 'chips' });
    var info = el('div', { class: 'hint' });
    var grid = el('div', { class: 'grid' + (opts.onPick ? ' pick' : '') });
    var pager = el('div', { class: 'pager' });
    var timer = null;

    function chip(c) {
        var b = el('button', { type: 'button', class: 'chip', onclick: function () {
            state.cat = c.id; state.page = 1; mark(); load();
        } }, [c.icon ? el('img', { src: c.icon, alt: '', loading: 'lazy' }) : null, c.name]);
        b.dataset.cat = c.id;
        return b;
    }
    function mark() {
        chips.querySelectorAll('.chip').forEach(function (b) { b.classList.toggle('active', +b.dataset.cat === state.cat); });
    }
    chips.appendChild(chip({ id: 0, name: 'Tất cả' }));
    (opts.cats || []).forEach(function (c) { chips.appendChild(chip(c)); });
    mark();

    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { state.q = input.value.trim(); state.page = 1; load(); }, 300);
    });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    function load() {
        var asked = JSON.stringify(state);
        info.textContent = 'Đang tải...';
        api('search', state).then(function (r) {
            if (asked !== JSON.stringify(state)) return;  // a newer search was started meanwhile
            grid.innerHTML = '';
            pager.innerHTML = '';
            if (r.error) { info.textContent = r.error; return; }
            info.textContent = 'Tìm thấy ' + r.total + ' vật phẩm' + (opts.onPick ? ' – bấm vào vật phẩm để thêm.' : '.');
            r.items.forEach(function (it) {
                var card = el('div', { class: 'item', title: it.name + ' (ID ' + it.id + ')' }, [
                    icon(it), el('div', { class: 'name', text: it.name }), el('div', { class: 'tid', text: 'ID ' + it.id })]);
                if (opts.onPick) card.addEventListener('click', function () { opts.onPick(it); });
                else card.appendChild(opts.card(it));
                grid.appendChild(card);
            });
            var pages = Math.ceil(r.total / r.perPage);
            if (pages > 1) {
                var go = function (p) { return function () { state.page = p; load(); root.scrollIntoView({ behavior: 'smooth' }); }; };
                if (state.page > 1) pager.appendChild(el('button', { type: 'button', class: 'link', onclick: go(state.page - 1), text: '« Trước' }));
                pager.appendChild(el('span', { text: ' Trang ' + state.page + '/' + pages + ' ' }));
                if (state.page < pages) pager.appendChild(el('button', { type: 'button', class: 'link', onclick: go(state.page + 1), text: 'Sau »' }));
            }
        });
    }

    root.appendChild(el('div', { class: 'browser' }, [input, chips, info, grid, pager]));
    load();
}
