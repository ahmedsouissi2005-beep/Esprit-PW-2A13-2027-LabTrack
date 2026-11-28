/**
 * LabTrack - module Dossier médical : comportements JavaScript
 * (frontoffice ET backoffice ; aucun script inline à cause de la CSP du site)
 *
 *  1. taille du texte (A- / A+), mémorisée dans le navigateur
 *  2. confirmation avant une suppression (form[data-confirm])
 *  3. bouton Imprimer ([data-print])
 *  4. formulaire d'entrée : les champs affichés dépendent du type choisi
 *  5. validation des formulaires (form[data-dform]) : règles lues dans les attributs
 *     data-rule="name|phone|date|number|titre", data-min, data-max, data-after,
 *     data-pair (nom + téléphone ensemble), data-refpair (plage normale min/max)
 *
 * C'est un confort pour l'utilisateur : le serveur (DossierController) revérifie
 * toujours tout, car le JavaScript peut être désactivé ou contourné.
 */
(function () {
  'use strict';

  // ---------------------------------------------------------------
  // 1. Taille du texte : 5 niveaux (0 à 4), niveau 1 par défaut
  // ---------------------------------------------------------------
  var FS_KEY = 'lt_dossier_fs';
  var FS_MAX = 4;

  function readFontLevel() {
    try {
      var saved = parseInt(window.localStorage.getItem(FS_KEY), 10);
      return isNaN(saved) ? 1 : Math.max(0, Math.min(FS_MAX, saved));
    } catch (e) { return 1; }
  }

  function applyFontLevel(level) {
    for (var i = 0; i <= FS_MAX; i++) { document.body.classList.remove('dm-fs-' + i); }
    document.body.classList.add('dm-fs-' + level);
    try { window.localStorage.setItem(FS_KEY, String(level)); } catch (e) { /* stockage refusé : tant pis */ }
  }

  var fontLevel = readFontLevel();
  applyFontLevel(fontLevel);
  document.querySelectorAll('[data-fs]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      fontLevel = Math.max(0, Math.min(FS_MAX, fontLevel + parseInt(btn.getAttribute('data-fs'), 10)));
      applyFontLevel(fontLevel);
    });
  });

  // ---------------------------------------------------------------
  // 2. Confirmation avant suppression
  // ---------------------------------------------------------------
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.confirm(form.getAttribute('data-confirm'))) { e.preventDefault(); }
    });
  });

  // ---------------------------------------------------------------
  // 3. Imprimer
  // ---------------------------------------------------------------
  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('details').forEach(function (d) { d.open = true; });
      window.print();
    });
  });

  // ---------------------------------------------------------------
  // 4. Formulaire d'entrée adaptatif
  // ---------------------------------------------------------------
  var typeSelect = document.querySelector('[data-type-select]');
  if (typeSelect) {
    var applyType = function () {
      var type = typeSelect.value;
      document.querySelectorAll('[data-types]').forEach(function (block) {
        var show = block.getAttribute('data-types').split(' ').indexOf(type) !== -1;
        block.hidden = !show;
        // un champ masqué est désactivé : il n'est ni validé ni envoyé
        block.querySelectorAll('input, select, textarea').forEach(function (field) { field.disabled = !show; });
      });
      var label = document.querySelector('[data-notes-label]');
      if (label) {
        label.textContent = type === 'medicament'
          ? label.getAttribute('data-notes-label-med')
          : label.getAttribute('data-notes-label');
      }
    };
    typeSelect.addEventListener('change', applyType);
    applyType();
  }

  // ---------------------------------------------------------------
  // 5. Validation des formulaires
  // ---------------------------------------------------------------
  // Mêmes règles que le PHP (DossierController::validateDossier / validateEntry)
  var NAME_RE = /^[\p{L}][\p{L}\s'\-]{1,99}$/u;
  var DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
  var NUMBER_RE = /^-?\d+([.,]\d+)?$/;

  function realDate(v) {
    if (!DATE_RE.test(v)) { return false; }
    var p = v.split('-');
    var d = new Date(+p[0], +p[1] - 1, +p[2]);
    return d.getFullYear() === +p[0] && d.getMonth() === +p[1] - 1 && d.getDate() === +p[2];
  }

  function toNumber(v) { return parseFloat(String(v).replace(',', '.')); }

  function messageFor(field, form) {
    var v = field.value.trim();
    var msg = function (key) { return form.getAttribute('data-msg-' + key) || ''; };
    var other;

    if (field.hasAttribute('required') && v === '') { return msg('required'); }

    // Contact d'urgence : nom ET téléphone ensemble, ou aucun des deux
    var pair = field.getAttribute('data-pair');
    if (pair && v === '') {
      other = form.querySelector('#' + pair);
      if (other && other.value.trim() !== '') { return msg('contact'); }
    }
    // Plage normale : les deux bornes ensemble
    var refPair = field.getAttribute('data-refpair');
    if (refPair && v === '') {
      other = form.querySelector('#' + refPair);
      if (other && other.value.trim() !== '') { return msg('refpair'); }
    }
    if (v === '') { return ''; }

    switch (field.getAttribute('data-rule')) {
      case 'name':
        if (!NAME_RE.test(v)) { return msg('name'); }
        break;
      case 'phone':
        var digits = v.replace(/[\s.\-]/g, '').replace(/^(\+216|00216)/, '');
        if (!/^[2-579]\d{7}$/.test(digits)) { return msg('phone'); }
        break;
      case 'titre':
        if (v.length < 2 || v.length > 120) { return msg('maxlen'); }
        break;
      case 'date':
        if (!realDate(v)) { return msg('date'); }
        if (field.max && v > field.max) { return msg('future'); }
        if (field.min && v < field.min) { return msg('date'); }
        break;
      case 'number':
        if (!NUMBER_RE.test(v)) { return msg('number'); }
        var n = toNumber(v);
        var min = field.getAttribute('data-min');
        var max = field.getAttribute('data-max');
        if ((min !== null && n < parseFloat(min)) || (max !== null && n > parseFloat(max))) { return msg('range'); }
        break;
    }
    // Fin de traitement après le début
    var after = field.getAttribute('data-after');
    if (after) {
      other = form.querySelector('#' + after);
      if (other && other.value && v < other.value) { return msg('after'); }
    }
    // Plage normale : min strictement inférieur à max
    if (refPair && field.id === 'ref_max') {
      other = form.querySelector('#' + refPair);
      if (other && other.value.trim() !== '' && NUMBER_RE.test(other.value.trim()) && toNumber(other.value) >= toNumber(v)) {
        return msg('refpair');
      }
    }
    return '';
  }

  function feedbackFor(field) {
    var next = field.nextElementSibling;
    if (next && next.classList.contains('invalid-feedback')) { return next; }
    var div = document.createElement('div');
    div.className = 'invalid-feedback';
    field.insertAdjacentElement('afterend', div);
    return div;
  }

  function check(field, form) {
    var message = messageFor(field, form);
    feedbackFor(field).textContent = message;
    field.classList.toggle('is-invalid', message !== '');
    field.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');
    return message === '';
  }

  // Échelle de visages (un symptôme exige une intensité)
  function checkRadios(group, form) {
    var visible = !group.closest('[data-types]') || !group.closest('[data-types]').hidden;
    var ok = !visible || group.querySelector('input[type="radio"]:checked') !== null;
    var fb = group.nextElementSibling;
    if (!fb || !fb.classList.contains('invalid-feedback')) {
      fb = document.createElement('div');
      fb.className = 'invalid-feedback d-block';
      group.insertAdjacentElement('afterend', fb);
    }
    fb.textContent = ok ? '' : (form.getAttribute('data-msg-intensity') || '');
    return ok;
  }

  document.querySelectorAll('form[data-dform]').forEach(function (form) {
    var selector = 'input:not([type="hidden"]):not([type="radio"]):not([type="submit"]), select, textarea';

    form.querySelectorAll(selector).forEach(function (field) {
      field.addEventListener('blur', function () { if (!field.disabled) { check(field, form); } });
      field.addEventListener('change', function () { if (!field.disabled && field.type === 'date') { check(field, form); } });
      field.addEventListener('input', function () {
        if (field.classList.contains('is-invalid')) { check(field, form); }
        // les champs qui dépendent de celui-ci sont revérifiés
        ['data-pair', 'data-refpair', 'data-after'].forEach(function (attr) {
          form.querySelectorAll('[' + attr + '="' + field.id + '"]').forEach(function (dep) {
            if (!dep.disabled && (dep.classList.contains('is-invalid') || dep.value !== '')) { check(dep, form); }
          });
        });
      });
    });

    form.addEventListener('submit', function (e) {
      var firstInvalid = null;
      form.querySelectorAll(selector).forEach(function (field) {
        if (field.disabled) { return; }
        if (!check(field, form) && !firstInvalid) { firstInvalid = field; }
      });
      form.querySelectorAll('[data-radio-required]').forEach(function (group) {
        if (!checkRadios(group, form) && !firstInvalid) { firstInvalid = group.querySelector('input'); }
      });
      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.focus();
      }
    });
  });
})();
