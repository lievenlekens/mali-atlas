/* Atlas: keuzelijst met vrij veld. Een input met data-combo="naam" krijgt een gegroepeerde, doorzoekbare lijst
   uit <script type="application/json" id="combo-naam">. Wat je typt mag ook vrij blijven staan. */
(function () {
  'use strict';
  function esc(s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function mark(text, q) {
    if (!q) return esc(text);
    var i = text.toLowerCase().indexOf(q.toLowerCase());
    if (i < 0) return esc(text);
    return esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
  }
  function setup(input) {
    var src = document.getElementById('combo-' + input.dataset.combo);
    if (!src) return;
    var groups = JSON.parse(src.textContent || '{}');
    var panel = document.createElement('div');
    panel.className = 'combo-panel';
    panel.setAttribute('role', 'listbox');
    panel.hidden = true;
    input.parentNode.appendChild(panel);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    var items = [], active = -1;

    function render() {
      var q = input.value.trim(), html = '', exact = false;
      items = [];
      Object.keys(groups).forEach(function (g) {
        var list = groups[g].filter(function (o) {
          if (o.toLowerCase() === q.toLowerCase()) exact = true;
          return !q || o.toLowerCase().indexOf(q.toLowerCase()) >= 0;
        });
        if (!list.length) return;
        html += '<div class="combo-group">' + esc(g) + '</div>';
        list.forEach(function (o) {
          html += '<div class="combo-item" role="option" data-i="' + items.length + '">' + mark(o, q) + '</div>';
          items.push(o);
        });
      });
      if (q && !exact) {
        html += '<div class="combo-item combo-free" role="option" data-i="' + items.length + '">Gebruik <strong>' + esc(q) + '</strong></div>';
        items.push(q);
      }
      if (!items.length) html = '<div class="combo-empty">Typ een naam om toe te voegen</div>';
      panel.innerHTML = html;
      active = items.length ? 0 : -1;
      highlight();
    }
    function highlight() {
      var els = panel.querySelectorAll('.combo-item');
      els.forEach(function (el, i) { el.classList.toggle('on', i === active); });
      if (els[active]) els[active].scrollIntoView({ block: 'nearest' });
    }
    function open() { render(); panel.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    function close() { panel.hidden = true; input.setAttribute('aria-expanded', 'false'); }
    function choose(i) { if (i < 0 || i >= items.length) return; input.value = items[i]; close(); }

    input.addEventListener('focus', open);
    input.addEventListener('click', open);
    input.addEventListener('input', open);
    input.addEventListener('blur', function () { setTimeout(close, 120); });
    input.addEventListener('keydown', function (e) {
      if (panel.hidden && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { open(); e.preventDefault(); return; }
      if (e.key === 'ArrowDown') { active = Math.min(items.length - 1, active + 1); highlight(); e.preventDefault(); }
      else if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); highlight(); e.preventDefault(); }
      else if (e.key === 'Enter' && !panel.hidden && active >= 0) { choose(active); e.preventDefault(); }
      else if (e.key === 'Escape') { close(); }
    });
    panel.addEventListener('mousedown', function (e) {
      var el = e.target.closest('.combo-item');
      e.preventDefault();
      if (el) choose(+el.dataset.i);
    });
  }
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input[data-combo]').forEach(setup);
  });
})();
