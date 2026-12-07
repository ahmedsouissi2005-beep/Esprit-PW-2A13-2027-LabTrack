/**
 * LabTrack - assistant What-If : dictée vocale (What-If/pages/front/etsi_assistant.php)
 *  - Un clic sur le micro démarre l'enregistrement (le navigateur demande l'accès au microphone), un second clic
 *    l'arrête. Pendant l'écoute : durée, niveau sonore, repère quand l'utilisateur ne parle plus, bouton Annuler
 *    (ou touche Échap). Arrêt automatique à la durée maximale (60 s).
 *  - L'audio (MediaRecorder) est converti ici en WAV mono 16 kHz, puis envoyé à l'API du site
 *    (index.php?page=etsi_api, action « transcribe », jeton CSRF) : le serveur le fait transcrire par Gemini dans
 *    la langue réellement parlée (arabe, français, anglais, mélange), sans traduction, puis l'oublie.
 *    La clé API n'est jamais dans la page.
 *  - Le texte reconnu est ajouté dans la zone de saisie : l'utilisateur le relit, le corrige, puis l'envoie
 *    lui-même. Il n'est jamais envoyé automatiquement.
 *  - Toute erreur (micro refusé ou absent, enregistrement vide, réseau, format, reconnaissance) est expliquée ;
 *    l'écriture au clavier reste toujours possible.
 */
