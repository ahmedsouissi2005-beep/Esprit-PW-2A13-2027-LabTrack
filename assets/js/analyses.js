/* ============================================================
   LabTrack - module Analyses sanguines (Ismail)
   - Tableau de vérification : ajouter / retirer une ligne, le choix d'une analyse du catalogue
     remplit son nom, son unité et sa plage normale (si les cases sont vides).
   - Vérification avant envoi (nombres, champs obligatoires, min < max). Le serveur revérifie tout.
   - Bouton "Essayer avec un exemple" de la page de lecture.
   Fichier externe : la CSP du site interdit les scripts inline.
   ============================================================ */
(function () {
  'use strict';

  var NUM = /^\s*\d{1,3}(?:[  ]?\d{3})*(?:[.,]\d{1,3})?\s*$/;

  // ---------- Exemple de compte rendu ----------
  var exBtn = document.querySelector('[data-an-example]');
  var exData = document.getElementById('anExample');
  var area = document.getElementById('an-text');
  if (exBtn && exData && area) {
    exBtn.addEventListener('click', function () {
      try {
        area.value = JSON.parse(exData.textContent);
        area.focus();
      } catch (e) { /* exemple illisible : on ne fait rien */ }
    });
  }

  // ---------- Assistant IA : un seul envoi à la fois (chaque appel compte dans la limite du jour), message d'attente ----------
  document.querySelectorAll('button[data-an-busy]').forEach(function (btn) {
    var f = btn.form;
    if (!f) { return; }
    f.addEventListener('submit', function (ev) {
      if (f.getAttribute('data-sent') === '1') { ev.preventDefault(); return; }
      if (!f.checkValidity()) { return; }        // le navigateur montre le champ ou la case manquante
      f.setAttribute('data-sent', '1');
      btn.setAttribute('aria-busy', 'true');
      btn.textContent = btn.getAttribute('data-an-busy');
    });
  });

  var form = document.querySelector('form[data-an-form]');
  if (!form) {
    return;
  }
  var body = form.querySelector('[data-an-rows]');
  var tpl = document.getElementById('anRowTemplate');
  var maxRows = parseInt(form.getAttribute('data-max-rows'), 10) || 40;
  var counter = body ? body.querySelectorAll('[data-an-row]').length : 0;

  function msg(name) {
    return form.getAttribute('data-msg-' + name) || '';
  }

  // Choix dans le catalogue : remplit les cases vides de la ligne
  function onCode(select) {
    var opt = select.options[select.selectedIndex];
    var row = select.closest('[data-an-row]');
    if (!opt || !opt.value || !row) {
      return;
    }
    var fill = function (sel, value) {
      var input = row.querySelector(sel);
      if (input && input.value.trim() === '' && value) {
        input.value = value;
      }
    };
    var nom = row.querySelector('[data-an-nom]');
    if (nom) {
      nom.value = opt.getAttribute('data-label') || nom.value;
    }
    fill('[data-an-unit]', opt.getAttribute('data-unit'));
    fill('[data-an-min]', opt.getAttribute('data-min'));
    fill('[data-an-max]', opt.getAttribute('data-max'));
  }

  function bindRow(row) {
    var select = row.querySelector('[data-an-code]');
    if (select) {
      select.addEventListener('change', function () { onCode(select); });
    }
    var remove = row.querySelector('[data-an-remove]');
    if (remove) {
      remove.addEventListener('click', function () {
        if (body.querySelectorAll('[data-an-row]').length > 1) {
          row.parentNode.removeChild(row);
        } else {
          row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
          if (select) { select.value = ''; }
        }
      });
    }
  }

  if (body) {
    body.querySelectorAll('[data-an-row]').forEach(bindRow);
  }

  var add = form.querySelector('[data-an-add]');
  if (add && tpl && body) {
    add.addEventListener('click', function () {
      if (body.querySelectorAll('[data-an-row]').length >= maxRows) {
        return;
      }
      var html = tpl.innerHTML.replace(/__i__/g, 'n' + (counter++));
      var tmp = document.createElement('tbody');
      tmp.innerHTML = html;
      var row = tmp.querySelector('[data-an-row]');
      body.appendChild(row);
      bindRow(row);
      var first = row.querySelector('select, input');
      if (first) { first.focus(); }
    });
  }

  // ---------- Vérification avant envoi ----------
  function setError(input, text) {
    input.classList.add('an-input-error');
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('title', text);
  }
  function clearError(input) {
    input.classList.remove('an-input-error');
    input.removeAttribute('aria-invalid');
    input.removeAttribute('title');
  }
  function toNum(v) {
    return parseFloat(v.replace(/[  ]/g, '').replace(',', '.'));
  }

  form.addEventListener('submit', function (ev) {
    var firstBad = null;
    var mark = function (input, text) {
      setError(input, text);
      if (!firstBad) { firstBad = input; }
    };
    form.querySelectorAll('input, textarea').forEach(clearError);

    var titre = form.querySelector('#an-titre');
    if (titre && titre.value.trim().length < 2) { mark(titre, msg('required')); }
    var date = form.querySelector('#an-date');
    if (date) {
      if (!date.value) { mark(date, msg('required')); }
      else if (date.max && date.value > date.max) { mark(date, msg('future')); }
    }

    var filled = 0;
    body.querySelectorAll('[data-an-row]').forEach(function (row) {
      var inputs = row.querySelectorAll('input');
      var any = false;
      inputs.forEach(function (i) { if (i.value.trim() !== '') { any = true; } });
      if (!any) { return; }
      filled++;
      var nom = row.querySelector('[data-an-nom]');
      var unit = row.querySelector('[data-an-unit]');
      var val = row.querySelector('[name$="[valeur]"]');
      if (nom.value.trim() === '') { mark(nom, msg('required')); }
      if (unit.value.trim() === '') { mark(unit, msg('required')); }
      if (!NUM.test(val.value)) { mark(val, msg('num')); }
      var mn = row.querySelector('[data-an-min]');
      var mx = row.querySelector('[data-an-max]');
      [mn, mx].forEach(function (i) { if (i.value.trim() !== '' && !NUM.test(i.value)) { mark(i, msg('num')); } });
      if (mn.value.trim() !== '' && mx.value.trim() !== '' && NUM.test(mn.value) && NUM.test(mx.value) && toNum(mn.value) >= toNum(mx.value)) {
        mark(mx, msg('pair'));
      }
    });

    if (filled === 0) {
      ev.preventDefault();
      window.alert(msg('rows'));
      return;
    }
    if (firstBad) {
      ev.preventDefault();
      firstBad.focus();
    }
  });
})();
