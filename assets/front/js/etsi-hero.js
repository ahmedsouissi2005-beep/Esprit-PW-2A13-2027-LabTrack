/**
 * LabTrack - assistant What-If : ouverture de la page (views/front/etsi/etsi_assistant.php)
 *  - Le titre « Assistant What-If » (data-wi-type) s'écrit lettre par lettre, comme au clavier, avec un curseur ;
 *  - ensuite, le petit titre et le texte d'introduction (data-wi-shadow) apparaissent l'un après l'autre,
 *    en sortant d'une ombre lumineuse floue (styles dans assets/front/css/what-if.css).
 * Les lecteurs d'écran lisent le titre complet dès le début (aria-label). Sans JavaScript, ou si l'utilisateur
 * a demandé de limiter les animations, tout est affiché tout de suite. Fonctionne aussi en arabe.
 */
(function () {
  'use strict';

  var hero = document.querySelector('[data-wi-hero]');
  var title = hero && hero.querySelector('[data-wi-type]');
  if (!title || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
    return;
  }

  var TYPE_DELAY = 75;      // ms entre deux lettres
  var SPACE_DELAY = 140;    // petite pause sur les espaces, comme une vraie frappe
  var SHADOW_GAP = 350;     // ms entre l'apparition de chaque texte en ombre

  var text = title.textContent.trim();
  var letters = Array.from(text);   // caractères complets (accents, lettres arabes)
  var shadows = hero.querySelectorAll('[data-wi-shadow]');

  title.setAttribute('aria-label', text);
  title.style.minHeight = title.offsetHeight + 'px';   // la hauteur ne bouge pas pendant la frappe
  hero.classList.add('is-opening');
  title.textContent = '';
  title.classList.add('is-typing');

  function showShadows() {
    Array.prototype.forEach.call(shadows, function (el, i) {
      setTimeout(function () { el.classList.add('is-shown'); }, i * SHADOW_GAP);
    });
  }

  function type(i) {
    if (i >= letters.length) {
      setTimeout(function () { title.classList.remove('is-typing'); }, 1200);   // le curseur clignote encore un peu
      setTimeout(showShadows, 250);
      return;
    }
    title.textContent += letters[i];
    setTimeout(function () { type(i + 1); }, letters[i] === ' ' ? SPACE_DELAY : TYPE_DELAY);
  }

  // La frappe commence quand l'écran de chargement (spinner) a disparu
  function start() { setTimeout(function () { type(0); }, 300); }
  if (document.readyState === 'complete') {
    start();
  } else {
    window.addEventListener('load', start);
  }
})();
