/**
 * LabTrack - assistant What-If (What-If/pages/front/etsi_assistant.php)
 *  - Conversations avec Google Gemini par l'API du serveur (index.php?page=etsi_api, POST JSON, jeton CSRF
 *    dans l'en-tête X-CSRF-Token) : la clé API n'est jamais dans la page.
 *  - Historique (colonne de gauche, tiroir sur mobile), nouvelle conversation, suppression, accord avant le
 *    premier envoi à Google.
 *  - Réponses en Markdown simple (titres, gras, italique, listes, tableaux, citations) construites avec des
 *    nœuds DOM : jamais de innerHTML, aucun texte reçu n'est interprété comme du HTML.
 *  - Indicateur « l'assistant réfléchit », apparition progressive de la réponse, urgence signalée, questions
 *    de relance, erreurs expliquées avec « Réessayer » (le message non envoyé reste affiché).
 *  - Choix de la langue : etsi-lang-gate.js ; dictée vocale : etsi-voice.js (le texte reconnu arrive dans la zone
 *    de saisie, l'évènement « input » met à jour ce script).
 */
(function () {
  'use strict';

  var root = document.getElementById('lt-ai');
  if (!root || !window.fetch) { return; }

  var t = {};
  try { t = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) { t = {}; }
  var api = root.getAttribute('data-api');
  var csrf = root.getAttribute('data-csrf');
  var max = parseInt(root.getAttribute('data-max'), 10) || 2000;
  var lang = document.documentElement.lang || 'fr';
  var locale = lang === 'ar' ? 'ar-TN' : (lang === 'en' ? 'en-GB' : 'fr-FR');
  var reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  var touch = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);

  function find(selector) { return root.querySelector(selector); }
  var els = {
    side: find('[data-ai-side]'), backdrop: find('[data-ai-backdrop]'),
    openSide: find('[data-ai-open-side]'), closeSide: find('[data-ai-close-side]'),
    list: find('[data-ai-list]'), listEmpty: find('[data-ai-list-empty]'),
    newBtn: find('[data-ai-new]'), withdraw: find('[data-ai-withdraw]'),
    title: find('[data-ai-title]'), del: find('[data-ai-delete]'),
    log: find('[data-ai-log]'), welcome: find('[data-ai-welcome]'),
    consent: find('[data-ai-consent]'), consentCheck: find('[data-ai-consent-check]'), consentBtn: find('[data-ai-consent-btn]'),
    form: find('[data-ai-form]'), text: find('[data-ai-text]'), send: find('[data-ai-send]'), count: find('[data-ai-count]')
  };

  var state = {
    configured: root.getAttribute('data-configured') === '1',
    consent: root.getAttribute('data-consent') === '1',
    current: 0,            // conversation ouverte (0 : nouvelle conversation)
    conversations: [],
    busy: false
  };

  // ------------------------------------------------------------------
  // Outils
  // ------------------------------------------------------------------

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) { node.className = className; }
    if (text !== undefined && text !== null) { node.textContent = text; }
    return node;
  }

  function icon(name) {
    var i = el('i', name);
    i.setAttribute('aria-hidden', 'true');
    return i;
  }

  function avatar() {
    var span = el('span', 'lt-ai-avatar');
    span.setAttribute('aria-hidden', 'true');
    span.appendChild(icon('icofont-doctor-alt'));
    return span;
  }

  /** Demande à l'API ; renvoie toujours un objet { ok, ... } (erreur réseau comprise) */
  function request(action, data, timeout) {
    var body = { action: action };
    Object.keys(data || {}).forEach(function (key) { body[key] = data[key]; });
    var controller = window.AbortController ? new AbortController() : null;
    var timer = controller ? setTimeout(function () { controller.abort(); }, timeout || 30000) : null;
    return fetch(api, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(body),
      signal: controller ? controller.signal : undefined
    }).then(function (response) {
      return response.json().catch(function () {
        return { ok: false, code: 'server', error: t.etsi_ai_err_unavailable, retryable: true };
      });
    }).catch(function () {
      return { ok: false, code: 'offline', error: t.etsi_ai_err_offline, retryable: true };
    }).then(function (result) {
      if (timer) { clearTimeout(timer); }
      return result || { ok: false, code: 'server', error: t.etsi_ai_err_unavailable, retryable: true };
    });
  }

  /** Date de l'historique : l'heure pour aujourd'hui, sinon le jour */
  function formatDate(value) {
    var date = new Date(String(value || '').replace(' ', 'T'));
    if (isNaN(date.getTime())) { return ''; }
    var now = new Date();
    if (date.toDateString() === now.toDateString()) {
      return date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' });
    }
    var options = { day: 'numeric', month: 'short' };
    if (date.getFullYear() !== now.getFullYear()) { options.year = 'numeric'; }
    return date.toLocaleDateString(locale, options);
  }

  function scrollToEnd() {
    els.log.scrollTop = els.log.scrollHeight;
  }

  // ------------------------------------------------------------------
  // Markdown simple -> nœuds DOM (aucun HTML interprété)
  // ------------------------------------------------------------------

  var BLOCK_START = /^\s*(#{1,6}\s|[-*+•]\s|\d+[.)]\s|>)/;
  var ITEM = /^\s*(?:[-*+•]|\d+[.)])\s+(.*)$/;

  function inline(text, parent) {
    var re = /\*\*(.+?)\*\*|__(.+?)__|`([^`]+)`|\*(?!\s)([^*]+?)\*(?!\*)/g;
    var last = 0;
    var m;
    while ((m = re.exec(text)) !== null) {
      if (m.index > last) { parent.appendChild(document.createTextNode(text.slice(last, m.index))); }
      var node;
      if (m[1] !== undefined || m[2] !== undefined) {
        node = el('strong');
        inline(m[1] !== undefined ? m[1] : m[2], node);
      } else if (m[3] !== undefined) {
        node = el('code', null, m[3]);
      } else {
        node = el('em');
        inline(m[4], node);
      }
      parent.appendChild(node);
      last = re.lastIndex;
    }
    if (last < text.length) { parent.appendChild(document.createTextNode(text.slice(last))); }
  }

  function indentOf(line) {
    return line.match(/^\s*/)[0].replace(/\t/g, '    ').length;
  }

  function isItemOf(line, ordered) {
    return ordered ? /^\s*\d+[.)]\s+/.test(line) : /^\s*[-*+•]\s+/.test(line);
  }

  /** Liste (à puces ou numérotée), avec un niveau de sous-liste ; renvoie la ligne suivante */
  function list(lines, i, parent) {
    var ordered = /^\s*\d+[.)]\s+/.test(lines[i]);
    var base = indentOf(lines[i]);
    var listEl = el(ordered ? 'ol' : 'ul');
    var start = parseInt(lines[i].trim(), 10);
    if (ordered && start > 1) { listEl.setAttribute('start', String(start)); }
    var current = null;
    while (i < lines.length) {
      var line = lines[i];
      if (!line.trim()) {
        var next = i + 1;
        while (next < lines.length && !lines[next].trim()) { next++; }
        if (next < lines.length && isItemOf(lines[next], ordered) && Math.abs(indentOf(lines[next]) - base) <= 1) { i = next; continue; }
        break;
      }
      var indent = indentOf(line);
      var item = line.match(ITEM);
      if (item && indent < base - 1) { break; }                       // élément de la liste parente
      if (item && indent <= base + 1) {
        if (!isItemOf(line, ordered)) { break; }                      // autre type de liste au même niveau
        current = el('li');
        inline(item[1], current);
        listEl.appendChild(current);
        i++;
        continue;
      }
      if (item && current) { i = list(lines, i, current); continue; } // sous-liste
      if (current && !BLOCK_START.test(line)) {                       // suite du texte de l'élément
        current.appendChild(document.createTextNode(' '));
        inline(line.trim(), current);
        i++;
        continue;
      }
      break;
    }
    parent.appendChild(listEl);
    return i;
  }

  function cells(line) {
    return line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map(function (c) { return c.trim(); });
  }

  function isTableStart(lines, i) {
    return /^\s*\|.*\|\s*$/.test(lines[i]) && i + 1 < lines.length
      && /^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/.test(lines[i + 1]);
  }

  function table(lines, i, parent) {
    var wrap = el('div', 'lt-ai-table');
    wrap.tabIndex = 0;
    var tbl = el('table');
    var head = el('tr');
    cells(lines[i]).forEach(function (c) { var th = el('th'); inline(c, th); head.appendChild(th); });
    var thead = el('thead');
    thead.appendChild(head);
    tbl.appendChild(thead);
    var tbody = el('tbody');
    i += 2;
    while (i < lines.length && /^\s*\|/.test(lines[i])) {
      var row = el('tr');
      cells(lines[i]).forEach(function (c) { var td = el('td'); inline(c, td); row.appendChild(td); });
      tbody.appendChild(row);
      i++;
    }
    tbl.appendChild(tbody);
    wrap.appendChild(tbl);
    parent.appendChild(wrap);
    return i;
  }

  function markdown(source) {
    var frag = document.createDocumentFragment();
    var lines = String(source || '').replace(/\r\n?/g, '\n').split('\n');
    var i = 0;
    while (i < lines.length) {
      var line = lines[i];
      if (!line.trim()) { i++; continue; }
      var heading = line.match(/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/);
      if (heading) {
        var h = el(heading[1].length <= 3 ? 'h3' : 'h4');
        inline(heading[2], h);
        frag.appendChild(h);
        i++;
        continue;
      }
      if (/^\s{0,3}([-*_])(\s*\1){2,}\s*$/.test(line)) { frag.appendChild(el('hr')); i++; continue; }
      if (isTableStart(lines, i)) { i = table(lines, i, frag); continue; }
      if (/^\s*>/.test(line)) {
        var quoted = [];
        while (i < lines.length && /^\s*>/.test(lines[i])) { quoted.push(lines[i].replace(/^\s*>\s?/, '')); i++; }
        var quote = el('blockquote');
        quote.appendChild(markdown(quoted.join('\n')));
        frag.appendChild(quote);
        continue;
      }
      if (ITEM.test(line)) { i = list(lines, i, frag); continue; }
      var p = el('p');
      var first = true;
      while (i < lines.length && lines[i].trim() && (first || !BLOCK_START.test(lines[i])) && !(!first && isTableStart(lines, i))) {
        if (!first) { p.appendChild(el('br')); }
        inline(lines[i].trim(), p);
        first = false;
        i++;
      }
      frag.appendChild(p);
    }
    return frag;
  }

  /** Apparition progressive des blocs de la réponse (désactivée si l'utilisateur réduit les animations) */
  function reveal(container) {
    if (reduceMotion) { return; }
    var blocks = container.children;
    for (var i = 0; i < blocks.length; i++) {
      blocks[i].classList.add('lt-ai-in');
      blocks[i].style.animationDelay = Math.min(i * 70, 1200) + 'ms';
    }
  }

  // ------------------------------------------------------------------
  // Messages
  // ------------------------------------------------------------------

  function clearLog() {
    Array.prototype.slice.call(els.log.children).forEach(function (child) {
      if (child !== els.welcome) { els.log.removeChild(child); }
    });
  }

  function removeSuggestions() {
    Array.prototype.slice.call(els.log.querySelectorAll('.lt-ai-suggestions')).forEach(function (box) {
      box.parentNode.removeChild(box);
    });
  }

  function appendUser(text) {
    var row = el('div', 'lt-ai-msg is-user');
    var bubble = el('div', 'lt-ai-bubble', text);
    bubble.dir = 'auto';
    row.appendChild(bubble);
    row.appendChild(el('span', 'lt-ai-unsent', t.etsi_ai_unsent));
    els.log.appendChild(row);
    return row;
  }

  function copyText(text, button) {
    var glyph = button.querySelector('i');
    function done() {
      button.classList.add('is-done');
      button.setAttribute('aria-label', t.etsi_ai_copied);
      button.title = t.etsi_ai_copied;
      if (glyph) { glyph.className = 'icofont-check'; }
      setTimeout(function () {
        button.classList.remove('is-done');
        button.setAttribute('aria-label', t.etsi_ai_copy);
        button.title = t.etsi_ai_copy;
        if (glyph) { glyph.className = 'icofont-copy'; }
      }, 1600);
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done, function () {});
      return;
    }
    var area = el('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    try { if (document.execCommand('copy')) { done(); } } catch (e) { /* copie impossible : rien à faire */ }
    document.body.removeChild(area);
  }

  function suggestionBox(items) {
    var box = el('div', 'lt-ai-suggestions');
    box.appendChild(el('p', 'lt-ai-suggestions-title', t.etsi_ai_suggestions));
    var chips = el('div', 'lt-ai-chips');
    items.forEach(function (text) {
      var chip = el('button', 'lt-ai-chip', text);
      chip.type = 'button';
      chip.dir = 'auto';
      chip.addEventListener('click', function () { send(text); });
      chips.appendChild(chip);
    });
    box.appendChild(chips);
    return box;
  }

  function appendAssistant(message, animate, last) {
    var row = el('div', 'lt-ai-msg is-assistant');
    row.appendChild(avatar());
    var body = el('div', 'lt-ai-body');
    if (message.urgence) {
      var urgent = el('div', 'lt-ai-urgent');
      urgent.setAttribute('role', 'alert');
      urgent.appendChild(icon('icofont-ambulance-cross'));
      urgent.appendChild(el('strong', null, t.etsi_ai_urgent));
      body.appendChild(urgent);
    }
    var answer = el('div', 'lt-ai-answer');
    answer.dir = 'auto';
    answer.appendChild(markdown(message.text));
    body.appendChild(answer);
    var actions = el('div', 'lt-ai-actions');
    var copy = el('button', 'lt-ai-action');
    copy.type = 'button';
    copy.title = t.etsi_ai_copy;
    copy.setAttribute('aria-label', t.etsi_ai_copy);
    copy.appendChild(icon('icofont-copy'));
    copy.addEventListener('click', function () { copyText(message.text, copy); });
    actions.appendChild(copy);
    body.appendChild(actions);
    if (last && message.suggestions && message.suggestions.length) { body.appendChild(suggestionBox(message.suggestions)); }
    row.appendChild(body);
    els.log.appendChild(row);
    if (animate) {
      reveal(answer);
      els.log.scrollTop = Math.max(0, row.offsetTop - 16);   // début de la réponse en haut de la zone
    }
    return row;
  }

  function showThinking() {
    var row = el('div', 'lt-ai-msg is-assistant is-thinking');
    row.appendChild(avatar());
    var body = el('div', 'lt-ai-body');
    var typing = el('div', 'lt-ai-typing');
    var dots = el('span', 'lt-ai-dots');
    dots.setAttribute('aria-hidden', 'true');
    dots.appendChild(el('i'));
    dots.appendChild(el('i'));
    dots.appendChild(el('i'));
    var label = el('span', 'lt-ai-typing-text', t.etsi_ai_thinking);
    label.setAttribute('role', 'status');
    typing.appendChild(dots);
    typing.appendChild(label);
    body.appendChild(typing);
    row.appendChild(body);
    els.log.appendChild(row);
    scrollToEnd();
    var timers = [
      setTimeout(function () { label.textContent = t.etsi_ai_thinking_long; }, 9000),
      setTimeout(function () { label.textContent = t.etsi_ai_thinking_longer; }, 30000)
    ];
    return function () {
      timers.forEach(clearTimeout);
      if (row.parentNode) { row.parentNode.removeChild(row); }
    };
  }

  /** Erreur expliquée ; bouton « Réessayer » pour une erreur temporaire (compte à rebours si un délai est connu) */
  function showError(result, retry) {
    var row = el('div', 'lt-ai-msg is-error');
    row.setAttribute('role', 'alert');
    var badge = el('span', 'lt-ai-avatar');
    badge.setAttribute('aria-hidden', 'true');
    badge.appendChild(icon('icofont-warning-alt'));
    row.appendChild(badge);
    var body = el('div', 'lt-ai-body');
    body.appendChild(el('p', null, result.error || t.etsi_ai_err_unavailable));
    var reload = result.code === 'login' || result.code === 'csrf';
    if ((result.retryable && retry) || reload) {
      var button = el('button', 'btn btn-sm btn-outline-secondary lt-ai-retry', t.etsi_ai_retry);
      button.type = 'button';
      button.addEventListener('click', function () {
        if (reload) { window.location.reload(); return; }
        if (row.parentNode) { row.parentNode.removeChild(row); }
        retry();
      });
      var wait = result.retry_after > 0 && result.retry_after <= 300 ? result.retry_after : 0;
      if (wait) {
        button.disabled = true;
        var tick = function () {
          if (wait <= 0) { button.disabled = false; button.textContent = t.etsi_ai_retry; return; }
          button.textContent = t.etsi_ai_retry_in.replace('%s', String(wait));
          wait--;
          setTimeout(tick, 1000);
        };
        tick();
      }
      body.appendChild(button);
    }
    row.appendChild(body);
    els.log.appendChild(row);
    scrollToEnd();
  }

  // ------------------------------------------------------------------
  // Affichage général
  // ------------------------------------------------------------------

  function canSend() {
    return state.configured && state.consent;
  }

  function updateComposer() {
    els.form.hidden = !canSend();
    els.consent.hidden = state.consent || !state.configured;
    if (els.withdraw) { els.withdraw.hidden = !state.consent; }
    updateCount();
  }

  function updateCount() {
    var length = els.text.value.length;
    els.send.disabled = state.busy || !els.text.value.trim();
    if (length > max * 0.8) {
      els.count.hidden = false;
      els.count.textContent = t.etsi_ai_count.replace('%d', String(length)).replace('%d', String(max));
      els.count.classList.toggle('is-over', length >= max);
    } else {
      els.count.hidden = true;
    }
  }

  function autoGrow() {
    els.text.style.height = 'auto';
    els.text.style.height = Math.min(els.text.scrollHeight, 200) + 'px';
  }

  function setBusy(busy) {
    state.busy = busy;
    root.classList.toggle('is-busy', busy);
    els.newBtn.disabled = busy;
    els.del.disabled = busy;
    Array.prototype.slice.call(els.list.querySelectorAll('button')).forEach(function (b) { b.disabled = busy; });
    updateCount();
  }

  /**
   * Adresse de la page et formulaires de changement de langue (haut de page, écran de bienvenue, menu de
   * l'en-tête) : la conversation ouverte est gardée
   */
  function updateUrl() {
    var query = state.current ? 'id=' + state.current : '';
    if (window.history && window.history.replaceState) {
      window.history.replaceState(null, '', 'index.php?page=etsi' + (query ? '&' + query : ''));
    }
    Array.prototype.slice.call(document.querySelectorAll('form[action$="page=set_lang"] input[name="back_query"]')).forEach(function (back) {
      back.value = query;
    });
  }

  /** La conversation est cachée tant que l'écran de choix de la langue est affiché */
  function isGated() {
    return root.classList.contains('is-gated');
  }

  function renderList() {
    els.list.textContent = '';
    state.conversations.forEach(function (c) {
      var item = el('li');
      var button = el('button', 'lt-ai-item' + (c.id === state.current ? ' is-active' : ''));
      button.type = 'button';
      button.setAttribute('data-id', String(c.id));
      button.disabled = state.busy;
      if (c.id === state.current) { button.setAttribute('aria-current', 'true'); }
      if (c.urgence) { button.appendChild(icon('icofont-ambulance-cross lt-ai-item-urgent')); }
      var title = el('span', 'lt-ai-item-title', c.titre || t.etsi_ai_new);
      title.dir = 'auto';
      button.appendChild(title);
      button.appendChild(el('span', 'lt-ai-item-date', formatDate(c.updated_at)));
      item.appendChild(button);
      els.list.appendChild(item);
    });
    els.listEmpty.hidden = state.conversations.length > 0;
  }

  function showConversation(conversation) {
    clearLog();
    state.current = conversation ? conversation.id : 0;
    els.title.textContent = conversation && conversation.titre ? conversation.titre : t.etsi_ai_name;
    els.title.dir = 'auto';
    els.del.hidden = !conversation;
    var messages = conversation ? conversation.messages || [] : [];
    els.welcome.hidden = messages.length > 0;
    messages.forEach(function (m, index) {
      if (m.role === 'user') { appendUser(m.text); } else { appendAssistant(m, false, index === messages.length - 1); }
    });
    renderList();
    updateUrl();
    if (messages.length) { scrollToEnd(); } else { els.log.scrollTop = 0; }
    if (canSend() && !touch && !isGated()) { els.text.focus({ preventScroll: true }); }
  }

  // ------------------------------------------------------------------
  // Actions
  // ------------------------------------------------------------------

  function deliver(text, userRow) {
    setBusy(true);
    var stop = showThinking();
    request('send', { id: state.current, message: text }, 150000).then(function (result) {
      stop();
      setBusy(false);
      if (result.ok) {
        userRow.classList.remove('is-unsent');
        state.current = result.conversation.id;
        state.conversations = result.conversations || state.conversations;
        els.title.textContent = result.conversation.titre || t.etsi_ai_name;
        els.del.hidden = false;
        appendAssistant(result.messages[1], true, true);
        renderList();
        updateUrl();
        return;
      }
      if (result.code === 'consent') { state.consent = false; updateComposer(); }
      if (result.code === 'not_found') { state.current = 0; }
      if (result.code === 'empty' || result.code === 'too_long' || result.code === 'blocked') {
        // Message à reformuler : il revient dans la zone de saisie
        if (userRow.parentNode) { userRow.parentNode.removeChild(userRow); }
        if (!els.text.value) { els.text.value = text; autoGrow(); updateCount(); }
        if (!els.log.querySelector('.lt-ai-msg')) { els.welcome.hidden = false; }
      } else {
        userRow.classList.add('is-unsent');
      }
      showError(result, function () { userRow.classList.remove('is-unsent'); deliver(text, userRow); });
    });
  }

  function send(text) {
    text = String(text || '').trim();
    if (!text || state.busy) { return; }
    if (!canSend()) {
      if (!els.consent.hidden) { els.consent.scrollIntoView({ block: 'nearest' }); els.consentCheck.focus(); }
      return;
    }
    els.welcome.hidden = true;
    removeSuggestions();
    var row = appendUser(text);
    scrollToEnd();
    deliver(text, row);
  }

  function submit() {
    var value = els.text.value;
    if (!value.trim() || state.busy) { return; }
    els.text.value = '';
    autoGrow();
    updateCount();
    send(value);
  }

  function openConversation(id) {
    setBusy(true);
    request('open', { id: id }).then(function (result) {
      setBusy(false);
      if (result.ok) { showConversation(result.conversation); } else { showError(result); }
    });
  }

  function openSide() {
    root.classList.add('is-side-open');
    els.backdrop.hidden = false;
    els.openSide.setAttribute('aria-expanded', 'true');
    els.closeSide.focus();
  }

  /** Ferme le tiroir : le focus qui y était revient sur le bouton qui l'ouvre (ou sur « target ») */
  function closeSide(target) {
    if (!root.classList.contains('is-side-open')) { return; }
    var hadFocus = els.side.contains(document.activeElement);
    root.classList.remove('is-side-open');
    els.backdrop.hidden = true;
    els.openSide.setAttribute('aria-expanded', 'false');
    if (hadFocus) { (target || els.openSide).focus(); }
  }

  // ------------------------------------------------------------------
  // Évènements
  // ------------------------------------------------------------------

  els.text.addEventListener('input', function () { autoGrow(); updateCount(); });
  els.text.addEventListener('keydown', function (e) {
    // Entrée envoie, Maj + Entrée va à la ligne (sur écran tactile, le bouton envoie)
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && !touch) {
      e.preventDefault();
      submit();
    }
  });
  els.form.addEventListener('submit', function (e) { e.preventDefault(); submit(); });

  root.addEventListener('click', function (e) {
    var example = e.target.closest('[data-ai-example]');
    if (example) { send(example.textContent); }
  });

  els.list.addEventListener('click', function (e) {
    var button = e.target.closest('[data-id]');
    if (!button || state.busy) { return; }
    closeSide();
    var id = parseInt(button.getAttribute('data-id'), 10);
    if (id !== state.current) { openConversation(id); }
  });

  els.newBtn.addEventListener('click', function () {
    if (state.busy) { return; }
    closeSide(canSend() ? els.text : null);
    showConversation(null);
  });

  els.del.addEventListener('click', function () {
    if (!state.current || state.busy || !window.confirm(t.etsi_ai_delete_confirm)) { return; }
    setBusy(true);
    request('delete', { id: state.current }).then(function (result) {
      setBusy(false);
      if (result.ok) {
        state.conversations = result.conversations || [];
        showConversation(null);
      } else {
        showError(result);
      }
    });
  });

  els.consentCheck.addEventListener('change', function () { els.consentBtn.disabled = !els.consentCheck.checked; });
  els.consent.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!els.consentCheck.checked) { return; }
    els.consentBtn.disabled = true;
    request('consent').then(function (result) {
      if (result.ok) {
        state.consent = true;
        updateComposer();
        els.text.focus();
      } else {
        els.consentBtn.disabled = false;
        showError(result);
      }
    });
  });

  if (els.withdraw) {
    els.withdraw.addEventListener('click', function () {
      if (!window.confirm(t.etsi_ai_withdraw_confirm)) { return; }
      request('withdraw').then(function (result) {
        if (!result.ok) { showError(result); return; }
        state.consent = false;
        els.consentCheck.checked = false;
        els.consentBtn.disabled = true;
        updateComposer();
        closeSide();
      });
    });
  }

  els.openSide.addEventListener('click', openSide);
  els.closeSide.addEventListener('click', function () { closeSide(); });
  els.backdrop.addEventListener('click', function () { closeSide(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeSide(); }
  });

  // ------------------------------------------------------------------
  // Conversation affichée après le choix de la langue : défilement remis à la fin (impossible tant qu'elle était cachée)
  root.addEventListener('lt-ai:open', function () {
    if (els.log.querySelector('.lt-ai-msg:not(.lt-ai-greeting)')) { scrollToEnd(); }
  });

  // Démarrage : historique et conversation demandée (?id=)
  // ------------------------------------------------------------------

  updateComposer();
  request('state', { id: parseInt(root.getAttribute('data-open'), 10) || 0 }).then(function (result) {
    if (!result.ok) { showError(result); return; }
    state.configured = !!result.configured;
    state.consent = !!result.consent;
    state.conversations = result.conversations || [];
    updateComposer();
    showConversation(result.conversation);
  });
})();
