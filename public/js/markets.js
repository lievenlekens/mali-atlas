// Marktfilter: klik op een marktkaart en kalender, grafiek en verdeling tonen alleen die markt.
(function () {
  function eur(v) { return '€ ' + Math.round(v).toLocaleString('nl-BE'); }
  function apply(root, id) {
    root.querySelectorAll('.v-mk').forEach(function (b) {
      var on = (b.getAttribute('data-filter') || '') === id;
      b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    root.classList.toggle('filtered', !!id);
    // Kies je een markt, dan klapt die markt in de kalender open
    root.querySelectorAll('.v-mgroup').forEach(function (g) { if (id) setOpen(g, g.getAttribute('data-market') === id); });
    root.querySelectorAll('.v-cal [data-market], .v-split [data-market], .v-legend [data-market]').forEach(function (el) {
      el.hidden = !!id && el.getAttribute('data-market') !== id;
    });
    // Budget per maand opnieuw schalen op de gekozen markt
    var cols = root.querySelectorAll('.v-col'), max = 0;
    cols.forEach(function (c) {
      var t = 0; c.querySelectorAll('.seg').forEach(function (s) { if (!id || s.getAttribute('data-market') === id) t += +s.getAttribute('data-v'); });
      c._t = t; if (t > max) max = t;
    });
    cols.forEach(function (c) {
      var parts = [];
      c.querySelectorAll('.seg').forEach(function (s) {
        var show = !id || s.getAttribute('data-market') === id, v = +s.getAttribute('data-v');
        s.style.height = show && max ? (v / max * 100) + '%' : '0';
        if (show && !id) parts.push(s.getAttribute('data-name') + ' ' + eur(v));
      });
      c.setAttribute('data-tip', c.getAttribute('data-month') + ' · ' + eur(c._t) + (parts.length > 1 ? ' (' + parts.reverse().join(', ') + ')' : ''));
    });
    // Verdeling per kanaal opnieuw schalen
    var rows = [].slice.call(root.querySelectorAll('.v-hrow')).filter(function (r) { return !r.hidden; });
    var m = Math.max.apply(null, rows.map(function (r) { return +r.getAttribute('data-v'); }).concat([1]));
    rows.forEach(function (r) { r.querySelector('.plan').style.width = (+r.getAttribute('data-v') / m * 100) + '%'; });
  }
  function setOpen(g, open) {
    g.classList.toggle('open', open);
    var t = g.querySelector('[data-cal-toggle]'); if (t) t.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-cal-toggle]');
    if (t) { var g = t.closest('.v-mgroup'); setOpen(g, !g.classList.contains('open')); return; }
    var b = e.target.closest && e.target.closest('.v-mk[data-filter]');
    if (!b || b.disabled) return;
    var root = b.closest('.v-root'), id = b.getAttribute('data-filter') || '';
    if (b.classList.contains('on') && id) id = '';
    apply(root, id);
  });
})();
