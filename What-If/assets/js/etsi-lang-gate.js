/**
 * LabTrack - assistant What-If : choix de la langue (What-If/pages/front/etsi_assistant.php)
 *  - À chaque ouverture de l'assistant, l'écran de bienvenue demande la langue (français, anglais, arabe) ;
 *    la conversation n'est affichée qu'après ce choix, jamais en même temps que l'écran.
 *  - Langue déjà active : la conversation s'ouvre tout de suite. Autre langue : le formulaire part vers
 *    index.php?page=set_lang (jeton CSRF), qui change la langue du site puis revient sur l'assistant avec la
 *    conversation ouverte (?id=) ; le choix est retenu le temps de ce rechargement (sessionStorage) pour que
 *    l'écran ne soit pas redemandé.
 *  - Menu de langue dans l'en-tête de la conversation (et sélecteur de langue du haut de page) : même principe,
 *    la conversation et son historique sont gardés, l'affichage passe de gauche à droite ou de droite à gauche.
 */
(function () {
  'use strict';

  var gate = document.querySelector('[data-ai-gate]');
  var root = document.getElementById('lt-ai');
  if (!gate || !root) { return; }

  /**
   * Drapeaux en emoji : Windows les affiche en deux lettres (« FR », « SA »). Une paire de lettres régionales
   * dessinée en un seul drapeau est à peu près aussi large qu'une seule lettre ; sinon, le code de la langue
   * (pastille) remplace le drapeau.
   */
  function flagsSupported() {
    try {
      var context = document.createElement('canvas').getContext('2d');
      if (!context) { return true; }
      context.font = '32px "Segoe UI Emoji", "Apple Color Emoji", "Noto Color Emoji", sans-serif';
      return context.measureText('🇫🇷').width < 1.5 * context.measureText('🇫').width;
    } catch (e) {
      return true;
    }
  }
  if (!flagsSupported()) { document.documentElement.classList.add('lt-no-flag-emoji'); }

  var KEY = 'lt_etsi_lang_chosen';
  var current = gate.getAttribute('data-lang') || document.documentElement.lang || 'fr';
  var menu = root.querySelector('[data-ai-langmenu]');
  var menuBtn = root.querySelector('[data-ai-langmenu-btn]');
  var menuList = root.querySelector('[data-ai-langmenu-list]');

  function remember(code) {
    try { window.sessionStorage.setItem(KEY, code); } catch (e) { /* stockage refusé : l'écran sera redemandé */ }
  }

  function recall() {
    try {
      var code = window.sessionStorage.getItem(KEY);
      window.sessionStorage.removeItem(KEY);   // la prochaine ouverture de l'assistant redemande la langue
      return code;
    } catch (e) {
      return null;
    }
  }

  /** Ferme l'écran de bienvenue et affiche la conversation */
  function openChat(focus) {
    gate.hidden = true;
    root.classList.remove('is-gated');
    root.dispatchEvent(new CustomEvent('lt-ai:open'));
    if (focus) {
      var field = root.querySelector('[data-ai-text]');
      var form = root.querySelector('[data-ai-form]');
      if (field && form && !form.hidden) { field.focus({ preventScroll: true }); }
    }
  }

  function closeMenu(focusButton) {
    if (!menuList || menuList.hidden) { return; }
    menuList.hidden = true;
    menuBtn.setAttribute('aria-expanded', 'false');
    if (focusButton) { menuBtn.focus(); }
  }

  // Boutons de langue de l'écran de bienvenue et du menu
  Array.prototype.slice.call(document.querySelectorAll('[data-ai-lang-form]')).forEach(function (form) {
    form.addEventListener('click', function (e) {
      var button = e.target.closest('[data-ai-lang]');
      if (!button) { return; }
      var code = button.getAttribute('data-ai-lang');
      if (code === current) {
        e.preventDefault();
        closeMenu(false);
        openChat(true);
        return;
      }
      remember(code);
      form.classList.add('is-sending');
    });
    form.addEventListener('submit', function () {
      // Un seul envoi : les boutons sont désactivés juste après le départ du formulaire
      setTimeout(function () {
        Array.prototype.slice.call(form.querySelectorAll('button')).forEach(function (b) { b.disabled = true; });
      }, 0);
    });
  });

  // Sélecteur de langue du haut de page : c'est aussi un choix de langue pour l'assistant
  Array.prototype.slice.call(document.querySelectorAll('.lt-lang-switch')).forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var code = e.submitter && e.submitter.value;
      if (code) { remember(code); }
    });
  });

  // Menu de langue de l'en-tête
  if (menu && menuBtn && menuList) {
    menuBtn.addEventListener('click', function () {
      var open = menuList.hidden;
      menuList.hidden = !open;
      menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        var target = menuList.querySelector('.is-current') || menuList.querySelector('button');
        if (target) { target.focus(); }
      }
    });
    document.addEventListener('click', function (e) {
      if (!menu.contains(e.target)) { closeMenu(false); }
    });
    menu.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.stopPropagation(); closeMenu(true); return; }
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
      var items = Array.prototype.slice.call(menuList.querySelectorAll('button'));
      var index = items.indexOf(document.activeElement);
      if (index < 0) { return; }
      e.preventDefault();
      items[(index + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
    });
  }

  // Démarrage : langue choisie juste avant ce rechargement -> conversation directement ; sinon, l'écran de bienvenue
  if (recall() === current) {
    openChat(false);
  } else {
    var first = gate.querySelector('.lt-ai-gate-btn.is-current') || gate.querySelector('.lt-ai-gate-btn');
    if (first && !(window.matchMedia && window.matchMedia('(pointer: coarse)').matches)) { first.focus({ preventScroll: true }); }
  }
})();
