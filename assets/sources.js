/**
 * Quellenabfrage im Browser.
 *
 * Der Sinn: Die Limits von MusicBrainz und iTunes gelten pro IP. Fragt
 * jeder Besucher selbst, nutzt er sein eigenes Kontingent für seine
 * eigenen Titel — statt dass alle sich das des Servers teilen. Ein
 * Vielnutzer sperrt damit nur sich selbst aus, nie den ganzen Dienst.
 *
 * Ob das geht, entscheidet sich erst zur Laufzeit:
 *   - MusicBrainz braucht CORS-Freigabe. Kommt keine, greift der Proxy.
 *   - iTunes schickt keine CORS-Header, unterstützt aber JSONP.
 *
 * Beides wird beim ersten Titel ausprobiert, nicht vorausgesetzt.
 */
window.Sources = (function () {
  'use strict';

  /*
   * MusicBrainz laesst je IP im Schnitt EINE Anfrage pro Sekunde durch
   * und lehnt bei Ueberschreitung nicht die ueberzaehligen ab, sondern
   * alle - bis die Rate wieder faellt. 1100 ms lagen damit auf der
   * Kante: jede Ungenauigkeit im Takt, jede parallel offene Seite kippt
   * darueber. 1500 ms kosten bei hundert Titeln keine zwei Minuten mehr
   * und liegen sichtbar unter der Grenze.
   */
  var MB_INTERVAL = 1500;
  var IT_INTERVAL = 3100;   // Apple: rund 20 pro Minute

  var mode = { mb: 'unknown', it: 'unknown' };   // unknown | direct | proxy | off
  var last = { mb: 0, it: 0 };
  var fails = { mb: 0, it: 0 };
  var pausedUntil = { mb: 0, it: 0 };

  // Warum auf den Proxy gewechselt wurde: 'nodirect' (CORS/JSONP geht
  // nicht) oder 'throttled' (geht, wird aber abgewiesen). Die App sagt
  // dem Nutzer Verschiedenes, je nachdem.
  var proxyGrund = { mb: null, it: null };

  // Nach so vielen Drosselungen in Folge lohnt der Direktweg nicht mehr.
  // Der Proxy schickt den konfigurierten MB_USER_AGENT mit; ein Browser
  // kann das nicht und faellt bei MusicBrainz unter die "anonymen"
  // Aufrufer, die sich ein gemeinsames Kontingent teilen.
  var THROTTLE_BIS_PROXY = 4;

  /* ---------------- Textabgleich -------------------------------------
   *
   * Steht seit v0.4 in assets/text.js, damit es genau ein Gegenstueck
   * zu lib/text.php gibt und lib/selftest_text.php beide Fassungen
   * gegeneinander pruefen kann. Vorher lagen die Funktionen hier und
   * liefen unbemerkt auseinander.
   * ------------------------------------------------------------------ */

  var T = (typeof MkText !== 'undefined') ? MkText
        : (typeof require === 'function' ? require('./text.js') : null);

  function cleanTitle(t)    { return T.cleanTitle(t); }
  function primaryArtist(a) { return T.primaryArtist(a); }
  function similarity(a, b) { return T.similarity(a, b); }
  function yearFrom(s)      { return T.yearFrom(s); }

  /* ---------------- Warteschlange und Rückzug ----------------------- */

  function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function gate(which, interval) {
    var now = Date.now();
    if (pausedUntil[which] > now) {
      var rest = Math.ceil((pausedUntil[which] - now) / 1000);
      return Promise.reject(err('paused', which, rest));
    }
    var due = last[which] + interval - now;
    last[which] = Math.max(now, last[which] + interval);
    return due > 0 ? wait(due) : Promise.resolve();
  }

  function err(kind, which, seconds) {
    var e = new Error(kind);
    e.kind = kind;
    e.source = which;
    e.seconds = seconds || 0;
    return e;
  }

  /**
   * Nach mehreren Fehlschlaegen in Folge pausieren statt weiterhaemmern.
   *
   * Drosselung wird milder behandelt als Sperre oder Netzfehler. Ein 503
   * von MusicBrainz heisst woertlich "gerade beschaeftigt, versuch es
   * spaeter" und ist nach Sekunden vorbei; eine Sperre ist es nicht. Die
   * alte, fuer beide gleiche Staffel machte aus einer Lastspitze bei
   * MusicBrainz eine Stunde Zwangspause.
   */
  function noteFail(which, kind) {
    fails[which]++;
    var n = fails[which];
    var secs;

    if (kind === 'throttled') {
      secs = n >= 10 ? 300
           : n >= 7  ? 120
           : n >= 4  ? 30 : 0;
    } else {
      secs = n >= 12 ? 3600
           : n >= 8  ? 900
           : n >= 5  ? 300
           : n >= 3  ? 60 : 0;
    }

    if (secs) { pausedUntil[which] = Date.now() + secs * 1000; }
    return secs;
  }

  function noteOk(which) { fails[which] = 0; pausedUntil[which] = 0; }

  /* ---------------- MusicBrainz (CORS) ------------------------------ */

  function lucene(s) {
    return String(s).replace(/["\\]/g, ' ').replace(/[+\-!(){}\[\]^~*?:/]/g, ' ')
                    .replace(/\s+/g, ' ').trim();
  }

  function mbDirect(artist, title) {
    var q = 'recording:"' + lucene(title) + '" AND artist:"' + lucene(artist) + '"';
    var url = 'https://musicbrainz.org/ws/2/recording?query=' + encodeURIComponent(q)
            + '&fmt=json&limit=10';

    return fetch(url, { headers: { Accept: 'application/json' } }).then(function (r) {
      if (r.status === 503 || r.status === 429) { throw err('throttled', 'mb'); }
      if (r.status === 403) { throw err('blocked', 'mb'); }
      if (!r.ok) { throw err('network', 'mb'); }
      return r.json();
    }).then(function (d) { return mbPick(d, artist, title); });
  }

  function mbPick(d, artist, title) {
    if (!d || !d.recordings || !d.recordings.length) { return null; }
    var best = null;
    d.recordings.forEach(function (rec) {
      var recArtist = (rec['artist-credit'] || []).map(function (c) { return c.name || ''; }).join(' ');
      var st = similarity(cleanTitle(rec.title || ''), cleanTitle(title));
      var sa = similarity(recArtist, primaryArtist(artist));
      if (st < 0.75 || sa < 0.6) { return; }

      var years = [];
      var y = yearFrom(rec['first-release-date']);
      if (y) { years.push(y); }
      (rec.releases || []).forEach(function (rel) {
        var a = yearFrom(rel.date); if (a) { years.push(a); }
        var b = rel['release-group'] && yearFrom(rel['release-group']['first-release-date']);
        if (b) { years.push(b); }
      });
      if (!years.length) { return; }

      // ISRC und Laufzeit kosten keine zusätzliche Anfrage: MusicBrainz
      // legt sie, sofern vorhanden, der Suchantwort bei. Genau daher
      // stammt der ISRC im QR-Code — Spotify liefert hier keinen, weil
      // das Projekt die Embed-Seiten liest und nicht die Web-API.
      var isrc = null;
      if (Array.isArray(rec.isrcs) && rec.isrcs.length) {
        isrc = String(rec.isrcs[0]).toUpperCase();
      }

      var cand = {
        year: Math.min.apply(null, years),
        match: (st + sa) / 2,
        title: rec.title || '',
        isrc: isrc,
        durMs: typeof rec.length === 'number' && rec.length > 0 ? rec.length : null
      };
      if (!best || cand.match > best.match || (cand.match === best.match && cand.year < best.year)) {
        best = cand;
      }
    });
    return best;
  }

  /* ---------------- iTunes (JSONP, weil kein CORS) ------------------ */

  var jsonpSeq = 0;

  function jsonp(url, timeoutMs) {
    return new Promise(function (resolve, reject) {
      var name = '__itcb' + (++jsonpSeq) + '_' + Date.now();
      var script = document.createElement('script');
      var done = false;

      var timer = setTimeout(function () {
        if (done) { return; }
        cleanup();
        reject(err('network', 'it'));
      }, timeoutMs || 12000);

      function cleanup() {
        done = true;
        clearTimeout(timer);
        try { delete window[name]; } catch (e) { window[name] = undefined; }
        if (script.parentNode) { script.parentNode.removeChild(script); }
      }

      window[name] = function (data) { cleanup(); resolve(data); };

      script.onerror = function () {
        if (done) { return; }
        cleanup();
        // Ein 403 kommt bei JSONP als Ladefehler an — nicht als leere Liste.
        reject(err('blocked', 'it'));
      };

      script.src = url + '&callback=' + name;
      document.head.appendChild(script);
    });
  }

  function itDirect(artist, title) {
    var url = 'https://itunes.apple.com/search?term='
            + encodeURIComponent(primaryArtist(artist) + ' ' + cleanTitle(title))
            + '&entity=song&limit=15&country=DE';
    return jsonp(url).then(function (d) { return itPick(d, artist, title); });
  }

  function itPick(d, artist, title) {
    if (!d || !d.results || !d.results.length) { return null; }
    var best = null;
    d.results.forEach(function (r) {
      var st = similarity(cleanTitle(r.trackName || ''), cleanTitle(title));
      var sa = similarity(r.artistName || '', primaryArtist(artist));
      if (st < 0.75 || sa < 0.6) { return; }
      var y = yearFrom(r.releaseDate);
      if (!y) { return; }

      // trackId und Laufzeit fallen hier ohnehin ab. Die Laufzeit geht in
      // den QR-Code und dient beim Auflösen als Gegenprobe gegen Cover-
      // versionen; die trackId bleibt im Deck als Handhabe für eine
      // spätere Wiedergabe über iTunes. previewUrl wird bewusst NICHT
      // gespeichert — die Adressen sind nicht dauerhaft gültig und
      // müssten zur Spielzeit ohnehin neu geholt werden.
      var cand = {
        year: y,
        match: (st + sa) / 2,
        title: r.trackName || '',
        itId: r.trackId || null,
        durMs: typeof r.trackTimeMillis === 'number' && r.trackTimeMillis > 0
          ? r.trackTimeMillis : null
      };
      if (!best || cand.match > best.match || (cand.match === best.match && cand.year < best.year)) {
        best = cand;
      }
    });
    return best;
  }

  /* ---------------- Öffentliche Schnittstelle ----------------------- */

  /**
   * Fragt eine Quelle. Auflösung:
   *   {ok:true, year:n|null, title:s}   Ergebnis, auch belegtes "nichts"
   *   {ok:false, kind:..., seconds:n}   Fehlschlag, NICHT cachen
   */
  function ask(which, artist, title, zweiterVersuch) {
    if (mode[which] === 'off') {
      return Promise.resolve({ ok: false, kind: 'off' });
    }

    var interval = which === 'mb' ? MB_INTERVAL : IT_INTERVAL;
    var call = which === 'mb' ? mbDirect : itDirect;

    return gate(which, interval)
      .then(function () { return call(artist, title); })
      .then(function (hit) {
        if (mode[which] === 'unknown') { mode[which] = 'direct'; }
        noteOk(which);
        return {
          ok: true,
          year:  hit ? hit.year  : null,
          title: hit ? hit.title : null,
          // Nebenbei angefallen, siehe mbPick/itPick. Nicht jede Quelle
          // liefert jedes Feld; fehlt eines, bleibt es schlicht null.
          isrc:  hit ? (hit.isrc  || null) : null,
          itId:  hit ? (hit.itId  || null) : null,
          durMs: hit ? (hit.durMs || null) : null
        };
      })
      .catch(function (e) {
        // Erster Versuch fehlgeschlagen und Direktweg noch ungeklärt:
        // dann liegt es fast immer an CORS beziehungsweise JSONP.
        if (mode[which] === 'unknown' && (e.kind === 'network' || e.kind === 'blocked')) {
          mode[which] = 'proxy';
          proxyGrund[which] = 'nodirect';
          return { ok: false, kind: 'nodirect', source: which };
        }
        if (e.kind === 'paused') {
          return { ok: false, kind: 'paused', source: which, seconds: e.seconds };
        }

        // Ein 503 heißt woertlich „gerade beschäftigt, versuch es später“.
        // Einmal kurz warten und es nochmal probieren fängt die meisten
        // davon ab — vorher zählte schon der erste als Fehlschlag und
        // trieb den Rückzugsschalter hoch.
        if (e.kind === 'throttled' && !zweiterVersuch) {
          return wait(3000).then(function () {
            return ask(which, artist, title, true);
          });
        }

        var secs = noteFail(which, e.kind);

        // Wenn der Direktweg dauerhaft abgewiesen wird, ist er kein Weg
        // mehr. Der Proxy schickt einen aussagekräftigen User-Agent mit
        // und wird von MusicBrainz besser behandelt; dafür teilen sich
        // dort alle Besucher eine IP.
        if (e.kind === 'throttled' && mode[which] !== 'proxy'
            && fails[which] >= THROTTLE_BIS_PROXY) {
          mode[which] = 'proxy';
          proxyGrund[which] = 'throttled';
          pausedUntil[which] = 0;
          return { ok: false, kind: 'nodirect', source: which };
        }

        return { ok: false, kind: e.kind || 'network', source: which, seconds: secs };
      });
  }

  return {
    ask: ask,
    mode: mode,
    /**
     * Eine Quelle für diesen Lauf abschalten. ask() gibt dann sofort
     * {ok:false, kind:'off'} zurück, ohne eine Anfrage zu stellen.
     * Gedacht für MusicBrainz, wenn es gerade dauernd abweist.
     */
    setzeAn: function (which, an) {
      if (!(which in mode)) { return; }
      if (an) { if (mode[which] === 'off') { mode[which] = 'unknown'; } }
      else    { mode[which] = 'off'; }
    },
    cleanTitle: cleanTitle,
    primaryArtist: primaryArtist,
    needsProxy: function () { return mode.mb === 'proxy' || mode.it === 'proxy'; },
    /** 'nodirect' oder 'throttled' — die App erklärt es unterschiedlich. */
    proxyGrund: function () { return proxyGrund.mb || proxyGrund.it || null; },
    pausedFor: function (which) {
      var rest = pausedUntil[which] - Date.now();
      return rest > 0 ? Math.ceil(rest / 1000) : 0;
    }
  };
}());
