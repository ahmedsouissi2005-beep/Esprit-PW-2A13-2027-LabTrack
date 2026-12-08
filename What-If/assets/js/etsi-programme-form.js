/**
 * LabTrack - formulaire « Préparer mon programme » (What-If/pages/front/etsi_programme_form.php)
 *  - Questions conditionnelles (data-pf-when : même règle « when » que ProgrammeController::applies) :
 *    masquées et désactivées quand elles ne s'appliquent pas (ex. grossesse), réaffichées dès que la réponse change.
 *  - Listes : la case « Aucun » décoche les autres cases, et inversement ; écrire dans « Autre » décoche « Aucun ».
 *  - Choix obligatoires (boutons radio) vérifiés avant l'envoi, avec les champs vérifiés par assets/js/form-validation.js.
 *  - Envoi : écran d'attente pendant la préparation (jusqu'à une ou deux minutes avec Gemini).
 * C'est un confort : le serveur revérifie toujours toutes les réponses.
 */
(function () {
  'use strict';

  var form = document.querySelector('[data-pf]');
  if (!form) { return; }
  var loading = document.querySelector('[data-pf-loading]');
  var submit = form.querySelector('[data-pf-submit]');
  var requiredText = form.getAttribute('data-msg-required') || '';

  // ---------- Questions conditionnelles ----------
  var conditional = Array.prototype.map.call(form.querySelectorAll('[data-pf-when]'), function (box) {
    var rules = {};
    try { rules = JSON.parse(box.getAttribute('data-pf-when')) || {}; } catch (e) { rules = {}; }
    return { box: box, rules: rules };
  });

  /** Réponse actuelle à une question (bouton radio coché ou champ texte) */
  function answer(name) {
    var fields = form.querySelectorAll('[name="' + name + '"]');
    for (var i = 0; i < fields.length; i++) {
      var field = fields[i];
      if (field.type !== 'radio' && field.type !== 'checkbox') { return field.value.trim(); }
      if (field.checked) { return field.value; }
    }
    return '';
  }

  function applies(rules) {
    return Object.keys(rules).every(function (name) {
      var rule = rules[name];
      var value = answer(name);
      var number = parseFloat(value.replace(',', '.'));
      if (isNaN(number)) { number = 0; }
      if (rule['in'] && rule['in'].indexOf(value) === -1) { return false; }
      if (typeof rule.min === 'number' && number < rule.min) { return false; }
      if (typeof rule.max === 'number' && number > rule.max) { return false; }
      return true;
    });
  }

  /** Masque (ou réaffiche) une question : ses règles de validation sont mises de côté tant qu'elle est masquée */
  function toggle(item, visible) {
    if (item.box.hidden === !visible) { return; }
    item.box.hidden = !visible;
    item.box.querySelectorAll('input, select, textarea').forEach(function (field) {
      field.disabled = !visible;
      ['required', 'data-rule'].forEach(function (attr) {
        var saved = 'data-pf-saved-' + attr;
        if (!visible && field.hasAttribute(attr)) {
          field.setAttribute(saved, field.getAttribute(attr));
          field.removeAttribute(attr);
        } else if (visible && field.hasAttribute(saved)) {
          field.setAttribute(attr, field.getAttribute(saved));
          field.removeAttribute(saved);
        }
      });
      if (!visible) { field.classList.remove('is-invalid'); }
    });
    if (!visible) { groupError(item.box, ''); }
  }

  function refresh() {
    conditional.forEach(function (item) { toggle(item, applies(item.rules)); });
  }

  // ---------- Choix obligatoires (boutons radio) ----------
  function groupError(box, message) {
    var error = box.querySelector('[data-pf-error]');
    box.classList.toggle('is-invalid', message !== '');
    if (error) {
      error.textContent = message;
      error.hidden = message === '';
    }
  }

  // ---------- Évènements ----------
  form.addEventListener('change', function (e) {
    var field = e.target;
    if (field.type === 'radio') {
      var group = field.closest('[data-pf-required]');
      if (group) { groupError(group, ''); }
    }
    // « Aucun » et les autres cases d'une même liste s'excluent
    if (field.type === 'checkbox' && field.checked && field.name.slice(-2) === '[]') {
      form.querySelectorAll('input[type="checkbox"][name="' + field.name + '"]').forEach(function (other) {
        if (other !== field && (field.hasAttribute('data-pf-none') || other.hasAttribute('data-pf-none'))) {
          other.checked = false;
        }
      });
    }
    refresh();
  });

  form.addEventListener('input', function (e) {
    var key = e.target.getAttribute('data-pf-other');
    if (key && e.target.value.trim() !== '') {
      var none = form.querySelector('input[name="' + key + '[]"][data-pf-none]');
      if (none) { none.checked = false; }
    }
    refresh();
  });

  // form-validation.js (chargé avant ce fichier) a déjà vérifié les champs et annulé l'envoi s'il le fallait
  form.addEventListener('submit', function (e) {
    var missing = false;
    form.querySelectorAll('[data-pf-required]').forEach(function (group) {
      if (group.hidden) { return; }
      var ok = !!group.querySelector('input[type="radio"]:checked');
      groupError(group, ok ? '' : requiredText);
      missing = missing || !ok;
    });
    if (missing || e.defaultPrevented) {
      e.preventDefault();
      // Premier champ à corriger dans l'ordre de la page
      var first = form.querySelector('.is-invalid');
      var target = first && (first.matches('input, select, textarea') ? first : first.querySelector('input'));
      if (target) { target.focus(); }
      return;
    }
    // Envoi : écran d'attente, bouton désactivé pour éviter un deuxième envoi
    if (loading) {
      var ai = form.querySelector('input[name="ai"]');
      var aiText = loading.querySelector('[data-pf-loading-ai]');
      if (aiText) { aiText.hidden = !(ai && ai.checked); }
      loading.hidden = false;
    }
    if (submit) { submit.disabled = true; }
    form.setAttribute('aria-busy', 'true');
  });

  // Retour sur la page avec le bouton Précédent (page gardée en cache par le navigateur)
  window.addEventListener('pageshow', function () {
    if (loading) { loading.hidden = true; }
    if (submit) { submit.disabled = false; }
    form.removeAttribute('aria-busy');
  });

  refresh();
})();
