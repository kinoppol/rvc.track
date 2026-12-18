/* rvc.track — small progressive enhancements, no dependencies. */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  /* mobile rail */
  const rail = $('#rail');
  $$('[data-toggle-rail]').forEach((b) => b.addEventListener('click', () => rail && rail.classList.toggle('open')));
  document.addEventListener('click', (e) => {
    if (rail && rail.classList.contains('open') && !rail.contains(e.target) && !e.target.closest('[data-toggle-rail]')) rail.classList.remove('open');
  });

  /* desktop rail: collapse to icons, remembered per browser */
  $$('[data-collapse-rail]').forEach((b) => b.addEventListener('click', () => {
    const mini = document.documentElement.classList.toggle('rail-mini');
    try { localStorage.setItem('railMini', mini ? '1' : '0'); } catch (_) {}
  }));

  /* confirmations */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-confirm]');
    if (b && !window.confirm(b.getAttribute('data-confirm'))) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);

  /* copy helpers */
  async function copy(text, btn) {
    try { await navigator.clipboard.writeText(text); } catch (_) {
      const t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove();
    }
    if (btn) { btn.classList.add('copied'); const old = btn.title; btn.title = 'คัดลอกแล้ว'; setTimeout(() => { btn.classList.remove('copied'); btn.title = old; }, 1400); }
  }
  $$('[data-copy]').forEach((b) => b.addEventListener('click', () => { const t = $(b.dataset.copy); if (t) copy(t.value || t.textContent, b); }));
  $$('[data-copy-text]').forEach((b) => b.addEventListener('click', () => copy(b.dataset.copyText, b)));

  /* table editor (respond page) */
  let rowSeq = 1000;
  function recalc(table) {
    $$('output[data-total]', table).forEach((o) => {
      const key = o.dataset.total; let s = 0;
      $$('input[data-sum="' + key + '"]', table).forEach((i) => { const v = parseFloat(String(i.value).replace(/[, ]/g, '')); if (!isNaN(v)) s += v; });
      o.textContent = s.toLocaleString('th-TH', { maximumFractionDigits: 2 });
    });
    $$('tbody tr', table).forEach((tr, i) => { const c = tr.querySelector('.rowno'); if (c) c.textContent = i + 1; });
  }
  $$('table[data-table-editor]').forEach((table) => {
    recalc(table);
    table.addEventListener('input', () => recalc(table));
    table.addEventListener('click', (e) => {
      const del = e.target.closest('[data-row-del]'); if (!del) return;
      const rows = $$('tbody tr', table); const tr = del.closest('tr');
      if (rows.length > 1) tr.remove(); else $$('input, select', tr).forEach((i) => { i.value = ''; });
      recalc(table); markDirty();
    });
  });
  $$('[data-row-add]').forEach((btn) => btn.addEventListener('click', () => {
    const table = $('table[data-table-editor="' + btn.dataset.rowAdd + '"]'); if (!table) return;
    const last = $$('tbody tr', table).pop(); const tr = last.cloneNode(true); const idx = rowSeq++;
    $$('input, select', tr).forEach((i) => { i.name = i.name.replace(/^(f\d+)\[\d+\]/, '$1[' + idx + ']'); i.value = ''; });
    last.after(tr); recalc(table); const first = tr.querySelector('input, select'); if (first) first.focus();
  }));

  /* table text cells: suggest what was already typed in the same column of other rows
     (a native <datalist>, so new text can still be typed and nothing is clipped by the table's scroll box) */
  const suggestCol = (inp) => { const m = inp.name.match(/^(f\d+)\[\d+\]\[([^\]]+)\]$/); return m ? m[1] + '-' + m[2] : null; };
  const fillSuggest = (inp) => {
    const table = inp.closest('table[data-table-editor]'); const col = suggestCol(inp); if (!table || !col) return 0;
    const id = 'sg-' + col.replace(/[^\w-]/g, '_');
    let dl = document.getElementById(id);
    if (!dl) { dl = document.createElement('datalist'); dl.id = id; document.body.append(dl); }
    const seen = new Set();
    $$('input[data-suggest]', table).forEach((o) => {
      if (o === inp || suggestCol(o) !== col) return;
      const v = o.value.trim(); if (v) seen.add(v);
    });
    dl.replaceChildren(...Array.from(seen).sort((a, b) => a.localeCompare(b, 'th')).map((v) => { const op = document.createElement('option'); op.value = v; return op; }));
    inp.setAttribute('list', id);
    return seen.size;
  };
  document.addEventListener('focusin', (e) => { if (e.target.matches && e.target.matches('input[data-suggest]')) fillSuggest(e.target); });
  document.addEventListener('click', (e) => {
    const inp = e.target.closest && e.target.closest('input[data-suggest]'); if (!inp || inp.value) return;
    // the browser's own ▾ (right edge) already toggles the list — opening it again here would close it
    if (e.clientX > inp.getBoundingClientRect().right - 36) return;
    if (fillSuggest(inp) && inp.showPicker) { try { inp.showPicker(); } catch (_) {} }
  });

  /* show / hide inputs by a selector value (builder & roll-up editors) */
  function bindSwitch(scope, selectSel, showAttr, hideAttr) {
    const sel = $(selectSel, scope); if (!sel) return;
    const apply = () => {
      const v = sel.value;
      $$('[' + showAttr + ']', scope).forEach((el) => toggle(el, el.getAttribute(showAttr).split(' ').includes(v)));
      if (hideAttr) $$('[' + hideAttr + ']', scope).forEach((el) => { if (!el.hasAttribute(showAttr)) toggle(el, !el.getAttribute(hideAttr).split(' ').includes(v)); else if (el.getAttribute(hideAttr).split(' ').includes(v)) toggle(el, false); });
    };
    sel.addEventListener('change', apply); apply();
  }
  function toggle(el, on) {
    el.hidden = !on;
    // switching a block on must not re-enable inputs inside a part of it that is itself hidden
    $$('input, select, textarea', el).forEach((i) => { const hid = i.parentElement && i.parentElement.closest('[hidden]'); i.disabled = !on || !!(hid && hid !== el && el.contains(hid)); });
    if (el.matches('input, select, textarea')) el.disabled = !on;
  }
  $$('[data-field-editor]').forEach((f) => bindSwitch(f, '[data-type-select]', 'data-show', 'data-hide'));
  $$('[data-rollup-editor]').forEach((f) => bindSwitch(f, '[data-agg-select]', 'data-agg-show', null));

  /* internal control: conditional blocks, control options by risk, live risk level */
  $$('[data-show-when]').forEach((el) => {
    const [name, val] = el.dataset.showWhen.split('='); const form = el.closest('form'); if (!form) return;
    const ctl = form.elements[name]; if (!ctl) return;
    const apply = () => { if (!el.closest('fieldset[disabled]')) toggle(el, ctl.value === val); else el.hidden = ctl.value !== val; };
    ctl.addEventListener('change', apply); apply();
  });
  $$('form[data-ic-form]').forEach((f) => {
    const rs = $('[data-ic-risk]', f); const cs = $('[data-ic-control]', f);
    const filter = () => {
      if (!rs || !cs) return;
      const rid = rs.value;
      $$('option[data-parent]', cs).forEach((o) => { o.hidden = rid !== 'other' && rid !== '' && o.dataset.parent !== rid; });
      const cur = cs.selectedOptions[0]; if (cur && cur.hidden) { cs.value = ''; cs.dispatchEvent(new Event('change')); }
    };
    if (rs) rs.addEventListener('change', filter); filter();
    const out = $('[data-ic-level]', f);
    const calc = () => {
      const l = +(f.querySelector('input[name=likelihood]:checked') || {}).value || 1;
      const i = +(f.querySelector('input[name=impact]:checked') || {}).value || 1;
      const s = l * i; const lv = s <= 2 ? 1 : s <= 4 ? 2 : s <= 8 ? 3 : 4;
      if (out) { out.textContent = s + ' · ' + ['', 'ต่ำ', 'ปานกลาง', 'สูง', 'สูงมาก'][lv]; out.className = 'risk-score risk-' + lv; }
    };
    $$('[data-ic-calc]', f).forEach((r) => r.addEventListener('change', calc));
  });

  /* ปค.4: character counter (นับทุกตัวอักษรรวมสระ/วรรณยุกต์ แบบระบบ สอศ.) */
  $$('textarea[data-limit]').forEach((t) => {
    const out = t.parentElement.querySelector('.counter'); const max = +t.dataset.limit;
    const upd = () => { const n = Array.from(t.value).length; if (out) { out.textContent = n + ' / ' + max; out.classList.toggle('over', n > max); } };
    t.addEventListener('input', upd); upd();
  });

  /* user picker */
  $$('[data-filter-list]').forEach((inp) => inp.addEventListener('input', () => {
    const q = inp.value.trim().toLowerCase(); const box = $(inp.dataset.filterList);
    const role = box.dataset.role || '';
    $$('.upitem', box).forEach((it) => {
      const roleOk = role === '' || (' ' + (it.dataset.cats || '') + ' ').includes(' ' + role + ' ');
      it.hidden = (q !== '' && !it.dataset.text.toLowerCase().includes(q)) || !roleOk;
    });
    $$('.upgroup', box).forEach((g) => { g.hidden = $$('.upitem', g).every((it) => it.hidden); });
    $$('[data-filter-text]', box).forEach((it) => { it.hidden = q !== '' && !it.dataset.filterText.includes(q); });
  }));
  /* role filter chips (assign page): narrow the people list together with the search box */
  $$('[data-role-filter]').forEach((bar) => {
    const box = $(bar.dataset.roleFilter);
    const search = $('[data-filter-list="' + bar.dataset.roleFilter + '"]');
    $$('.rf-chip', bar).forEach((chip) => chip.addEventListener('click', () => {
      $$('.rf-chip', bar).forEach((c) => c.classList.toggle('is-on', c === chip));
      box.dataset.role = chip.dataset.role;
      if (search) { search.dispatchEvent(new Event('input')); }
    }));
    const all = $('[data-role-checkall]', bar);
    if (all) {
      all.addEventListener('click', () => {
        $$('.upitem:not([hidden]) input[type=checkbox]', box).forEach((i) => { i.checked = true; });
      });
    }
  });
  /* show/hide a panel (e.g. the "มอบหมายเพิ่ม" form); links keep a no-JS fallback href */
  $$('[data-toggle-panel]').forEach((btn) => btn.addEventListener('click', (ev) => {
    const panel = $(btn.dataset.togglePanel);
    if (!panel) { return; }
    ev.preventDefault();
    panel.hidden = !panel.hidden;
    $$('[data-toggle-panel="' + btn.dataset.togglePanel + '"][aria-expanded]').forEach((b) => b.setAttribute('aria-expanded', String(!panel.hidden)));
    if (!panel.hidden) { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); const f = $('input[type=search], input:not([type=hidden])', panel); if (f) { f.focus({ preventScroll: true }); } }
  }));

  /* client-side datatable: search · filters · sort · paging over rows already in the page */
  $$('[data-cdt]').forEach((wrap) => {
    const tbody = $('tbody', wrap);
    let rows = $$('tr[data-row]', tbody);
    const search = $('[data-cdt-search]', wrap);
    const filters = $$('[data-cdt-filter]', wrap);
    const perSel = $('[data-cdt-per]', wrap);
    const info = $('[data-cdt-info]', wrap);
    const pager = $('[data-cdt-pager]', wrap);
    const empty = $('[data-cdt-empty]', wrap);
    const checkPage = $('[data-cdt-checkpage]', wrap);
    let page = 1;
    let sortIdx = -1; let sortDir = 1;
    const fmt = (n) => n.toLocaleString('th-TH');
    const matches = () => rows.filter((r) => r.dataset.match !== '0');
    function apply() {
      const q = search ? search.value.trim().toLowerCase() : '';
      rows.forEach((r) => {
        let ok = q === '' || (r.dataset.search || '').includes(q);
        filters.forEach((f) => { if (f.value !== '' && r.dataset[f.dataset.cdtFilter] !== f.value) { ok = false; } });
        r.dataset.match = ok ? '1' : '0';
      });
      page = 1; render();
    }
    function render() {
      const per = perSel ? +perSel.value : 0;
      const vis = matches();
      const pages = per ? Math.max(1, Math.ceil(vis.length / per)) : 1;
      page = Math.min(Math.max(1, page), pages);
      const start = per ? (page - 1) * per : 0;
      const shown = new Set(per ? vis.slice(start, start + per) : vis);
      rows.forEach((r) => { r.hidden = !shown.has(r); });
      if (empty) { empty.hidden = vis.length > 0; }
      if (info) {
        info.innerHTML = vis.length ? 'แสดง <b>' + fmt(start + 1) + '–' + fmt(start + shown.size) + '</b> จาก <b>' + fmt(vis.length) + '</b> รายการ' + (vis.length !== rows.length ? ' <span class="muted">(กรองจากทั้งหมด ' + fmt(rows.length) + ')</span>' : '') : 'ไม่พบรายการตามเงื่อนไข';
      }
      if (pager) {
        pager.innerHTML = '';
        if (pages > 1) {
          const add = (label, p, cls) => {
            const b = document.createElement(p ? 'button' : 'span');
            b.className = 'pg ' + (cls || ''); b.textContent = label;
            if (p) { b.type = 'button'; b.addEventListener('click', () => { page = p; render(); wrap.scrollIntoView({ block: 'start' }); }); }
            pager.appendChild(b);
          };
          add('‹ ก่อนหน้า', page > 1 ? page - 1 : 0, page > 1 ? '' : 'pg-off');
          const win = [...new Set([1, page - 2, page - 1, page, page + 1, page + 2, pages])].filter((p) => p >= 1 && p <= pages).sort((a, b) => a - b);
          let prev = 0;
          win.forEach((p) => { if (p - prev > 1) { add('…', 0, 'pg-gap'); } if (p === page) { add(String(p), 0, 'pg-on'); } else { add(String(p), p); } prev = p; });
          add('ถัดไป ›', page < pages ? page + 1 : 0, page < pages ? '' : 'pg-off');
        }
      }
      syncChecks();
    }
    function syncChecks() {
      if (!checkPage) { return; }
      const boxes = rows.filter((r) => !r.hidden).map((r) => $('input[type=checkbox]', r)).filter(Boolean);
      const n = boxes.filter((b) => b.checked).length;
      checkPage.checked = boxes.length > 0 && n === boxes.length;
      checkPage.indeterminate = n > 0 && n < boxes.length;
    }
    $$('th[data-sort]', wrap).forEach((th) => {
      const trigger = $('.th-sort', th) || th;
      trigger.addEventListener('click', () => {
        const idx = th.cellIndex;
        sortDir = sortIdx === idx ? -sortDir : 1; sortIdx = idx;
        const num = th.dataset.sort === 'num';
        const key = (r) => { const c = r.cells[idx]; const v = c.dataset.sort !== undefined ? c.dataset.sort : c.textContent.trim(); return num ? parseFloat(v) || 0 : v; };
        rows.sort((a, b) => { const x = key(a); const y = key(b); return (num ? x - y : String(x).localeCompare(String(y), 'th')) * sortDir; });
        rows.forEach((r) => tbody.insertBefore(r, empty || null));
        $$('th[data-sort]', wrap).forEach((h) => {
          const on = h === th; h.classList.toggle('th-sorted', on);
          h.setAttribute('aria-sort', on ? (sortDir > 0 ? 'ascending' : 'descending') : 'none');
          const i = $('.th-sort i', h); if (i) { i.textContent = on ? (sortDir > 0 ? '▲' : '▼') : '↕'; }
        });
        render();
      });
    });
    if (search) { search.addEventListener('input', apply); }
    filters.forEach((f) => f.addEventListener('change', apply));
    if (perSel) { perSel.addEventListener('change', () => { page = 1; render(); }); }
    if (checkPage) {
      checkPage.addEventListener('change', () => {
        rows.filter((r) => !r.hidden).forEach((r) => { const b = $('input[type=checkbox]', r); if (b) { b.checked = checkPage.checked; } });
        wrap.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }
    tbody.addEventListener('change', syncChecks);
    apply();
  });

  /* bulk bar: count ticked rows, show the options of the chosen command, confirm before removing */
  $$('[data-bulkbar]').forEach((bar) => {
    const boxes = () => $$('input[type=checkbox][form="' + bar.id + '"]');
    const count = $('[data-bulk-count]', bar);
    const sel = $('[data-bulk-action]', bar);
    const submit = $('[data-bulk-submit]', bar);
    const refresh = () => {
      const n = boxes().filter((b) => b.checked).length;
      count.textContent = n;
      bar.classList.toggle('is-active', n > 0);
      $$('[data-bulk-for]', bar).forEach((o) => { o.hidden = o.dataset.bulkFor !== sel.value; });
      submit.disabled = n === 0 || sel.value === '';
      boxes().forEach((b) => { const tr = b.closest('tr'); if (tr) { tr.classList.toggle('row-picked', b.checked); } });
    };
    document.addEventListener('change', (ev) => { if (ev.target === sel || (ev.target.matches && ev.target.matches('input[type=checkbox]'))) { refresh(); } });
    $('[data-bulk-clear]', bar).addEventListener('click', () => { boxes().forEach((b) => { b.checked = false; }); const cp = $('[data-cdt-checkpage]'); if (cp) { cp.checked = false; cp.indeterminate = false; } refresh(); });
    bar.addEventListener('submit', (ev) => {
      const n = boxes().filter((b) => b.checked).length;
      if (sel.value === 'remove' && !window.confirm('ยกเลิกการมอบหมาย ' + n + ' รายการ?' + ($('[name=bulk_force]', bar).checked ? '\nรวมคนที่กรอกข้อมูลแล้ว — ข้อมูลและไฟล์ของคนเหล่านั้นจะถูกลบ' : ''))) { ev.preventDefault(); }
    });
    refresh();
  });

  /* datatable toolbar: filters apply as soon as a dropdown changes */
  $$('form[data-dt-form] select').forEach((sel) => sel.addEventListener('change', () => sel.form.submit()));
  $$('[data-check-group]').forEach((c) => c.addEventListener('change', () => {
    $$('.upitem:not([hidden]) input[type=checkbox]', c.closest('fieldset')).forEach((i) => { i.checked = c.checked; });
  }));

  /* file drop zones */
  $$('.drop input[type=file]').forEach((inp) => {
    const zone = inp.closest('.drop'); const label = zone.querySelector('span'); const orig = label.textContent;
    inp.addEventListener('change', () => {
      const n = inp.files.length;
      zone.classList.toggle('has-files', n > 0);
      label.textContent = n ? 'เลือกแล้ว ' + n + ' ไฟล์: ' + Array.from(inp.files).map((f) => f.name).join(', ') + ' — จะอัปโหลดเมื่อกดบันทึก' : orig;
    });
    ['dragenter', 'dragover'].forEach((ev) => zone.addEventListener(ev, () => zone.classList.add('is-over')));
    ['dragleave', 'drop'].forEach((ev) => zone.addEventListener(ev, () => zone.classList.remove('is-over')));
  });

  /* unsaved-changes guard */
  let dirty = false;
  function markDirty() { dirty = true; }
  $$('form[data-dirty-guard]').forEach((f) => {
    f.addEventListener('input', markDirty); f.addEventListener('change', markDirty);
    f.addEventListener('submit', () => { dirty = false; });
  });
  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  /* installer: checkbox hides a block */
  $$('[data-toggle-target]').forEach((c) => {
    const t = $(c.dataset.toggleTarget); if (!t) return;
    const apply = () => { t.hidden = c.checked; $$('input', t).forEach((i) => { i.disabled = c.checked; }); };
    c.addEventListener('change', apply); apply();
  });

  /* stat tiles that point inside the page (#id): open a closed <details> there and flash it */
  (function () {
    function go(hash) {
      if (!hash || hash.length < 2 || hash === "#ai") return;
      let el; try { el = document.querySelector(hash); } catch (_) { return; }
      if (!el) return;
      if (el.tagName === 'DETAILS') el.open = true;
      el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      el.classList.remove('jump-flash'); void el.offsetWidth; el.classList.add('jump-flash');
    }
    document.addEventListener('click', function (e) {
      const a = e.target.closest && e.target.closest('a.figure[href^="#"]');
      if (!a) return;
      e.preventDefault();
      history.replaceState(null, '', a.getAttribute('href'));
      go(a.getAttribute('href'));
    });
    if (location.hash) setTimeout(function () { go(location.hash); }, 60);
  })();

  /* page-change skeleton: while the next page loads, the content area shows
     grey placeholder blocks instead of the old page. Only for normal in-app
     navigation; downloads, new tabs, prints and POST forms are left alone. */
  (function () {
    const main = document.querySelector('main.main:not(.main-bare)');
    if (!main) return;
    const SKIP = /^(export|file|icfile|reqfile|ic_export|printform|logout|ai_chat)$/;
    let timer = null, sk = null;
    function routeOf(u) { return u.searchParams.get('r') || 'home'; }
    function eligible(u) {
      if (u.origin !== location.origin) return false;
      if (u.pathname !== location.pathname) return false;          // only index.php pages
      if (SKIP.test(routeOf(u))) return false;
      if (u.href.split('#')[0] === location.href.split('#')[0] && u.hash) return false; // in-page jump
      return true;
    }
    function build() {
      const bar = (w, cls) => '<span class="sk ' + (cls || '') + '" style="width:' + w + '"></span>';
      let tiles = '', rows = '';
      for (let i = 0; i < 4; i++) tiles += '<div class="sk-tile">' + bar('46%', 'sk-sm') + bar('38%', 'sk-xl') + bar('62%', 'sk-sm') + '</div>';
      for (let i = 0; i < 6; i++) rows += '<div class="sk-row">' + bar('6%') + bar((28 + (i * 7) % 22) + '%') + bar('18%') + bar('12%', 'sk-pill') + '</div>';
      const el = document.createElement('div');
      el.className = 'page-skeleton';
      el.setAttribute('aria-busy', 'true');
      el.setAttribute('aria-label', 'กำลังโหลดหน้า');
      el.innerHTML =
        '<div class="sk-head">' + bar('120px', 'sk-sm') + bar('42%', 'sk-h1') + bar('58%', 'sk-sm') + '</div>' +
        '<div class="sk-tiles">' + tiles + '</div>' +
        '<div class="sk-card">' + '<div class="sk-row sk-row-head">' + bar('22%') + bar('12%', 'sk-pill') + '</div>' + rows + '</div>';
      return el;
    }
    function show(targetRoute) {
      clearTimeout(timer);
      // wait a moment: fast pages never flash the skeleton
      timer = setTimeout(function () {
        if (!sk) sk = build();
        // keep the tabs of the current group when moving between its tabs
        const tabs = main.querySelector('.section-tabs');
        const keepTabs = tabs && Array.from(tabs.querySelectorAll('a')).some(function (a) {
          try { return routeOf(new URL(a.href)) === targetRoute; } catch (_) { return false; }
        });
        if (keepTabs) {
          tabs.querySelectorAll('a').forEach(function (a) {
            const on = routeOf(new URL(a.href)) === targetRoute;
            a.classList.toggle('on', on);
          });
        }
        main.classList.toggle('sk-keep-tabs', !!keepTabs);
        main.appendChild(sk);
        main.classList.add('is-loading');
        const rl = document.getElementById('rail'); if (rl) rl.classList.remove('open');
        main.setAttribute('aria-busy', 'true');
      }, 120);
    }
    function hide() {
      clearTimeout(timer);
      main.classList.remove('is-loading', 'sk-keep-tabs');
      main.removeAttribute('aria-busy');
      if (sk && sk.parentNode) sk.parentNode.removeChild(sk);
    }
    function markRail(targetRoute) {
      // highlight the menu item being opened straight away
      const rail = document.getElementById('rail');
      if (!rail) return;
      const link = Array.from(rail.querySelectorAll('nav a')).find(function (a) {
        try { return routeOf(new URL(a.href)) === targetRoute; } catch (_) { return false; }
      });
      if (!link) return;
      rail.querySelectorAll('nav a.on').forEach(function (a) { a.classList.remove('on'); });
      link.classList.add('on');
    }
    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const a = e.target.closest && e.target.closest('a[href]');
      if (!a || a.target && a.target !== '_self' || a.hasAttribute('download') || a.hasAttribute('data-no-skeleton')) return;
      const href = a.getAttribute('href');
      if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return;
      let u; try { u = new URL(a.href); } catch (_) { return; }
      if (!eligible(u)) return;
      // let confirm boxes and other handlers decide first
      setTimeout(function () {
        if (e.defaultPrevented) return;
        const r = routeOf(u);
        markRail(r);
        show(r);
      }, 0);
    });
    document.addEventListener('submit', function (e) {
      const f = e.target;
      if (!f || (f.method || 'get').toLowerCase() !== 'get' || f.target && f.target !== '_self' || f.hasAttribute('data-no-skeleton')) return;
      let u; try { u = new URL(f.action || location.href); } catch (_) { return; }
      const rIn = f.querySelector('[name="r"]');
      if (rIn) u.searchParams.set('r', rIn.value);
      if (!eligible(u)) return;
      setTimeout(function () { if (!e.defaultPrevented) show(routeOf(u)); }, 0);
    });
    // back/forward cache, or a download that never left the page
    window.addEventListener('pageshow', hide);
    window.addEventListener('pagehide', function () { clearTimeout(timer); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && main.classList.contains('is-loading')) setTimeout(hide, 8000); });
  })();

  /* busy overlay for long POSTs (system update, migrations, imports).
     The form posts normally; the page stays until the server redirects back,
     so the overlay fills that wait. Steps are estimated by time, not real progress. */
  (function () {
    let overlay = null, tick = null, stepTick = null;
    function build() {
      overlay = document.createElement('div');
      overlay.className = 'busy-overlay';
      overlay.hidden = true;
      overlay.setAttribute('role', 'alertdialog');
      overlay.setAttribute('aria-modal', 'true');
      overlay.setAttribute('aria-live', 'polite');
      overlay.innerHTML =
        '<div class="busy-box">' +
          '<div class="busy-orbit" aria-hidden="true"><span class="busy-ring"></span><span class="busy-dot d1"></span><span class="busy-dot d2"></span><span class="busy-dot d3"></span></div>' +
          '<p class="busy-title"></p>' +
          '<ol class="busy-steps"></ol>' +
          '<div class="busy-bar" aria-hidden="true"></div>' +
          '<div class="busy-meta">ผ่านไป <b class="busy-time">0:00</b> นาที</div>' +
          '<div class="busy-warn">กรุณาอย่าปิดหรือรีเฟรชหน้านี้จนกว่าจะเสร็จ</div>' +
        '</div>';
      document.body.appendChild(overlay);
    }
    function show(form) {
      if (!overlay) build();
      const steps = (form.dataset.busySteps || 'กำลังดำเนินการ').split('|');
      const list = overlay.querySelector('.busy-steps');
      const timeEl = overlay.querySelector('.busy-time');
      const warnEl = overlay.querySelector('.busy-warn');
      overlay.querySelector('.busy-title').textContent = form.dataset.busyOverlay || 'กำลังดำเนินการ';
      warnEl.textContent = 'กรุณาอย่าปิดหรือรีเฟรชหน้านี้จนกว่าจะเสร็จ';
      warnEl.classList.remove('is-late');
      list.innerHTML = '';
      steps.forEach(function (t) { const li = document.createElement('li'); li.textContent = t; list.appendChild(li); });
      const items = Array.from(list.children);
      let i = 0;
      const mark = function () { items.forEach(function (li, k) { li.className = k < i ? 'done' : (k === i ? 'now' : ''); }); };
      mark();
      overlay.hidden = false;
      document.body.classList.add('is-busy');
      const start = Date.now();
      tick = setInterval(function () {
        const s = Math.floor((Date.now() - start) / 1000);
        timeEl.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        if (s === 90) { warnEl.textContent = 'ใช้เวลานานกว่าปกติ (เครือข่ายช้าหรือข้อมูลมาก) ระบบยังทำงานอยู่ กรุณารอ'; warnEl.classList.add('is-late'); }
        if (s === 320) warnEl.textContent = 'เกินเวลาที่กำหนด หากหน้าไม่เปลี่ยน ให้เปิดหน้านี้ใหม่เพื่อดูผลล่าสุด';
      }, 1000);
      // move on every ~6 s and stay on the last step (never loop back)
      stepTick = setInterval(function () { if (i < items.length - 1) { i++; mark(); } }, 6000);
      // disable only after the submit is under way, so the button's name/value is still posted
      form.querySelectorAll('button, input[type=submit]').forEach(function (b) { b.disabled = true; });
    }
    function hide() {
      clearInterval(tick); clearInterval(stepTick);
      if (overlay) overlay.hidden = true;
      document.body.classList.remove('is-busy');
      document.querySelectorAll('form[data-busy-overlay] [disabled]').forEach(function (b) { if (!b.hasAttribute('data-keep-disabled')) b.disabled = false; });
    }
    document.querySelectorAll('form[data-busy-overlay] [disabled]').forEach(function (b) { b.setAttribute('data-keep-disabled', ''); });
    document.addEventListener('submit', function (e) {
      const form = e.target.closest && e.target.closest('form[data-busy-overlay]');
      if (!form) return;
      // let other handlers (confirm boxes, validation) decide first
      setTimeout(function () { if (!e.defaultPrevented) show(form); }, 0);
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) hide(); });
  })();

  /* autosave the answer form (answers only; files still go with the buttons) */
  (function () {
    const form = document.querySelector('form[data-autosave]');
    if (!form) return;
    const status = form.querySelector('[data-save-status]');
    let changed = false, busy = false;
    form.addEventListener('input', function (e) { if (!e.target.matches('input[type=file]')) changed = true; });
    form.addEventListener('change', function (e) { if (!e.target.matches('input[type=file]')) changed = true; });
    form.addEventListener('submit', function () { changed = false; });
    async function save() {
      if (!changed || busy) return;
      busy = true; changed = false;
      const fd = new FormData(form);
      Array.from(fd.keys()).forEach(function (k) { if (k.indexOf('evidence') === 0 || k === 'del_att[]') fd.delete(k); });
      fd.set('action', 'save');
      if (status) status.textContent = 'กำลังบันทึกอัตโนมัติ…';
      try {
        const r = await fetch(location.href, { method: 'POST', body: fd, headers: { 'X-Autosave': '1' }, credentials: 'same-origin' });
        const j = await r.json();
        if (j && j.ok && status) status.textContent = 'บันทึกอัตโนมัติแล้ว ' + j.at + ' น. (ยังไม่ส่ง)';
      } catch (_) {
        changed = true;
        if (status) status.textContent = 'บันทึกอัตโนมัติไม่สำเร็จ — กด “บันทึกไว้ก่อน”';
      }
      busy = false;
    }
    setInterval(save, 30000);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') save(); });
  })();

  /* AI admin: a preset fills in the provider form */
  $$('[data-ai-preset-form]').forEach((f) => $$('input[name=preset]', f).forEach((r) => r.addEventListener('change', () => {
    const d = r.dataset; f.elements.name.value = d.name; f.elements.base_url.value = d.base; f.elements.auth_style.value = d.auth;
    f.elements.is_external.checked = d.ext === '1'; const h = $('[data-preset-hint]', f); if (h) h.textContent = d.hint;
  })));

  /* ---------- AI assistant (floating button + chat panel) ---------- */
  (function () {
    const root = $('#ai'); if (!root) return;
    const panel = $('.ai-panel', root), log = $('[data-ai-log]', root), input = $('[data-ai-input]', root);
    const form = $('[data-ai-form]', root), sel = $('[data-ai-model]', root), extNote = $('[data-ai-ext]', root), mic = $('[data-ai-mic]', root);
    const key = 'aiChat:' + root.dataset.uid;
    const csrf = ($('meta[name="csrf-token"]') || {}).content || '';
    let history = [];
    try { history = JSON.parse(sessionStorage.getItem(key) || '[]'); } catch (_) { history = []; }
    let busy = false;

    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    function md(t) {
      const lines = esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/`([^`]+)`/g, '<code>$1</code>').split('\n');
      let html = '', list = false;
      lines.forEach((l) => {
        const m = l.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/);
        if (m) { if (!list) { html += '<ul>'; list = true; } html += '<li>' + m[1] + '</li>'; return; }
        if (list) { html += '</ul>'; list = false; }
        if (l.trim() !== '') html += '<p>' + l.replace(/^#+\s*/, '') + '</p>';
      });
      return html + (list ? '</ul>' : '');
    }
    function add(role, text, links, extra) {
      const d = document.createElement('div'); d.className = 'ai-msg ' + (role === 'user' ? 'ai-me' : role === 'error' ? 'ai-err' : 'ai-bot');
      d.innerHTML = role === 'user' ? '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>' : md(text);
      (links || []).forEach((l) => {
        if (!/^index\.php\?r=[a-z_]/.test(l.url)) return;
        const a = document.createElement('a'); a.className = 'ai-link'; a.href = l.url; a.textContent = '→ ' + (l.label || 'เปิด'); d.appendChild(a);
      });
      if (extra) d.appendChild(extra);
      log.appendChild(d); log.scrollTop = log.scrollHeight; return d;
    }
    function save() { try { sessionStorage.setItem(key, JSON.stringify(history.slice(-30))); } catch (_) {} }
    history.forEach((m) => add(m.role, m.content, m.links));

    function syncModel() {
      const o = sel && sel.selectedOptions[0];
      if (extNote) extNote.hidden = !(o && o.dataset.ext === '1');
    }
    if (sel) {
      try { const v = localStorage.getItem('aiModel'); if (v && $$('option', sel).some((o) => o.value === v)) sel.value = v; } catch (_) {}
      sel.addEventListener('change', () => { try { localStorage.setItem('aiModel', sel.value); } catch (_) {} syncModel(); });
      syncModel();
    }
    function toggle(open) {
      const on = open === undefined ? panel.hidden : open;
      panel.hidden = !on; root.classList.toggle('is-open', on);
      if (on) { log.scrollTop = log.scrollHeight; setTimeout(() => input.focus(), 50); }
    }
    $$('[data-ai-toggle]', root).forEach((b) => b.addEventListener('click', () => toggle()));
    if (location.hash === '#ai') toggle(true);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden) toggle(false); });
    $('[data-ai-clear]', root).addEventListener('click', () => {
      history = []; save(); $$('.ai-msg', log).slice(1).forEach((m) => m.remove()); input.focus();
    });
    $$('[data-ai-ask]', root).forEach((b) => b.addEventListener('click', () => { input.value = b.dataset.aiAsk; send(); }));

    const grow = () => { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 140) + 'px'; };
    input.addEventListener('input', grow);
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
    form.addEventListener('submit', (e) => { e.preventDefault(); send(); });

    async function send() {
      const text = input.value.trim(); if (!text || busy) return;
      if (rec && listening) rec.stop();
      busy = true; root.classList.add('is-busy');
      history.push({ role: 'user', content: text }); save(); add('user', text);
      input.value = ''; grow();
      const wait = add('bot', ''); wait.classList.add('ai-wait'); wait.innerHTML = '<span></span><span></span><span></span>';
      try {
        const r = await fetch(root.dataset.endpoint, {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ model: sel ? sel.value : 0, messages: history.map((m) => ({ role: m.role, content: m.content })) }),
        });
        let j = null; try { j = await r.json(); } catch (_) {}
        wait.remove();
        if (!j || !j.ok) {
          add('error', (j && j.error) || ('เกิดข้อผิดพลาด (' + r.status + ')'));
          history.pop(); save(); input.value = text; grow();
        } else {
          let extra = null;
          if (j.changed && /[?&]r=respond\b/.test(location.search)) {
            extra = document.createElement('button'); extra.type = 'button'; extra.className = 'ai-link'; extra.textContent = '↻ โหลดหน้านี้ใหม่เพื่อดูคำตอบที่บันทึก';
            extra.addEventListener('click', () => location.reload());
          }
          history.push({ role: 'assistant', content: j.reply, links: j.links || [] }); save();
          add('bot', j.reply, j.links, extra);
        }
      } catch (err) {
        wait.remove(); add('error', 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้'); history.pop(); save(); input.value = text;
      } finally { busy = false; root.classList.remove('is-busy'); input.focus(); }
    }

    /* speech → text, using the browser's own recogniser */
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    let rec = null, listening = false, base = '';
    if (SR && mic) {
      mic.hidden = false;
      rec = new SR(); rec.lang = 'th-TH'; rec.interimResults = true; rec.continuous = true;
      rec.onresult = (e) => {
        let fin = '', interim = '';
        for (let i = e.resultIndex; i < e.results.length; i++) { const t = e.results[i][0].transcript; if (e.results[i].isFinal) fin += t; else interim += t; }
        if (fin) base = (base + ' ' + fin).trim();
        input.value = (base + ' ' + interim).trim(); grow();
      };
      rec.onend = () => { listening = false; mic.classList.remove('on'); mic.title = 'พูดแทนพิมพ์'; };
      rec.onerror = (e) => { if (e.error === 'not-allowed') add('error', 'เบราว์เซอร์ไม่อนุญาตให้ใช้ไมโครโฟน — อนุญาตที่ไอคอนแม่กุญแจบนแถบที่อยู่'); };
      mic.addEventListener('click', () => {
        if (listening) { rec.stop(); return; }
        base = input.value.trim();
        try { rec.start(); listening = true; mic.classList.add('on'); mic.title = 'กำลังฟัง… กดอีกครั้งเพื่อหยุด'; } catch (_) {}
      });
    }
  })();
})();

/* searchable select: <select data-combo> becomes a type-to-filter autocomplete.
   The real <select> stays in the form (hidden) and carries the value. */
(function () {
  const norm = (s) => (s || '').toLowerCase().replace(/\s+/g, ' ').trim();
  document.querySelectorAll('select[data-combo]').forEach((sel) => {
    const required = sel.required;
    sel.required = false;
    sel.hidden = true;
    const wrap = document.createElement('div');
    wrap.className = 'combo';
    const inp = document.createElement('input');
    inp.type = 'text';
    inp.className = sel.className || 'input';
    inp.autocomplete = 'off';
    inp.setAttribute('role', 'combobox');
    inp.setAttribute('aria-expanded', 'false');
    inp.placeholder = sel.dataset.combo || 'พิมพ์เพื่อค้นหา…';
    if (required) inp.required = true;
    const list = document.createElement('ul');
    list.className = 'combo-list';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    wrap.append(inp, list);
    sel.after(wrap);

    // flatten options once: {value, text, group, key}
    const items = [];
    Array.from(sel.options).forEach((o) => {
      if (!o.value) return;
      const group = o.parentElement.tagName === 'OPTGROUP' ? o.parentElement.label : '';
      items.push({ value: o.value, text: o.textContent.trim(), group, key: norm(o.textContent + ' ' + group) });
    });

    let shown = [], active = -1;
    const MAX = 80;
    const pick = (it) => {
      sel.value = it ? it.value : '';
      inp.value = it ? it.text : '';
      inp.setCustomValidity('');
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      close();
    };
    const close = () => { list.hidden = true; inp.setAttribute('aria-expanded', 'false'); active = -1; };
    const setActive = (i) => {
      const lis = list.querySelectorAll('li[data-i]');
      if (!lis.length) return;
      active = (i + lis.length) % lis.length;
      lis.forEach((li, k) => li.classList.toggle('is-active', k === active));
      lis[active].scrollIntoView({ block: 'nearest' });
    };
    const render = () => {
      const terms = norm(inp.value).split(' ').filter(Boolean);
      const hits = items.filter((it) => terms.every((t) => it.key.includes(t)));
      shown = hits.slice(0, MAX);
      list.innerHTML = '';
      let lastGroup = null;
      shown.forEach((it, i) => {
        if (it.group !== lastGroup && it.group) {
          const g = document.createElement('li');
          g.className = 'combo-group';
          g.textContent = it.group;
          list.append(g);
        }
        lastGroup = it.group;
        const li = document.createElement('li');
        li.dataset.i = i;
        li.setAttribute('role', 'option');
        li.textContent = it.text;
        if (it.value === sel.value) li.classList.add('is-sel');
        li.addEventListener('mousedown', (e) => { e.preventDefault(); pick(it); });
        list.append(li);
      });
      if (!hits.length) {
        const li = document.createElement('li');
        li.className = 'combo-empty';
        li.textContent = 'ไม่พบรายชื่อที่ตรงกับ “' + inp.value.trim() + '”';
        list.append(li);
      } else if (hits.length > MAX) {
        const li = document.createElement('li');
        li.className = 'combo-empty';
        li.textContent = 'แสดง ' + MAX + ' จาก ' + hits.length + ' รายชื่อ — พิมพ์เพิ่มเพื่อกรอง';
        list.append(li);
      }
      list.hidden = false;
      inp.setAttribute('aria-expanded', 'true');
      active = -1;
      if (terms.length && shown.length) setActive(0);
    };

    inp.addEventListener('focus', () => { inp.select(); render(); });
    inp.addEventListener('click', () => { if (list.hidden) render(); });
    inp.addEventListener('input', () => { sel.value = ''; render(); });
    inp.addEventListener('blur', () => {
      // leave a typed name that exactly matches one option selected; otherwise restore
      if (!sel.value) {
        const exact = items.filter((it) => norm(it.text) === norm(inp.value));
        if (exact.length === 1) pick(exact[0]); else if (inp.value && shown.length === 1) pick(shown[0]);
      }
      const cur = items.find((it) => it.value === sel.value);
      if (cur) inp.value = cur.text;
      close();
    });
    inp.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) render(); setActive(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
      else if (e.key === 'Enter') {
        if (!list.hidden && active >= 0 && shown[active]) { e.preventDefault(); pick(shown[active]); }
        else if (!list.hidden && shown.length === 1) { e.preventDefault(); pick(shown[0]); }
      } else if (e.key === 'Escape') { if (!list.hidden) { e.preventDefault(); close(); } }
    });

    // the visible box must name someone from the list before the form submits
    sel.form && sel.form.addEventListener('submit', (e) => {
      if (required && !sel.value) {
        e.preventDefault();
        inp.setCustomValidity(inp.value ? 'เลือกชื่อจากรายการ' : 'กรุณาเลือกผู้ให้ข้อมูล');
        inp.reportValidity();
      }
    });
    inp.addEventListener('input', () => inp.setCustomValidity(''));

    // preselected value (e.g. after a validation round-trip)
    const pre = items.find((it) => it.value === sel.value);
    if (pre) inp.value = pre.text;
  });
})();

/* public landing: filter result cards by text and fiscal year */
(function () {
  const box = document.querySelector('[data-pub-filter]'); if (!box) return;
  const q = box.querySelector('[data-pub-q]'), y = box.querySelector('[data-pub-year]');
  const cards = Array.from(document.querySelectorAll('[data-pub-card]')), none = document.querySelector('[data-pub-none]');
  const apply = () => {
    const terms = (q.value || '').toLowerCase().split(/\s+/).filter(Boolean), yr = y ? y.value : '';
    let n = 0;
    cards.forEach((c) => { const ok = terms.every((t) => c.dataset.search.includes(t)) && (!yr || c.dataset.year === yr); c.hidden = !ok; if (ok) n++; });
    if (none) none.hidden = n > 0;
  };
  q.addEventListener('input', apply); if (y) y.addEventListener('change', apply);
})();

/* send-out sheet: toggle the "where this total comes from" panel under each number */
(function () {
  document.querySelectorAll('[data-src-toggle]').forEach((btn) => btn.addEventListener('click', () => {
    const panel = document.getElementById(btn.dataset.srcToggle); if (!panel) return;
    panel.hidden = !panel.hidden;
    btn.setAttribute('aria-expanded', String(!panel.hidden));
  }));
})();
