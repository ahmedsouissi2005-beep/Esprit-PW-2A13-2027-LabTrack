/**
 * assets/front/js/family-chat.js - discussion de la famille, façon WhatsApp.
 * - Ouvre la discussion sur les derniers messages.
 * - Toutes les 4 s, tant que la page est affichée, relit la page et remplace la liste si elle a changé :
 *   nouveaux messages, coches ✓ / ✓✓ / ✓✓ bleues, messages supprimés. (Relire l'onglet Messages pendant
 *   qu'on le regarde, c'est aussi ce qui marque les messages des autres comme « vus ».)
 * - S'arrête après 10 min sans activité (souris, clavier, défilement) : la session peut alors expirer
 *   normalement au bout de 30 min, comme sur le reste du site. Reprend dès qu'on bouge.
 * - Confirmations « Supprimer pour moi / pour tout le monde » (data-chat-confirm), y compris sur la
 *   liste rechargée. Pas de JavaScript inline (CSP).
 */
(function () {
  'use strict';
  var list = document.getElementById('famChat');
  if (!list) { return; }

  var POLL_MS = 4000;
  var IDLE_MS = 10 * 60 * 1000;
  var lastActivity = Date.now();
  var busy = false;

  function atBottom() { return list.scrollHeight - list.scrollTop - list.clientHeight < 40; }
  function toBottom() { list.scrollTop = list.scrollHeight; }
  toBottom();

  ['mousemove', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (ev) {
    window.addEventListener(ev, function () { lastActivity = Date.now(); }, { passive: true });
  });

  // Confirmation des suppressions (délégation : marche aussi après un rechargement de la liste)
  list.addEventListener('submit', function (e) {
    var form = e.target;
    var msg = form.getAttribute('data-chat-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });

  // Un seul menu ⋮ ou détail de coches ouvert à la fois ; un clic ailleurs les ferme
  document.addEventListener('click', function (e) {
    list.querySelectorAll('details[open]').forEach(function (d) {
      if (!d.contains(e.target)) { d.removeAttribute('open'); }
    });
  });

  function refresh() {
    if (busy || document.visibilityState !== 'visible' || Date.now() - lastActivity > IDLE_MS) { return; }
    if (list.querySelector('details[open]')) { return; } // ne pas fermer un menu pendant qu'on s'en sert
    busy = true;
    fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.text() : ''; })
      .then(function (html) {
        var fresh = html ? new DOMParser().parseFromString(html, 'text/html').getElementById('famChat') : null;
        if (!fresh) { return; } // session expirée (page de connexion) : on ne touche à rien
        if (fresh.innerHTML !== list.innerHTML) {
          var stick = atBottom();
          list.innerHTML = fresh.innerHTML;
          if (stick) { toBottom(); }
        }
      })
      .catch(function () {})
      .then(function () { busy = false; });
  }

  setInterval(refresh, POLL_MS);
  document.addEventListener('visibilitychange', refresh);
})();
