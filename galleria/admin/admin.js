// Galleria-ylläpito
(() => {
  const CSRF = document.body.dataset.csrf;
  const $ = (s) => document.querySelector(s);

  async function api(action, data) {
    const res = await fetch('api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'X-CSRF': CSRF },
      body: data,
      credentials: 'same-origin',
    });
    let json;
    try { json = await res.json(); } catch { json = { ok: false, msg: 'Palvelin vastasi virheellä (' + res.status + ')' }; }
    return json;
  }

  function logItem(ul, text, cls) {
    const li = document.createElement('li');
    li.textContent = text;
    if (cls) li.className = cls;
    ul.prepend(li);
    return li;
  }

  function setProgress(wrap, done, total) {
    wrap.hidden = false;
    wrap.firstElementChild.style.width = (total ? Math.round((done / total) * 100) : 0) + '%';
  }

  // Kirjaudu ulos: passkey-istunto päättyy koko sivustolta, ja kirjautumissivulle mennään joka tapauksessa
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-logout]');
    if (!b) return;
    b.disabled = true;
    fetch('/passkey/api.php?action=logout', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-Passkey': '1', 'Content-Type': 'application/json' }, body: '{}'
    }).catch(() => {}).finally(() => { location.href = '/passkey/login.php'; });
  });

  // vahvistukset

  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-confirm]');
    if (b && !confirm(b.dataset.confirm)) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);

  document.querySelectorAll('[data-autosubmit]').forEach((el) =>
    el.addEventListener('change', () => el.form.submit()));

  // ---------- lataus ----------
  const files = $('#upFiles');
  if (files) {
    const drop = $('#drop');
    const sel = $('#upAlbum');
    const newWrap = $('#upNewWrap');
    const log = $('#upLog');
    const status = $('#upStatus');
    const prog = $('#upProg');
    let busy = false;

    sel.addEventListener('change', () => {
      newWrap.hidden = sel.value !== '__new';
      if (!newWrap.hidden) $('#upNew').focus();
    });

    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => {
      e.preventDefault();
      drop.classList.add('over');
    }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('over')));
    drop.addEventListener('drop', (e) => {
      e.preventDefault();
      if (e.dataTransfer?.files?.length) run([...e.dataTransfer.files]);
    });
    files.addEventListener('change', () => {
      if (files.files.length) run([...files.files]);
      files.value = '';
    });

    async function resolveAlbum() {
      if (sel.value !== '__new') return sel.value;
      const name = $('#upNew').value.trim();
      if (!name) { alert('Anna uuden albumin nimi.'); return null; }
      const fd = new FormData();
      fd.append('name', name);
      const r = await api('album_create', fd);
      if (!r.ok) { alert(r.msg); return null; }
      const opt = new Option(r.name, r.id, true, true);
      sel.insertBefore(opt, sel.querySelector('option[value="__new"]'));
      newWrap.hidden = true;
      $('#upNew').value = '';
      return r.id;
    }

    async function run(list) {
      if (busy) return;
      busy = true;
      const album = await resolveAlbum();
      if (album === null) { busy = false; return; }
      const imgs = list.filter((f) => f.type.startsWith('image/') || /\.(heic|heif)$/i.test(f.name));
      let done = 0, added = 0, dup = 0, err = 0;
      setProgress(prog, 0, imgs.length);
      for (const f of imgs) {
        status.textContent = `Ladataan ${done + 1}/${imgs.length}: ${f.name}`;
        const fd = new FormData();
        fd.append('photo', f, f.name);
        fd.append('album', album);
        fd.append('lastModified', String(f.lastModified || 0));
        let r;
        try { r = await api('upload', fd); } catch { r = { ok: false, msg: 'Yhteysvirhe' }; }
        done++;
        setProgress(prog, done, imgs.length);
        if (r.ok && r.status === 'added') { added++; logItem(log, '✓ ' + f.name, 'ok'); }
        else if (r.ok) { dup++; logItem(log, '= ' + f.name + (r.status === 'linked' ? ' (oli jo, liitetty albumiin)' : r.status === 'updated' ? ' (oli jo, sijainti tai kamera täydennetty)' : ' (oli jo galleriassa)'), 'dup'); }
        else if (r.status === 'quota') { err++; logItem(log, '✕ ' + r.msg + ' – lataus pysäytetty.', 'err'); break; }
        else { err++; logItem(log, '✕ ' + f.name + ': ' + r.msg, 'err'); }
      }
      status.textContent = `Valmis: ${added} uutta, ${dup} jo olemassa, ${err} virhettä.`;
      busy = false;
    }
  }

  // ---------- import ----------
  const start = $('#impStart');
  if (start) {
    const stop = $('#impStop');
    const prog = $('#impProg');
    const status = $('#impStatus');
    const log = $('#impLog');
    let stopping = false;
    let finished = false;

    start.addEventListener('click', async () => {
      if (finished) { location.reload(); return; }
      const total = parseInt(start.dataset.total, 10) || 0;
      start.disabled = true;
      stop.hidden = false;
      stopping = false;
      let done = 0, added = 0, dup = 0, upd = 0, err = 0, fails = 0;
      setProgress(prog, 0, total);
      while (!stopping) {
        const fd = new FormData();
        fd.append('folders', $('#impFolders').checked ? '1' : '0');
        fd.append('album', $('#impAlbum').value);
        let r;
        try { r = await api('import_step', fd); } catch { r = { ok: false, msg: 'Yhteysvirhe' }; }
        if (!r.ok) {
          logItem(log, '✕ ' + r.msg, 'err');
          if (r.busy || ++fails >= 3) break;
          await new Promise((ok) => setTimeout(ok, 3000));
          continue;
        }
        fails = 0;
        if (r.quota) {
          logItem(log, '✕ ' + r.msg + ' – tuonti pysäytetty.', 'err');
          stopping = true;
        }
        done += r.done;
        added += r.added || 0;
        dup += (r.duplicate || 0) + (r.linked || 0);
        upd += r.updated || 0;                      // jo galleriassa, sijainti tai kamera täydennetty
        err += r.error || 0;
        (r.errors || []).forEach((m) => logItem(log, '✕ ' + m, 'err'));
        setProgress(prog, done, Math.max(total, done + r.remaining));
        status.textContent = `Käsitelty ${done} · uusia ${added} · tuplia ${dup} · tiedot täydennetty ${upd} · virheitä ${err} · jäljellä ${r.remaining}`;
        if (r.remaining === 0 || r.done === 0) break;
      }
      status.textContent += stopping ? ' — pysäytetty.' : ' — valmis.';
      stop.hidden = true;
      start.disabled = false;
      start.textContent = 'Päivitä tilanne';
      finished = true;
    });
    stop.addEventListener('click', () => { stopping = true; stop.disabled = true; });

    $('#impClear').addEventListener('click', async () => {
      const r = await api('import_clear', new FormData());
      alert(r.ok ? `Poistettu ${r.removed} tiedostoa.` : r.msg);
      location.reload();
    });
  }

  // ---------- kuvat: valitse kaikki ----------
  const selAll = $('#selAll');
  if (selAll) {
    selAll.addEventListener('change', () =>
      document.querySelectorAll('input[name="ids[]"]').forEach((c) => { c.checked = selAll.checked; }));
    const bulkBtn = document.querySelector('[data-confirm-bulk]');
    bulkBtn.addEventListener('click', (e) => {
      const form = $('#bulk');
      const n = document.querySelectorAll('input[name="ids[]"]:checked').length;
      const act = form.bulk_action.value;
      if (!n || !act) { e.preventDefault(); alert('Valitse kuvat ja toiminto.'); return; }
      if (act === 'delete' && !confirm(`Poistetaanko ${n} kuvaa pysyvästi?`)) e.preventDefault();
    });
  }
})();
