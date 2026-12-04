/**
 * LabTrack - assistant IA (Rappels, Dossier médical, Espace famille)
 *  - bouton micro : dictée avec la reconnaissance vocale du navigateur (Chrome, Edge) ;
 *    le bouton reste caché si le navigateur ne la propose pas (on tape alors la phrase) ;
 *  - un seul envoi à la fois, avec un message d'attente (chaque appel compte dans la limite du jour).
 * Fichier séparé : la Content-Security-Policy du site interdit les scripts dans la page.
 */
(function () {
  'use strict';

  var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;

  document.querySelectorAll('[data-ai-mic]').forEach(function (btn) {
    if (btn.dataset.ready) { return; }
    btn.dataset.ready = '1';
    var field = document.getElementById(btn.getAttribute('data-ai-mic'));
    if (!Recognition || !field) { return; }
    btn.hidden = false;
    var rec = null;
    var placeholder = field.getAttribute('placeholder') || '';

    btn.addEventListener('click', function () {
      if (rec) { rec.stop(); return; }
      rec = new Recognition();
      rec.lang = btn.getAttribute('data-lang') || 'fr-FR';
      rec.interimResults = true;
      rec.continuous = false;
      var before = field.value ? field.value.replace(/\s+$/, '') + ' ' : '';
      btn.classList.add('is-listening');
      field.setAttribute('placeholder', btn.getAttribute('data-listening') || '…');
      rec.onresult = function (ev) {
        var text = '';
        for (var i = 0; i < ev.results.length; i++) { text += ev.results[i][0].transcript; }
        field.value = (before + text).slice(0, 500);
      };
      rec.onend = rec.onerror = function () {
        btn.classList.remove('is-listening');
        field.setAttribute('placeholder', placeholder);
        rec = null;
      };
      rec.start();
    });
  });

  // Photo / PDF : affiche le nom du fichier choisi (et un bouton pour l'enlever)
  document.querySelectorAll('[data-ai-file]').forEach(function (box) {
    if (box.dataset.ready) { return; }
    box.dataset.ready = '1';
    var input = box.querySelector('input[type=file]');
    var name = box.querySelector('.lt-ai-file-name');
    var clear = box.querySelector('.lt-ai-file-clear');
    function show() {
      var file = input.files && input.files[0];
      name.textContent = file ? file.name : name.getAttribute('data-empty');
      box.classList.toggle('has-file', !!file);
      clear.hidden = !file;
    }
    input.addEventListener('change', show);
    clear.addEventListener('click', function () { input.value = ''; show(); input.focus(); });
    show();
  });

  document.querySelectorAll('button[data-ai-busy]').forEach(function (btn) {
    var form = btn.form;
    if (!form || form.dataset.aiReady) { return; }
    form.dataset.aiReady = '1';
    form.addEventListener('submit', function (ev) {
      if (form.getAttribute('data-sent') === '1') { ev.preventDefault(); return; }
      if (!form.checkValidity()) { return; }
      form.setAttribute('data-sent', '1');
      btn.disabled = true;
      btn.textContent = btn.getAttribute('data-ai-busy');
    });
  });
})();
