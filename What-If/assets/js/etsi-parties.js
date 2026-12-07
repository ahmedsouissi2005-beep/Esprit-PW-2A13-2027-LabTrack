/**
 * LabTrack - page « Mon programme » en 2 parties (What-If/pages/front/etsi_programme_page.php)
 *  - Une seule partie est visible : Mon programme ou Mon suivi. Les 2 liens en haut (<a href="#partie-…">)
 *    changent la partie affichée sans recharger la page.
 *  - Partie affichée au chargement : celle de l'ancre de l'adresse (#partie-suivi, ou un élément d'une partie
 *    comme #suivi ou #semaines), sinon celle choisie par le serveur (data-part-default).
 *  - Sans JavaScript, les 2 parties restent affichées l'une sous l'autre.
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-parts]');
  if (!root) { return; }
  var parts = root.querySelectorAll('[data-part]');
  var links = root.querySelectorAll('[data-part-link]');
  var nav = root.querySelector('.lt-parts');
  root.classList.add('is-ready');

  /** Partie (élément [data-part]) désignée par une ancre, ou null */
  function partOf(hash) {
    if (!hash || hash.length < 2) { return null; }
    var target = document.getElementById(decodeURIComponent(hash.slice(1)));
    return target ? target.closest('[data-part]') : null;
  }

  function show(part) {
    parts.forEach(function (other) { other.hidden = other !== part; });
    var key = part.getAttribute('data-part');
    links.forEach(function (link) {
      var on = link.getAttribute('data-part-link') === key;
      link.classList.toggle('active', on);
      if (on) { link.setAttribute('aria-current', 'true'); } else { link.removeAttribute('aria-current'); }
    });
    // Changement de langue (formulaire du menu) : on revient sur la même partie (paramètre tab=)
    var back = document.querySelector('.lt-lang-switch input[name="back_query"]');
    if (back && window.URLSearchParams) {
      var query = new URLSearchParams(back.value);
      query.set('tab', key);
      back.value = query.toString();
    }
  }

  /** Ouvre une partie depuis un lien : ancre dans l'adresse, liens en vue, focus pour les lecteurs d'écran */
  function open(part, hash) {
    show(part);
    if (window.history && window.history.replaceState) { window.history.replaceState(null, '', hash); }
    if (nav && nav.getBoundingClientRect().top < 0) { nav.scrollIntoView({ block: 'start' }); }
    part.focus({ preventScroll: true });
  }

  // Clic sur un lien vers une partie (les 2 liens du haut) ou vers un élément d'une partie
  // (« Voir toutes les étapes » : #semaines, dans la partie « Mon suivi »)
  document.addEventListener('click', function (e) {
    var link = e.target.closest('a[href^="#"]');
    if (!link) { return; }
    var hash = link.getAttribute('href');
    var part = partOf(hash);
    if (!part) { return; }
    e.preventDefault();
    open(part, hash);
    var target = document.getElementById(decodeURIComponent(hash.slice(1)));
    if (target && target !== part && !part.hidden) { target.scrollIntoView({ block: 'start' }); }
  });

  // Ancre changée autrement (bouton Précédent, lien vers la même page avec une ancre)
  window.addEventListener('hashchange', function () {
    var part = partOf(window.location.hash);
    if (part) { show(part); }
  });

  // Au chargement
  var first = partOf(window.location.hash) || document.getElementById('partie-' + root.getAttribute('data-part-default')) || parts[0];
  show(first);
  var target = window.location.hash ? document.getElementById(decodeURIComponent(window.location.hash.slice(1))) : null;
  if (target && target !== first) { target.scrollIntoView({ block: 'start' }); }
})();
