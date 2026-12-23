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
    f.querySelectorAll('.pw-wrap input[type=text]').forEach(function (i) { window.adminShowPassword(i, false); });
    // a spinner on the pressed button, so it is not tapped twice
    var b = e.submitter;
    setTimeout(function () { if (b && !e.defaultPrevented && f.target !== '_blank') b.classList.add('is-busy'); }, 0);
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('.is-busy').forEach(function (b) { b.classList.remove('is-busy'); });
  });

  // An eye on every password box, to check what was typed.
  var EYE = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';
  window.adminShowPassword = function (input, show) {
    var eye = input.parentNode.querySelector('.pw-eye');
    input.type = show ? 'text' : 'password';
    if (!eye) return;
    eye.setAttribute('aria-pressed', show ? 'true' : 'false');
    eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    eye.innerHTML = EYE + (show ? '<path d="M4 4l16 16"/>' : '') + '</svg>';
  };
  document.querySelectorAll('input[type=password]').forEach(function (input) {
    var wrap = el('span', 'pw-wrap'), eye = el('button', 'pw-eye');
    eye.type = 'button';
    input.before(wrap);
    wrap.append(input, eye);
    window.adminShowPassword(input, false);
    eye.addEventListener('click', function () { window.adminShowPassword(input, input.type === 'password'); input.focus(); });
  });

  // Field problems: written under the field instead of the browser's bubble.
  var focused = false;
  document.addEventListener('invalid', function (e) {
    e.preventDefault();
    var f = e.target;
    f.classList.add('is-invalid');
    var at = f.closest('.pw-wrap') || f;
    var note = at.nextElementSibling;
    if (!note || !note.classList.contains('ui-field-error')) {
      note = el('span', 'ui-field-error');
      note.setAttribute('role', 'alert');
      at.insertAdjacentElement('afterend', note);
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
    var note = (f.closest('.pw-wrap') || f).nextElementSibling;
    if (note && note.classList.contains('ui-field-error')) note.remove();
  });
})();
