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
    $$('input, select, textarea', el).forEach((i) => { i.disabled = !on; });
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
    $$('.upitem', box).forEach((it) => { it.hidden = q !== '' && !it.dataset.text.toLowerCase().includes(q); });
    $$('.upgroup', box).forEach((g) => { g.hidden = $$('.upitem', g).every((it) => it.hidden); });
  }));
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
})();
