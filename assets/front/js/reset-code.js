/**
 * LabTrack - mot de passe oublié : saisie du code à 6 chiffres (views/front/reset_code.php)
 *
 * Code correct : les 3 premiers carreaux montent au milieu, les 3 derniers se placent
 * au-dessus d'eux, tous deviennent verts et disparaissent, puis un logo de succès se
 * dessine et reste 3 secondes avant la page du nouveau mot de passe.
 * Code faux : les 6 carreaux deviennent rouges sans bouger.
 * La vérification est faite par le serveur ; ce fichier ne gère que l'affichage.
 */
(function () {
  'use strict';

  var form = document.querySelector('[data-reset-code]');
  if (!form || !window.fetch || !Element.prototype.animate) { return; }

  var LENGTH = 6;
  var SUCCESS_MS = 3000;   // durée totale du logo de succès
  var GAP = 12;            // espace entre deux carreaux regroupés (px)
  var EASE = 'cubic-bezier(.22, 1, .36, 1)';

  var card = form.closest('.lt-code-card');
  var field = form.querySelector('#code');
  var error = form.querySelector('.lt-otp-error');
  var button = form.querySelector('button[type="submit"]');
  var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var busy = false;
  var wrong = false;

  // ---------------- Les 6 carreaux ----------------
  var row = document.createElement('div');
  row.className = 'lt-otp';
  row.dir = 'ltr'; // un code se lit toujours de gauche à droite, même en arabe
  var boxes = [];
  for (var i = 0; i < LENGTH; i++) {
    var box = document.createElement('input');
    box.type = 'text';
    box.inputMode = 'numeric';
    box.className = 'lt-otp-box';
    box.autocomplete = i === 0 ? 'one-time-code' : 'off';
    box.setAttribute('aria-label', form.getAttribute('data-digit-label').replace('%d', i + 1));
    boxes.push(box);
    row.appendChild(box);
  }
  field.type = 'hidden';
  field.parentNode.insertBefore(row, field);
  form.querySelector('label[for="code"]').removeAttribute('for');
  boxes[0].focus({ preventScroll: true });

  /** Garde les chiffres, y compris les chiffres arabes (٠-٩) */
  function digits(text) {
    return text.replace(/[\u0660-\u0669]/g, function (c) {
      return String(c.charCodeAt(0) - 0x0660);
    }).replace(/\D/g, '');
  }

  function code() {
    return boxes.map(function (b) { return b.value; }).join('');
  }

  function clearWrong(keep) {
    if (!wrong) { return; }
    wrong = false;
    error.textContent = '';
    boxes.forEach(function (b) {
      b.classList.remove('is-wrong');
      b.removeAttribute('aria-invalid');
      if (b !== keep) { b.value = ''; }
    });
  }

  /** Répartit les chiffres tapés ou collés à partir du carreau donné */
  function fill(index, text) {
    var list = digits(text).slice(0, LENGTH - index).split('');
    boxes[index].value = '';
    list.forEach(function (d, n) { boxes[index + n].value = d; });
    if (list.length) {
      boxes[Math.min(index + list.length, LENGTH - 1)].focus();
    }
    if (code().length === LENGTH) { check(); }
  }

  boxes.forEach(function (b, index) {
    b.addEventListener('focus', function () { b.select(); });
    b.addEventListener('input', function () {
      if (busy) { return; }
      clearWrong(b); // nouvelle saisie après une erreur : on repart de zéro
      fill(index, b.value);
    });
    b.addEventListener('paste', function (e) {
      e.preventDefault();
      if (busy) { return; }
      var text = digits(e.clipboardData.getData('text'));
      if (!text) { return; }
      clearWrong();
      fill(text.length >= LENGTH ? 0 : index, text);
    });
    b.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !b.value && index > 0) {
        e.preventDefault();
        boxes[index - 1].value = '';
        boxes[index - 1].focus();
      } else if (e.key === 'ArrowLeft' && index > 0) {
        e.preventDefault();
        boxes[index - 1].focus();
      } else if (e.key === 'ArrowRight' && index < LENGTH - 1) {
        e.preventDefault();
        boxes[index + 1].focus();
      }
    });
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy || wrong) { return; }
    if (code().length < LENGTH) {
      boxes[code().length ? boxes.findIndex(function (b) { return !b.value; }) : 0].focus();
      return;
    }
    check();
  });

  // ---------------- Vérification par le serveur ----------------
  function setBusy(on) {
    busy = on;
    button.disabled = on;
    boxes.forEach(function (b) { b.readOnly = on; });
  }

  function check() {
    if (busy) { return; }
    setBusy(true);
    error.textContent = '';
    field.value = code();
    var data = new FormData(form);
    data.append('ajax', '1');
    fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (response) {
        var type = response.headers.get('Content-Type') || '';
        if (response.ok && type.indexOf('application/json') === 0) { return response.json(); }
        if (response.redirected) { return { reload: true }; } // session expirée
        throw new Error('HTTP ' + response.status);
      })
      .then(function (result) {
        if (result.reload) { window.location.reload(); return; }
        if (result.ok) { succeed(); return; }
        fail(result);
      })
      .catch(function () {
        setBusy(false);
        error.textContent = form.getAttribute('data-msg-network');
      });
  }

  function fail(result) {
    setBusy(false);
    error.textContent = result.error;
    if (result.wrong) {
      wrong = true;
      boxes.forEach(function (b) {
        b.classList.add('is-wrong');
        b.setAttribute('aria-invalid', 'true');
      });
    }
    if (result.final) { // code expiré ou annulé : seul « Renvoyer un code » reste possible
      setBusy(true);
      return;
    }
    boxes[0].focus({ preventScroll: true });
  }

  // ---------------- Animation de réussite ----------------
  function wait(ms) {
    return new Promise(function (resolve) { setTimeout(resolve, ms); });
  }

  /** Efface tout ce qui n'est pas un carreau (la carte garde sa hauteur) */
  function fadeOthers() {
    var node = row;
    while (node !== card) {
      Array.prototype.forEach.call(node.parentNode.children, function (el) {
        if (el !== node) { el.classList.add('lt-otp-fade'); }
      });
      node = node.parentNode;
    }
  }

  /** Centre de l'animation : milieu de la partie visible de la carte, un peu vers le haut */
  function stageCenter() {
    var r = card.getBoundingClientRect();
    var top = Math.max(r.top, 0);
    var bottom = Math.min(r.bottom, window.innerHeight);
    var y = bottom - top > 260 ? top + (bottom - top) * 0.42 : r.top + r.height * 0.42;
    return { x: r.left + r.width / 2, y: y };
  }

  function fly(box, x, y, delay) {
    var r = box.getBoundingClientRect();
    var dx = x - (r.left + r.width / 2);
    var dy = y - (r.top + r.height / 2);
    return box.animate([
      { transform: 'translate(0, 0) scale(1)' },
      { transform: 'translate(' + dx * 0.55 + 'px, ' + (dy * 0.7 - 24) + 'px) scale(1.14)', offset: 0.5 },
      { transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(1)' }
    ], { duration: 750, delay: delay, easing: EASE, fill: 'both' }).finished;
  }

  function moveGroup(group, center, y) {
    var step = group[0].offsetWidth + GAP;
    return Promise.all(group.map(function (box, n) {
      return fly(box, center.x + (n - 1) * step, y, n * 90);
    }));
  }

  function succeed() {
    boxes.forEach(function (b) { b.setSelectionRange(1, 1); }); // plus de chiffre surligné
    if (document.activeElement) { document.activeElement.blur(); }
    error.classList.add('sr-only');
    error.textContent = form.getAttribute('data-msg-success'); // lecteurs d'écran
    var center = stageCenter();
    var half = (boxes[0].offsetHeight + GAP) / 2;
    fadeOthers();

    var moves = calm ? Promise.resolve() : wait(200)
      .then(function () { return moveGroup(boxes.slice(0, 3), center, center.y + half); })
      .then(function () { return moveGroup(boxes.slice(3), center, center.y - half); });

    moves.then(function () {
      boxes.forEach(function (b, n) {
        setTimeout(function () { b.classList.add('is-right'); }, calm ? 0 : n * 90);
      });
      return wait(calm ? 600 : 1150);
    }).then(function () {
      return Promise.all(boxes.map(function (b, n) {
        return b.animate([{ opacity: 1 }, { opacity: 0 }],
          { duration: 350, delay: calm ? 0 : n * 40, easing: 'ease-in', fill: 'forwards' }).finished;
      }));
    }).then(function () {
      return drawSuccess(center);
    }).then(function () {
      window.location.replace(form.getAttribute('data-next'));
    });
  }

  /** Cercle puis coche verte, dessinés trait par trait avec une ombre ; 3 secondes en tout */
  function drawSuccess(center) {
    var logo = document.createElement('div');
    logo.className = 'lt-otp-success';
    logo.setAttribute('aria-hidden', 'true');
    logo.style.top = (center.y - card.getBoundingClientRect().top - card.clientTop) + 'px';
    logo.innerHTML = '<svg viewBox="0 0 120 120">'
      + '<circle cx="60" cy="60" r="50" pathLength="100" transform="rotate(-90 60 60)"/>'
      + '<path d="M37 62 L53 78 L84 45" pathLength="100"/></svg>';
    card.appendChild(logo);

    if (!calm) {
      draw(logo.querySelector('circle'), 0, 800);
      draw(logo.querySelector('path'), 700, 450);
    }
    return logo.animate([
      { opacity: calm ? 1 : 0, transform: calm ? 'none' : 'scale(.85)' },
      { opacity: 1, transform: 'none', offset: 0.1 },
      { opacity: 1, transform: 'none', offset: 0.86 },
      { opacity: 0, transform: calm ? 'none' : 'scale(1.08)' }
    ], { duration: SUCCESS_MS, fill: 'forwards' }).finished;
  }

  function draw(shape, delay, duration) {
    // l'opacité évite le point laissé par stroke-linecap: round avant le début du tracé
    shape.animate([
      { strokeDasharray: '0 100', opacity: 0 },
      { strokeDasharray: '4 100', opacity: 1, offset: 0.04 },
      { strokeDasharray: '100 100', opacity: 1 }
    ], { duration: duration, delay: delay, easing: 'ease-out', fill: 'both' });
  }
})();
