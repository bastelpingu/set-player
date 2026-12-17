/* Set Player 2.3.7 — native audio stays outside the service worker cache. */
(function () {
  'use strict';

  var config = JSON.parse(document.getElementById('playerConfig').textContent);
  var texts = config.t || {};
  var locale = config.locale || 'en-GB';
  /* Interface text from i18n.php; {0}, {1} … are replaced by the arguments. */
  function t(key) {
    var args = Array.prototype.slice.call(arguments, 1);
    return String(texts[key] || key).replace(/\{(\d+)\}/g, function (all, n) {
      return args[n] !== undefined ? args[n] : all;
    });
  }
  var audio = document.getElementById('audio');
  var listEl = document.getElementById('list');
  var countEl = document.getElementById('count');
  var player = document.getElementById('player');
  var playBtn = document.getElementById('play');
  var playIcon = document.getElementById('playIcon');
  var statusEl = document.getElementById('playbackStatus');
  var trackEl = document.getElementById('track');
  var deck = document.getElementById('deck');
  var picture = document.getElementById('picture');
  var rotor = document.getElementById('rotor');
  var deckPlay = document.getElementById('deckPlay');
  var searchBtn = document.getElementById('searchBtn');
  var search = document.getElementById('search');
  var noResults = document.getElementById('noResults');
  var subWrap = document.getElementById('nowSubWrap');
  var npLabel = document.getElementById('npLabel');
  var sets = [];
  var idx = -1;
  var activeRevision = '';
  var pendingSeek = null;
  var buffering = false;
  var bufferingPosition = null;
  var requestVersion = 0;
  var mediaTimer = null;
  var lastMediaPush = 0;
  var lastSave = 0;
  var coverTimer = null;
  var coverRefreshes = 0;
  var initialSelectionDone = false;
  var listVersion = 0;
  // Audio route recovery (phone calls, Bluetooth switching between car and handset).
  var ownPause = false;      // the next 'pause' event was caused by this page
  var interrupted = false;   // paused by the system, e.g. an incoming call
  var freshSource = false;   // decoder/output was just (re)created; no rebuild needed
  var routeSuspect = false;  // audio route may be stale (system pause or device change)
  var pausedAt = 0;          // time of the last pause, for the quick pause+play fix
  var resumeTimer = null;
  var deviceTimer = null;
  var QUICK_TOGGLE_MS = 5000;
  var storageKey = 'dj-player-v1:' + new URL('.', location.href).pathname;
  var memory = readMemory();
  var FALLBACK_ART = new URL('icon-512.png', location.href).href;
  player.inert = true;

  function fmt(seconds) {
    var s = Math.max(0, Math.floor(Number(seconds) || 0));
    if (!isFinite(s)) s = 0;
    var h = Math.floor(s / 3600);
    var m = Math.floor((s % 3600) / 60);
    return (h ? h + ':' + pad(m) : '' + m) + ':' + pad(s % 60);
  }
  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function humanDuration(seconds) {
    var s = Math.round(Number(seconds) || 0);
    if (s <= 0) return '';
    if (s < 60) return s + ' s';
    var minutes = Math.round(s / 60);
    var h = Math.floor(minutes / 60);
    var m = minutes % 60;
    return h ? h + ' h' + (m ? ' ' + m + ' min' : '') : m + ' min';
  }
  /* Formats a Date like the server does: 05.12.2026 (de) or 5 Dec 2026 (en). */
  function localDate(date, timeZone) {
    var options = config.lang === 'de' ? { day: '2-digit', month: '2-digit', year: 'numeric' }
      : { day: 'numeric', month: 'short', year: 'numeric' };
    try {
      if (timeZone) options.timeZone = timeZone;
      return date.toLocaleDateString(locale, options);
    } catch (e) {
      try { return date.toLocaleDateString(locale); } catch (e2) { return date.toISOString().slice(0, 10); }
    }
  }
  /* Set date from the file name (YYYY-MM-DD, no time zone). */
  function setDate(iso) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    return m ? localDate(new Date(Date.UTC(+m[1], +m[2] - 1, +m[3], 12)), 'UTC') : '';
  }
  function setFacts(s) {
    var facts = [];
    if (s.date) facts.push(setDate(s.date));
    var length = humanDuration(s.duration);
    if (length) facts.push(length);
    return facts;
  }
  function hasDuration() { return isFinite(audio.duration) && audio.duration > 0; }
  function currentSet() { return idx >= 0 ? sets[idx] : null; }
  /* Status replaces the set facts in the player's sub line; an empty message shows the facts. */
  function setStatus(message, error) {
    statusEl.textContent = message || '';
    statusEl.classList.toggle('error', !!error);
    subWrap.classList.toggle('has-status', !!message);
    subWrap.classList.toggle('is-error', !!message && !!error);
  }

  /* Storage is optional: private mode, full storage or corrupt data cannot stop playback. */
  function readMemory() {
    var result = { lastId: null, positions: {} };
    try {
      var parsed = JSON.parse(localStorage.getItem(storageKey));
      if (!parsed || typeof parsed.positions !== 'object' || parsed.positions === null) return result;
      if (typeof parsed.lastId === 'string') result.lastId = parsed.lastId;
      Object.keys(parsed.positions).slice(0, 100).forEach(function (id) {
        var p = parsed.positions[id];
        if (/^[a-f0-9]{24}$/.test(id) && p && typeof p.revision === 'string'
            && typeof p.position === 'number' && isFinite(p.position) && p.position >= 0) {
          result.positions[id] = { position: p.position, revision: p.revision,
            updatedAt: Number(p.updatedAt) || 0 };
        }
      });
    } catch (e) { /* Playback also works without persistent browser storage. */ }
    return result;
  }
  function writeMemory() {
    try { localStorage.setItem(storageKey, JSON.stringify(memory)); } catch (e) { /* optional */ }
  }
  function savedPosition(s) {
    var p = memory.positions[s.id];
    return p && p.revision === s.revision ? p.position : 0;
  }
  function saveProgress(force, completed) {
    var s = currentSet();
    if (!s || pendingSeek !== null || !hasDuration()) return;
    if (!force && Date.now() - lastSave < 5000) return;
    lastSave = Date.now();
    var position = Math.max(0, Math.min(audio.duration, audio.currentTime || 0));
    memory.lastId = s.id;
    memory.positions[s.id] = { position: completed || audio.ended ? 0 : position,
      revision: activeRevision, updatedAt: lastSave };
    var ids = Object.keys(memory.positions).sort(function (a, b) {
      return memory.positions[b].updatedAt - memory.positions[a].updatedAt;
    });
    ids.slice(100).forEach(function (id) { delete memory.positions[id]; });
    writeMemory();
  }

  function makeElement(tag, className, text) {
    var element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }
  function safeUrl(value) {
    if (typeof value !== 'string' || !value) return null;
    try {
      var url = new URL(value, location.href);
      return url.origin === location.origin && /^https?:$/.test(url.protocol) ? url.href : null;
    } catch (e) { return null; }
  }
  function paintArt(element, cover) {
    element.classList.toggle('has-cover', !!cover);
    element.style.backgroundImage = cover ? 'url(' + JSON.stringify(cover) + ')' : '';
  }
  function uploadLabel(s) {
    var timestamp = Number(s.uploaded_at);
    if (!isFinite(timestamp) || timestamp <= 0) return t('upload_unknown');
    var label = localDate(new Date(timestamp * 1000), config.timezone);
    return t(s.upload_source === 'first_seen' ? 'online_since' : 'upload_approx', label);
  }
  var shownId = null;
  // A broken image should fall back to the same label as a missing cover.
  var requestedArt = null;
  function setArtwork(cover) {
    picture.hidden = !cover;
    paintArt(picture, cover);
    deck.classList.toggle('with-art', !!cover);
  }
  function loadArtwork(cover) {
    if (cover && requestedArt === cover) return;
    requestedArt = cover;
    setArtwork(cover);
    if (!cover) return;
    var image = new Image();
    image.onerror = function () {
      if (requestedArt === cover) {
        requestedArt = null;
        setArtwork(null);
      }
    };
    image.src = cover;
  }
  // Keep the artist in the list, but give the set title a line of its own.
  function showSetInfo(s) {
    document.getElementById('np').hidden = !s;
    if (!s) return;
    var parts = s.title.split(' – ');
    var artist = parts.length > 1 ? parts.shift() : '';
    document.getElementById('npTitle').textContent = parts.join(' – ');
    var facts = [artist, s.date ? setDate(s.date) : uploadLabel(s), s.duration > 0 ? fmt(s.duration) : ''];
    var sub = document.getElementById('npSub');
    sub.textContent = facts.filter(Boolean).join('  ·  ');
    sub.title = uploadLabel(s);
    if (!currentSet()) npLabel.textContent = t('np_latest');
    if (shownId !== s.id) {
      shownId = s.id;
      // Each new set starts upright. Pause and background refreshes keep the current angle.
      if (rotor.getAnimations) rotor.getAnimations().forEach(function (a) { a.currentTime = 0; });
    }
    picture.setAttribute('aria-label', s.title);
    loadArtwork(s.cover);
  }
  function updateRow(row, s) {
    var sub = row.querySelector('.sub');
    sub.textContent = s.date ? setDate(s.date) : uploadLabel(s);
    sub.title = uploadLabel(s) + (s.size ? '  ·  ' + Math.round(s.size / 1048576) + ' MB' : '');
    row.querySelectorAll('.length').forEach(function (length) {
      length.textContent = s.duration > 0 ? fmt(s.duration) : '';
    });
    paintArt(row.querySelector('.art'), s.cover);
  }
  function filterList() {
    var query = search.value.trim().toLocaleLowerCase(locale);
    var matches = 0;
    listEl.querySelectorAll('.row').forEach(function (row, i) {
      var s = sets[i];
      var text = [s.title, s.date || '', row.querySelector('.sub').textContent].join(' ');
      var match = text.toLocaleLowerCase(locale).includes(query);
      row.parentNode.hidden = !match;
      if (match) matches++;
    });
    noResults.hidden = matches !== 0 || !query;
    countEl.textContent = query ? matches + ' / ' + sets.length : sets.length ? pad(sets.length) : '';
    countEl.title = sets.length === 1 ? t('count_one') : t('count', sets.length);
  }
  function toggleSearch() {
    search.hidden = !search.hidden;
    searchBtn.setAttribute('aria-expanded', String(!search.hidden));
    searchBtn.title = t(search.hidden ? 'open_search' : 'close_search');
    searchBtn.setAttribute('aria-label', searchBtn.title);
    if (search.hidden) {
      search.value = '';
      filterList();
      searchBtn.focus();
    } else search.focus();
  }
  searchBtn.addEventListener('click', toggleSearch);
  search.addEventListener('input', filterList);
  search.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { e.preventDefault(); toggleSearch(); }
  });
  function renderList() {
    listEl.replaceChildren();
    searchBtn.hidden = !sets.length;
    if (!sets.length) {
      if (!search.hidden) toggleSearch();
      countEl.textContent = '';
      noResults.hidden = true;
      listEl.appendChild(makeElement('li', 'empty', t('empty')));
      return;
    }
    sets.forEach(function (s, i) {
      var li = makeElement('li');
      var btn = makeElement('button', 'row');
      btn.type = 'button';
      btn.dataset.id = s.id;
      btn.title = s.title;
      btn.appendChild(makeElement('span', 'num', pad(i + 1)));
      var art = makeElement('span', 'art');
      art.setAttribute('aria-hidden', 'true');
      btn.appendChild(art);
      var meta = makeElement('span', 'meta');
      meta.appendChild(makeElement('span', 'title', s.title));
      var sub = makeElement('span', 'sub');
      meta.appendChild(sub);
      meta.appendChild(makeElement('span', 'length'));
      btn.appendChild(meta);
      btn.appendChild(makeElement('span', 'length'));
      updateRow(btn, s);
      var eq = makeElement('span', 'mini-eq');
      eq.setAttribute('aria-hidden', 'true');
      for (var n = 0; n < 3; n++) eq.appendChild(makeElement('span'));
      btn.appendChild(eq);
      btn.addEventListener('click', function () {
        var selected = sets.findIndex(function (entry) { return entry.id === s.id; });
        if (selected === idx) togglePlay();
        else selectSet(selected, true, savedPosition(sets[selected]));
      });
      li.appendChild(btn);
      listEl.appendChild(li);
    });
    filterList();
    markActive();
  }
  function markActive() {
    var s = currentSet();
    listEl.querySelectorAll('.row').forEach(function (row) {
      var active = !!s && row.dataset.id === s.id;
      row.setAttribute('aria-current', active ? 'true' : 'false');
      row.classList.toggle('is-playing', active && !audio.paused && !audio.ended && !buffering);
    });
  }
  function listError(message) {
    listEl.replaceChildren();
    var li = makeElement('li', 'empty');
    li.appendChild(makeElement('p', '', message));
    var retry = makeElement('button', 'retry-btn', t('retry'));
    retry.type = 'button';
    retry.addEventListener('click', function () { loadList(false); });
    li.appendChild(retry);
    listEl.appendChild(li);
    countEl.textContent = '';
  }
  function loadList(background) {
    var version = ++listVersion;
    var controller = typeof AbortController === 'function' ? new AbortController() : null;
    var timeout = controller ? setTimeout(function () { controller.abort(); }, 15000) : null;
    fetch('?list=1', { cache: 'no-store', signal: controller ? controller.signal : undefined })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
      })
      .then(function (data) {
        if (version !== listVersion) return;
        if (!Array.isArray(data)) throw new Error('Invalid set list');
        var active = currentSet();
        var activeId = active ? active.id : null;
        var previousIds = sets.map(function (s) { return s.id; }).join(',');
        var nextSets = data.filter(function (s) {
          return s && /^[a-f0-9]{24}$/.test(s.id) && typeof s.title === 'string' && safeUrl(s.url);
        }).map(function (s) {
          return Object.assign({}, s, { url: safeUrl(s.url), cover: safeUrl(s.cover) });
        });
        // Keep a removed current set until it finishes; never switch the playing source on refresh.
        if (active && !nextSets.some(function (s) { return s.id === activeId; })) nextSets.push(active);
        sets = nextSets;
        idx = activeId ? sets.findIndex(function (s) { return s.id === activeId; }) : -1;
        if (previousIds !== sets.map(function (s) { return s.id; }).join(',') || !background) {
          renderList();
        } else {
          listEl.querySelectorAll('.row').forEach(function (row, i) {
            updateRow(row, sets[i]);
          });
          filterList();
        }
        if (currentSet()) updateSelectedDisplay();
        if (!initialSelectionDone) {
          initialSelectionDone = true;
          if (!selectFromLink() && memory.lastId) {
            var saved = sets.findIndex(function (s) { return s.id === memory.lastId; });
            if (saved >= 0) selectSet(saved, false, savedPosition(sets[saved]));
          }
        }
        if (!currentSet()) showSetInfo(sets[0]);
        clearTimeout(coverTimer);
        if (data.some(function (s) { return s.cover_pending; }) && coverRefreshes < 40) {
          coverTimer = setTimeout(function () {
            coverRefreshes++;
            loadList(true);
          }, 1800);
        }
      })
      .catch(function () {
        if (version !== listVersion) return;
        if (!background) listError(navigator.onLine === false
          ? t('offline') : t('load_failed'));
      })
      .finally(function () { if (timeout) clearTimeout(timeout); });
  }

  function updateSelectedDisplay() {
    var s = currentSet();
    if (!s) return;
    player.classList.add('on');
    document.body.classList.add('has-player');
    player.inert = false;
    document.getElementById('nowTitle').textContent = s.title;
    showSetInfo(s);
    var facts = setFacts(s);
    document.getElementById('nowSub').textContent = facts.length ? facts.join('  ·  ') : uploadLabel(s);
    paintArt(document.getElementById('nowArt'), s.cover);
    document.title = s.title + ' — ' + config.dj + ' sets';
    setMediaMetadata(s);
  }
  function updateUi(audible) {
    var running = !audio.paused && !audio.ended;
    playIcon.innerHTML = running ? '<path d="M6 5h4v14H6zm8 0h4v14h-4z"/>' : '<path d="M8 5v14l11-7z"/>';
    playBtn.setAttribute('aria-label', running ? t('pause') : t('play'));
    deckPlay.setAttribute('aria-label', playBtn.getAttribute('aria-label'));
    deckPlay.querySelector('svg').innerHTML = playIcon.innerHTML;
    player.classList.toggle('playing', !!audible);
    document.body.classList.toggle('spinning', !!audible);
    if (currentSet()) {
      npLabel.textContent = audible ? t('np_playing') : buffering ? t('np_loading')
        : (audio.currentTime > 0 || pendingSeek > 0) ? t('np_paused') : t('np_ready');
    }
    markActive();
    try {
      if ('mediaSession' in navigator) navigator.mediaSession.playbackState = running ? 'playing' : 'paused';
    } catch (e) { /* Optional platform controls must not stop the player. */ }
  }
  function updateTimeline() {
    // Audio metadata may temporarily disappear while the output is reopened.
    var set = currentSet();
    var duration = hasDuration() ? audio.duration : (set && set.duration > 0 ? set.duration : 0);
    var position = pendingSeek !== null ? pendingSeek : audio.currentTime || 0;
    var pct = duration ? Math.max(0, Math.min(100, position / duration * 100)) : 0;
    // Follow playback from the outer edge towards the centre.
    deck.style.setProperty('--arm-angle', (19 + pct * 0.093).toFixed(2) + 'deg');
    trackEl.style.setProperty('--progress', pct + '%');
    document.getElementById('cur').textContent = fmt(position);
    document.getElementById('dur').textContent = fmt(duration);
    trackEl.setAttribute('aria-valuenow', Math.round(pct));
    trackEl.setAttribute('aria-valuetext', t('position', fmt(position), fmt(duration)));
  }
  function internalPause() {
    // A pause by the listener cancels every pending automatic restart.
    clearTimeout(resumeTimer);
    clearTimeout(deviceTimer);
    interrupted = false;
    if (!audio.paused) ownPause = true;
    audio.pause();
  }
  /* Reopens the same file at the same position. A new decoder also gets a new audio
     output, so Android routes it to the device that is connected right now. */
  function rebuildOutput(autoplay) {
    if (!currentSet()) return;
    var position = pendingSeek !== null ? pendingSeek : audio.currentTime || 0;
    interrupted = false;
    routeSuspect = false;
    // One rebuild covers every pending trigger: no second reload a moment later.
    clearTimeout(resumeTimer);
    clearTimeout(deviceTimer);
    pendingSeek = position;
    freshSource = true;
    audio.load();
    // load() never fires 'pause' and drops a still queued one: no flag may stay set.
    ownPause = false;
    updateTimeline();
    if (autoplay) requestPlay();
  }
  function selectSet(i, autoplay, position) {
    if (i < 0 || i >= sets.length) return;
    saveProgress(true);
    ++requestVersion;
    internalPause();
    interrupted = false;
    freshSource = true;
    idx = i;
    activeRevision = sets[i].revision;
    pendingSeek = Math.max(0, Number(position) || 0);
    buffering = !!autoplay;
    audio.src = sets[i].url;
    // Setting src discards the queued 'pause' event of internalPause(); clear its flag.
    ownPause = false;
    lastMediaPush = 0;
    try { if (navigator.mediaSession && navigator.mediaSession.setPositionState) navigator.mediaSession.setPositionState(); } catch (e) { /* optional */ }
    document.getElementById('shareFallback').hidden = true;
    updateSelectedDisplay();
    updateTimeline();
    updateUi(false);
    setStatus(autoplay ? t('loading') : pendingSeek >= 1 ? t('resume_at', fmt(pendingSeek)) : '');
    if (autoplay) requestPlay();
  }
  function requestPlay() {
    if (idx < 0) { if (sets.length) selectSet(0, true, savedPosition(sets[0])); return; }
    if (audio.error) {
      pendingSeek = hasDuration() ? audio.currentTime : savedPosition(currentSet());
      freshSource = true;
      audio.load();
      ownPause = false;
    } else if (!freshSource && audio.readyState > 0 && !audio.ended
        && (routeSuspect || interrupted || Date.now() - pausedAt < QUICK_TOGGLE_MS)) {
      // Fresh output only when the route may be stale, or on a quick pause + play
      // (manual fix for silence). A normal pause keeps the buffer.
      rebuildOutput(false);
    }
    interrupted = false;
    var version = ++requestVersion;
    function failed(error) {
      if (version !== requestVersion || (error && error.name === 'AbortError')) return;
      buffering = false;
      updateUi(false);
      setStatus(error && error.name === 'NotAllowedError'
        ? t('tap_play') : t('play_failed'), true);
    }
    try {
      var promise = audio.play();
      if (promise && typeof promise.catch === 'function') promise.catch(failed);
    } catch (error) { failed(error); }
  }
  function togglePlay() {
    if (idx < 0 || audio.paused || audio.ended || audio.error) requestPlay();
    else { ++requestVersion; internalPause(); }
  }
  function next() { if (sets.length) selectSet((idx + 1) % sets.length, true, 0); }
  function prev() {
    if (!sets.length) return;
    if (audio.currentTime > 3) { seekTo(0); return; }
    selectSet(idx < 0 ? 0 : (idx - 1 + sets.length) % sets.length, true, 0);
  }
  function seekTo(position, fast) {
    if (!hasDuration() || !isFinite(position)) return;
    var target = Math.max(0, Math.min(audio.duration, position));
    try {
      if (fast && typeof audio.fastSeek === 'function') audio.fastSeek(target);
      else audio.currentTime = target;
      updateTimeline();
      updatePositionState(true);
    } catch (e) { /* Metadata may have changed while the user was dragging. */ }
  }
  function applyPendingSeek() {
    if (pendingSeek === null || !hasDuration()) return;
    // A finished/deleted/replaced recording must not reopen at its very end.
    var target = pendingSeek >= audio.duration ? 0 : pendingSeek;
    try { audio.currentTime = target; pendingSeek = null; } catch (e) { return; }
    updateTimeline();
    saveProgress(true);
  }

  playBtn.addEventListener('click', togglePlay);
  deckPlay.addEventListener('click', togglePlay);
  document.getElementById('next').addEventListener('click', next);
  document.getElementById('prev').addEventListener('click', prev);
  document.getElementById('back').addEventListener('click', function () { seekTo(audio.currentTime - 15); });
  document.getElementById('fwd').addEventListener('click', function () { seekTo(audio.currentTime + 30); });
  audio.addEventListener('play', function () {
    bufferingPosition = null;
    buffering = true;
    updateUi(false);
    setStatus(t('loading'));
    // The system resumed by itself after an interruption (e.g. after a call ended).
    if (interrupted) {
      var token = requestVersion;
      clearTimeout(resumeTimer);
      resumeTimer = setTimeout(function () {
        if (interrupted && token === requestVersion && !audio.paused) rebuildOutput(true);
      }, 0);
    }
  });
  function showPlaying() {
    buffering = false;
    freshSource = false;
    updateUi(true);
    setStatus('');
    startMediaTimer();
    updatePositionState(true);
  }
  audio.addEventListener('playing', showPlaying);
  audio.addEventListener('seeking', function () { bufferingPosition = null; });
  audio.addEventListener('pause', function () {
    var external = !ownPause && !audio.ended && !audio.error;
    ownPause = false;
    pausedAt = Date.now();
    buffering = false;
    updateTimeline();
    updateUi(false);
    if (external) {
      interrupted = true;
      routeSuspect = true;
      setStatus(t('interrupted', fmt(audio.currentTime)));
    } else if (!audio.error) setStatus('');
    stopMediaTimer();
    saveProgress(true);
    updatePositionState(true);
  });

  audio.addEventListener('ended', function () { saveProgress(true, true); next(); });
  ['waiting', 'stalled'].forEach(function (event) {
    audio.addEventListener(event, function () {
      if (audio.paused || audio.ended || (event === 'stalled' && audio.readyState >= 3)) return;
      bufferingPosition = null;
      buffering = true;
      updateUi(false);
      setStatus(t('buffering'));
    });
  });
  audio.addEventListener('error', function () {
    if (!audio.error) return;
    ++requestVersion;
    buffering = false;
    updateUi(false);
    stopMediaTimer();
    var code = audio.error ? audio.error.code : 0;
    var messages = { 2: t('err_network'), 3: t('err_decode'), 4: t('err_source') };
    setStatus(messages[code] || t('play_failed'), true);
  });
  ['loadedmetadata', 'durationchange'].forEach(function (event) {
    audio.addEventListener(event, function () { applyPendingSeek(); updateTimeline(); updatePositionState(true); });
  });
  audio.addEventListener('timeupdate', function () {
    // WebKit can resume after a seek without another 'playing' event.
    // Require two updates with advancing time so a seek alone never starts the disc.
    if (buffering && !audio.paused && !audio.ended && !audio.seeking && !audio.error
        && pendingSeek === null && audio.readyState >= 2) {
      if (bufferingPosition !== null && audio.currentTime > bufferingPosition) showPlaying();
      bufferingPosition = audio.currentTime;
    }
    updateTimeline();
    updatePositionState(false);
    saveProgress(false);
  });
  audio.addEventListener('seeked', function () { updateTimeline(); updatePositionState(true); saveProgress(true); });
  audio.addEventListener('ratechange', function () { updatePositionState(true); });
  window.addEventListener('pagehide', function () { saveProgress(true); });
  document.addEventListener('visibilitychange', function () { if (document.hidden) saveProgress(true); });

  /* Pointer cancellation and keyboard controls keep the slider usable on touch screens. */
  var dragPointer = null;
  function seekFromPointer(e) {
    var rect = trackEl.getBoundingClientRect();
    if (rect.width > 0 && hasDuration()) seekTo((e.clientX - rect.left) / rect.width * audio.duration);
  }
  trackEl.addEventListener('pointerdown', function (e) {
    if (!hasDuration() || (e.button !== undefined && e.button !== 0)) return;
    dragPointer = e.pointerId;
    trackEl.classList.add('dragging');
    trackEl.setPointerCapture(e.pointerId);
    seekFromPointer(e);
    e.preventDefault();
  });
  trackEl.addEventListener('pointermove', function (e) { if (e.pointerId === dragPointer) seekFromPointer(e); });
  ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (name) {
    trackEl.addEventListener(name, function (e) {
      if (e.pointerId === dragPointer) { dragPointer = null; trackEl.classList.remove('dragging'); saveProgress(true); }
    });
  });
  trackEl.addEventListener('keydown', function (e) {
    if (!hasDuration()) return;
    var targets = { ArrowRight: audio.currentTime + 15, ArrowLeft: audio.currentTime - 15,
      ArrowUp: audio.currentTime + 15, ArrowDown: audio.currentTime - 15, Home: 0, End: audio.duration };
    if (Object.prototype.hasOwnProperty.call(targets, e.key)) {
      e.preventDefault();
      seekTo(targets[e.key]);
    }
  });

  /* Explicit set links always win over the listener's remembered last set. No autoplay on reload. */
  function selectFromLink() {
    var legacy = new URLSearchParams(location.hash.slice(1));
    var params = legacy.has('set') ? legacy : new URLSearchParams(location.search);
    if (!params.has('set')) return false;
    var i = sets.findIndex(function (s) { return s.id === params.get('set'); });
    if (i < 0) {
      document.getElementById('nowTitle').textContent = t('notfound_title');
      setStatus(t('notfound'), true);
      // Keep the message visible even before a set is selected.
      player.classList.add('on');
      document.body.classList.add('has-player');
      player.inert = false;
      return true;
    }
    var time = params.has('t') ? Number(params.get('t')) : 0;
    selectSet(i, false, isFinite(time) && time >= 0 ? time : 0);
    return true;
  }
  window.addEventListener('hashchange', function () { if (initialSelectionDone) selectFromLink(); });
  window.addEventListener('popstate', function () { if (initialSelectionDone) selectFromLink(); });
  function linkToSet(s) {
    var url = new URL(location.href);
    url.search = '';
    url.hash = '';
    url.searchParams.set('set', s.id);
    url.searchParams.set('pv', config.version + (s.share_token ? '-' + s.share_token : ''));
    return url.href;
  }
  document.getElementById('share').addEventListener('click', function () {
    var s = currentSet();
    if (!s) return;
    var url = linkToSet(s);
    function manualCopy() {
      document.getElementById('shareFallback').hidden = false;
      var input = document.getElementById('shareLink');
      input.value = url;
      input.focus();
      input.select();
      setStatus(t('copy_manual'));
    }
    function copy() {
      if (!navigator.clipboard || !navigator.clipboard.writeText) { manualCopy(); return; }
      try {
        navigator.clipboard.writeText(url).then(function () {
          setStatus(t('copied'));
          setTimeout(function () { if (statusEl.textContent === t('copied')) setStatus(''); }, 3000);
        }).catch(manualCopy);
      } catch (e) { manualCopy(); }
    }
    if (typeof navigator.share === 'function') {
      try {
        navigator.share({ title: s.title, url: url }).catch(function (error) {
          if (!error || error.name !== 'AbortError') copy();
        });
      } catch (e) { copy(); }
    } else copy();
  });

  if (typeof ResizeObserver === 'function') {
    new ResizeObserver(function () {
      if (player.classList.contains('on')) {
        document.documentElement.style.setProperty('--player-height', Math.ceil(player.getBoundingClientRect().height) + 'px');
      }
    }).observe(player);
  }

  function setMediaMetadata(s) {
    try {
      if (!('mediaSession' in navigator) || typeof MediaMetadata !== 'function') return;
      navigator.mediaSession.metadata = new MediaMetadata({ title: s.title, artist: config.site || '',
        album: setDate(s.date) || humanDuration(s.duration), artwork: [{ src: s.cover || FALLBACK_ART }] });
    } catch (e) { /* A platform artwork problem must not interrupt audio. */ }
  }
  function updatePositionState(force) {
    if (!hasDuration() || pendingSeek !== null) return;
    if (!force && Date.now() - lastMediaPush < 900) return;
    lastMediaPush = Date.now();
    try {
      if (!navigator.mediaSession || typeof navigator.mediaSession.setPositionState !== 'function') return;
      navigator.mediaSession.setPositionState({ duration: audio.duration, playbackRate: audio.playbackRate || 1,
        position: Math.max(0, Math.min(audio.duration, audio.currentTime || 0)) });
    } catch (e) { /* Optional / partially supported API. */ }
  }
  function startMediaTimer() {
    if (mediaTimer) return;
    mediaTimer = setInterval(function () { if (!audio.paused && !audio.ended) updatePositionState(true); }, 2000);
  }
  function stopMediaTimer() { if (mediaTimer) clearInterval(mediaTimer); mediaTimer = null; }
  var mediaActions = { play: requestPlay, pause: function () { ++requestVersion; internalPause(); },
    previoustrack: prev, nexttrack: next,
    seekbackward: function (d) { seekTo(audio.currentTime - (d.seekOffset || 15)); },
    seekforward: function (d) { seekTo(audio.currentTime + (d.seekOffset || 15)); },
    seekto: function (d) { seekTo(d.seekTime, d.fastSeek); } };
  Object.keys(mediaActions).forEach(function (action) {
    try {
      if (navigator.mediaSession && typeof navigator.mediaSession.setActionHandler === 'function') {
        navigator.mediaSession.setActionHandler(action, mediaActions[action]);
      }
    } catch (e) { /* Every optional action is isolated from startup and the others. */ }
  });

  /* Bluetooth connects/disconnects or switches profile (music <-> call): move the running
     set to the current output. Debounced, because a call switch fires several events. */
  try {
    if (navigator.mediaDevices && typeof navigator.mediaDevices.addEventListener === 'function') {
      navigator.mediaDevices.addEventListener('devicechange', function () {
        // Remember the change at once, so a pause during the delay cannot lose it.
        // The next Play then always starts with a fresh output.
        routeSuspect = true;
        clearTimeout(deviceTimer);
        // Only the automatic rebuild of a RUNNING set is delayed (a call switch fires
        // several events). Deliberately no autoplay while paused: the same event fires
        // when the car or headphones disconnect.
        deviceTimer = setTimeout(function () {
          if (currentSet() && !audio.paused && !audio.ended && pendingSeek === null) {
            setStatus(t('output_changed'));
            rebuildOutput(true);
          }
        }, 1500);
      });
    }
  } catch (e) { /* optional */ }

  // Installing/updating the app never reloads a running set.
  if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('sw.js', { updateViaCache: 'none' }).catch(function () { /* optional */ });
  }
  // The server already applied ?lang= (and stored it); keep the address clean for sharing.
  try {
    var here = new URL(location.href);
    if (here.searchParams.has('lang')) {
      here.searchParams.delete('lang');
      history.replaceState(history.state, '', here.pathname + here.search + here.hash);
    }
  } catch (e) { /* optional */ }
  loadList(false);
})();
