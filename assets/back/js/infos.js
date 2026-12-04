/**
 * LabTrack Admin - validation des formulaires Articles et Alertes.
 * Même idée que assets/js/form-validation.js : le formulaire porte data-info-validate
 * et les messages traduits (data-msg-*), chaque champ déclare ses règles :
 *   data-required, data-min="5", data-max="200", data-rule="url", data-rule="date-end".
 * C'est un confort pour l'utilisateur : InfoController revérifie toujours tout côté serveur.
 */
(function () {
  'use strict';

  var URL_RE = /^https?:\/\/[^\s\/$.?#][^\s]*\.[^\s]+$/i;

  function msg(form, key) { return form.getAttribute('data-msg-' + key) || ''; }

  function messageFor(field, form) {
    var value = field.value.trim();
    if (field.hasAttribute('data-required') && value === '') { return msg(form, 'required'); }
    if (value === '') { return ''; }

    var min = parseInt(field.getAttribute('data-min'), 10);
    if (!isNaN(min) && value.length < min) { return msg(form, 'min').replace('%d', String(min)); }
    var max = parseInt(field.getAttribute('data-max'), 10);
    if (!isNaN(max) && value.length > max) { return msg(form, 'max').replace('%d', String(max)); }

    var rule = field.getAttribute('data-rule');
    if (rule === 'url' && !URL_RE.test(value)) { return msg(form, 'url'); }
    if (rule === 'date-end') {
      var start = form.querySelector('#date_debut');
      if (start && start.value !== '' && value < start.value) { return msg(form, 'dates-order'); }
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

  document.querySelectorAll('form[data-info-validate]').forEach(function (form) {
    var fields = form.querySelectorAll('[data-required], [data-min], [data-max], [data-rule]');

    fields.forEach(function (field) {
      field.addEventListener('blur', function () { check(field, form); });
      field.addEventListener('input', function () {
        if (field.classList.contains('is-invalid')) { check(field, form); }
      });
    });

    form.addEventListener('submit', function (e) {
      var firstInvalid = null;
      fields.forEach(function (field) {
        if (!check(field, form) && !firstInvalid) { firstInvalid = field; }
      });
      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.focus();
      }
    });
  });
})();
