/*
 * FreshSupply admin: our own dialogs and messages, so the browser's pop-ups are never used.
 *
 *   adminConfirm({title, text, ok, cancel, danger})  -> Promise<boolean>
 *   adminToast(text, 'bad')                          -> short message above the bottom bar
 *   <form data-confirm="Question?" data-confirm-ok="Delete" data-confirm-danger>
 *
 * Missing or wrong form fields are pointed out under the field itself.
 */
(function () {
  'use strict';

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  var toastTimer;
  window.adminToast = function (text, tone) {
    var t = document.getElementById('adminToast');
    if (!t) { t = el('div', 'app-toast'); t.id = 'adminToast'; document.body.appendChild(t); }
    t.setAttribute('role', tone === 'bad' ? 'alert' : 'status');
    t.textContent = text;
    t.classList.toggle('bad', tone === 'bad');
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.classList.remove('show'); }, tone === 'bad' ? 5000 : 2800);
  };

  var openDialog = null;
  window.adminConfirm = function (o) {
    if (openDialog) return Promise.resolve(false);
    return new Promise(function (resolve) {
      var before = document.activeElement;
      var back = el('div', 'ui-dialog-back');
      var box = el('div', 'ui-dialog');
      box.setAttribute('role', 'alertdialog');
      box.setAttribute('aria-modal', 'true');
      box.setAttribute('aria-labelledby', 'uiDialogTitle');
      var title = el('h3', '', o.title || 'Are you sure?');
      title.id = 'uiDialogTitle';
      var actions = el('div', 'ui-dialog-actions');
      var no = el('button', 'btn-outline', o.cancel || 'Go back');
      var yes = el('button', o.danger ? 'btn-danger' : 'btn-green', o.ok || 'Yes');
      no.type = yes.type = 'button';
      actions.append(no, yes);
      box.appendChild(title);
      if (o.text) box.appendChild(el('p', '', o.text));
      box.appendChild(actions);
      back.appendChild(box);

      function close(answer) {
        document.removeEventListener('keydown', keys, true);
        back.remove();
        openDialog = null;
        document.body.classList.remove('ui-locked');
        if (before && before.focus) before.focus();
        resolve(answer);
      }
      function keys(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(false); }
        else if (e.key === 'Tab') { e.preventDefault(); (document.activeElement === yes ? no : yes).focus(); }
      }
      back.addEventListener('click', function (e) { if (e.target === back) close(false); });
      no.addEventListener('click', function () { close(false); });
      yes.addEventListener('click', function () { close(true); });
      document.addEventListener('keydown', keys, true);
      openDialog = back;
      document.body.classList.add('ui-locked');
      document.body.appendChild(back);
      (o.danger ? no : yes).focus();
    });
  };

  // Forms that ask before they send.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.dataset) return;
    if (f.dataset.confirm && f.dataset.confirmed !== '1') {
      e.preventDefault();
      var by = e.submitter;
      window.adminConfirm({
        title: f.dataset.confirm, text: f.dataset.confirmText || '', ok: f.dataset.confirmOk || 'Yes',
        danger: f.hasAttribute('data-confirm-danger')
      }).then(function (yes) {
        if (!yes) return;
        f.dataset.confirmed = '1';
        if (f.requestSubmit) f.requestSubmit(by || undefined); else f.submit();
      });
      return;
    }
    delete f.dataset.confirmed;
    // a spinner on the pressed button, so it is not tapped twice
    var b = e.submitter;
    setTimeout(function () { if (b && !e.defaultPrevented && f.target !== '_blank') b.classList.add('is-busy'); }, 0);
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('.is-busy').forEach(function (b) { b.classList.remove('is-busy'); });
  });

  // Field problems: written under the field instead of the browser's bubble.
  var focused = false;
  document.addEventListener('invalid', function (e) {
    e.preventDefault();
    var f = e.target;
    f.classList.add('is-invalid');
    var note = f.nextElementSibling;
    if (!note || !note.classList.contains('ui-field-error')) {
      note = el('span', 'ui-field-error');
      note.setAttribute('role', 'alert');
      f.insertAdjacentElement('afterend', note);
    }
    note.textContent = f.validationMessage;
    if (!focused) {
      focused = true;
      var fold = f.closest('details');
      if (fold) fold.open = true;
      f.focus();
      setTimeout(function () { focused = false; }, 0);
    }
  }, true);
  document.addEventListener('input', function (e) {
    var f = e.target;
    if (!f.classList || !f.classList.contains('is-invalid')) return;
    f.classList.remove('is-invalid');
    var note = f.nextElementSibling;
    if (note && note.classList.contains('ui-field-error')) note.remove();
  });
})();
