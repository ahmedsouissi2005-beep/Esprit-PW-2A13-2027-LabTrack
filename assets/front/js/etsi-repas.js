/**
 * LabTrack - « Voir détails » d'un repas dans « Mon programme » (views/front/etsi/etsi_repas.php)
 * À chaque ouverture, la préparation du repas se joue en 3 temps :
 *  1. les ingrédients apparaissent un par un avec leur photo ;
 *  2. ils rejoignent la poêle (repas chaud) ou la planche (petit-déjeuner, collation) et sont mélangés ;
 *  3. le plat est servi dans l'assiette, puis ses calories, ses protéines et ses portions s'affichent.
 * « Passer » va tout de suite au plat, « Revoir » rejoue la préparation. Si le système demande moins
 * d'animations (prefers-reduced-motion), le plat servi s'affiche directement.
 * Aucun chiffre n'est calculé ici : tous viennent de la page.
 */
(function () {
  'use strict';

  var motion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  var canAnimate = 'animate' in Element.prototype;

  /** Place de n portions dans l'assiette, en % du cercle : [centre x, centre y, diamètre] */
  function places(n) {
    if (n === 1) { return [[50, 50, 74]]; }
    var ring = n > 4 ? n - 1 : n;                       // à partir de 5, une portion au centre
    var size = [0, 0, 52, 48, 44, 42, 38, 34, 31, 29, 27][n] || 27;
    var radius = n === 2 ? 23 : 50 - size / 2 - 1;
    var out = [];
    for (var i = 0; i < ring; i++) {
      var angle = (i / ring) * 2 * Math.PI - (n === 2 ? Math.PI : Math.PI / 2);
      out.push([50 + radius * Math.cos(angle), 50 + radius * Math.sin(angle), size]);
    }
    if (ring < n) { out.push([50, 50, size]); }
    return out;
  }

  document.querySelectorAll('details[data-cook]').forEach(function (box) {
    var stage = box.querySelector('[data-cook-stage]');
    var step = box.querySelector('[data-cook-step]');
    var skip = box.querySelector('[data-cook-skip]');
    var replay = box.querySelector('[data-cook-replay]');
    var scene = box.querySelector('[data-cook-scene]');
    var food = box.querySelector('[data-cook-food]');
    var side = box.querySelector('[data-cook-side]');
    var cards = Array.prototype.slice.call(box.querySelectorAll('[data-cook-ing]'));
    var timers = [];
    var flights = [];
    var pieces = [];

    function later(ms, fn) { timers.push(window.setTimeout(fn, ms)); }

    function stop() {
      timers.forEach(window.clearTimeout);
      timers = [];
      flights.forEach(function (f) { f.cancel(); });
      flights = [];
    }

    function phase(name) {
      box.setAttribute('data-phase', name);
      var text = stage.getAttribute('data-step-' + name);
      if (step.textContent !== text) { step.textContent = text; }
      skip.hidden = name === 'ready';
      replay.hidden = name !== 'ready' || motion.matches || !canAnimate;
    }

    // Une portion par ingrédient : copie de sa photo. Les boissons sont servies à côté de l'assiette ;
    // l'huile et les assaisonnements se mélangent au plat, sans portion à eux.
    function build() {
      food.textContent = '';
      side.textContent = '';
      var solids = cards.filter(function (c) { return !c.getAttribute('data-cook-ing'); });
      if (!solids.length) { solids = cards.filter(function (c) { return c.getAttribute('data-cook-ing') !== 'boisson'; }); }
      var spots = places(solids.length);
      pieces = cards.map(function (card) {
        var photo = card.querySelector('.lt-ing-photo');
        var piece = photo.cloneNode(true);
        var i = solids.indexOf(card);
        piece.removeAttribute('loading');               // copie visible tout de suite
        piece.className = 'lt-cook-piece' + (photo.classList.contains('is-none') ? ' is-none' : '');
        if (card.getAttribute('data-cook-ing') === 'boisson') {
          side.appendChild(piece);
        } else {
          var spot = i >= 0 ? spots[i] : [50, 50, 26];
          if (i < 0) { piece.className += ' is-mixed'; }
          piece.style.left = spot[0] - spot[2] / 2 + '%';
          piece.style.top = spot[1] - spot[2] / 2 + '%';
          piece.style.width = piece.style.height = spot[2] + '%';
          food.appendChild(piece);
        }
        return { el: piece, from: photo };
      });
      scene.classList.toggle('has-drink', side.children.length > 0);
      scene.classList.toggle('no-plate', !solids.length);
    }

    function finish() {
      stop();
      pieces.forEach(function (p) { p.el.style.opacity = ''; });
      phase('ready');
    }

    // L'ingrédient quitte sa carte et rejoint sa place ; les positions sont lues à l'écran, donc valables
    // sur téléphone comme en arabe (de droite à gauche)
    function fly(piece) {
      var a = piece.from.getBoundingClientRect();
      var b = piece.el.getBoundingClientRect();
      piece.el.style.opacity = '';
      if (!a.width || !b.width) { return; }
      var x = a.left + a.width / 2 - (b.left + b.width / 2);
      var y = a.top + a.height / 2 - (b.top + b.height / 2);
      flights.push(piece.el.animate([
        { translate: x + 'px ' + y + 'px', scale: a.width / b.width, opacity: 1 },
        { translate: x * .45 + 'px ' + (Math.min(y, 0) - 46) + 'px', scale: 1.12, offset: .6 },
        { translate: '0 0', scale: .94, offset: .88 },
        { translate: '0 0', scale: 1 }
      ], { duration: 780, easing: 'cubic-bezier(.3, .1, .3, 1)' }));
    }

    function play() {
      stop();
      build();
      if (motion.matches || !canAnimate) { phase('ready'); return; }
      pieces.forEach(function (p) { p.el.style.opacity = '0'; });
      phase('ingredients');
      var n = cards.length;
      var gap = Math.min(320, 1600 / n);                // durée proche quel que soit le nombre d'ingrédients
      box.style.setProperty('--gap', gap + 'ms');
      // Toute la préparation visible dès le départ, sans que la page saute pour rien
      var r = box.getBoundingClientRect();
      if (r.bottom > window.innerHeight || r.top < 80) {
        window.scrollTo({ top: window.pageYOffset + r.top - 110, behavior: 'smooth' });
      }
      var t = gap * n + 900;
      later(t, function () { phase('prepare'); });
      pieces.forEach(function (p, i) { later(t + 250 + i * gap, function () { fly(p); }); });
      t += 250 + n * gap + 700;
      later(t, function () { box.setAttribute('data-phase', 'mix'); });
      later(t + 2100, finish);
    }

    box.classList.add('is-live');
    box.addEventListener('toggle', function () {
      if (box.open) { play(); } else { stop(); box.removeAttribute('data-phase'); }
    });
    skip.addEventListener('click', function () { finish(); if (!replay.hidden) { replay.focus({ preventScroll: true }); } });
    replay.addEventListener('click', function () { play(); skip.focus({ preventScroll: true }); });
  });
})();
