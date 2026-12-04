/**
 * assets/front/js/family-notify.js - nouveaux messages de la famille, sur toutes les pages (compte connecté).
 * - Toutes les 15 s, demande au serveur combien de messages ne sont pas lus (index.php?page=family_unread).
 *   Cette vérification ne prolonge pas la session (voir index.php).
 * - Met à jour le point rouge du menu « Famille », le badge de l'onglet Messages et le titre de l'onglet « (2) … ».
 * - Notification du navigateur (si la personne l'a autorisée avec le bouton 🔔 de la discussion) pour chaque
 *   nouveau message, sauf si elle regarde déjà cette discussion. Un clic sur la notification ouvre la discussion.
 * Pas de JavaScript inline (CSP) ; les textes viennent du serveur, dans la langue de la personne.
 */
(function () {
  'use strict';
  var POLL_MS = 15000;
  var KEY = 'lt_fam_notified';           // dernier message déjà notifié (pour ne pas notifier deux fois)
  var baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
  var dot = document.getElementById('famDot');
  var tabDot = document.getElementById('famTabDot');
  var btn = document.getElementById('famNotifyBtn');
  var canNotify = 'Notification' in window;
  var params = new URLSearchParams(window.location.search);
  var viewingChat = params.get('page') === 'family_view' && params.get('tab') === 'messages' ? params.get('id') : null;

  // Bouton « Activer les notifications » (la permission doit venir d'un clic de la personne)
  if (btn && canNotify && Notification.permission === 'default') {
    btn.hidden = false;
    btn.addEventListener('click', function () {
      Notification.requestPermission().then(function (p) {
        btn.textContent = p === 'granted' ? '🔔 ' + btn.getAttribute('data-on') : btn.getAttribute('data-denied');
        btn.disabled = true;
      });
    });
  } else if (btn && canNotify && Notification.permission === 'denied') {
    btn.hidden = false;
    btn.disabled = true;
    btn.textContent = btn.getAttribute('data-denied');
  }

  function lastNotified() { return parseInt(localStorage.getItem(KEY) || '0', 10); }

  function update(data) {
    var total = data.total || 0;
    if (dot) { dot.hidden = total === 0; dot.title = data.label || ''; }
    if (tabDot) {
      var n = (data.families || {})[tabDot.getAttribute('data-family')] || 0;
      tabDot.textContent = n;
      tabDot.hidden = n === 0 || viewingChat === tabDot.getAttribute('data-family');
    }
    document.title = total ? '(' + total + ') ' + baseTitle : baseTitle;

    var m = data.latest;
    if (!m || m.id <= lastNotified()) { return; }
    var looking = document.visibilityState === 'visible' && viewingChat === String(m.family);
    localStorage.setItem(KEY, String(m.id));
    if (looking || !canNotify || Notification.permission !== 'granted') { return; }
    var n = new Notification(m.title, { body: m.body, tag: 'lt-fam-' + m.id, icon: 'assets/front/images/logo-icon.png' });
    n.onclick = function () { window.focus(); window.location.href = m.url; n.close(); };
  }

  function check() {
    fetch('index.php?page=family_unread', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { if (!r.ok) { throw new Error('session'); } return r.json(); })
      .then(function (data) { update(data); setTimeout(check, POLL_MS); })
      .catch(function () { /* déconnecté ou session expirée : on arrête */ });
  }

  // Au chargement : ne pas notifier les vieux messages déjà là, seulement ceux qui arrivent ensuite
  fetch('index.php?page=family_unread', { credentials: 'same-origin', cache: 'no-store' })
    .then(function (r) { if (!r.ok) { throw new Error('session'); } return r.json(); })
    .then(function (data) {
      if (data.latest && data.latest.id > lastNotified()) { localStorage.setItem(KEY, String(data.latest.id)); }
      update(data);
      setTimeout(check, POLL_MS);
    })
    .catch(function () {});
})();
