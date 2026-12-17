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

/** Typing in input filters the options of select (accents and case ignored); a new selection fires select.onchange.
 *  After refilling the select, set select.all = null so the filter starts again from the new options. */
function filterSelect(input, select) {
    var fold = function (s) { return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd'); };
    input.oninput = function () {
        var all = select.all || (select.all = Array.prototype.slice.call(select.options));
        var key = fold(input.value.trim()), before = select.value;
        select.innerHTML = '';
        all.forEach(function (o) { if (!key || fold(o.textContent).indexOf(key) >= 0) select.appendChild(o); });
        if (!select.options.length) {
            select.appendChild(el('option', { value: '', text: 'Không có mục khớp', disabled: true }));
            select.value = '';
            return;
        }
        if (select.value !== before && select.onchange) select.onchange();
    };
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

/**
 * Rows of attached items with their settings (count, days, strengthen, compose, bind) in tbody, for the GM's
 * mail and event forms. max: most rows. Returns { add(item), read() -> [{id, count, days, str, atk, def, agi, luck, bind}] }.
 */
function itemTable(tbody, msg, max, emptyText) {
    function num(v, top) { return el('input', { type: 'number', value: v, min: 0, max: top, class: 'n' }); }
    function showEmpty() {
        if (!tbody.querySelector('tr.it')) tbody.appendChild(el('tr', { class: 'empty' }, [el('td', { colspan: 11, class: 'hint', text: emptyText })]));
    }
    showEmpty();
    return {
        add: function (it) {
            if (tbody.querySelectorAll('tr.it').length >= max) { say(msg, 'Tối đa ' + max + ' vật phẩm.', false); return; }
            var empty = tbody.querySelector('.empty'); if (empty) empty.remove();
            var f = { count: num(1, it.max), days: num(0, 3650), str: num(0, 15), atk: num(0, 50), def: num(0, 50), agi: num(0, 50), luck: num(0, 50) };
            f.count.min = 1;
            var bind = el('input', { type: 'checkbox' });
            var tr = el('tr', { class: 'it' }, [
                el('td', {}, [icon(it, 'small')]),
                el('td', {}, [el('b', { text: it.name }), el('div', { class: 'tid', text: 'ID ' + it.id + ' · tối đa ' + it.max + '/xấp' })]),
                el('td', {}, [f.count]), el('td', {}, [f.days]), el('td', {}, [f.str]), el('td', {}, [f.atk]),
                el('td', {}, [f.def]), el('td', {}, [f.agi]), el('td', {}, [f.luck]), el('td', {}, [bind]),
                el('td', {}, [el('button', { type: 'button', class: 'link', text: 'Xóa', onclick: function () { tr.remove(); showEmpty(); } })])]);
            tr.read = function () {
                var o = { id: it.id, bind: bind.checked };
                Object.keys(f).forEach(function (k) { o[k] = +f[k].value || 0; });
                return o;
            };
            tbody.appendChild(tr);
            say(msg, 'Đã thêm ' + it.name + '.', true);
        },
        read: function () {
            return Array.prototype.map.call(tbody.querySelectorAll('tr.it'), function (tr) { return tr.read(); });
        },
        clear: function () { tbody.querySelectorAll('tr.it').forEach(function (tr) { tr.remove(); }); showEmpty(); }
    };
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

/** Stats (Công, Thủ, ...), level needed and description of an item; a click shows the whole description. */
function details(it) {
    var stats = it.stats || {};
    var box = el('div', { class: 'details' });
    var keys = Object.keys(stats);
    if (keys.length || it.level > 1) {
        box.appendChild(el('div', { class: 'stats' }, keys.map(function (k) {
            return el('span', { text: k + ' ' + stats[k] });
        }).concat(it.level > 1 ? [el('span', { class: 'lv', text: 'Cấp ' + it.level })] : [])));
    }
    if (it.src) {
        box.appendChild(el('div', { class: 'src', text: 'Nguồn: ' + it.src }));
    }
    if (it.desc) {
        var d = el('div', { class: 'desc', text: it.desc, title: 'Bấm để xem đầy đủ' });
        d.addEventListener('click', function (e) { e.stopPropagation(); d.classList.toggle('open'); });
        box.appendChild(d);
    }
    return box;
}

/**
 * Item browser in root. opts.cats: [{id, name, icon}]; opts.card(item): the controls under an item
 * (an element), or opts.onPick(item): the whole card is clickable.
 */
function itemBrowser(root, opts) {
    var state = { q: '', cat: 0, sex: -1, sort: '', src: '', page: 1 };
    var input = el('input', { type: 'search', placeholder: 'Tìm tên hoặc ID vật phẩm (vd. Cánh, Đá cường hóa, 11025)' });
    var chips = el('div', { class: 'chips' });
    var sort = el('select', { title: 'Sắp xếp từ lớn đến bé' }, [['', 'Mặc định (theo ID)'],
        ['sum', 'Tổng Công+Thủ+Nhanh+May mắn'], ['atk', 'Công (tấn công)'], ['def', 'Thủ (phòng thủ)'],
        ['agi', 'Nhanh (nhanh nhẹn)'], ['luck', 'May mắn']].map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
    sort.addEventListener('change', function () { state.sort = sort.value; state.page = 1; load(); });
    var src = el('select', { title: 'Nơi game cho ra vật phẩm' }, [el('option', { value: '', text: 'Tất cả nguồn' })]
        .concat((window.APP.sources || []).map(function (s) { return el('option', { value: s, text: s }); })));
    src.addEventListener('change', function () { state.src = src.value; state.page = 1; load(); });
    var sexes = el('div', { class: 'chips sexes' });
    [[-1, 'Tất cả giới tính'], [1, '♂ Nam'], [2, '♀ Nữ'], [0, 'Dùng chung']].forEach(function (x) {
        var b = el('button', { type: 'button', class: 'chip' + (x[0] === state.sex ? ' active' : ''), text: x[1], onclick: function () {
            state.sex = x[0]; state.page = 1;
            sexes.querySelectorAll('.chip').forEach(function (c) { c.classList.toggle('active', c === b); });
            load();
        } });
        sexes.appendChild(b);
    });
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
                var card = el('div', { class: 'item', title: it.name + ' (ID ' + it.id + ')' + (it.desc ? '\n\n' + it.desc : '') }, [
                    icon(it), it.sex ? el('span', { class: 'sex s' + it.sex, text: it.sex === 1 ? '♂ Nam' : '♀ Nữ' }) : null,
                    el('div', { class: 'name', text: it.name }), el('div', { class: 'tid', text: 'ID ' + it.id }),
                    details(it)]);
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

    root.appendChild(el('div', { class: 'browser' }, [input, el('div', { class: 'filters' }, [sexes,
        el('label', { class: 'sort' }, ['Nguồn ', src]),
        el('label', { class: 'sort' }, ['Sắp xếp (lớn → bé) ', sort])]), chips, info, grid, pager]));
    load();
}
