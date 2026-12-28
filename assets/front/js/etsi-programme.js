/**
 * LabTrack - page « Mon programme » du module What-If (views/front/etsi/etsi_programme.php, etsi_suivi.php)
 *  - Onglets des thèmes (alimentation, sport, hydratation, sommeil) et des jours : sans JavaScript, tout reste affiché.
 *  - Chiffres clés, anneau de progression et anneau des macros animés de zéro à leur valeur.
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

  // ---------- Chiffres animés, comme un téléphone qui charge ----------
  // Les blocs [data-animate] (chiffres clés, anneau de progression, anneau des macros) partent de zéro
  // et montent jusqu'à leur valeur la première fois qu'ils apparaissent à l'écran :
  //  - [data-count] : nombre qui compte (data-dec : décimales, data-plain : sans séparateur de milliers) ;
  //  - .lt-stat-bar > span : barre qui se remplit (avec un reflet pendant le chargement) ;
  //  - circle[data-dash] : arc d'anneau qui se dessine (data-circ : tour complet, data-offset : départ).
  // data-stagger : décalage (ms) entre les cartes d'un même bloc. Sans JavaScript, ou si le système
  // demande moins d'animations, les valeurs finales s'affichent directement.
  (function () {
    var groups = Array.prototype.slice.call(document.querySelectorAll('[data-animate]'));
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!groups.length || reduce || !('IntersectionObserver' in window) || !window.requestAnimationFrame) { return; }

    var fr = document.documentElement.lang === 'fr';
    var DURATION = 1400;
    var ease = function (p) { return 1 - Math.pow(1 - p, 3); };   // rapide au début, ralentit à la fin

    // Même présentation que le serveur : 2 070 et 1,5 en français ; 2,070 et 1.5 sinon
    function format(value, dec, plain) {
      var s = value.toFixed(dec);
      if (dec) { s = s.replace(/\.?0+$/, ''); }
      var parts = s.split('.');
      if (!plain) { parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, fr ? ' ' : ','); }
      return parts.join(fr ? ',' : '.');
    }

    // Prépare un bloc : chaque élément animé reçoit une fonction set(p), p allant de 0 à 1
    function prepare(group) {
      var items = [];
      var stagger = parseInt(group.getAttribute('data-stagger') || '0', 10);
      var cards = stagger ? Array.prototype.slice.call(group.children) : [group];
      cards.forEach(function (card, i) {
        var delay = i * stagger;
        card.querySelectorAll('[data-count]').forEach(function (n) {
          var target = parseFloat(n.getAttribute('data-count')) || 0;
          var dec = parseInt(n.getAttribute('data-dec') || '0', 10);
          var plain = n.hasAttribute('data-plain');
          var final = n.textContent;
          items.push({ delay: delay, set: function (p) { n.textContent = p >= 1 ? final : format(target * p, dec, plain); } });
        });
        card.querySelectorAll('.lt-stat-bar > span').forEach(function (bar) {
          var width = parseFloat(bar.style.width) || 0;
          var final = bar.style.width;
          items.push({ delay: delay, bar: bar.parentNode, set: function (p) { bar.style.width = p >= 1 ? final : (width * p) + '%'; } });
        });
        card.querySelectorAll('circle[data-dash]').forEach(function (arc) {
          var dash = parseFloat(arc.getAttribute('data-dash'));
          var circ = parseFloat(arc.getAttribute('data-circ'));
          var offset = parseFloat(arc.getAttribute('data-offset') || '0');
          var finalDash = arc.getAttribute('stroke-dasharray');
          var finalOffset = arc.getAttribute('stroke-dashoffset');
          items.push({ delay: delay, set: function (p) {
            if (p >= 1) {
              arc.setAttribute('stroke-dasharray', finalDash);
              if (finalOffset !== null) { arc.setAttribute('stroke-dashoffset', finalOffset); }
              return;
            }
            arc.setAttribute('stroke-dasharray', (dash * p).toFixed(2) + ' ' + (circ - dash * p).toFixed(2));
            if (offset) { arc.setAttribute('stroke-dashoffset', (-offset * p).toFixed(2)); }
          } });
        });
      });
      items.forEach(function (item) { item.set(0); });   // tout part de zéro
      return items;
    }

    function run(group, items) {
      var bars = [];
      items.forEach(function (item) { if (item.bar && bars.indexOf(item.bar) === -1) { bars.push(item.bar); } });
      bars.forEach(function (b) { b.classList.add('is-charging'); });
      var end = DURATION + Math.max.apply(null, items.map(function (item) { return item.delay; }).concat([0]));
      var start = null;
      function frame(now) {
        if (start === null) { start = now; }
        var t = now - start;
        items.forEach(function (item) {
          var p = Math.min(1, Math.max(0, (t - item.delay) / DURATION));
          item.set(p >= 1 ? 1 : ease(p));
        });
        if (t < end) {
          window.requestAnimationFrame(frame);
        } else {
          bars.forEach(function (b) { b.classList.remove('is-charging'); });
          group.classList.add('is-charged');   // petit rebond des icônes : chargé
        }
      }
      window.requestAnimationFrame(frame);
    }

    var prepared = groups.map(prepare);
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        observer.unobserve(entry.target);   // une seule fois
        run(entry.target, prepared[groups.indexOf(entry.target)]);
      });
    }, { threshold: 0.35 });
    groups.forEach(function (g) { observer.observe(g); });
  })();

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
