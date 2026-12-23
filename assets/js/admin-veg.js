/*
 * FreshSupply admin, the Vegetables screen.
 * Changes are sent in the background and only the list is redrawn, so the screen does not jump and a price typed
 * but not saved yet is kept. "Arrange" lets the shop order be changed by holding a vegetable and moving it.
 */
(function () {
  'use strict';
  var root = document.getElementById('vg');
  if (!root) return;
  var $ = function (id) { return document.getElementById(id); };
  var API = '../api/vegetables.php?action=';

  function post(action, body) {
    return fetch(API + action, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json(); })
      .catch(function () { return { success: false, message: 'Network problem. Not saved.' }; });
  }

  function flashToast() {
    var f = $('invFlash');
    if (!f) return;
    var bad = f.getAttribute('role') === 'alert';
    adminToast(f.textContent, bad ? 'bad' : '');
    if (!bad) f.hidden = true;
  }

  /* ── search ── */
  function search() {
    var q = $('vegSearch').value.trim().toLowerCase(), shown = 0, rows = root.querySelectorAll('.inv');
    rows.forEach(function (row) { var ok = row.dataset.name.indexOf(q) !== -1; row.hidden = !ok; if (ok) shown++; });
    var none = $('vgNone');
    if (none) none.hidden = shown > 0;
  }
  $('vegSearch').addEventListener('input', search);

  /* ── redraw from a fresh copy of the page ── */
  function swap(html) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    if (!doc.getElementById('vgList')) { location.reload(); return; }   // signed out, or an error page
    var open = Array.prototype.map.call(root.querySelectorAll('.inv-more[open], .inv-buy[open], .inv-history[open]'), function (d) {
      return d.closest('.inv') ? d.closest('.inv').id : (d.id || 'history');
    });
    var typed = {};
    root.querySelectorAll('.inv.dirty').forEach(function (li) { typed[li.id] = li.querySelector('.price').value; });
    ['vgTop', 'vgList', 'vgHistory', 'arrList'].forEach(function (id) {
      var from = doc.getElementById(id), to = $(id);
      if (from && to) to.innerHTML = from.innerHTML;
    });
    open.forEach(function (id) {
      var d = id === 'history' ? root.querySelector('.inv-history') : $(id);
      if (d && d.classList.contains('inv')) d = d.querySelector('.inv-more');
      if (d) d.open = true;
    });
    Object.keys(typed).forEach(function (id) {
      var li = $(id);
      if (li) { li.querySelector('.price').value = typed[id]; li.classList.add('dirty'); }
    });
    var count = doc.querySelector('.veg-head .order-count');
    if (count) root.querySelector('.veg-head .order-count').textContent = count.textContent;
    search();
    flashToast();
  }
  function refresh() {
    return fetch(location.href, { cache: 'no-store' }).then(function (r) { return r.text(); }).then(swap)
      .catch(function () { adminToast('Network problem.', 'bad'); });
  }

  /* ── stock forms and the switch ── */
  root.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.matches('[data-price-form]')) { e.preventDefault(); savePrice(form); return; }
    if (!form.closest('.inv')) return;
    e.preventDefault();
    var body = new FormData(form), by = e.submitter;
    if (by && by.name) body.append(by.name, by.value);
    if (by) by.classList.add('is-busy');
    fetch(form.getAttribute('action'), { method: 'POST', body: body }).then(function (r) { return r.text(); }).then(swap)
      .catch(function () { if (by) by.classList.remove('is-busy'); adminToast('Network problem. Not saved.', 'bad'); });
  });
  // unticking "Limit by quantity" removes the limit at once
  root.addEventListener('change', function (e) {
    if (e.target.matches('[data-unlimit]') && !e.target.checked) {
      var form = e.target.form;
      form.requestSubmit(form.querySelector('button'));
    } else if (e.target.matches('[data-upload]')) {
      upload(e.target);
    }
  });

  /* ── price on the list ── */
  root.addEventListener('input', function (e) {
    if (!e.target.classList.contains('price')) return;
    var li = e.target.closest('.inv');
    li.classList.toggle('dirty', e.target.value !== li.dataset.price);
  });
  function savePrice(form) {
    var li = form.closest('.inv'), box = form.querySelector('.price'), price = parseFloat(box.value);
    if (!(price > 0)) { adminToast('Enter a price above zero for ' + li.dataset.title + '.', 'bad'); box.focus(); return; }
    var btn = form.querySelector('button');
    btn.classList.add('is-busy');
    post('price', { id: Number(li.dataset.id), price: price }).then(function (d) {
      btn.classList.remove('is-busy');
      if (!d.success) { adminToast(d.message || 'Not saved.', 'bad'); return; }
      li.dataset.price = box.value;
      li.classList.remove('dirty');
      box.blur();
      adminToast(li.dataset.title + ': \u20B9' + box.value);
    });
  }

  /* ── max per order: Kg vegetables stop at 10 (includes/veg_limits.php) ── */
  function ceiling(unit) { return unit === 'Kg' ? 10 : 100; }
  root.addEventListener('change', function (e) {
    var id = e.target.id || '';
    var box = id === 'newVegUnit' ? $('newVegMax') : (id.indexOf('vunit-') === 0 ? $('vmax-' + id.slice(6)) : null);
    if (!box) return;
    box.max = ceiling(e.target.value);
    if (Number(box.value) > Number(box.max)) box.value = box.max;
  });

  /* ── details, delete ── */
  root.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-act]');
    if (!btn) return;
    var li = btn.closest('.inv'), id = Number(li.dataset.id), name = li.dataset.title;
    if (btn.dataset.act === 'details') {
      var n = $('vname-' + id).value.trim(), max = parseInt($('vmax-' + id).value, 10);
      if (!n) { adminToast('Enter a name.', 'bad'); return; }
      var top = ceiling($('vunit-' + id).value);
      if (!(max >= 1 && max <= top)) { adminToast('Max per order must be 1 to ' + top + '.', 'bad'); return; }
      btn.classList.add('is-busy');
      post('update', { id: id, name: n, price: parseFloat(li.dataset.price), unit: $('vunit-' + id).value, image_url: $('vimg-' + id).value.trim(), max_qty: max }).then(function (d) {
        btn.classList.remove('is-busy');
        if (!d.success) { adminToast(d.message || 'Not saved.', 'bad'); return; }
        adminToast(n + ' saved');
        refresh();
      });
    } else if (btn.dataset.act === 'delete') {
      adminConfirm({ title: 'Delete ' + name + '?', text: 'It is removed for good. This cannot be undone.', ok: 'Delete', cancel: 'Keep it', danger: true }).then(function (yes) {
        if (!yes) return;
        post('delete', { id: id }).then(function (d) {
          if (!d.success) { adminToast(d.message || 'Not deleted.', 'bad'); return; }
          adminToast(name + ' deleted');
          refresh();
        });
      });
    }
  });

  /* ── photos ── */
  /** Phone photos are often over the 2MB limit: scale them down to 800px before sending. */
  function shrinkPhoto(file) {
    if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) return Promise.resolve(file);   // the server explains why not
    return createImageBitmap(file).then(function (bmp) {
      var scale = Math.min(1, 800 / Math.max(bmp.width, bmp.height));
      if (scale === 1 && file.size <= 300 * 1024) return file;
      var c = document.createElement('canvas');
      c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
      var x = c.getContext('2d');
      x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);   // see-through PNG corners become white, not black
      x.drawImage(bmp, 0, 0, c.width, c.height);
      return new Promise(function (done) { c.toBlob(function (b) { done(b || file); }, 'image/jpeg', 0.85); });
    }).catch(function () { return file; });
  }
  function sendPhoto(file, id) {
    return shrinkPhoto(file).then(function (small) {
      var fd = new FormData();
      fd.append('image', small, 'photo.jpg');
      fd.append('veg_db_id', id);
      return fetch(API + 'upload_image', { method: 'POST', body: fd }).then(function (r) { return r.json(); });
    }).catch(function () { return { success: false, message: 'Network problem.' }; });
  }
  function upload(input) {
    var file = input.files[0];
    if (!file) return;
    adminToast('Uploading photo');
    sendPhoto(file, Number(input.closest('.inv').dataset.id)).then(function (d) {
      input.value = '';   // lets the same file be picked again
      if (!d.success) { adminToast(d.message, 'bad'); return; }
      adminToast('Photo uploaded');
      refresh();
    });
  }

  /* ── add a vegetable ── */
  var addBtn = $('addBtn'), addForm = $('addVegForm');
  if (addBtn) {
    addBtn.addEventListener('click', function () {
      addForm.hidden = !addForm.hidden;
      addBtn.setAttribute('aria-expanded', String(!addForm.hidden));
      addBtn.textContent = addForm.hidden ? 'Add' : 'Close';
      if (!addForm.hidden) $('newVegName').focus();
    });
    var fileInput = $('newVegFile');
    var preview = function () {
      var box = $('newVegPreview'), f = fileInput.files[0];
      box.querySelectorAll('img').forEach(function (i) { i.remove(); });
      box.classList.toggle('no-photo', !f);
      $('newVegFileName').textContent = f ? f.name : 'JPG, PNG or WebP';
      if (!f) return;
      var img = document.createElement('img');
      img.alt = ''; img.src = URL.createObjectURL(f);
      box.prepend(img);
    };
    fileInput.addEventListener('change', preview);
    $('addVegBtn').addEventListener('click', function () {
      var name = $('newVegName').value.trim(), price = parseFloat($('newVegPrice').value), max = parseInt($('newVegMax').value, 10) || 10;
      var msg = $('addVegMsg');
      var say = function (text, bad) { msg.classList.toggle('bad', !!bad); msg.textContent = text; };
      if (!name || !(price > 0)) { say('Name and price are needed.', true); return; }
      var top = ceiling($('newVegUnit').value);
      if (max < 1 || max > top) { say('Max per order must be 1 to ' + top + '.', true); return; }
      var btn = this, file = fileInput.files[0];
      btn.disabled = true; say('Saving\u2026');   // one tap, one vegetable
      post('add', { name: name, price: price, unit: $('newVegUnit').value, image_url: $('newVegImageUrl').value.trim(), is_available: 1, max_qty: max })
        .then(function (d) {
          if (!d.success) { say(d.message || 'Not added.', true); return; }
          return (file ? sendPhoto(file, d.id) : Promise.resolve(null)).then(function (photo) {
            $('newVegName').value = ''; $('newVegPrice').value = ''; $('newVegMax').value = '10'; $('newVegImageUrl').value = '';
            fileInput.value = ''; preview();
            if (photo && !photo.success) say(name + ' added, but the photo was not saved: ' + photo.message, true);
            else { say(''); adminToast(name + ' added'); }
            return refresh();
          });
        })
        .then(function () { btn.disabled = false; });
    });
  }

  /* ── arrange the shop order ── */
  var arrangeBtn = $('arrangeBtn'), list = $('arrList');
  var drag = null, holdTimer = 0, startX = 0, startY = 0, pointerY = 0, scroller = 0, saveTimer = 0, unsaved = false;

  function saveOrder() {
    clearTimeout(saveTimer);
    if (!unsaved) return Promise.resolve();
    unsaved = false;
    var order = Array.prototype.map.call(list.children, function (li, i) { return { id: Number(li.dataset.id), sort_order: i + 1 }; });
    return post('reorder', { order: order }).then(function (d) {
      if (d.success) adminToast('Shop order saved');
      else { unsaved = true; adminToast(d.message || 'Order not saved.', 'bad'); }
    });
  }
  function changed() { unsaved = true; clearTimeout(saveTimer); saveTimer = setTimeout(saveOrder, 700); }

  // The others move around the one being held, which stays put in the page so the finger does not lose it.
  function follow() {
    if (!drag) return;
    var other;
    while ((other = drag.previousElementSibling) && pointerY < other.getBoundingClientRect().top + other.offsetHeight / 2) { drag.after(other); changed(); }
    while ((other = drag.nextElementSibling) && pointerY > other.getBoundingClientRect().top + other.offsetHeight / 2) { drag.before(other); changed(); }
  }
  function autoScroll() {
    if (!drag) return;
    var step = pointerY < 110 ? -9 : (pointerY > window.innerHeight - 120 ? 9 : 0);
    if (step) { window.scrollBy(0, step); follow(); }
    scroller = requestAnimationFrame(autoScroll);
  }
  function lift(li) {
    drag = li;
    clearTimeout(saveTimer);
    li.classList.add('lifted');
    if (navigator.vibrate) navigator.vibrate(15);
    scroller = requestAnimationFrame(autoScroll);
  }
  function drop() {
    clearTimeout(holdTimer);
    if (!drag) return;
    drag.classList.remove('lifted');
    drag = null;
    cancelAnimationFrame(scroller);
    saveOrder();
  }

  if (arrangeBtn && list) {
    arrangeBtn.addEventListener('click', function () {
      var on = $('arrange').hidden;
      if (on) {
        $('arrange').hidden = false; $('vgMain').hidden = true; addForm.hidden = true; addBtn.hidden = true;
        arrangeBtn.textContent = 'Done'; arrangeBtn.classList.replace('btn-outline', 'btn-green');
      } else {
        saveOrder().then(refresh).then(function () {
          $('arrange').hidden = true; $('vgMain').hidden = false; addBtn.hidden = false;
          arrangeBtn.textContent = 'Arrange'; arrangeBtn.classList.replace('btn-green', 'btn-outline');
        });
      }
      arrangeBtn.setAttribute('aria-pressed', String(on));
    });
    list.addEventListener('pointerdown', function (e) {
      var li = e.target.closest('li');
      if (!li || e.button > 0 || e.target.closest('[data-step]')) return;
      startX = e.clientX; startY = pointerY = e.clientY;
      if (e.target.closest('.arr-grip')) { e.preventDefault(); lift(li); }        // the handle moves at once
      else { clearTimeout(holdTimer); holdTimer = setTimeout(function () { lift(li); }, 300); }   // anywhere else: hold first
    });
    document.addEventListener('pointermove', function (e) {
      if (drag) { pointerY = e.clientY; e.preventDefault(); follow(); }
      else if (Math.abs(e.clientX - startX) > 8 || Math.abs(e.clientY - startY) > 8) clearTimeout(holdTimer);   // that was a scroll
    }, { passive: false });
    // while one is held, the finger moves it instead of scrolling the page
    list.addEventListener('touchmove', function (e) { if (drag) e.preventDefault(); }, { passive: false });
    list.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    document.addEventListener('pointerup', drop);
    document.addEventListener('pointercancel', drop);
    list.addEventListener('click', function (e) {
      var step = e.target.closest('[data-step]');
      if (!step) return;
      var li = step.closest('li');
      if (step.dataset.step === '-1' && li.previousElementSibling) li.previousElementSibling.before(li);
      else if (step.dataset.step === '1' && li.nextElementSibling) li.nextElementSibling.after(li);
      else return;
      step.focus();
      changed();
    });
    window.addEventListener('pagehide', saveOrder);
  }

  flashToast();
})();
