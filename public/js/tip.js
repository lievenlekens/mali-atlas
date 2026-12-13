// Kleine tooltip voor grafieken: toont data-tip bij hover of focus.
(function () {
  if (window.__atlasTip) return; window.__atlasTip = true;
  var tip = document.createElement('div'); tip.className = 'v-tip'; tip.hidden = true; tip.setAttribute('role', 'tooltip');
  document.addEventListener('DOMContentLoaded', function () { document.body.appendChild(tip); });
  function show(el) {
    var r = el.getBoundingClientRect();
    tip.textContent = el.getAttribute('data-tip'); tip.hidden = false;
    tip.style.left = Math.min(window.innerWidth - tip.offsetWidth / 2 - 8, Math.max(tip.offsetWidth / 2 + 8, r.left + r.width / 2)) + 'px';
    tip.style.top = r.top + 'px';
  }
  function target(e) { return e.target.closest ? e.target.closest('[data-tip]') : null; }
  document.addEventListener('mouseover', function (e) { var t = target(e); if (t) show(t); });
  document.addEventListener('mouseout', function (e) { if (target(e)) tip.hidden = true; });
  document.addEventListener('focusin', function (e) { var t = target(e); if (t) show(t); });
  document.addEventListener('focusout', function () { tip.hidden = true; });
  window.addEventListener('scroll', function () { tip.hidden = true; }, true);
})();
