// Tabbladen in de klantweergave. Het gekozen tabblad staat in de URL (#resultaten), zodat je ernaar kan linken.
(function () {
  var nav = document.querySelector('.tabs');
  if (!nav) return;
  var tabs = [].slice.call(nav.querySelectorAll('[data-tab]'));
  var panels = [].slice.call(document.querySelectorAll('.tab-panel'));
  function show(name, focus) {
    if (!tabs.some(function (t) { return t.dataset.tab === name; })) name = tabs[0].dataset.tab;
    tabs.forEach(function (t) {
      var on = t.dataset.tab === name;
      t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
      if (on && focus) t.focus();
    });
    panels.forEach(function (p) { p.classList.toggle('on', p.dataset.panel === name); });
    if (history.replaceState) history.replaceState(null, '', name === tabs[0].dataset.tab ? location.pathname + location.search : '#' + name);
  }
  tabs.forEach(function (t, i) {
    t.addEventListener('click', function () { show(t.dataset.tab); });
    t.addEventListener('keydown', function (e) {
      var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (d) { e.preventDefault(); show(tabs[(i + d + tabs.length) % tabs.length].dataset.tab, true); }
    });
  });
  show((location.hash || '').replace('#', '') || tabs[0].dataset.tab);
})();
