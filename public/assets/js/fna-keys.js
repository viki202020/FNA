/* Keyboard entry for FNA.
   Forms marked data-kb:  Enter = next field, Shift+Enter = previous, Ctrl+S = save (draft when there is one), Ctrl+Enter = save and post,
                          Alt+N = new row (journal). Typing letters in a list jumps to the matching entry.
   Anywhere (not while typing in a field):  g then a letter goes to a screen; ? shows this list. */
(function () {
  function visible(el) { return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length); }
  function fields(form) {
    return [].filter.call(form.querySelectorAll('input,select,textarea'), function (e) {
      return !e.disabled && e.type !== 'hidden' && e.type !== 'checkbox' && e.type !== 'radio' && e.type !== 'file' && e.tabIndex !== -1 && visible(e);
    });
  }
  function submitter(form, preferPost) {
    var btns = [].slice.call(form.querySelectorAll('button[type=submit],button:not([type]),input[type=submit]')).filter(function (b) { return !b.disabled && visible(b); });
    var post = btns.filter(function (b) { return b.value === 'post'; })[0], draft = btns.filter(function (b) { return b.value === 'draft'; })[0];
    return preferPost ? (post || btns[0]) : (draft || post || btns[0]);
  }
  document.addEventListener('keydown', function (e) {
    var t = e.target, form = t && t.closest ? t.closest('form[data-kb]') : null;
    if (form) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); var b = submitter(form, false); if (b) { b.click(); } return; }
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); var p = submitter(form, true); if (p) { p.click(); } return; }
      if (e.altKey && (e.key === 'n' || e.key === 'N')) { var add = document.getElementById('addrow'); if (add) { e.preventDefault(); add.click(); var f2 = fields(form); var rows = form.querySelectorAll('tr.jr'); if (rows.length) { var first = rows[rows.length - 1].querySelector('select,input'); if (first) { first.focus(); } } } return; }
      if (e.key === 'Enter' && !e.ctrlKey && !e.altKey && t.tagName !== 'TEXTAREA' && t.tagName !== 'BUTTON' && t.type !== 'submit') {
        e.preventDefault();
        var list = fields(form), i = list.indexOf(t);
        if (i < 0) { return; }
        if (e.shiftKey) { if (i > 0) { list[i - 1].focus(); } return; }
        if (i === list.length - 1) {
          var addBtn = document.getElementById('addrow');
          if (addBtn) { addBtn.click(); var l2 = fields(form); if (l2[i + 1]) { l2[i + 1].focus(); } }
          return;
        }
        var n = list[i + 1]; n.focus(); if (n.select && n.tagName === 'INPUT') { n.select(); }
        return;
      }
    }
    // go-to keys, only when not typing
    var typing = t && (t.tagName === 'INPUT' || t.tagName === 'SELECT' || t.tagName === 'TEXTAREA' || t.isContentEditable);
    if (typing || e.ctrlKey || e.altKey || e.metaKey) { return; }
    var help = document.getElementById('fna-keyhelp');
    if (e.key === '?') { e.preventDefault(); toggleHelp(); return; }
    if (e.key === 'Escape' && help && help.style.display !== 'none') { help.style.display = 'none'; return; }
    if (window.__fnaG && e.key.length === 1) {
      var dest = GO[e.key.toLowerCase()]; window.__fnaG = false; clearTimeout(window.__fnaGT);
      if (dest) { e.preventDefault(); window.location.href = BASE + dest; }
      return;
    }
    if (e.key === 'g') { window.__fnaG = true; window.__fnaGT = setTimeout(function () { window.__fnaG = false; }, 1500); }
  });
  var BASE = (document.querySelector('base') ? document.querySelector('base').href : window.location.origin + '/').replace(/\/$/, '/');
  var m = document.querySelector('meta[name=fna-base]'); if (m) { BASE = m.content.replace(/\/?$/, '/'); }
  var GO = { d: 'merchant', j: 'merchant/journal/new', i: 'merchant/invoices/new', b: 'merchant/bills/new', l: 'merchant/manage-invoice', p: 'merchant/manage-bill', v: 'merchant/vouchers', t: 'merchant/tds', s: 'merchant/gst-reports' };
  function toggleHelp() {
    var h = document.getElementById('fna-keyhelp');
    if (!h) {
      h = document.createElement('div'); h.id = 'fna-keyhelp';
      h.style.cssText = 'position:fixed;inset:0;background:rgba(1,54,2,.45);z-index:5000;display:flex;align-items:flex-start;justify-content:center;padding:50px 16px';
      h.innerHTML = '<div style="background:#fff;border-radius:12px;max-width:560px;width:100%;padding:16px 20px;font-size:14px;line-height:1.7"><b style="font-size:17px">Keyboard</b><span style="float:right;cursor:pointer" id="fna-keyx">Esc</span>' +
        '<div style="margin-top:8px"><b>In an entry form</b><br>Enter: next field &middot; Shift+Enter: previous<br>Ctrl+S: save (as draft where there is one) &middot; Ctrl+Enter: save and post<br>Alt+N: new row (journal) &middot; at the last field, Enter adds a row<br>Type the first letters in a list to jump to an entry</div>' +
        '<div style="margin-top:8px"><b>Go to (press g, then)</b><br>d dashboard &middot; j new journal &middot; i new invoice &middot; b new bill<br>l invoices &middot; p bills &middot; v vouchers &middot; t TDS &middot; s GST reports</div>' +
        '<div style="margin-top:8px"><b>?</b> shows this list</div></div>';
      document.body.appendChild(h);
      h.addEventListener('click', function (ev) { if (ev.target === h || ev.target.id === 'fna-keyx') { h.style.display = 'none'; } });
      return;
    }
    h.style.display = h.style.display === 'none' ? 'flex' : 'none';
  }
  // put the cursor in the first empty field of an entry form
  document.addEventListener('DOMContentLoaded', function () {
    var f = document.querySelector('form[data-kb]'); if (!f) { return; }
    var list = fields(f).filter(function (x) { return !x.value; });
    if (list[0]) { list[0].focus(); }
  });
})();
