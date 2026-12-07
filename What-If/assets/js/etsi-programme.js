/**
 * LabTrack - page « Mon programme » du module What-If (What-If/pages/front/etsi_programme.php, etsi_suivi.php)
 *  - Onglets des thèmes (alimentation, sport, hydratation, sommeil) et des jours : sans JavaScript, tout reste affiché.
 *  - Rappels d'hydratation : notifications du navigateur aux heures prévues, tant que la page
 *    est ouverte (l'utilisateur les active lui-même ; rien n'est envoyé au serveur).
 */
(function () {
  'use strict';

  // ---------- Onglets ----------
  // Thèmes du programme (data-tabs-first : le premier est ouvert) et, dedans, les jours de la semaine
  // (le jour d'aujourd'hui est ouvert). Chaque groupe ne gère que ses propres boutons.
  document.querySelectorAll('[data-tabs]').forEach(function (box) {
    var tabs = Array.prototype.filter.call(box.querySelectorAll('[data-tab]'), function (tab) {
      return tab.closest('[data-tabs]') === box;
    });
    if (!tabs.length) { return; }
    box.classList.add('is-ready');
    function select(tab) {
      tabs.forEach(function (other) {
        var on = other === tab;
        other.classList.toggle('active', on);
        other.setAttribute('aria-selected', on ? 'true' : 'false');
        other.setAttribute('tabindex', on ? '0' : '-1');
        var panel = document.getElementById(other.getAttribute('data-tab'));
        if (panel) { panel.hidden = !on; }
      });
    }
    tabs.forEach(function (tab, i) {
      tab.addEventListener('click', function () { select(tab); });
      tab.addEventListener('keydown', function (e) {
        var next = null;
        if (e.key === 'ArrowRight') { next = tabs[(i + 1) % tabs.length]; }
        if (e.key === 'ArrowLeft') { next = tabs[(i - 1 + tabs.length) % tabs.length]; }
        if (next) { e.preventDefault(); select(next); next.focus(); }
      });
    });
    // Le jour d'aujourd'hui (lundi = premier onglet) est ouvert par défaut
    var today = (new Date().getDay() + 6) % 7;
    select(box.hasAttribute('data-tabs-first') ? tabs[0] : tabs[Math.min(today, tabs.length - 1)]);
  });

  // ---------- Rappels d'hydratation ----------
  var btn = document.querySelector('[data-water-reminders]');
  var list = document.querySelector('[data-water-times]');
  var status = document.querySelector('[data-water-status]');
  if (!btn || !list || !('Notification' in window)) { return; }
  btn.classList.remove('d-none');
  var times = [];
  try { times = JSON.parse(list.getAttribute('data-water-times') || '[]'); } catch (e) { times = []; }

  function schedule() {
    var now = new Date();
    var count = 0;
    times.forEach(function (hhmm) {
      var parts = hhmm.split(':');
      var at = new Date(now.getFullYear(), now.getMonth(), now.getDate(), +parts[0], +parts[1], 0);
      var delay = at - now;
      if (delay > 0) {
        count++;
        setTimeout(function () { new Notification('LabTrack', { body: btn.getAttribute('data-text') + ' (' + hhmm + ')' }); }, delay);
      }
    });
    status.textContent = btn.getAttribute('data-on') + ' (' + count + ')';
    btn.disabled = true;
  }

  btn.addEventListener('click', function () {
    if (Notification.permission === 'granted') { schedule(); return; }
    Notification.requestPermission().then(function (perm) {
      if (perm === 'granted') { schedule(); } else { status.textContent = btn.getAttribute('data-denied'); }
    });
  });
})();