(function () {
  'use strict';

  var root = document.getElementById('lt-ai');
  if (!root || !window.fetch) { return; }
  function find(selector) { return root.querySelector(selector); }

  var mic = find('[data-ai-mic]');
  var field = find('[data-ai-text]');
  if (!mic || !field) { return; }

  var els = {
    bar: find('[data-ai-voice]'), label: find('[data-ai-voice-label]'), wave: find('[data-ai-voice-wave]'),
    time: find('[data-ai-voice-time]'), cancel: find('[data-ai-voice-cancel]'), msg: find('[data-ai-voice-msg]')
  };
  var bars = Array.prototype.slice.call(els.wave.querySelectorAll('i'));
  var t = {};
  try { t = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) { t = {}; }
  var api = root.getAttribute('data-api');
  var csrf = root.getAttribute('data-csrf');
  var maxSeconds = parseInt(root.getAttribute('data-voice-max'), 10) || 60;
  var maxChars = parseInt(root.getAttribute('data-max'), 10) || 2000;

  var RATE = 16000;            // Hz : la parole n'a pas besoin de plus, et le fichier reste petit
  var SPEECH_LEVEL = 0.035;    // niveau (RMS) au-dessus duquel on considère que l'utilisateur parle
  var SILENCE_LEVEL = 0.015;
  var SILENCE_MS = 1800;       // silence après avoir parlé : l'interface propose de terminer
  var MIN_SECONDS = 0.5;
  var EMPTY_PEAK = 0.01;       // enregistrement dont aucun échantillon ne dépasse ce niveau : rien n'a été dit
  var METER_MS = 80;           // mesure du niveau sonore : minuterie (requestAnimationFrame s'arrête quand l'onglet est caché)

  var AudioCtx = window.AudioContext || window.webkitAudioContext;
  var supported = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder && AudioCtx
    && window.isSecureContext !== false);

  // État : idle, starting, recording, processing
  var s = { phase: 'idle', stream: null, recorder: null, chunks: [], ctx: null, analyser: null, meter: 0, timer: 0,
            started: 0, spoke: false, quietSince: 0, cancelled: false, maxReached: false, abort: null, msgTimer: 0 };

  mic.hidden = false;   // le micro reste visible : un navigateur sans enregistrement reçoit un message clair

  // ------------------------------------------------------------------
  // Affichage
  // ------------------------------------------------------------------

  function setMic(recording) {
    mic.classList.toggle('is-recording', recording);
    mic.setAttribute('aria-pressed', recording ? 'true' : 'false');
    var text = recording ? t.etsi_ai_mic_stop : t.etsi_ai_mic_start;
    mic.setAttribute('aria-label', text);
    mic.title = text;
  }

  function setPhase(phase) {
    s.phase = phase;
    root.classList.toggle('is-recording', phase === 'recording');
    root.classList.toggle('is-transcribing', phase === 'processing');
    setMic(phase === 'recording');
    mic.disabled = phase === 'processing' || phase === 'starting';
    els.bar.hidden = phase !== 'recording' && phase !== 'processing';
    els.bar.classList.toggle('is-processing', phase === 'processing');
    els.bar.classList.remove('is-silent');
    if (phase === 'recording') { els.label.textContent = t.etsi_ai_listening; }
    if (phase === 'processing') { els.label.textContent = t.etsi_ai_transcribing; }
    if (phase === 'idle') { bars.forEach(function (b) { b.style.transform = ''; }); }
  }

  /** Message sous la conversation : kind = ok, warn ou error ; les messages de réussite disparaissent seuls */
  function message(text, kind) {
    clearTimeout(s.msgTimer);
    els.msg.textContent = text || '';
    els.msg.className = 'lt-ai-voice-msg is-' + (kind || 'ok');
    els.msg.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    els.msg.hidden = !text;
    if (text && kind === 'ok') { s.msgTimer = setTimeout(function () { els.msg.hidden = true; }, 7000); }
  }

  function clock(seconds) {
    var whole = Math.floor(seconds);
    return Math.floor(whole / 60) + ':' + ('0' + (whole % 60)).slice(-2);
  }

  // ------------------------------------------------------------------
  // Enregistrement
  // ------------------------------------------------------------------

  function micError(err) {
    var name = err && err.name;
    if (name === 'NotAllowedError' || name === 'SecurityError' || name === 'PermissionDeniedError') { return t.etsi_ai_err_mic_denied; }
    if (name === 'NotFoundError' || name === 'OverconstrainedError' || name === 'DevicesNotFoundError') { return t.etsi_ai_err_mic_unavailable; }
    if (name === 'NotReadableError' || name === 'TrackStartError' || name === 'AbortError') { return t.etsi_ai_err_mic_busy; }
    return t.etsi_ai_err_mic_unsupported;
  }

  /** Format d'enregistrement accepté par le navigateur (Chrome, Firefox : Opus ; Safari : AAC) */
  function recorderOptions() {
    var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];
    for (var i = 0; i < types.length; i++) {
      if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) { return { mimeType: types[i] }; }
    }
    return {};
  }

  function start() {
    message('');
    if (!supported) { message(t.etsi_ai_err_mic_unsupported, 'error'); return; }
    setPhase('starting');
    navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 } })
      .then(function (stream) {
        if (s.phase !== 'starting') { stream.getTracks().forEach(function (tr) { tr.stop(); }); return; }
        s.stream = stream;
        s.chunks = [];
        s.cancelled = false;
        s.maxReached = false;
        s.spoke = false;
        s.quietSince = 0;
        try {
          s.recorder = new MediaRecorder(stream, recorderOptions());
        } catch (e) {
          cleanup();
          setPhase('idle');
          message(t.etsi_ai_err_audio_format, 'error');
          return;
        }
        s.recorder.addEventListener('dataavailable', function (e) { if (e.data && e.data.size) { s.chunks.push(e.data); } });
        s.recorder.addEventListener('stop', finish);
        s.recorder.start(250);
        s.started = Date.now();
        meter(stream);
        setPhase('recording');
        els.time.textContent = '0:00';
        s.timer = setInterval(tick, 250);
      })
      .catch(function (err) {
        setPhase('idle');
        message(micError(err), 'error');
      });
  }

  /**
   * Niveau sonore, pour l'affichage seulement : barres de l'onde et repère de silence. Mesuré par une minuterie,
   * qui continue (plus lentement) quand l'onglet est caché ; la vérification « rien n'a été dit » se fait sur
   * l'enregistrement lui-même (toWav).
   */
  function meter(stream) {
    try {
      s.ctx = new AudioCtx();
      if (s.ctx.state === 'suspended' && s.ctx.resume) { s.ctx.resume().catch(function () { /* onde immobile, sans gravité */ }); }
      var source = s.ctx.createMediaStreamSource(stream);
      s.analyser = s.ctx.createAnalyser();
      s.analyser.fftSize = 1024;
      source.connect(s.analyser);
    } catch (e) {
      s.analyser = null;   // pas d'onde : l'enregistrement fonctionne quand même
      return;
    }
    var data = new Uint8Array(s.analyser.fftSize);
    var step = function () {
      if (s.phase !== 'recording' || !s.analyser) { return; }
      s.analyser.getByteTimeDomainData(data);
      var sum = 0;
      for (var i = 0; i < data.length; i++) { var v = (data[i] - 128) / 128; sum += v * v; }
      var rms = Math.sqrt(sum / data.length);
      var now = Date.now();
      if (rms > SPEECH_LEVEL) { s.spoke = true; s.quietSince = 0; } else if (rms < SILENCE_LEVEL && !s.quietSince) { s.quietSince = now; }
      var silent = s.spoke && s.quietSince && now - s.quietSince > SILENCE_MS;
      if (silent !== els.bar.classList.contains('is-silent')) {
        els.bar.classList.toggle('is-silent', silent);
        els.label.textContent = silent ? t.etsi_ai_silence : t.etsi_ai_listening;
      }
      var level = Math.min(1, rms * 9);
      bars.forEach(function (bar, index) {
        var shape = 0.45 + 0.55 * Math.abs(Math.sin(now / 160 + index * 1.3));
        bar.style.transform = 'scaleY(' + Math.max(0.15, level * shape).toFixed(3) + ')';
      });
    };
    s.meter = setInterval(step, METER_MS);
  }

  function tick() {
    var elapsed = (Date.now() - s.started) / 1000;
    els.time.textContent = clock(elapsed);
    if (elapsed >= maxSeconds) {
      s.maxReached = true;
      stop();
    }
  }

  function stop() {
    if (s.phase !== 'recording' || !s.recorder) { return; }
    clearInterval(s.timer);
    s.duration = (Date.now() - s.started) / 1000;
    setPhase('processing');
    try { s.recorder.stop(); } catch (e) { finish(); }
  }

  /** Annule l'écoute ou la conversion en cours : rien n'est envoyé, ou la réponse est ignorée */
  function cancel() {
    s.cancelled = true;
    if (s.abort) { s.abort.abort(); s.abort = null; }
    if (s.recorder && s.recorder.state !== 'inactive') {
      try { s.recorder.stop(); } catch (e) { /* déjà arrêté */ }
    }
    cleanup();
    setPhase('idle');
    message('');
    mic.focus();
  }

  /** Libère le micro (le voyant du navigateur s'éteint) et l'analyse du son */
  function cleanup() {
    clearInterval(s.timer);
    clearInterval(s.meter);
    if (s.stream) { s.stream.getTracks().forEach(function (tr) { tr.stop(); }); s.stream = null; }
    if (s.ctx) { closeContext(s.ctx); s.ctx = null; }
    s.analyser = null;
  }

  /**
   * Ferme un contexte audio sans laisser d'erreur dans la console. Selon le navigateur, close() renvoie une promesse
   * (rejetée si le contexte est déjà fermé), lève une exception, ou n'existe pas (très anciens Safari).
   */
  function closeContext(ctx) {
    if (!ctx || typeof ctx.close !== 'function' || ctx.state === 'closed') { return; }
    try {
      var closing = ctx.close();
      if (closing && typeof closing.catch === 'function') { closing.catch(function () { /* déjà fermé */ }); }
    } catch (e) { /* déjà fermé */ }
  }

  /** Fin de l'enregistrement : vérifications locales, conversion en WAV, transcription */
  function finish() {
    var recorder = s.recorder;
    s.recorder = null;
    cleanup();
    if (s.cancelled) { return; }
    var chunks = s.chunks;
    s.chunks = [];
    if (!chunks.length || (s.duration || 0) < MIN_SECONDS) {
      setPhase('idle');
      message(t.etsi_ai_err_audio_empty, 'error');
      return;
    }
    var blob = new Blob(chunks, { type: (recorder && recorder.mimeType) || chunks[0].type || 'audio/webm' });
    var maxReached = s.maxReached;
    toWav(blob).then(function (audio) {
      if (s.cancelled) { return null; }
      if (audio.peak < EMPTY_PEAK) { return { ok: false, error: t.etsi_ai_err_audio_empty }; }   // silence : rien n'est envoyé
      return transcribe(audio.wav);
    }, function () {
      return s.cancelled ? null : { ok: false, error: t.etsi_ai_err_audio_format };
    }).then(function (result) {
      if (!result || s.cancelled) { return; }
      setPhase('idle');
      if (!result.ok) {
        message(result.error || t.etsi_ai_err_transcribe, 'error');
        return;
      }
      insert(result.text);
      if (result.langue === 'other') {
        message(t.etsi_ai_voice_lang_unknown, 'warn');
      } else if (maxReached) {
        message(String(t.etsi_ai_voice_max_reached).replace('%d', String(maxSeconds)), 'warn');
      } else {
        message(t.etsi_ai_transcribed, 'ok');
      }
    });
  }

  // ------------------------------------------------------------------
  // Conversion : audio du navigateur -> WAV PCM 16 bits, mono, 16 kHz
  // ------------------------------------------------------------------

  function readBlob(blob) {
    if (blob.arrayBuffer) { return blob.arrayBuffer(); }
    return new Promise(function (resolve, reject) {
      var reader = new FileReader();
      reader.onload = function () { resolve(reader.result); };
      reader.onerror = reject;
      reader.readAsArrayBuffer(blob);
    });
  }

  /**
   * Décode l'enregistrement. Les navigateurs récents signalent la fin deux fois (rappel et promesse), les anciens Safari
   * seulement par le rappel : seule la première compte, et le contexte audio n'est fermé qu'une fois.
   */
  function decode(buffer) {
    var ctx = new AudioCtx();
    return new Promise(function (resolve, reject) {
      var settled = false;
      var end = function (callback, value) {
        if (settled) { return; }
        settled = true;
        closeContext(ctx);
        callback(value);
      };
      var done = function (audio) { end(resolve, audio); };
      var fail = function (err) { end(reject, err); };
      var promise = ctx.decodeAudioData(buffer, done, fail);   // forme à rappels : anciens Safari
      if (promise && promise.then) { promise.then(done, fail); }
    });
  }

  /** Mélange les canaux puis réduit à 16 kHz (moyenne de chaque tranche : filtre passe-bas simple) */
  function resample(audio) {
    var channels = [];
    for (var c = 0; c < audio.numberOfChannels; c++) { channels.push(audio.getChannelData(c)); }
    var ratio = audio.sampleRate / RATE;
    var length = Math.max(1, Math.floor(audio.length / ratio));
    var out = new Float32Array(length);
    for (var i = 0; i < length; i++) {
      var from = Math.floor(i * ratio);
      var to = Math.max(from + 1, Math.min(audio.length, Math.floor((i + 1) * ratio)));
      var sum = 0;
      for (var j = from; j < to; j++) {
        for (var k = 0; k < channels.length; k++) { sum += channels[k][j]; }
      }
      out[i] = sum / ((to - from) * channels.length);
    }
    return out;
  }

  function encodeWav(samples) {
    var buffer = new ArrayBuffer(44 + samples.length * 2);
    var view = new DataView(buffer);
    var text = function (offset, value) { for (var i = 0; i < value.length; i++) { view.setUint8(offset + i, value.charCodeAt(i)); } };
    text(0, 'RIFF');
    view.setUint32(4, 36 + samples.length * 2, true);
    text(8, 'WAVE');
    text(12, 'fmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true);             // PCM
    view.setUint16(22, 1, true);             // mono
    view.setUint32(24, RATE, true);
    view.setUint32(28, RATE * 2, true);      // octets par seconde
    view.setUint16(32, 2, true);
    view.setUint16(34, 16, true);
    text(36, 'data');
    view.setUint32(40, samples.length * 2, true);
    for (var i = 0, offset = 44; i < samples.length; i++, offset += 2) {
      var v = Math.max(-1, Math.min(1, samples[i]));
      view.setInt16(offset, v < 0 ? v * 0x8000 : v * 0x7FFF, true);
    }
    return new Uint8Array(buffer);
  }

  /** @return Promise<{wav: Uint8Array, peak: number}> peak : plus fort échantillon (0 à 1), pour repérer un silence */
  function toWav(blob) {
    return readBlob(blob).then(decode).then(function (audio) {
      var samples = resample(audio);
      var peak = 0;
      for (var i = 0; i < samples.length; i++) {
        var level = Math.abs(samples[i]);
        if (level > peak) { peak = level; }
      }
      return { wav: encodeWav(samples), peak: peak };
    });
  }

  function base64(bytes) {
    var out = '';
    for (var i = 0; i < bytes.length; i += 0x8000) {
      out += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
    }
    return window.btoa(out);
  }

  // ------------------------------------------------------------------
  // Transcription par le serveur
  // ------------------------------------------------------------------

  function transcribe(wav) {
    var controller = window.AbortController ? new AbortController() : null;
    s.abort = controller;
    var timer = controller ? setTimeout(function () { controller.abort(); }, 60000) : null;
    return fetch(api, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ action: 'transcribe', audio: base64(wav) }),
      signal: controller ? controller.signal : undefined
    }).then(function (response) {
      return response.json().catch(function () { return { ok: false, error: t.etsi_ai_err_transcribe }; });
    }).catch(function () {
      return { ok: false, error: navigator.onLine === false ? t.etsi_ai_err_offline : t.etsi_ai_err_transcribe };
    }).then(function (result) {
      if (timer) { clearTimeout(timer); }
      s.abort = null;
      return result || { ok: false, error: t.etsi_ai_err_transcribe };
    });
  }

  /** Ajoute le texte reconnu à l'endroit du curseur, sans dépasser la longueur maximale ; jamais d'envoi */
  function insert(text) {
    text = String(text || '').trim();
    if (!text) { return; }
    var value = field.value;
    var startPos = typeof field.selectionStart === 'number' ? field.selectionStart : value.length;
    var endPos = typeof field.selectionEnd === 'number' ? field.selectionEnd : value.length;
    var before = value.slice(0, startPos);
    var after = value.slice(endPos);
    if (before && !/\s$/.test(before)) { before += ' '; }
    if (after && !/^\s/.test(after)) { text += ' '; }
    var room = Math.max(0, maxChars - before.length - after.length);
    text = text.slice(0, room);
    field.value = before + text + after;
    var caret = (before + text).length;
    field.focus({ preventScroll: true });
    try { field.setSelectionRange(caret, caret); } catch (e) { /* champ sans sélection */ }
    field.dispatchEvent(new Event('input', { bubbles: true }));   // hauteur, compteur et bouton Envoyer
  }

  // ------------------------------------------------------------------
  // Évènements
  // ------------------------------------------------------------------

  mic.addEventListener('click', function () {
    if (s.phase === 'idle') { start(); } else if (s.phase === 'recording') { stop(); }
  });
  els.cancel.addEventListener('click', cancel);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && (s.phase === 'recording' || s.phase === 'processing')) { cancel(); }
  });
  field.addEventListener('input', function (e) {
    if (e.isTrusted && !els.msg.hidden && !els.msg.classList.contains('is-error')) { els.msg.hidden = true; }
  });
  // Page quittée pendant l'écoute : le micro est libéré
  window.addEventListener('pagehide', function () { if (s.phase !== 'idle') { cancel(); } });
})();
