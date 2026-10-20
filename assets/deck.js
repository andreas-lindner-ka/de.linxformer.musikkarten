(function () {
  'use strict';

  var $  = function (id) { return document.getElementById(id); };
  var BASE = document.body.dataset.base;
  var KEY  = 'hitster.deck.v1';

  /* Auf Apple-Geraeten heisst die Taste Cmd, sonst Strg. Im Markup
   * steht Strg, damit ohne JavaScript wenigstens etwas dasteht. */
  (function () {
    var ua = navigator.userAgent || '';
    var p  = (navigator.userAgentData && navigator.userAgentData.platform)
             || navigator.platform || '';
    if (!/Mac|iPhone|iPad|iPod/i.test(p + ' ' + ua)) { return; }
    var nodes = document.querySelectorAll('[data-mod]');
    for (var i = 0; i < nodes.length; i++) { nodes[i].textContent = 'Cmd'; }
  }());

  /* ==================================================================
   * Deck. Lebt im Browser, nicht auf dem Server.
   * ================================================================ */

  var deck = migrate(load()) || { name: '', tol: 2, v: 4, cards: [], deckId: null, lastModified: null };

  function load() {
    try { return JSON.parse(localStorage.getItem(KEY) || 'null'); }
    catch (e) { return null; }
  }

  /**
   * Bringt ältere Decks auf das aktuelle Schema.
   *
   * Ab Deckversion 2 trägt jede Karte zusätzlich isrc, durMs und itId.
   * Alle drei sind zunächst leer und füllen sich beim nächsten Abgleich
   * von selbst — ein bestehendes Deck muss also nicht neu aufgebaut
   * werden, es lohnt aber ein erneuter Lauf über „Prüfen“, bevor der
   * nächste Stapel gedruckt wird.
   *
   * Ab Deckversion 3 kommen clipMs und clipQuelle dazu: die Länge der
   * Spotify-Vorschau und die Angabe, woher sie stammt. Sie füllen sich
   * beim Anhören und lassen sich nicht abfragen — nur der Player kennt
   * sie. clipQuelle steht schon jetzt da, obwohl es bislang nur einen
   * Wert annimmt; ein späterer Reihenmesser über das ganze Deck soll
   * sich davon unterscheiden lassen, ohne dass Decks nachwandern müssen.
   *
   * Ab Deckversion 4 merkt sich jede Karte in autoStatus, was der
   * Abgleich zuletzt gefunden hatte. Ohne das ist eine Von-Hand-
   * Korrektur eine Einbahnstraße: sie setzt den Status auf 'ok' und
   * überschreibt damit die Begründung, warum die Karte überhaupt
   * aufgefallen war. Mit autoStatus lässt sie sich zurücknehmen.
   *
   * Vorwärts wird bewusst nicht migriert: ein Deck aus einer neueren
   * Version bleibt unangetastet, damit diese ältere App es nicht
   * stillschweigend beschädigt.
   *
   * lastModified (Zeitpunkt des letzten save()) ist wie deckId ein
   * reines Deck-Feld, kein Karten-Feld — betrifft daher auch Decks mit
   * d.v > 4 und braucht keinen eigenen Schema-Bump.
   */
  function migrate(d) {
    if (!d || !Array.isArray(d.cards)) { return d; }

    // Eigenständig von der Kartenschema-Version: eine Deck-Kennung ist
    // kein Kartenfeld und betrifft auch Decks mit d.v > 4 nicht anders.
    if (d.deckId === undefined) { d.deckId = null; }
    if (d.lastModified === undefined) { d.lastModified = null; }

    if ((d.v || 1) > 4) { return d; }

    // Rückwirkend nicht rekonstruierbar, welche Karten beim letzten
    // Druck tatsächlich dabei waren — nur eine Annahme, keine Messung:
    // trägt das Deck schon eine Kennung, hat es mindestens einmal
    // gedruckt, also gelten alle zu diesem Zeitpunkt vorhandenen Karten
    // als „schon gedruckt“. Bekannte Einschränkung: Karten, die seit dem
    // letzten echten Druck, aber vor diesem Update hinzugekommen sind,
    // gelten dadurch fälschlich als gedruckt und tauchen bei „Nur neue
    // Karten drucken“ nicht auf — betrifft nur den einmaligen Umstieg,
    // nicht künftige Ergänzungen.
    var schonGedruckt = !!d.deckId;

    d.cards.forEach(function (c) {
      if (c.isrc      === undefined) { c.isrc      = null; }
      if (c.durMs     === undefined) { c.durMs     = null; }
      if (c.itId      === undefined) { c.itId      = null; }
      if (c.clipMs    === undefined) { c.clipMs    = null; }
      if (c.clipQuelle === undefined) { c.clipQuelle = null; }
      if (c.printed   === undefined) { c.printed   = schonGedruckt; }
      // Ohne diese Zeile warf der CSV-Export bei Decks aus v0.1.
      if (!c.sources || typeof c.sources !== 'object') { c.sources = {}; }

      // Karten aus Schema 3 oder früher: von Hand gesetzte tragen 'ok'
      // ohne Vorgeschichte. Das lässt sich nicht rekonstruieren, also
      // bleibt autoStatus dort leer und „wieder automatisch“ stellt die
      // Karte auf 'pending' — ein Lauf über „Prüfen“ klärt sie neu.
      if (c.autoStatus === undefined) { c.autoStatus = null; }
    });
    d.v = 4;
    return d;
  }

  function save() {
    deck.lastModified = new Date().toISOString();
    try { localStorage.setItem(KEY, JSON.stringify(deck)); }
    catch (e) {
      msg('buildMsg', 'Der Browserspeicher ist voll oder gesperrt. Sichere das Deck als Datei.', 'bad');
    }
  }

  function msg(id, text, kind) {
    var el = $(id);
    if (!el) { return; }
    el.textContent = text;
    el.className = 'msg' + (kind ? ' msg--' + kind : '');
    el.hidden = !text;
  }

  /* ==================================================================
   * Ansichten
   * ================================================================ */

  $('tabs').addEventListener('click', function (e) {
    var b = e.target.closest('.tabs__b');
    if (!b) { return; }
    testVorhoerStop();
    document.querySelectorAll('.tabs__b').forEach(function (x) { x.classList.remove('is-active'); });
    document.querySelectorAll('.view').forEach(function (x) { x.classList.remove('is-active'); });
    b.classList.add('is-active');
    $('v-' + b.dataset.view).classList.add('is-active');
    if (b.dataset.view === 'build') { renderBuildStatus(); }
    if (b.dataset.view === 'check') { renderRows(); renderDecades(); }
    if (b.dataset.view === 'print') { updatePrintInfo(); }
    if (b.dataset.view === 'test') { initTest(); }
    if (DESKTOP_VIEWS.indexOf(b.dataset.view) !== -1) { lastDesktopView = b.dataset.view; }
    if (window.Tour) { window.Tour.onView(b.dataset.view); }
  });

  var tourBtn = $('tourBtn');
  if (tourBtn && window.Tour) {
    tourBtn.addEventListener('click', function () {
      var active = document.querySelector('.tabs__b.is-active');
      window.Tour.replay(active ? active.dataset.view : 'build');
    });
  }

  function header() {
    $('deckName').textContent = deck.name || 'Musikkarten';
    var done = deck.cards.filter(function (c) { return c.status && c.status !== 'pending'; }).length;
    $('deckMeta').textContent = deck.cards.length
      ? deck.cards.length + ' Titel · ' + done + ' geprüft'
      : 'Aus einer beliebigen Spotify-Playlist. Nichts davon wird auf dem Server gespeichert.';
  }

  if (document.body.dataset.demo === '1') { $('demoWarn').hidden = false; }

  /**
   * Zeigt beim Öffnen von „Aufbauen“ an, falls bereits ein Deck mit
   * Inhalt im Browser liegt — nur ein Hinweis, kein Blocker. „Titel
   * einlesen“ hängt ohnehin an (siehe loadBtn-Handler, gewollt für
   * Playlists in 100er-Blöcken), daher hier keine Bestätigungsabfrage:
   * die würde beim normalen, gewollten Nachladen ständig nerven. Wer
   * bewusst neu anfangen will, nutzt weiterhin „Deck verwerfen“.
   */
  function renderBuildStatus() {
    var el = $('buildStatus');
    if (!el) { return; }
    if (!deck.cards.length) { el.hidden = true; return; }

    var done = deck.cards.filter(function (c) { return c.status && c.status !== 'pending'; }).length;
    var text = 'Es liegt bereits ein Deck vor: „' + (deck.name || 'Unbenannt') + '“ — '
      + deck.cards.length + (deck.cards.length === 1 ? ' Karte' : ' Karten')
      + ', ' + done + ' geprüft';
    if (deck.deckId) {
      text += ', Deck-Kennung ' + deck.deckId;
    }
    if (deck.lastModified) {
      var when = new Date(deck.lastModified);
      if (!isNaN(when.getTime())) {
        text += ', zuletzt bearbeitet am ' + when.toLocaleDateString('de-DE')
          + ' um ' + when.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
      }
    }
    text += '. Neue Titel werden angehängt — für einen frischen Start erst „Deck verwerfen“.';
    el.textContent = text;
    el.className = 'msg msg--ok';
    el.hidden = false;
  }

  /* ==================================================================
   * Aufbauen
   * ================================================================ */

  function api(params) {
    var q = Object.keys(params).map(function (k) {
      return k + '=' + encodeURIComponent(params[k]);
    }).join('&');
    return fetch('api.php?' + q).then(function (r) {
      return r.json().then(function (d) {
        if (!r.ok) {
          // Status und Art mitgeben: der Aufrufer muss eine Bremse
          // (429) von einem echten Fehlschlag unterscheiden koennen.
          var e = new Error(d.error || ('Server ' + r.status));
          e.status = r.status;
          e.kind   = d.kind || null;
          throw e;
        }
        return d;
      });
    });
  }

  /* ==================================================================
   * Track-Links einzeln nachladen
   *
   * Jeder Link kostet einen Punkt der Bremse, und die laesst 30 pro
   * Minute durch. Frueher lief die Kette einfach weiter und schluckte
   * jeden Fehlschlag - bei 32 Links kamen 30 an, gemeldet wurden 30,
   * ohne ein Wort ueber die zwei fehlenden.
   *
   * Weiterfeuern macht es ausserdem schlimmer: rl_check() zaehlt auch
   * abgelehnte Anfragen mit und setzt dabei "last" neu. Das Fenster
   * geht aber nur auf, wenn 60 Sekunden lang Ruhe war - wer stur
   * weiterschickt, haelt sich selbst dauerhaft aus.
   *
   * Deshalb: bei einer Abweisung einmal warten, bis das Fenster wieder
   * offen ist, und denselben Link wiederholen.
   *
   * Eine Taktung waere hier falsch. Das Fenster geht nicht gleitend
   * auf, sondern nur nach 60 Sekunden Ruhe - wer laufend nachschickt,
   * haelt es zu, egal wie langsam. Nachgerechnet: mit 2,2 s Takt
   * brauchen 308 Links 21 Minuten, ohne Takt 12, bei gleichem
   * Ergebnis. Also volles Tempo bis zur Wand, dann warten.
   * ================================================================ */

  var LOAD_PAUSE_MS = 65000;  // laenger als das 60-Sekunden-Fenster
  var loadAbort     = false;

  /**
   * Wartet, meldet dabei jede Sekunde die Restzeit.
   * Die Restzeit kommt aus der Uhr und nicht aus der Zahl der Ticks:
   * Hintergrund-Tabs drosseln setTimeout, ein Zaehler wuerde dann viel
   * zu lange laufen. Ein Abbruch beendet das Warten sofort.
   *
   * @param {number}   ms     Wartezeit in Millisekunden
   * @param {function} onTick bekommt die verbleibenden ganzen Sekunden
   */
  function countdown(ms, onTick) {
    return new Promise(function (resolve) {
      var end = Date.now() + ms;
      (function tick() {
        var left = Math.ceil((end - Date.now()) / 1000);
        if (loadAbort || left <= 0) { return resolve(); }
        onTick(left);
        setTimeout(tick, 1000);
      }());
    });
  }

  function loadTracks(ids, notes, acc) {
    var done = 0, failed = 0, waits = 0;

    function report(extra) {
      msg('buildMsg', done + ' von ' + ids.length + ' eingelesen'
        + (failed ? ', ' + failed + ' fehlgeschlagen' : '')
        + (extra ? ' — ' + extra : ' …'), failed ? 'warn' : null);
    }

    // Erst ab dem zweiten Anlauf wird gewartet; der erste Versuch
    // laeuft mit vollem Tempo, damit kurze Listen schnell durch sind.
    function fetchOne(id, retried) {
      return api({ a: 'track', id: id })
        .then(function (t) {
          acc.push({ sid: id, artist: t.artist || '', title: t.title || '',
                     spYear: t.year || null });
          done++;
          report();
        })
        .catch(function (err) {
          if (err && err.status === 429 && !retried) {
            waits++;
            return countdown(LOAD_PAUSE_MS, function (left) {
              report('Bremse erreicht, weiter in ' + left + ' s');
            }).then(function () {
              if (loadAbort) { return null; }
              report('weiter …');
              return fetchOne(id, true);
            });
          }
          failed++;
          report();
        });
    }

    return ids.reduce(function (chain, id) {
      return chain.then(function () {
        return loadAbort ? null : fetchOne(id, false);
      });
    }, Promise.resolve()).then(function () {
      if (loadAbort) {
        notes.push('Abgebrochen. ' + done + ' von ' + ids.length
          + ' Track-Links waren zu dem Zeitpunkt eingelesen.');
      } else if (failed) {
        notes.push(failed + ' von ' + ids.length + ' Track-Links konnten nicht '
          + 'gelesen werden. Die fehlenden Titel stehen nicht im Deck — bitte '
          + 'die betroffenen Links noch einmal einzeln einfügen.');
      }
      return acc;
    });
  }

  function trackIds(text) {
    var ids = [], m;
    var re = /(?:open\.spotify\.com\/(?:intl-[a-z]{2}\/)?track\/|spotify:track:)([A-Za-z0-9]{16,})/g;
    while ((m = re.exec(text)) !== null) { ids.push(m[1]); }
    return ids;
  }

  $('loadBtn').addEventListener('click', function () {
    var text = $('input').value;
    deck.name = $('name').value.trim() || deck.name;
    deck.tol  = Math.max(0, Math.min(20, parseInt($('tol').value, 10) || 2));

    var btn = this;

    // Zweiter Klick waehrend eines Laufs bricht ab. Bei vielen
    // Track-Links dauert das Einlesen wegen der Bremse Minuten -
    // ohne Ausstieg waere der Nutzer so lange gefangen.
    if (btn.dataset.running === '1') {
      loadAbort = true;
      msg('buildMsg', 'Wird abgebrochen …', 'warn');
      return;
    }
    loadAbort = false;
    var btnLabel = btn.textContent;
    btn.dataset.running = '1';
    btn.textContent = 'Abbrechen';
    msg('buildMsg', 'Wird eingelesen …');

    /* Was in der Eingabe steckt, schliesst sich nicht gegenseitig aus:
     * jemand kann eine Playlist und einzelne Track-Links zusammen
     * einfuegen. Frueher gewann die Playlist und der Rest verschwand
     * wortlos - jetzt wird beides eingelesen. */
    var hasPlaylist = /open\.spotify\.com\/(?:intl-[a-z]{2}\/)?playlist\/|spotify:playlist:/.test(text);
    var ids   = trackIds(text);
    var notes = [];   // sammelt, was der Nutzer hinterher wissen muss
    var work;

    // Ab der Bremsgrenze wird es zaeh. Lieber vorher sagen, wie lange
    // es dauert, als den Nutzer minutenlang raten zu lassen.
    if (ids.length > 30) {
      // Je 30 Titel eine Wartepause, dazu rund 0,3 s pro Abruf.
      var min = Math.max(1, Math.ceil((Math.floor(ids.length / 30) * LOAD_PAUSE_MS / 1000
                                       + ids.length * 0.3) / 60));
      msg('buildMsg', ids.length + ' Track-Links — das dauert etwa ' + min
        + (min === 1 ? ' Minute' : ' Minuten') + ', weil der Server nur 30 Titel '
        + 'pro Minute herausgibt. Über Playlist-Links geht es viel schneller. '
        + 'Ein zweiter Klick bricht ab.', 'warn');
    }

    if (hasPlaylist) {
      work = api({ a: 'playlist', url: text }).then(function (d) {
        if (d.note) { notes.push(d.note); }
        if (!deck.name && d.name) { deck.name = d.name; }
        var found = d.tracks.map(function (t) {
          return { sid: t.id, artist: t.artist || '', title: t.title || '', spYear: t.year || null };
        });
        return ids.length ? loadTracks(ids, notes, found) : found;
      });
    } else if (ids.length) {
      work = loadTracks(ids, notes, []);
    } else {
      work = Promise.resolve([]);
    }

    work.then(function (found) {
      if (!found.length) {
        msg('buildMsg', 'Keine Titel erkannt. Erlaubt sind ein Playlist-Link '
          + 'oder einzelne Track-Links.', 'bad');
        return;
      }
      var seen = {};
      deck.cards.forEach(function (c) { seen[c.sid || (c.artist + c.title).toLowerCase()] = 1; });

      var added = 0;
      found.forEach(function (f) {
        var k = f.sid || (f.artist + f.title).toLowerCase();
        if (seen[k]) { return; }
        seen[k] = 1;
        added++;
        deck.cards.push({
          sid: f.sid, artist: f.artist, title: f.title, spYear: f.spYear || null,
          year: null, sources: {}, spread: null, status: 'pending',
          manual: false, autoStatus: null, include: true, printed: false,
          // Fallen erst beim Abgleich an, siehe assets/sources.js.
          isrc: null, durMs: null, itId: null,
          // Fällt erst beim Anhören an, siehe window.Stage.onClip.
          clipMs: null, clipQuelle: null
        });
      });

      save();
      header();
      renderBuildStatus();

      // Die Bilanz zuerst, danach ungeschoenigt, was nicht geklappt hat.
      // Solange irgendetwas fehlt, ist die Meldung nicht gruen - sonst
      // liest sie sich wie ein Erfolg und der Verlust faellt erst beim
      // Drucken auf.
      var line = added + ' Titel übernommen'
        + (found.length - added ? ', ' + (found.length - added) + ' waren schon da' : '')
        + '.';
      msg('buildMsg', notes.length ? line + ' ' + notes.join(' ')
                                   : line + ' Weiter unter „Prüfen".',
                      notes.length ? 'warn' : 'ok');
    }).catch(function (err) {
      msg('buildMsg', err.message, 'bad');
    }).then(function () {
      loadAbort = false;
      btn.dataset.running = '';
      btn.textContent = btnLabel;
    });
  });

  /* ==================================================================
   * Prüfen
   *
   * Der Abgleich läuft, wo immer es geht, im Browser des Nutzers: die
   * Limits von MusicBrainz und iTunes gelten pro IP, also nutzt jeder
   * sein eigenes Kontingent. Der Server liefert nur Treffer aus der
   * gemeinsamen Jahrestabelle und nimmt neue Ergebnisse auf.
   *
   * Geht der Direktweg nicht — meist wegen fehlender CORS-Freigabe —,
   * springt der Server als Proxy ein. Dann teilen sich alle Besucher
   * ein Kontingent, und die App sagt das auch.
   * ================================================================ */

  var running = false;
  var cacheHits = {};      // aus der gemeinsamen Tabelle
  var pending = [];        // was zurückgemeldet werden soll
  var resumeTimer = null;

  // Sicherheitsnetz fuer die automatische Wiederkehr nach der eigenen
  // Bremse (siehe halt(), Zweig 'ratelimit'): haelt mehr als RL_HALT_MAX
  // Halts in Folge an, ohne dass dazwischen auch nur eine Karte fertig
  // wurde, ist etwas grundsaetzlich falsch - dann lieber anhalten und
  // fragen, statt endlos automatisch weiterzuwarten. Wird bei jeder
  // erfolgreich verarbeiteten Karte in step() wieder auf 0 gesetzt.
  var RL_HALT_MAX = 3;
  var rlHaltStreak = 0;

  function counts() {
    var c = { pending: 0, ok: 0, conflict: 0, thin: 0, unconfirmed: 0, missing: 0, error: 0 };
    deck.cards.forEach(function (x) { c[x.status] = (c[x.status] || 0) + 1; });
    return c;
  }

  function openCount() {
    return deck.cards.filter(function (c) {
      return c.status === 'pending' || c.status === 'error';
    }).length;
  }

  function renderProgress() {
    var c = counts(), total = deck.cards.length, open = openCount();
    $('pDone').textContent = total - open;
    $('pTotal').textContent = total;
    $('pBar').style.width = (total ? Math.round(100 * (total - open) / total) : 0) + '%';
    ['ok', 'conflict', 'thin', 'unconfirmed', 'missing'].forEach(function (k) {
      $('c' + k[0].toUpperCase() + k.slice(1)).textContent = c[k];
    });

    if (!total) { $('etaMsg').textContent = 'Noch keine Titel.'; return; }
    if (!open)  { $('etaMsg').textContent = 'Alles abgeglichen.'; return; }

    // iTunes ist mit einer Anfrage alle drei Sekunden der Engpass.
    var mins = Math.max(1, Math.ceil(open * 3.2 / 60));
    $('etaMsg').textContent = open + ' offen. Bekanntes kommt sofort aus der gemeinsamen '
      + 'Tabelle, für den Rest rund ' + mins + ' Minuten — iTunes erlaubt nur etwa zwanzig '
      + 'Abfragen pro Minute. Abbrechen und später fortsetzen ist jederzeit möglich.';
  }

  function note(text, kind) {
    var el = $('srcMsg');
    el.textContent = text || '';
    el.className = 'msg' + (kind ? ' msg--' + kind : '');
    el.hidden = !text;
  }

  function tickerLine(card, extra) {
    var li = document.createElement('li');
    li.className = 'ticker__i st-' + card.status;
    li.textContent = (card.year || '????') + '  ' + card.artist + ' – ' + card.title
                   + (extra ? '   ' + extra : '');
    $('ticker').prepend(li);
    while ($('ticker').children.length > 8) { $('ticker').lastChild.remove(); }
  }

  /* ---- Zusammenführung, Gegenstück zu merge_sources() in PHP ---- */

  /**
   * Warum eine Quelle ausgefallen ist, in Klartext.
   *
   * Bis v0.5 stand in der Laufzeile nur „MusicBrainz ausgefallen“. Das
   * ist die Angabe, die man gerade nicht braucht: gedrosselt geht von
   * selbst vorbei, gesperrt und nicht erreichbar nicht. Ohne den Grund
   * bleibt nur Raten, und die Ursache steht in keinem Log.
   */
  var GRUND = {
    throttled: 'gedrosselt',
    blocked:   'gesperrt',
    breaker:   'pausiert',
    network:   'nicht erreichbar',
    off:       'abgeschaltet',
    // Bis v0.6.0 fehlte dieser Eintrag: die eigene Bremse (rl_check)
    // fiel durch diese Tabelle und zeigte „Discogs ausgefallen“ — als
    // wäre Discogs das Problem gewesen, nicht das eigene Kontingent.
    // Seit v0.6.1 wird dieser Fall ohnehin per Halt abgefangen, bevor
    // er hier landet; der Eintrag bleibt als Netz für jeden Weg, der
    // das nicht tut.
    ratelimit: 'eigene Bremse erreicht'
  };

  function grundText(kind) {
    return GRUND[kind] || 'ausgefallen';
  }

  function merge(spYear, mbYear, itYear, failed, tol, dgYear) {
    var src = {};
    if (spYear) { src.spotify = spYear; }
    if (mbYear) { src.musicbrainz = mbYear; }
    if (dgYear) { src.discogs = dgYear; }
    if (itYear) { src.itunes = itYear; }

    var vals = Object.keys(src).map(function (k) { return src[k]; });
    var spread = vals.length ? Math.max.apply(null, vals) - Math.min.apply(null, vals) : null;
    // Rangfolge: die Quellen, die die Erstveröffentlichung kennen, zuerst.
    var year = src.musicbrainz || src.discogs || src.itunes || src.spotify || null;

    // Kennt eine der vorhandenen Quellen die ERSTveröffentlichung?
    // Bis v0.5.8 hieß das „MusicBrainz dabei“. Discogs kann es über
    // den Master Release ebenso — gemessen an Heintje (1967 statt
    // iTunes' 2004) und Wet Wet Wet (1994 statt 1986).
    var erst = !!(src.musicbrainz || src.discogs);

    // Gegenstueck zu merge_sources() in lib/resolve.php - die beiden
    // muessen dieselbe Entscheidung treffen, sonst haengt der Status
    // davon ab, ob der Browser direkt gefragt hat oder ueber den Proxy.
    var status;
    if (failed && vals.length < 2)   { status = 'error'; }
    else if (!vals.length)           { status = 'missing'; }
    else if (vals.length < 2)        { status = 'thin'; }
    else if (spread > tol)           { status = 'conflict'; }
    else if (!erst)                  { status = 'unconfirmed'; }
    else                             { status = 'ok'; }

    return { year: status === 'error' ? null : year, sources: src, spread: spread, status: status };
  }

  /* ---- Erscheinungsjahre von Spotify nachholen ----
   *
   * Die Einbettung einer Playlist trägt kein Datum. Gemessen an einer
   * Playlist mit 307 Titeln: 158 KB, kein einziges. Nur die Einbettung
   * eines EINZELNEN Titels kennt `releaseDate`.
   *
   * Ohne diesen Schritt bleibt `spYear` bei jeder Karte null, und
   * Spotify fällt als Quelle komplett aus — das Deck hat dann nur noch
   * iTunes und damit nie eine Gegenprobe. Genau das war bis v0.5.5 der
   * Zustand, ohne dass es irgendwo aufgefallen wäre: die Prüfliste
   * meldete brav „nur eine Quelle“, und niemand hat gefragt, welche.
   *
   * Aus dem Browser geht das nicht, open.spotify.com gibt keine
   * CORS-Freigabe. Also über den eigenen Server, gebündelt und dort
   * dreißig Tage zwischengespeichert.
   */

  var spVersucht = {};   // Kennung -> true, je Lauf nur ein Versuch

  function offeneSpJahre() {
    return deck.cards.filter(function (c) {
      return c.sid && !c.spYear && !spVersucht[c.sid]
          && (c.status === 'pending' || c.status === 'error');
    });
  }

  function holeSpJahre(fertig) {
    var offen = offeneSpJahre();
    if (!offen.length) { return Promise.resolve(fertig || 0); }

    var bundel = offen.slice(0, 60);
    note('Erscheinungsjahre von Spotify: noch ' + offen.length + ' …');

    return fetch('api.php?a=spyears', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ids: bundel.map(function (c) { return c.sid; }) })
    }).then(function (r) { return r.json(); })
      .then(function (d) {
        var jahre = (d && d.years) || {};
        var neu = 0;
        bundel.forEach(function (c) {
          spVersucht[c.sid] = true;
          var y = jahre[c.sid];
          if (typeof y === 'number' && y > 0 && c.spYear !== y) {
            c.spYear = y;
            neu++;
          }
        });
        save();
        // Ein Bündel, das gar nichts geliefert hat, war entweder ganz im
        // Zeitbudget hängengeblieben oder der Server antwortet nicht -
        // dann nicht endlos weiterfragen.
        if (!Object.keys(jahre).length) { return fertig || 0; }
        return holeSpJahre((fertig || 0) + neu);
      })
      .catch(function () { return fertig || 0; });
  }

  /* ---- Bekanntes vorab holen: eine Anfrage für das ganze Deck ---- */

  function prefetch() {
    var items = [];
    deck.cards.forEach(function (c, i) {
      if (c.status === 'pending' || c.status === 'error') {
        items.push({ key: String(i), artist: c.artist, title: c.title });
      }
    });
    if (!items.length) { return Promise.resolve(0); }

    return fetch('api.php?a=lookup', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ items: items.slice(0, 500) })
    }).then(function (r) { return r.json(); })
      .then(function (d) {
        cacheHits = d.hits || {};
        return Object.keys(cacheHits).length;
      })
      .catch(function () { cacheHits = {}; return 0; });
  }

  /* ---- Ergebnisse zurückmelden, damit alle davon haben ---- */

  function flushContributions(force) {
    if (!pending.length || (!force && pending.length < 10)) { return; }
    var batch = pending.splice(0, 50);
    fetch('api.php?a=contribute', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ items: batch })
    }).catch(function () { /* nicht kritisch */ });
  }

  /* ---- Ein Titel ---- */

  /** Dasselbe für den Proxyweg: lib/resolve.php legt je Quelle ein kind bei. */
  function proxyHint(failed) {
    if (!failed) { return ''; }
    var NAME = { musicbrainz: 'MusicBrainz', itunes: 'iTunes' };
    return Object.keys(failed).map(function (k) {
      return (NAME[k] || k) + ' ' + grundText(failed[k] && failed[k].kind);
    }).join(', ');
  }

  function viaProxy(c) {
    return fetch('api.php?a=year&artist=' + encodeURIComponent(c.artist)
               + '&title=' + encodeURIComponent(c.title)
               + '&sy=' + (c.spYear || 0) + '&tol=' + deck.tol)
      .then(function (r) {
        return r.json().then(function (d) {
          if (r.status === 429) {
            throw { halt: true, kind: 'ratelimit', message: d.error, seconds: d.retryAfter };
          }
          if (!r.ok) { throw { halt: false, message: d.error || ('Server ' + r.status) }; }
          return d;
        });
      });
  }

  /*
   * MusicBrainz ueber den eigenen Server statt direkt aus dem Browser.
   *
   * Der Grund ist nicht Bequemlichkeit, sondern eine Regel des Dienstes:
   * MusicBrainz verlangt eine aussagekraeftige Kennung im User-Agent.
   * Diese Kopfzeile steht in der Browserspezifikation auf der Liste der
   * verbotenen - eine Seite kann sie nicht setzen, der Browser schickt
   * seine eigene. Direktanfragen landen deshalb im Sammeltopf der
   * namenlosen Aufrufer, der weltweit klein und staendig ueberfuellt
   * ist. Ueber api.php geht die Kennung aus config.php mit.
   *
   * iTunes bleibt bewusst im Browser: dort zaehlt nur die Adresse und
   * jeder Besucher hat sein eigenes Kontingent.
   */
  function mbViaServer(c) {
    return fetch('api.php?a=mb&artist=' + encodeURIComponent(c.artist)
               + '&title=' + encodeURIComponent(c.title))
      .then(function (r) {
        // Die eigene Bremse (rl_check) antwortet mit 429 und einer
        // Begründung im Rumpf. Der Rumpf wird jetzt auch hier gelesen,
        // nicht mehr verworfen — sonst hat der spätere Halt keine
        // Meldung zum Anzeigen.
        if (r.status === 429) {
          return r.json().catch(function () { return null; })
            .then(function (d) { return { ok: false, kind: 'ratelimit', message: d && d.error,
                                           seconds: d && d.retryAfter }; });
        }
        if (!r.ok) { return { ok: false, kind: 'network' }; }
        return r.json();
      })
      .then(function (d) {
        if (!d || d.ok !== true) {
          var kind = (d && d.kind) || 'network';

          // Pausiert der Rückzugsschalter auf dem Server, hat es keinen
          // Sinn, die restlichen Karten einzeln durchzuprobieren: jede
          // kostet Kontingent und bekommt dieselbe Antwort. Bis v0.5.4
          // lief der Abgleich genau so durch das ganze Deck.
          if (kind === 'breaker') {
            var rest = (d && d.paused && d.paused.musicbrainz
                        && d.paused.musicbrainz.pausedFor) || 60;
            return { ok: false, kind: 'paused', source: 'mb', seconds: rest };
          }
          return { ok: false, kind: kind, source: 'mb', message: d && d.message,
                   seconds: d && d.seconds };
        }
        return { ok: true, year: d.year || null, title: d.title || null,
                 isrc: d.isrc || null, itId: null, durMs: null };
      })
      .catch(function () { return { ok: false, kind: 'network', source: 'mb' }; });
  }

  /** Wird MusicBrainz gerade direkt aus dem Browser gefragt? */
  function mbDirekt() { return $('mbDirect').checked; }

  function mbFrage(c) {
    if ($('skipMb').checked) { return Promise.resolve({ ok: false, kind: 'off' }); }
    return mbDirekt()
      ? window.Sources.ask('mb', c.artist, c.title)
      : mbViaServer(c);
  }

  /* ---- Discogs ----
   *
   * Läuft immer über den Server, nie direkt: Discogs verlangt wie
   * MusicBrainz eine Kennung im User-Agent, die ein Browser nicht
   * setzen darf. Ein Direktweg wie bei iTunes gibt es deshalb nicht.
   */
  function dgFrage(c) {
    if ($('skipDg').checked) { return Promise.resolve({ ok: false, kind: 'off' }); }

    return fetch('api.php?a=dg&artist=' + encodeURIComponent(c.artist)
               + '&title=' + encodeURIComponent(c.title))
      .then(function (r) {
        if (r.status === 429) {
          return r.json().catch(function () { return null; })
            .then(function (d) { return { ok: false, kind: 'ratelimit', message: d && d.error,
                                           seconds: d && d.retryAfter }; });
        }
        if (!r.ok) { return { ok: false, kind: 'network' }; }
        return r.json();
      })
      .then(function (d) {
        if (!d || d.ok !== true) {
          var kind = (d && d.kind) || 'network';
          if (kind === 'breaker') {
            var rest = (d && d.paused && d.paused.discogs
                        && d.paused.discogs.pausedFor) || 60;
            return { ok: false, kind: 'paused', source: 'dg', seconds: rest };
          }
          return { ok: false, kind: kind, source: 'dg', message: d && d.message,
                   seconds: d && d.seconds };
        }
        return { ok: true, year: d.year || null, title: d.title || null };
      })
      .catch(function () { return { ok: false, kind: 'network', source: 'dg' }; });
  }

  function viaBrowser(c, hit) {
    var mbKnown = hit && hit.mb !== 'unknown';
    var itKnown = hit && hit.it !== 'unknown';

    var dgKnown = hit && hit.dg !== 'unknown' && hit.dg !== undefined;

    var pmb = mbKnown ? Promise.resolve({ ok: true, year: hit.mb, cached: true })
                      : mbFrage(c);
    var pit = itKnown ? Promise.resolve({ ok: true, year: hit.it, cached: true })
                      : window.Sources.ask('it', c.artist, c.title);
    var pdg = dgKnown ? Promise.resolve({ ok: true, year: hit.dg, cached: true })
                      : dgFrage(c);

    return Promise.all([pmb, pit, pdg]).then(function (res) {
      var mb = res[0], it = res[1], dg = res[2];

      if (mb.kind === 'nodirect' || it.kind === 'nodirect') { return null; }   // auf Proxy wechseln

      // Die eigene Bremse (rl_check) ist kein Fehlschlag einer Quelle,
      // sondern das eigene Kontingent. Bis v0.6.0 zählte 'ratelimit'
      // hier als gewöhnlicher Ausfall: der Abgleich lief unbeirrt
      // weiter, jede weitere Karte kostete erneut eine Anfrage und
      // bekam dieselbe Ablehnung. Seit v0.6.1 hält er sofort an, wie
      // beim Rückzugsschalter. Seit v0.6.15 meldet der Server dazu
      // auch die Wartezeit (`retryAfter`), wodurch halt() danach von
      // selbst weitermachen kann, statt auf einen Klick zu warten.
      if (mb.kind === 'ratelimit' || dg.kind === 'ratelimit') {
        var rl = mb.kind === 'ratelimit' ? mb : dg;
        throw { halt: true, kind: 'ratelimit', seconds: rl.seconds, message: rl.message
          || 'Die eigene Bremse ist erreicht. Der Stand ist gesichert — es geht gleich von '
           + 'selbst weiter.' };
      }

      if (mb.kind === 'paused' || it.kind === 'paused' || dg.kind === 'paused') {
        var p = mb.kind === 'paused' ? mb : (it.kind === 'paused' ? it : dg);
        throw { halt: true, paused: p.source, seconds: p.seconds };
      }

      // Eine absichtlich abgeschaltete Quelle ist KEIN Ausfall.
      //
      // Bis v0.5.3 zaehlte 'off' hier mit, und merge() vergab bei einem
      // Ausfall mit weniger als zwei Quellen den Status 'error' - ohne
      // Jahr. Mit abgeschaltetem MusicBrainz bekam damit jede Karte
      // "????", obwohl Spotify und iTunes lieferten. Der Schalter, der
      // schneller machen sollte, machte alles kaputt.
      var failed = (!mb.ok && mb.kind !== 'off') || (!it.ok && it.kind !== 'off')
                || (!dg.ok && dg.kind !== 'off');
      var out = merge(c.spYear, mb.ok ? mb.year : null, it.ok ? it.year : null,
                      failed, deck.tol, dg.ok ? dg.year : null);

      // Was nebenbei abgefallen ist, einsammeln. Der ISRC kommt von
      // MusicBrainz, die iTunes-Kennung von iTunes; bei der Laufzeit
      // hat MusicBrainz Vorrang, weil sie sich dort auf die Aufnahme
      // bezieht und nicht auf eine bestimmte Veröffentlichung.
      out.isrc  = (mb.ok && mb.isrc)  || null;
      out.itId  = (it.ok && it.itId)  || null;
      out.durMs = (mb.ok && mb.durMs) || (it.ok && it.durMs) || null;

      // Nur selbst geholte Ergebnisse zurückmelden, nichts aus dem Cache.
      if ((mb.ok && !mb.cached) || (it.ok && !it.cached)) {
        var item = { artist: c.artist, title: c.title };
        if (mb.ok && !mb.cached) { item.mb = mb.year; item.t_mb = mb.title || c.title; }
        if (it.ok && !it.cached) { item.it = it.year; item.t_it = it.title || c.title; }
        pending.push(item);
      }

      var wund = [];
      if (!mb.ok) { wund.push('MusicBrainz ' + grundText(mb.kind)); }
      if (!it.ok) { wund.push('iTunes ' + grundText(it.kind)); }
      if (!dg.ok) { wund.push('Discogs ' + grundText(dg.kind)); }
      out.hint = wund.join(', ');
      return out;
    });
  }

  function resolveCard(c, idx) {
    var hit = cacheHits[String(idx)];

    if (window.Sources.needsProxy()) {
      return viaProxy(c).then(function (d) {
        return { year: d.year, sources: d.sources, spread: d.spread, status: d.status,
                 mbTitle: d.mbTitle, hint: proxyHint(d.failed) };
      });
    }

    return viaBrowser(c, hit).then(function (out) {
      if (out !== null) { return out; }
      note(window.Sources.proxyGrund() === 'throttled'
        ? 'Die Musikdatenbank weist die Anfragen deines Browsers wiederholt ab — sie ist '
          + 'gerade stark belastet. Der Abgleich läuft ab jetzt über den Server: der meldet '
          + 'sich dort mit einer Kennung an und wird deshalb besser behandelt. Dafür teilen '
          + 'sich alle Besucher ein Kontingent, es kann also zwischendurch pausieren.'
        : 'Dein Browser darf die Musikdatenbanken nicht direkt abfragen. Der Abgleich '
          + 'läuft ab jetzt über den Server — das funktioniert, aber alle Besucher teilen '
          + 'sich dort ein Kontingent, es dauert also länger und kann zwischendurch pausieren.',
           'warn');
      return resolveCard(c, idx);
    });
  }

  /* ---- Lauf ----
   *
   * Zwei Durchgänge.
   *
   * Bis v0.5 wählte die Schleife die erste Karte mit `pending` ODER
   * `error`. Scheiterte eine Karte, bekam sie `error` — und wurde damit
   * sofort wieder ausgewählt. Die App kam an einem hakenden Titel nicht
   * vorbei. Aus einer vorübergehend gedrosselten Quelle wurde so eine
   * Sackgasse: scheitern, sofort nochmal, nach drei Fehlschlägen eine
   * Minute Sperre, „Weiter“, dieselbe Karte, fünf Minuten, fünfzehn.
   * Der Zähler „N offen“ bewegte sich dabei nicht, weil nie eine Karte
   * fertig wurde.
   *
   * Jetzt: erster Durchgang nur über `pending`, an Gescheitertem vorbei.
   * Sind alle durch, kommt ein zweiter Durchgang über die `error`-Karten,
   * dort jede genau einmal. Damit stimmt auch die Schlussmeldung wieder,
   * die schon immer „ein erneuter Lauf holt nur diese nach“ verspricht.
   */

  var phase = 1;        // 1 = nur offene, 2 = die Gescheiterten nachholen
  var nachgeholt = {};  // Index -> true, im zweiten Durchgang je Karte einmal

  function naechsteKarte() {
    // Von Hand gesetzte Jahre sind tabu.
    //
    // Bis v0.5.6 war dieser Schutz reiner Zufall: eine Handkarte trägt
    // 'ok', und 'ok' stand in keiner der beiden Auswahllisten. Wer die
    // Nachholregel später um 'conflict' oder 'thin' erweitert, hätte
    // die Handarbeit stillschweigend überschrieben — und ein falsches
    // Jahr auf Papier ist der teuerste Fehler, den dieses Projekt
    // machen kann. Deshalb steht es jetzt ausdrücklich da.
    var frei = function (c) { return !c.manual; };

    var idx = deck.cards.findIndex(function (c) {
      return frei(c) && c.status === 'pending';
    });
    if (idx >= 0) { return idx; }

    // Zweiter Anlauf: gescheiterte Karten, und unbestätigte, sofern
    // MusicBrainz diesmal gefragt wird. Je Karte genau einmal.
    phase = 2;
    // Eine unbestätigte Karte nachzuholen lohnt nur, wenn diesmal eine
    // Quelle mitläuft, die die Erstveröffentlichung kennt. Sind beide
    // abgeschaltet, käme genau dasselbe Ergebnis noch einmal heraus.
    var erstAn = !$('skipMb').checked || !$('skipDg').checked;
    idx = deck.cards.findIndex(function (c, i) {
      if (nachgeholt[i] || !frei(c)) { return false; }
      return c.status === 'error' || (erstAn && c.status === 'unconfirmed');
    });
    if (idx >= 0) { nachgeholt[idx] = true; }
    return idx;
  }

  function step() {
    if (!running) { return; }

    var idx = naechsteKarte();
    if (idx < 0) { return finish(); }

    var card = deck.cards[idx];

    resolveCard(card, idx).then(function (d) {
      rlHaltStreak = 0;
      card.year = d.year;
      card.sources = d.sources || {};
      card.spread = d.spread;
      card.status = d.status;
      card.mbTitle = d.mbTitle || card.mbTitle || null;
      // Einmal Gefundenes nicht durch ein späteres Nichts ersetzen: ein
      // zweiter Lauf über den Proxy liefert diese Felder gar nicht mit.
      card.isrc  = d.isrc  || card.isrc  || null;
      card.itId  = d.itId  || card.itId  || null;
      card.durMs = d.durMs || card.durMs || null;
      save();
      tickerLine(card, d.hint);
      renderProgress();
      flushContributions(false);
      setTimeout(step, 20);
    }).catch(function (e) {
      if (e && e.halt) { return halt(e); }
      // Einzelner Ausrutscher: Titel offen lassen und weitermachen.
      card.status = 'error';
      save();
      tickerLine(card, 'Fehler');
      renderProgress();
      setTimeout(step, 800);
    });
  }

  /** "1 Minute" statt "1 Minuten". */
  function humanRest(secs) {
    if (secs < 60) { return secs + (secs === 1 ? ' Sekunde' : ' Sekunden'); }
    var m = Math.ceil(secs / 60);
    return m + (m === 1 ? ' Minute' : ' Minuten');
  }

  function halt(e) {
    running = false;
    flushContributions(true);
    $('runBtn').disabled = false;

    // Die eigene Bremse (rl_check auf dem Server) meldet seit v0.6.15
    // eine Wartezeit mit. Anders als bei 'paused' (Rückzugsschalter
    // einer fremden Quelle) ist das ausschließlich unser eigenes
    // Kontingent - hier spricht nichts dagegen, danach von selbst
    // weiterzumachen, wie beim Einlesen mit dem 429 von Spotify.
    //
    // Sicherheitsnetz: reißt dieselbe Bremse mehrfach in Folge, ohne
    // dass dazwischen auch nur eine Karte fertig wurde, ist vermutlich
    // etwas grundsätzlich falsch (z. B. ein zu niedriges RL_MAX_BURST
    // für die Deckgröße) - dann lieber anhalten und von Hand fragen,
    // statt endlos zu warten.
    if (e.kind === 'ratelimit') {
      rlHaltStreak++;
      if (rlHaltStreak > RL_HALT_MAX) {
        note((e.message || 'Die eigene Bremse ist erreicht.') + ' Das ist jetzt ' + rlHaltStreak
           + ' Mal hintereinander passiert, ohne dass eine einzige Karte dazwischen fertig '
           + 'wurde - das automatische Weitermachen wurde deshalb angehalten. Der Stand ist '
           + 'gesichert, bitte in Ruhe schauen und dann von Hand auf „Weiter“ klicken.', 'bad');
        $('runBtn').textContent = 'Weiter';
        return;
      }

      var rlSecs = Math.max(1, e.seconds || Math.round(LOAD_PAUSE_MS / 1000));
      $('runBtn').textContent = 'Wartet …';
      $('runBtn').disabled = true;
      clearTimeout(resumeTimer);
      countdown(rlSecs * 1000, function (left) {
        note((e.message || 'Zu viele Anfragen in kurzer Zeit.') + ' Weiter in '
          + (left < 90 ? left + ' s' : humanRest(left)) + ' — von selbst, kein Klick nötig.',
          'warn');
      }).then(function () {
        if (running) { return; }   // inzwischen anderweitig gestartet
        weiterMachen();
      });
      return;
    }

    if (e.paused) {
      var name = e.paused === 'mb' ? 'MusicBrainz' : 'iTunes';
      var secs = Math.max(e.seconds || 60, window.Sources.pausedFor(e.paused));
      note(name + ' hat mehrere Anfragen hintereinander abgewiesen. Weiterprobieren würde '
         + 'daraus eine längere Sperre machen, deshalb pausiert der Abgleich ' 
         + humanRest(secs) + '. '
         + 'Der Stand ist gesichert, es geht danach von selbst weiter.', 'warn');
      $('runBtn').textContent = 'Wartet …';
      $('runBtn').disabled = true;
      clearTimeout(resumeTimer);
      resumeTimer = setTimeout(function () {
        $('runBtn').disabled = false;
        $('runBtn').textContent = 'Weiter';
        note('Die Pause ist vorbei. Weiter, wenn du magst.', 'ok');
      }, secs * 1000 + 500);
      return;
    }

    note(e.message || 'Der Abgleich wurde unterbrochen. Der Stand ist gesichert.', 'bad');
    $('runBtn').textContent = 'Weiter';
  }

  function finish() {
    running = false;
    flushContributions(true);
    $('runBtn').disabled = false;
    $('runBtn').textContent = 'Abgleich starten';
    renderRows(); renderDecades(); header();
    var c = counts();
    var teile = [];
    if (c.error) {
      teile.push(c.error + ' Titel blieben offen, weil eine Quelle nicht erreichbar war. '
        + 'Der Grund steht in der Laufzeile. War sie nur gedrosselt, genügt ein '
        + 'erneuter Lauf — er holt nur diese nach.');
    }
    if (c.unconfirmed) {
      teile.push(c.unconfirmed + ' Titel sind unbestätigt: Spotify und iTunes sind sich '
        + 'einig, aber keine der beiden kennt die Erstveröffentlichung. Bei einem Remaster '
        + 'ist das einträchtig falsch. Ein Lauf mit MusicBrainz klärt sie.');
    }
    note(teile.length ? teile.join(' ') : 'Fertig.', teile.length ? 'warn' : 'ok');
  }

  /* Der Schalter merkt sich seinen Zustand nicht: er ist als Notbehelf
     für einen einzelnen Lauf gedacht, nicht als Einstellung. Wer ihn
     dauerhaft anlässt, druckt irgendwann unbestätigte Jahre. */
  $('mbDirect').addEventListener('change', function () {
    note(this.checked
      ? 'MusicBrainz wird direkt aus dem Browser gefragt. Wird es abgewiesen, schalte '
        + 'wieder um — über den Server geht die Kennung aus config.php mit.'
      : 'MusicBrainz läuft wieder über diesen Server.', this.checked ? 'warn' : 'ok');
  });

  $('skipMb').addEventListener('change', function () {
    window.Sources.setzeAn('mb', !this.checked);
    note(this.checked
      ? 'MusicBrainz wird übersprungen. Titel, die dadurch ohne Erstveröffentlichung '
        + 'zustande kommen, bleiben unbestätigt — ein späterer Lauf holt sie nach.'
      : 'MusicBrainz wird wieder gefragt.', this.checked ? 'warn' : 'ok');
    warnOhneErst();
  });

  $('skipDg').addEventListener('change', function () {
    note(this.checked
      ? 'Discogs wird übersprungen. Das ist deutlich schneller, kostet aber die '
        + 'Quelle, die bei Wiederveröffentlichungen am zuverlässigsten ist.'
      : 'Discogs wird wieder gefragt. Rechne mit rund zweieinhalb Sekunden je Titel.',
      this.checked ? 'warn' : 'ok');
    warnOhneErst();
  });

  /* Beide aus heißt: keine Quelle kennt mehr die Erstveröffentlichung.
   * Das ist erlaubt — aber es soll niemandem versehentlich passieren. */
  function warnOhneErst() {
    if ($('skipMb').checked && $('skipDg').checked) {
      note('Jetzt sind beide Quellen abgeschaltet, die eine Erstveröffentlichung kennen. '
         + 'Spotify und iTunes nennen bei einem Remaster einträchtig dasselbe falsche '
         + 'Jahr — der ganze Lauf endet auf „unbestätigt“.', 'warn');
    }
  }

  /**
   * Startet bzw. setzt den Prüfen-Lauf fort - per Klick auf „Weiter“
   * oder automatisch aus halt(), wenn die eigene Bremse von selbst
   * wieder frei ist. Beide Wege müssen exakt dasselbe tun, sonst
   * verhält sich der automatische Anlauf anders als der von Hand.
   */
  function weiterMachen() {
    if (running) { return; }
    running = true;
    // Jeder Anlauf — auch „Weiter“ nach einer Pause — ist ein neuer:
    // die beim letzten Mal Gescheiterten dürfen wieder dran.
    phase = 1;
    nachgeholt = {};
    window.Sources.setzeAn('mb', !$('skipMb').checked);
    $('runBtn').disabled = true;
    $('runBtn').textContent = 'läuft …';
    note('Erscheinungsjahre von Spotify werden geholt …');

    // Erst die Spotify-Jahre, dann die gemeinsame Tabelle, dann der Lauf.
    // Die Reihenfolge ist nicht beliebig: ohne spYear hat der Abgleich
    // eine Stimme weniger und käme über „nur eine Quelle“ nie hinaus.
    holeSpJahre().then(function (neuJahre) {
      return prefetch().then(function (n) {
        var teile = [];
        if (neuJahre) { teile.push(neuJahre + ' Erscheinungsjahre von Spotify geholt.'); }
        teile.push(n
          ? n + ' Titel waren schon in der gemeinsamen Tabelle und kosten keine Abfrage.'
          : 'Nichts Bekanntes dabei — alle Titel werden neu abgefragt.');
        note(teile.join(' '), 'ok');
        renderRows();
        step();
      });
    });
  }

  $('runBtn').addEventListener('click', weiterMachen);

  var filter = 'all';
  $('filters').addEventListener('click', function (e) {
    var b = e.target.closest('.filters__i');
    if (!b) { return; }
    document.querySelectorAll('.filters__i').forEach(function (x) { x.classList.remove('is-active'); });
    b.classList.add('is-active');
    filter = b.dataset.f;
    renderRows();
  });

  /**
   * Zelle für die Vorschaudauer. Ein Strich heißt „noch nie gehört“ —
   * die Länge meldet nur der Player, sie lässt sich nicht abfragen.
   */
  function clipZelle(c) {
    var s = clipSek(c);
    if (s === null) { return '<span class="clip clip--offen">—</span>'; }
    var kurz = c.clipMs < CLIP_KURZ_MS;
    return '<span class="clip' + (kurz ? ' clip--kurz' : '') + '"'
         + (kurz ? ' title="Kürzer als ' + Math.round(CLIP_KURZ_MS / 1000)
                 + ' Sekunden — im Spiel ist der Ausschnitt sehr knapp."' : '')
         + '>' + s + ' s</span>';
  }

  /* ==================================================================
   * Jahr von Hand
   *
   * Der Abgleich kommt bei rund einem Zehntel der Titel nicht zu einem
   * belastbaren Ergebnis: iTunes nennt für Caruso 1965, für Heintje
   * 2004. Spotify widerspricht, aber keiner der beiden kennt die
   * Erstveröffentlichung — entscheiden muss ein Mensch.
   *
   * Die Zeile klappt dafür auf: Quellen ausgeschrieben, auf Wunsch ein
   * Blick in die Wikipedia, ein Feld fürs Jahr. Nichts davon greift von
   * selbst ins Deck ein — erst „Übernehmen“ schreibt.
   * ================================================================ */

  var offen = {};    // Zeilenindex -> true, solange aufgeklappt
  var wiki  = {};    // Zeilenindex -> {state:'laeuft'|'da'|'fehler', hits, text}

  var JAHR_MIN = 1900;
  function jahrMax() { return new Date().getFullYear() + 1; }

  /**
   * Das Jahr, das der Abgleich aus den Quellen ableiten würde.
   * Dieselbe Rangfolge wie merge_sources() in lib/resolve.php:
   * MusicBrainz vor iTunes vor Spotify.
   */
  function autoJahr(c) {
    var s = c.sources || {};
    if (s.musicbrainz) { return s.musicbrainz; }
    if (s.itunes)      { return s.itunes; }
    if (s.spotify)     { return s.spotify; }
    return null;
  }

  /**
   * Ein Jahr von Hand setzen. Der vorherige Status wird verwahrt,
   * damit „wieder automatisch“ nicht raten muss.
   */
  function setzeJahr(c, y) {
    if (!(y >= JAHR_MIN && y <= jahrMax())) { return false; }
    if (!c.manual) { c.autoStatus = c.status; }
    c.year   = y;
    c.manual = true;
    c.status = 'ok';
    save();
    return true;
  }

  /**
   * Zurück auf den Stand des Abgleichs. Karten aus Schema 3 oder
   * früher haben kein autoStatus — die gehen auf 'pending' und werden
   * beim nächsten Lauf neu geklärt.
   */
  function loeseJahr(c) {
    c.manual = false;
    c.status = c.autoStatus || 'pending';
    c.year   = c.status === 'pending' ? null : autoJahr(c);
    c.autoStatus = null;
    save();
  }

  /**
   * Quellenstatistik: hält im Hintergrund fest, welcher Quelle beim
   * Prüfen geglaubt wurde. Angezeigt wird sie vorerst nirgends — sie
   * soll nur schon anwachsen, damit später eine Datenbasis da ist, an
   * der sich ablesen lässt, welche Quelle am verlässlichsten ist.
   *
   * Der Server hängt jedes Ereignis an data/quellen_statistik.jsonl an
   * (api.php?a=stat). Es wird nichts ausgewertet und nichts zurückge-
   * spielt; ein Fehlschlag bleibt still, das Prüfen hängt nie daran.
   *
   * Gemessen wird, wem der Mensch am Ende glaubt — nicht die Wahrheit.
   * Für einen Vergleich der Quellen untereinander genügt das, denn
   * geprüft wird ja gerade dort, wo sie sich widersprechen.
   */
  function statRumpf(ereignis, c, jahr) {
    var q = {};
    ['spotify', 'itunes', 'musicbrainz', 'discogs'].forEach(function (k) {
      var y = parseInt((c.sources || {})[k], 10);
      if (y) { q[k] = y; }
    });
    return {
      e: ereignis,
      jahr: jahr || null,
      auto: autoJahr(c) ? parseInt(autoJahr(c), 10) : null,
      // Was der Abgleich über die Karte sagte, bevor jemand eingriff.
      status: (c.manual ? c.autoStatus : c.status) || null,
      quellen: q,
      artist: c.artist,
      title: c.title,
      sid: c.sid || null
    };
  }

  function statSenden(d) {
    try {
      fetch('api.php?a=stat', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(d),
        keepalive: true
      }).catch(function () { /* nicht kritisch */ });
    } catch (e) { /* nicht kritisch */ }
  }

  /**
   * Jahr setzen UND die Wahl festhalten. Alle Wege, auf denen ein Mensch
   * ein Jahr setzt, laufen hierüber. herkunft: 'spotify' | 'itunes' |
   * 'musicbrainz' | 'discogs' | 'wikipedia' | 'manuell'.
   */
  function waehleJahr(c, y, herkunft) {
    var rumpf = statRumpf('wahl', c, y);   // vor setzeJahr: dort ändert sich der Status
    if (!setzeJahr(c, y)) { return false; }
    rumpf.wahl = herkunft;
    statSenden(rumpf);
    return true;
  }

  /**
   * Wikipedia fragen — ausdrücklich nur auf Knopfdruck.
   *
   * Automatisch beim Aufklappen wäre bequemer, aber jedes Durchklicken
   * beim Stöbern kostete dann eine Anfrage gegen die eigene Bremse.
   * Der Knopf trennt „ich schaue mir die Zeile an“ von „ich schlage
   * jetzt wirklich nach“.
   */
  function frageWiki(i, c) {
    if (wiki[i] && wiki[i].state === 'laeuft') { return; }
    wiki[i] = { state: 'laeuft' };
    renderRows();

    fetch('api.php?a=wiki&artist=' + encodeURIComponent(c.artist)
                     + '&title='  + encodeURIComponent(c.title))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) {
          wiki[i] = { state: 'da', hits: d.hits || [] };
        } else {
          wiki[i] = { state: 'fehler', text: d && d.kind === 'throttled'
            ? 'Wikipedia drosselt gerade. In ein paar Minuten nochmal versuchen.'
            : 'Wikipedia ist gerade nicht erreichbar.' };
        }
        renderRows();
      })
      .catch(function () {
        wiki[i] = { state: 'fehler', text: 'Die Anfrage kam nicht durch.' };
        renderRows();
      });
  }

  /**
   * Google im KI-Modus fragen — kein eigener Netzzugriff, kein Cache,
   * keine eigene Bremse: der Knopf öffnet lediglich ein Browserfenster
   * mit einer Google-Suche.
   *
   * Google bettet die Ergebnisseite nicht ein (X-Frame-Options), ein
   * iFrame oder Overlay scheidet also aus. `udm=50` ist der Parameter,
   * der den KI-Modus direkt aktiviert, ohne einen weiteren Klick auf
   * der Google-Seite selbst.
   *
   * Die Frage nennt das Erscheinungsdatum ausdrücklich (Pub date der
   * Originalaufnahme). Nur „Interpret Titel“ zu suchen lieferte gern
   * eine Titelseite mit Videos und Texten, aber kein Datum — und wenn
   * eines kam, war es öfter das einer Compilation oder eines Remasters.
   *
   * Zwei Wege, das Fenster zu öffnen:
   *
   * 1. Mit der Chrome-Erweiterung „Musikkarten KI-Fenster“ (Ordner
   *    chrome-erweiterung/): Sie legt ein einziges Fenster neben die
   *    App und lädt jede weitere Frage in dasselbe Fenster. Woher die
   *    App weiß, dass sie da ist: die Erweiterung setzt am <html>-
   *    Element das Attribut data-mk-ki-fenster, noch bevor dieses
   *    Skript läuft. Die Abfrage ist also synchron — es gibt keinen
   *    Moment, in dem der Klick auf eine Antwort warten müsste.
   *
   * 2. Ohne sie wie bisher: window.open() mit festem Namen und fester
   *    Größe. Beobachtet (Chrome, v0.6.24): Der Name hilft nicht, jede
   *    Frage öffnet ein weiteres Fenster. Vermutete Ursache: Google
   *    liefert seine Seiten mit einem Cross-Origin-Opener-Policy-Header
   *    aus. Damit landet das Fenster in einer eigenen Browsing-Context-
   *    Gruppe, die Namenssuche der App findet es nicht mehr, und ein
   *    Handle auf das Fenster gibt es ohnehin nicht (noopener). Aus
   *    einer Webseite lässt sich das nicht umgehen — deshalb Weg 1.
   *
   * Feste Breite/Höhe statt gar keiner Angabe: ohne das öffnen die
   * meisten Browser einen neuen Tab, kein eigenes Fenster - genau das
   * Gegenteil von "nebeneinander legen".
   */
  var GOOGLE_KI_FENSTER = 'mkGoogleKi';
  var KI_ANTWORT_MS = 1200;   // so lange wartet die App auf die Erweiterung
  var kiSeq = 0;

  function googleKiFrage(c) {
    return '„' + c.title + '“ von ' + c.artist + ': Wann wurde dieser Song '
         + 'erstveröffentlicht? Gefragt ist das Erscheinungsdatum (Pub date) '
         + 'der Originalaufnahme, also Datum und Jahr der ersten '
         + 'Veröffentlichung, nicht das einer Compilation, eines Remasters, '
         + 'einer Live- oder Coverversion. Bitte kurz antworten: Datum, Jahr '
         + 'und Quelle.';
  }

  function kiErweiterungDa() {
    return !!document.documentElement.dataset.mkKiFenster;
  }

  /** Weg 2: wie bisher, ein Fenster je Frage. */
  function oeffneGoogleKIFenster(url) {
    var breite = 480, hoehe = 840;
    var links = Math.max(0, (window.screen.availWidth || breite) - breite - 20);
    window.open(url, GOOGLE_KI_FENSTER,
      'noopener,width=' + breite + ',height=' + hoehe + ',left=' + links + ',top=40');
  }

  /**
   * Weg 1: die Anfrage geht per postMessage an das Inhaltsskript der
   * Erweiterung, das sie an deren Hintergrundskript weiterreicht. Die
   * Antwort kommt auf demselben Weg zurück. Kommt keine (Erweiterung
   * gerade neu geladen, Seite noch mit altem Skript), öffnet die App
   * nach KI_ANTWORT_MS auf dem alten Weg — der Klick liegt dann noch
   * innerhalb der Frist, in der Chrome window.open() zulässt.
   */
  function kiUeberErweiterung(url) {
    var id = 'ki' + (++kiSeq) + '_' + Date.now();
    var fertig = false;

    function ende(ok) {
      if (fertig) { return; }
      fertig = true;
      window.removeEventListener('message', hoere);
      clearTimeout(uhr);
      if (!ok) { oeffneGoogleKIFenster(url); }
    }
    function hoere(e) {
      if (e.source !== window || !e.data || e.data.mkKiAntwort !== id) { return; }
      ende(!!e.data.ok);
    }

    var uhr = setTimeout(function () { ende(false); }, KI_ANTWORT_MS);
    window.addEventListener('message', hoere);

    window.postMessage({
      mkKiAnfrage: id,
      url: url,
      // Bildschirmmaße für die Platzierung des Fensters. availLeft/-Top
      // gibt es in Chrome; bei einem zweiten Bildschirm sind sie nicht 0.
      geo: {
        availLeft:   window.screen.availLeft || 0,
        availTop:    window.screen.availTop || 0,
        availWidth:  window.screen.availWidth || 0,
        availHeight: window.screen.availHeight || 0
      }
    }, window.location.origin);
  }

  function frageGoogleKI(c) {
    var url = 'https://www.google.com/search?q=' + encodeURIComponent(googleKiFrage(c))
            + '&udm=50';
    if (kiErweiterungDa()) { kiUeberErweiterung(url); }
    else { oeffneGoogleKIFenster(url); }
  }

  /** Kleiner Baustein: beschrifteter Kasten in der Quellenzeile. */
  function quellChip(text, klasse) {
    var el = document.createElement('span');
    el.className = 'qc' + (klasse ? ' ' + klasse : '');
    el.textContent = text;
    return el;
  }

  /** Dasselbe als Knopf: anklicken übernimmt das Jahr dieser Quelle. */
  function quellKnopf(text, klasse) {
    var el = document.createElement('button');
    el.type = 'button';
    el.className = 'qc qc--klick' + (klasse ? ' ' + klasse : '');
    el.textContent = text;
    return el;
  }

  /**
   * Schreibt Text in ein Element und hebt Jahreszahlen hervor.
   *
   * Bewusst ohne innerHTML: der Text kommt aus der Wikipedia. Die
   * Stücke werden einzeln als Textknoten gesetzt, dazwischen die
   * Jahre als <mark>. Fremder Text kann so gar nicht ausgewertet
   * werden, egal was drinsteht.
   */
  function setzeMitJahren(el, text) {
    var re = /(?:^|\D)((?:1[89]|20)\d{2})(?!\d)/g;
    var max = new Date().getFullYear() + 1;
    var pos = 0, m;

    while ((m = re.exec(text)) !== null) {
      var y = parseInt(m[1], 10);
      if (y < 1800 || y > max) { continue; }
      var start = m.index + m[0].length - m[1].length;
      if (start > pos) { el.appendChild(document.createTextNode(text.slice(pos, start))); }
      var mk = document.createElement('mark');
      mk.textContent = m[1];
      el.appendChild(mk);
      pos = start + m[1].length;
    }
    if (pos < text.length) { el.appendChild(document.createTextNode(text.slice(pos))); }
  }

  /**
   * Der aufgeklappte Bereich. Wird als DOM gebaut, nicht als HTML-Text:
   * hier landen Sätze aus der Wikipedia, und fremder Text gehört nicht
   * in innerHTML — auch nicht gesäubert. textContent kann gar nicht
   * ausgewertet werden.
   */
  function detailZeile(c, i) {
    var tr = document.createElement('tr');
    tr.className = 'det';
    var td = document.createElement('td');
    td.colSpan = 7;
    tr.appendChild(td);

    var box = document.createElement('div');
    box.className = 'det__b';
    td.appendChild(box);

    // Woher das Jahr im Feld unten stammt, für die Quellenstatistik:
    // 'wikipedia', sobald es per Knopf aus den Wikipedia-Jahren kam,
    // 'manuell' sobald jemand selbst tippt.
    var herkunft = 'manuell';

    /* --- Kopf: wonach überhaupt gesucht wurde --- */
    var h = document.createElement('div');
    h.className = 'det__h';
    var ht = document.createElement('div');
    ht.className = 'det__t';
    ht.textContent = c.title;
    var ha = document.createElement('div');
    ha.className = 'det__a';
    ha.textContent = c.artist;
    h.appendChild(ht); h.appendChild(ha);
    box.appendChild(h);

    /* --- Was die Quellen sagen --- */
    var lq = document.createElement('div');
    lq.className = 'det__l';
    lq.textContent = 'Was die Quellen sagen';
    box.appendChild(lq);

    var qz = document.createElement('div');
    qz.className = 'det__q';
    var namen = { spotify: 'Spotify', itunes: 'iTunes',
                  musicbrainz: 'MusicBrainz', discogs: 'Discogs' };
    ['spotify', 'itunes', 'musicbrainz', 'discogs'].forEach(function (k) {
      var y = (c.sources || {})[k];
      if (!y) {
        // Eine Quelle, die nichts geliefert hat, wird benannt und nicht
        // weggelassen: sonst sieht „nicht gefragt“ aus wie „nichts
        // gefunden“, und das ist ein Unterschied.
        qz.appendChild(quellChip(namen[k] + ' —', 'qc--leer'));
        return;
      }

      // Anklicken übernimmt das Jahr dieser Quelle sofort und klappt die
      // Zeile zu. Rückgängig macht es „wieder automatisch“.
      var kn = quellKnopf(namen[k] + ' ' + y, c.year === parseInt(y, 10) ? 'qc--aktiv' : '');
      kn.title = 'Dieses Jahr übernehmen';
      kn.addEventListener('click', function () {
        if (!waehleJahr(c, parseInt(y, 10), k)) { return; }
        offen[i] = false;
        renderRows(); renderDecades(); updatePrintInfo();
      });
      qz.appendChild(kn);
    });
    if (c.spread > 0) {
      qz.appendChild(quellChip('Spanne ' + c.spread + (c.spread === 1 ? ' Jahr' : ' Jahre'), 'qc--warn'));
    }
    if (c.manual) {
      qz.appendChild(quellChip(c.autoStatus
        ? 'von Hand gesetzt, vorher: ' + label(c.autoStatus)
        : 'von Hand gesetzt', 'qc--hand'));
    }
    box.appendChild(qz);

    /* --- Wikipedia --- */
    var w = document.createElement('div');
    w.className = 'det__w';
    box.appendChild(w);

    var btnRow = document.createElement('div');
    btnRow.className = 'det__btnrow';
    w.appendChild(btnRow);

    // Bleibt unabhängig vom Wikipedia-Zustand sichtbar: kein Netzzugriff
    // gegen die eigene Bremse, also kein Grund, den Knopf verschwinden
    // zu lassen, sobald einmal bei Wikipedia nachgesehen wurde. Zuerst
    // eingefügt, aber per CSS (row-reverse) rechts von „bei Wikipedia
    // nachsehen“ — der Wikipedia-Knopf verschwindet nach dem ersten
    // Klick, der Google-Knopf soll seinen Platz nicht wechseln.
    var gkn = document.createElement('button');
    gkn.type = 'button';
    gkn.className = 'btn btn--ghost btn--s';
    gkn.textContent = 'Google KI fragen';
    gkn.title = kiErweiterungDa()
      ? 'Fragt nach dem Erscheinungsdatum — immer im selben Fenster'
      : 'Fragt nach dem Erscheinungsdatum — öffnet jedes Mal ein neues Fenster';
    gkn.addEventListener('click', function () { frageGoogleKI(c); });
    btnRow.appendChild(gkn);

    var z = wiki[i];
    if (!z) {
      var kn = document.createElement('button');
      kn.type = 'button';
      kn.className = 'btn btn--ghost btn--s';
      kn.textContent = 'bei Wikipedia nachsehen';
      kn.addEventListener('click', function () { frageWiki(i, c); });
      btnRow.insertBefore(kn, gkn);
    } else if (z.state === 'laeuft') {
      var lauf = document.createElement('div');
      lauf.className = 'det__n';
      lauf.textContent = 'wird nachgeschlagen …';
      w.appendChild(lauf);
    } else if (z.state === 'fehler') {
      var fe = document.createElement('div');
      fe.className = 'det__n det__n--bad';
      fe.textContent = z.text;
      w.appendChild(fe);
    } else if (!z.hits.length) {
      var kt = document.createElement('div');
      kt.className = 'det__n';
      kt.textContent = 'Kein Artikel gefunden. Das Jahr muss von Hand eingetragen werden.';
      w.appendChild(kt);
    } else {
      var lw = document.createElement('div');
      lw.className = 'det__l';
      lw.textContent = 'Wikipedia';
      w.appendChild(lw);

      z.hits.forEach(function (hit) {
        var tr2 = document.createElement('div');
        tr2.className = 'det__wi';

        var kopf = document.createElement('div');
        kopf.className = 'det__wt';
        var a = document.createElement('a');
        a.href = hit.url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.textContent = hit.title;
        kopf.appendChild(a);
        tr2.appendChild(kopf);

        var txt = document.createElement('div');
        txt.className = 'det__wx';
        // Die Einleitung kann mehrere Sätze lang sein. Damit man die
        // Jahre beim Überfliegen findet, werden sie hervorgehoben —
        // per DOM, nicht per innerHTML: hier steht fremder Text.
        setzeMitJahren(txt, hit.text);
        tr2.appendChild(txt);

        if (hit.years && hit.years.length) {
          var jz = document.createElement('div');
          jz.className = 'det__wj';
          var jl = document.createElement('span');
          jl.className = 'det__wl';
          jl.textContent = 'gefundene Jahre';
          jz.appendChild(jl);

          // Unsortiert und ungewichtet. Bei „Love Is All Around“ nennt
          // der Ausschnitt 1967, 1994 und nochmal 1967 — richtig für
          // die Karte ist 1994. Jede Regel „die erste gewinnt“ oder
          // „die älteste gewinnt“ läge hier daneben. Der Satz darüber
          // sagt dem Lesenden, welches Jahr wozu gehört.
          hit.years.forEach(function (y) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn--ghost btn--s jahr';
            b.textContent = y;
            b.addEventListener('click', function () {
              var f = box.querySelector('.det__y');
              f.value = y;
              herkunft = 'wikipedia';
              f.focus();
            });
            jz.appendChild(b);
          });
          tr2.appendChild(jz);
        }

        w.appendChild(tr2);
      });

      var lz = document.createElement('div');
      lz.className = 'det__cc';
      lz.textContent = 'Textausschnitte aus Wikipedia, CC BY-SA 4.0';
      w.appendChild(lz);
    }

    /* --- Jahr setzen --- */
    var f = document.createElement('div');
    f.className = 'det__f';

    var fl = document.createElement('span');
    fl.className = 'det__wl';
    fl.textContent = 'Jahr';
    f.appendChild(fl);

    var inp = document.createElement('input');
    inp.type = 'number';
    inp.className = 'det__y';
    inp.min = JAHR_MIN;
    inp.max = jahrMax();
    inp.value = c.year || '';
    f.appendChild(inp);

    var warn = document.createElement('span');
    warn.className = 'det__err';
    warn.hidden = true;
    f.appendChild(warn);

    var ok = document.createElement('button');
    ok.type = 'button';
    ok.className = 'btn btn--s';
    ok.textContent = 'Übernehmen';
    ok.addEventListener('click', function () {
      var y = parseInt(inp.value, 10);
      if (!waehleJahr(c, y, herkunft)) {
        warn.textContent = 'Jahr zwischen ' + JAHR_MIN + ' und ' + jahrMax() + ' eintragen.';
        warn.hidden = false;
        return;
      }
      offen[i] = false;
      renderRows(); renderDecades(); updatePrintInfo();
    });
    f.appendChild(ok);

    inp.addEventListener('input', function () { warn.hidden = true; herkunft = 'manuell'; });

    if (c.manual) {
      var zur = document.createElement('button');
      zur.type = 'button';
      zur.className = 'btn btn--ghost btn--s';
      zur.textContent = 'wieder automatisch';
      zur.addEventListener('click', function () {
        statSenden(statRumpf('zurueck', c, c.year));
        loeseJahr(c);
        renderRows(); renderDecades(); updatePrintInfo();
      });
      f.appendChild(zur);
    }

    box.appendChild(f);
    return tr;
  }

  function renderRows() {
    renderProgress();
    var tb = $('rows');
    tb.textContent = '';

    deck.cards.forEach(function (c, i) {
      var flagged = ['conflict', 'thin', 'unconfirmed', 'missing', 'error'].indexOf(c.status) >= 0;
      if (filter === 'flagged' && !flagged) { return; }
      if (filter === 'ok' && c.status !== 'ok') { return; }

      var tr = document.createElement('tr');
      tr.className = 'st-' + c.status + (offen[i] ? ' is-offen' : '');

      var src = '';
      Object.keys(c.sources || {}).forEach(function (k) {
        src += '<span class="src src--' + k + '">' + c.sources[k] + '</span>';
      });
      if (c.spread > 0) { src += '<span class="spread">Δ' + c.spread + '</span>'; }

      tr.innerHTML =
        '<td class="c-num">' + (i + 1) + '</td>' +
        '<td class="c-t"><span class="tr-a"></span><span class="tr-t"></span>' +
          (c.sid ? '' : '<span class="tr-alt">ohne Spotify-Verweis — scanbar, aber nicht abspielbar</span>') +
          '<span class="tr-x" aria-hidden="true"></span>' +
        '</td>' +
        '<td class="c-year"><input type="number" class="ybox' + (c.manual ? ' is-manual' : '') +
          '" value="' + (c.year || '') + '" min="1900" max="' + (new Date().getFullYear() + 1) + '"></td>' +
        '<td class="c-src">' + (src || '<span class="src src--none">—</span>') + '</td>' +
        '<td class="c-clip">' + clipZelle(c) + '</td>' +
        '<td class="c-st"><span class="tag tag--' + (c.manual ? 'manual' : c.status) + '">' +
          (c.manual ? 'von Hand' : label(c.status)) + '</span></td>' +
        '<td class="c-inc"><input type="checkbox"' + (c.include ? ' checked' : '') + '></td>';

      tr.querySelector('.tr-a').textContent = c.artist;
      tr.querySelector('.tr-t').textContent = c.title;

      var zelle = tr.querySelector('.c-t');
      zelle.title = 'Anklicken: Quellen, Wikipedia, Jahr von Hand';
      zelle.addEventListener('click', function () {
        offen[i] = !offen[i];
        renderRows();
      });

      // Das kleine Feld in der Zeile bleibt vorerst — es geht aber
      // durch dieselbe Funktion wie die Aufklappzeile, damit sich die
      // beiden Wege nicht auseinanderentwickeln. Ob es bestehen bleibt,
      // ist für eine spätere Version vertagt.
      tr.querySelector('.ybox').addEventListener('change', function () {
        if (waehleJahr(c, parseInt(this.value, 10), 'manuell')) {
          this.classList.add('is-manual');
          renderProgress(); renderDecades(); updatePrintInfo();
        }
      });
      tr.querySelector('.c-inc input').addEventListener('change', function () {
        c.include = this.checked;
        save(); updatePrintInfo();
      });

      tb.appendChild(tr);
      if (offen[i]) { tb.appendChild(detailZeile(c, i)); }
    });
  }

  function label(s) {
    return { ok: 'geprüft', conflict: 'Quellen uneinig', thin: 'nur eine Quelle',
             unconfirmed: 'unbestätigt', missing: 'kein Jahr',
             error: 'Quelle nicht erreichbar', pending: 'offen' }[s] || s;
  }

  function renderDecades() {
    var b = {};
    deck.cards.forEach(function (c) {
      if (!c.include || !c.year) { return; }
      var d = Math.floor(c.year / 10) * 10;
      b[d] = (b[d] || 0) + 1;
    });
    var keys = Object.keys(b).sort();
    $('decadePanel').hidden = !keys.length;
    if (!keys.length) { return; }

    var max = Math.max.apply(null, keys.map(function (k) { return b[k]; }));
    var host = $('decades');
    host.textContent = '';
    keys.forEach(function (k) {
      var col = document.createElement('div');
      col.className = 'decades__c';
      col.style.setProperty('--h', Math.round(100 * b[k] / max) + '%');
      col.innerHTML = '<span class="decades__n">' + b[k] + '</span>'
                    + '<span class="decades__b"></span>'
                    + '<span class="decades__l">' + String(k).slice(2) + '</span>';
      col.title = k + 'er: ' + b[k];
      host.appendChild(col);
    });
  }

  /* ==================================================================
   * Drucken
   * ================================================================ */

  var COLS = 3, PER = 12;

  /*
   * Unterhalb dieser Länge wird eine Vorschau als zu kurz markiert.
   * Gemessen an vier Titeln: der Regelfall sind 29,7 Sekunden, die
   * beiden im Spiel als „bricht ab“ gemeldeten hatten 16,7 und 16,1.
   * Ob sechzehn Sekunden für einen bestimmten Titel reichen, entscheidet
   * niemand außer dem Spielleiter — deshalb wird nur markiert und nichts
   * automatisch abgewählt.
   */
  var CLIP_KURZ_MS = 25000;

  /** Sekunden für die Anzeige, oder null wenn noch nie gehört. */
  function clipSek(c) {
    return c.clipMs ? Math.round(c.clipMs / 1000) : null;
  }

  function printable() {
    return deck.cards.filter(function (c) { return c.include && c.year; });
  }

  /** Soll die Textkennung mit in den QR? Steuert die Größe des Codes. */
  function withText() {
    var box = $('qrText');
    return box ? box.checked : true;
  }

  /**
   * Der Inhalt eines Karten-QR. Gibt null zurück, wenn die Karte gar
   * keine Kennung trägt — dann wird statt eines Codes ein Strich gedruckt.
   *
   * Interpret und Titel werden vorher bereinigt: „- 2011 Remaster“ im
   * QR wäre für jede Suche eher hinderlich, und der Platz ist knapp.
   */
  function fragmentFor(c) {
    try {
      return window.CardId.encode({
        spotifyId: c.sid || '',
        isrc: c.isrc || '',
        durationMs: c.durMs || 0,
        artist: window.Sources.primaryArtist(c.artist || ''),
        title: window.Sources.cleanTitle(c.title || '')
      }, withText());
    } catch (e) {
      return null;
    }
  }

  /**
   * Kleinste QR-Version, die so viele Bytes bei Fehlerkorrektur M fasst.
   * Dient nur der Anzeige: die Modulbreite entscheidet darüber, ob der
   * Code auf 40 mm gedruckt noch sicher gelesen wird.
   */
  var QR_M_CAPACITY = [14, 26, 42, 62, 84, 106, 122, 152, 180, 213];

  function qrVersion(len) {
    for (var i = 0; i < QR_M_CAPACITY.length; i++) {
      if (len <= QR_M_CAPACITY[i]) { return i + 1; }
    }
    return QR_M_CAPACITY.length + 1;
  }

  function updatePrintInfo() {
    var p = printable();
    var noQr = 0, longest = 0;

    p.forEach(function (c) {
      var f = fragmentFor(c);
      if (!f) { noQr++; return; }
      longest = Math.max(longest, (BASE + '/p.php#' + f).length);
    });

    var txt = p.length + ' Karten auf ' + (Math.ceil(p.length / PER) * 2) + ' Seiten.';
    if (noQr) {
      txt += ' ' + noQr + ' davon ohne QR-Code, weil weder Spotify-Verweis '
           + 'noch Interpret und Titel vorliegen.';
    }

    // Unbestätigte Jahre sind der teuerste Fehler, den dieser Bogen
    // machen kann: er ist unauffällig. Deshalb steht der Hinweis vor
    // dem Druck und nicht nur in der Prüfliste.
    var unbest = p.filter(function (c) { return c.status === 'unconfirmed'; }).length;
    if (unbest) {
      txt += ' ' + unbest + (unbest === 1 ? ' Karte trägt ein unbestätigtes Jahr'
                                          : ' Karten tragen ein unbestätigtes Jahr')
           + ' — ohne MusicBrainz abgeglichen, also möglicherweise das Jahr einer '
           + 'Wiederveröffentlichung. Ein Lauf über „Prüfen“ klärt das.';
    }

    // Karten, die allein an Spotify hängen. Das ist der eigentliche
    // Hinweis vor dem Druck: eine solche Karte lässt sich später nicht
    // mehr retten, wenn der Titel dort verschwindet.
    var weak = window.CardId.audit(p, withText());
    if (weak.length) {
      txt += ' ' + weak.length + (weak.length === 1 ? ' Karte hängt' : ' Karten hängen')
           + ' allein an Spotify — verschwindet der Titel dort, ist sie nicht mehr '
           + 'abspielbar. Ein Lauf über „Prüfen“ holt oft noch einen ISRC nach.';
    }

    if (longest) {
      var v = qrVersion(longest);
      var mm = 40 / (4 * v + 17);
      txt += ' Größter Code: Version ' + v + ', ' + mm.toFixed(2) + ' mm je Modul.';
      if (mm < 0.8) {
        txt += ' Das ist fein — vor der ganzen Auflage einen Bogen probeweise '
             + 'drucken und scannen.';
      }
    }

    $('printInfo').textContent = txt;

    var neu = p.filter(function (c) { return !c.printed; });
    $('buildSheetNew').disabled = !neu.length;
    $('printBtn').disabled = !p.length;
  }

  /**
   * Vierstellige Deck-Kennung. Alphabet nach Crockford: keine 0/O, 1/I/L,
   * kein U — auf einer 62mm-Karte von Hand abgelesen leicht verwechselt.
   * 32 Zeichen, vier Stellen macht gut eine Million mögliche Kennungen.
   * Kein Anspruch auf globale Eindeutigkeit wie eine UUID — nur genug
   * Streuung, um ein paar physische Decks im selben Haushalt oder
   * Freundeskreis auseinanderzuhalten, falls mal Karten durcheinander-
   * geraten.
   *
   * 32 teilt 256 ohne Rest — kein Modulo-Bias durch den Bytewert.
   */
  var DECKID_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

  function neueDeckId() {
    var buf = new Uint8Array(4);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(buf);
    } else {
      for (var i = 0; i < 4; i++) { buf[i] = Math.floor(Math.random() * 256); }
    }
    var out = '';
    for (var j = 0; j < 4; j++) { out += DECKID_ALPHABET[buf[j] % 32]; }
    return out;
  }

  /** Kleine Kennzeile im oberen Rand jedes Bogens — Vorder- wie Rückseite. */
  function blattkopf() {
    var k = document.createElement('p');
    k.className = 'sheet__head';
    k.textContent = 'Deck ' + (deck.deckId || '');
    return k;
  }

  /**
   * Baut den Bogen für eine gegebene Kartenliste — gemeinsame Grundlage
   * für „Bogen erzeugen“ (alle druckbaren Karten) und „Nur neue Karten
   * drucken“ (nur die, die noch nie auf einem Bogen waren). Markiert am
   * Ende alle enthaltenen Karten als gedruckt.
   */
  function baueBogen(cards, druckenDanach) {
    var host = $('sheets');
    host.textContent = '';

    // Die Kennung entsteht beim ersten Druck und bleibt danach fest —
    // sie identifiziert das physische Deck auf dem Papier, nicht die
    // gerade aktuellen Stand im Browser. Ein späterer Nachdruck mit
    // geänderten oder ergänzten Karten bekommt absichtlich keine neue
    // Kennung; sonst würden zwei Bögen desselben Decks unterschiedliche
    // Kennungen tragen.
    if (!deck.deckId) {
      deck.deckId = neueDeckId();
    }

    for (var p = 0; p < cards.length; p += PER) {
      var page = cards.slice(p, p + PER);

      var front = document.createElement('section');
      front.className = 'sheet';
      front.appendChild(blattkopf());
      page.forEach(function (c) {
        var el = document.createElement('article');
        el.className = 'card card--front';
        var qr = document.createElement('div');
        qr.className = 'qr';
        el.appendChild(qr);
        var did = document.createElement('p');
        did.className = 'card__deck';
        did.textContent = deck.deckId || '';
        el.appendChild(did);
        front.appendChild(el);
        var frag = fragmentFor(c);
        if (frag) {
          // Alles hinter dem Doppelkreuz bleibt im Browser — Fragmente
          // schickt kein Browser an den Server. Der Server erfährt also
          // weiterhin nicht, welche Karte gescannt wurde, obwohl jetzt
          // mehr als nur die Spotify-Kennung darin steht.
          new QRCode(qr, { text: BASE + '/p.php#' + frag, width: 150, height: 150,
                           correctLevel: QRCode.CorrectLevel.M });
        } else {
          qr.textContent = '—';
          qr.className = 'qr qr--none';
        }
      });
      pad(front, page.length);
      host.appendChild(front);

      var back = document.createElement('section');
      back.className = 'sheet';
      back.appendChild(blattkopf());
      mirror(page).forEach(function (c) {
        var el = document.createElement('article');
        if (!c) { el.className = 'card card--blank'; back.appendChild(el); return; }
        el.className = 'card card--back';
        var a = document.createElement('p'); a.className = 'card__artist'; a.textContent = c.artist;
        var y = document.createElement('p'); y.className = 'card__year';   y.textContent = c.year;
        var t = document.createElement('p'); t.className = 'card__title';  t.textContent = c.title;
        el.appendChild(a); el.appendChild(y); el.appendChild(t);
        back.appendChild(el);
      });
      host.appendChild(back);
    }

    cards.forEach(function (c) { c.printed = true; });
    save();

    updatePrintInfo();
    msg('printInfo', '', '');
    $('printInfo').textContent += ' Bogen erzeugt. Deck-Kennung: ' + deck.deckId + '.';

    // #sheets ist nur für den Druckdialog gedacht (display:none in
    // app.css, sichtbar nur über @media print) — es gibt also nie eine
    // Bildschirm-Vorschau, die einen eigenen Zwischenschritt vor dem
    // Drucken rechtfertigen würde. Erzeugen und Drucken sind deshalb
    // ein Klick.
    if (druckenDanach) { window.print(); }
  }

  /**
   * Beide Buttons teilen sich dasselbe Muster: sofort eine Meldung
   * setzen, den eigentlichen (synchronen) Lauf einen Tick später starten,
   * damit der Browser die Meldung vorher noch malen kann.
   */
  function starteBogen(cards, druckenDanach) {
    if (!cards.length) { $('sheets').textContent = ''; updatePrintInfo(); return; }
    msg('printInfo', 'Wird erzeugt …');

    // setTimeout(fn, 0) reicht nicht zuverlässig: das garantiert nur
    // einen neuen Tick im Event-Loop, aber keinen Repaint davor — je
    // nach Browser lief die Meldung so nur ganz kurz oder gar nicht
    // sichtbar auf, bevor der lange synchrone Bogenbau sie sofort
    // wieder überschrieb. Zwei verschachtelte requestAnimationFrame
    // garantieren dagegen: der erste Frame malt die Meldung tatsächlich,
    // erst im zweiten beginnt der eigentliche blockierende Lauf.
    requestAnimationFrame(function () {
      requestAnimationFrame(function () { baueBogen(cards, druckenDanach); });
    });
  }

  // Kein eigener „Bogen erzeugen“-Schritt mehr davor: #sheets hat nie
  // eine sichtbare Vorschau geboten, also erzeugen beide Knöpfe den
  // Bogen und öffnen den Druckdialog in einem Zug.
  $('buildSheetNew').addEventListener('click', function () {
    starteBogen(printable().filter(function (c) { return !c.printed; }), true);
  });

  $('printBtn').addEventListener('click', function () {
    starteBogen(printable(), true);
  });

  function pad(sheet, n) {
    for (var i = n; i < PER; i++) {
      var el = document.createElement('article');
      el.className = 'card card--blank';
      sheet.appendChild(el);
    }
  }

  /** Spalten pro Zeile spiegeln, damit die Rückseite beim Wenden passt. */
  function mirror(page) {
    var full = page.slice();
    while (full.length < PER) { full.push(null); }
    var out = [];
    for (var r = 0; r < full.length; r += COLS) {
      out = out.concat(full.slice(r, r + COLS).reverse());
    }
    return out;
  }

  // Der Schalter ändert die Größe jedes Codes. Ein eigenes „Bogen neu
  // erzeugen“ braucht es dafür nicht mehr — beide Druck-Knöpfe bauen
  // bei jedem Klick ohnehin frisch aus dem aktuellen Stand, die
  // Warnung zur Modulgröße in updatePrintInfo() liest withText() schon
  // live mit.
  $('qrText').addEventListener('change', function () {
    updatePrintInfo();
  });

  /* ==================================================================
   * Testen
   *
   * Kein Ersatz für den Druckbogen, sondern ein Testlauf davor: dieselbe
   * QR-Erzeugung wie in baueBogen oben, nur auf dem Bildschirm statt
   * auf Papier, damit sich jede Karte einzeln mit dem Handy scannen und
   * gegen Interpret/Titel/Jahr abgleichen lässt, bevor Papier verbraucht
   * wird.
   *
   * Die Zählung "Karte 3 / 60" ist reine Navigationshilfe für diesen
   * Testlauf und kommt frisch aus printable() bei jedem Öffnen des Tabs.
   * Sie hat bewusst keinen Bezug zur Zahl auf der gedruckten Karte: die
   * ist schlicht die laufende Position im Array beim letzten Klick auf
   * "Bogen erzeugen" (siehe num.textContent oben) — es gibt kein
   * gespeichertes, eingefrorenes Feld, an das sich das koppeln ließe.
   */
  /**
   * "Preview zu kurz" gab es hier bis v0.6.21 als eigene Kategorie —
   * entfernt, weil sich das vom Desktop aus gar nicht zuverlässig
   * beurteilen lässt (siehe Hinweis in #testCard): ein angemeldeter
   * Desktop-Browser bekommt von Spotify ohnehin die Länge des
   * kompletten Songs, nicht die kürzere mobile Vorschau. Eine Kategorie
   * für ein Urteil, das man von hier aus gar nicht fällen kann, wäre
   * irreführend statt hilfreich.
   */
  var TEST_CATS = {
    song:      'Falscher Song',
    ton:       'Kein Ton / Preview nicht verfügbar',
    qr:        'QR nicht lesbar',
    jahr:      'Falsches Jahr',
    sonstiges: 'Sonstiges'
  };
  var TEST_CAT_KEYS = ['song', 'ton', 'qr', 'jahr', 'sonstiges'];

  var testCards = [];
  var testIdx = 0;
  var testResults = []; // { cat: 'ok' | Schlüssel aus TEST_CATS, note: string }
  var testVorhoerSid = null; // sid der Karte, die gerade probehalber läuft, sonst null

  function initTest() {
    testCards = printable();
    testIdx = 0;
    testResults = new Array(testCards.length);
    $('testSummary').hidden = true;
    var has = testCards.length > 0;
    $('testEmpty').hidden = has;
    $('testCard').hidden = !has;
    $('testActions').hidden = !has;
    $('testChips').hidden = !has;
    $('testTotal').textContent = String(testCards.length);
    if (has) { renderTestCard(); } else { $('testPos').textContent = '0'; }
  }

  function renderTestCard() {
    testVorhoerStop();
    var c = testCards[testIdx];
    $('testPos').textContent = String(testIdx + 1);
    $('testArtist').textContent = c.artist;
    $('testTitle').textContent = c.title;
    $('testYear').textContent = c.year;
    $('testNoteRow').hidden = true;
    $('testNote').value = '';
    $('testBack').disabled = (testIdx === 0);

    $('testQr').textContent = '';
    var frag = fragmentFor(c);
    if (frag) {
      new QRCode($('testQr'), { text: BASE + '/p.php#' + frag, width: 260, height: 260,
                                correctLevel: QRCode.CorrectLevel.M });
    } else {
      $('testQr').textContent = 'kein QR-Code';
    }
  }

  /** Karte i markieren und zur nächsten springen, oder Ergebnis zeigen. */
  function recordAndAdvance(cat, note) {
    testResults[testIdx] = { cat: cat, note: note || '' };
    if (testIdx + 1 >= testCards.length) {
      showTestSummary();
    } else {
      testIdx++;
      renderTestCard();
    }
  }

  /** "Sonstiges" braucht erst eine Notiz, alle anderen Kategorien nicht. */
  function chooseCat(cat) {
    if (cat === 'sonstiges') {
      $('testNoteRow').hidden = false;
      $('testNote').focus();
      return;
    }
    recordAndAdvance(cat);
  }

  function showTestSummary() {
    $('testCard').hidden = true;
    $('testActions').hidden = true;
    $('testChips').hidden = true;
    $('testNoteRow').hidden = true;

    var ok = 0, bad = 0;
    var rows = $('testSumRows');
    rows.textContent = '';
    testResults.forEach(function (r, i) {
      if (!r || r.cat === 'ok') { ok++; return; }
      bad++;
      var c = testCards[i];
      var tr = document.createElement('tr');
      var num = document.createElement('td'); num.className = 'c-num'; num.textContent = String(i + 1);
      var t = document.createElement('td'); t.textContent = c.artist + ' – ' + c.title;
      var cat = document.createElement('td'); cat.textContent = TEST_CATS[r.cat] || r.cat;
      var note = document.createElement('td'); note.textContent = r.note || '';
      tr.appendChild(num); tr.appendChild(t); tr.appendChild(cat); tr.appendChild(note);
      rows.appendChild(tr);
    });
    $('testSumOk').textContent = String(ok);
    $('testSumBad').textContent = String(bad);
    $('testSummary').hidden = false;
  }

  /**
   * Vorhören ohne Scan — spielt still im Hintergrund über den
   * unsichtbaren window.Player ab (dasselbe Embed wie „Spielen“, siehe
   * .vault in player.js), OHNE die Bühne (#stage) zu öffnen. Die Bühne
   * ist als Vollbild-Überlagerung für das eigentliche Spiel gedacht;
   * im Testen-Tab soll sich dagegen nichts am Bildschirm ändern, nur
   * Ton dazukommen. Karten ohne Spotify-Kennung bekommen denselben
   * Hinweis wie openCard() ihn schon zeigt.
   */
  /**
   * Vorhören ohne Scan — spielt still im Hintergrund, OHNE die Bühne
   * (#stage) sichtbar zu machen: #embed liegt seit v0.6.20 außerhalb
   * von #stage und funktioniert unabhängig von dessen hidden-Zustand.
   *
   * Läuft über window.Stage (nicht direkt über window.Player), sonst
   * fehlt die Sicherung aus dem echten Spiel: Stage.run() deckelt jede
   * Wiedergabe auf 30 Sekunden, auch wenn das Embed bei einem
   * angemeldeten Hörer den ganzen Titel liefern würde (siehe Kommentar
   * zu PLAY_SECS in player.js). Ein direkter Player.play()-Aufruf hat
   * genau diese Bremse in v0.6.19 versehentlich mit umgangen — wurde in
   * v0.6.20 auf einem echten Gerät bemerkt und hier korrigiert.
   *
   * window.Stage.autostart() reicht dafür nicht: die startet nur bei
   * Startart „Countdown“/„Umdrehen“, bei der Vorgabe „Tipp“ (Standard)
   * tut sie nichts, weil dort im echten Spiel erst der - hier
   * unsichtbare - Knopf gedrückt werden müsste. playNow() geht direkt
   * auf dieselbe run() wie der Tipp-Fall, unabhängig von der
   * eingestellten Startart.
   */
  /**
   * Vorhören ohne Scan — spielt still im Hintergrund über den
   * unsichtbaren window.Player ab, OHNE die Bühne (#stage) zu zeigen.
   * #embed liegt seit v0.6.20 außerhalb von #stage und funktioniert
   * unabhängig von dessen hidden-Zustand.
   *
   * v0.6.21 hatte hier testweise einen 30-Sekunden-Deckel über
   * window.Stage.playNow() eingebaut, um dieselbe Bremse wie im echten
   * Spiel zu bekommen. Wieder verworfen: der Deckel half nicht bei der
   * eigentlichen Frage ("ist die Vorschau zu kurz?"), weil ein am
   * Desktop angemeldeter Browser von Spotify ohnehin die Länge des
   * kompletten Songs als "duration" gemeldet bekommt — der Deckel
   * kappte dann bei jeder Karte gleich bei 30s, auch bei Karten mit
   * einer echt kürzeren mobilen Vorschau. Ob eine Karte auf dem Handy
   * zu kurz ist, lässt sich vom Desktop aus grundsätzlich nicht
   * zuverlässig beurteilen (siehe Hinweis in #testCard) — daher hier
   * bewusst kein Deckel mehr, einfach abspielen, was das Embed liefert.
   */
  function testVorhoerStop() {
    if (!testVorhoerSid) { return; }
    window.Player.stop();
    testVorhoerSid = null;
    var btn = $('testPlayBtn');
    if (btn) { btn.textContent = '▶ Vorhören'; }
  }

  $('testPlayBtn').addEventListener('click', function () {
    var c = testCards[testIdx];
    if (!c.sid) {
      alert(c.artist || c.title
        ? 'Für „' + [c.artist, c.title].filter(Boolean).join(' – ')
          + '“ liegt keine Spotify-Kennung vor. Abspielen geht damit noch nicht.'
        : 'Diese Karte hat keinen Spotify-Verweis und lässt sich nicht abspielen.');
      return;
    }
    if (testVorhoerSid === c.sid) { testVorhoerStop(); return; }
    window.Player.play('spotify:track:' + c.sid);
    testVorhoerSid = c.sid;
    $('testPlayBtn').textContent = '■ Stop';
  });

  $('testOk').addEventListener('click', function () { recordAndAdvance('ok'); });

  $('testBack').addEventListener('click', function () {
    if (testIdx === 0) { return; }
    testIdx--;
    renderTestCard();
  });

  $('testChips').addEventListener('click', function (e) {
    var b = e.target.closest('[data-cat]');
    if (!b) { return; }
    chooseCat(b.dataset.cat);
  });

  $('testNoteSave').addEventListener('click', function () {
    recordAndAdvance('sonstiges', $('testNote').value.trim());
  });

  $('testNote').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); $('testNoteSave').click(); }
  });

  $('testSummaryBack').addEventListener('click', function () {
    testIdx = testCards.length - 1;
    $('testSummary').hidden = true;
    $('testCard').hidden = false;
    $('testActions').hidden = false;
    $('testChips').hidden = false;
    renderTestCard();
  });

  $('testRestart').addEventListener('click', initTest);

  // Tastatur nur wirksam, solange der Tab aktiv ist und eine Karte
  // gezeigt wird — sonst würden z. B. Zifferntasten in der Prüfliste
  // ungewollt Kategorien auslösen.
  document.addEventListener('keydown', function (e) {
    if (!$('v-test').classList.contains('is-active')) { return; }
    if ($('testCard').hidden) { return; }
    var tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'textarea') { return; }
    if (e.key === 'ArrowRight' || e.key === 'Enter') { e.preventDefault(); recordAndAdvance('ok'); return; }
    if (e.key === 'ArrowLeft') { e.preventDefault(); $('testBack').click(); return; }
    var n = parseInt(e.key, 10);
    if (n >= 1 && n <= TEST_CAT_KEYS.length) { e.preventDefault(); chooseCat(TEST_CAT_KEYS[n - 1]); }
  });

  /* ==================================================================
   * Schmale Ansicht
   *
   * Aufbauen, Prüfen, Testen und Drucken brauchen Tastatur, eine breite
   * Tabelle und einen Drucker. Auf dem Telefon ist davon nichts da, und
   * ein versehentlicher Griff dorthin mitten im Spiel ist ärgerlich.
   * Unter 820 px bleibt deshalb nur die Wiedergabe übrig.
   *
   * Umgekehrt ist „Spielen“ ein reiner Handy-Vorgang (Kamera, Scannen
   * im Raum) und wird auf dem Desktop ausgeblendet — dort testet die
   * „Vorhören“-Funktion im Testen-Tab die Wiedergabe bereits ohne
   * Kamera und Scannerei.
   *
   * Die Grenze ist bewusst großzügig: ein Tablett im Hochformat soll
   * ebenfalls als Spielgerät durchgehen.
   * ================================================================ */

  var DESKTOP_VIEWS = ['build', 'check', 'print', 'test'];
  var lastDesktopView = 'build';
  var NARROW = window.matchMedia('(max-width: 819px)');

  function applyNarrow(on) {
    document.body.classList.toggle('is-narrow', on);
    DESKTOP_VIEWS.forEach(function (v) {
      var b = document.querySelector('.tabs__b[data-view="' + v + '"]');
      if (b) { b.hidden = on; }
    });
    var playBtn = document.querySelector('.tabs__b[data-view="play"]');
    if (playBtn) { playBtn.hidden = !on; }

    // Passt der aktive Tab schon zur neuen Ansicht (z. B. beim ersten
    // Laden), ist nichts weiter zu tun.
    if (document.querySelector('.tabs__b.is-active:not([hidden])')) { return; }

    var target = on ? 'play' : lastDesktopView;
    document.querySelectorAll('.tabs__b').forEach(function (x) { x.classList.remove('is-active'); });
    document.querySelectorAll('.view').forEach(function (x) { x.classList.remove('is-active'); });
    var tb = document.querySelector('.tabs__b[data-view="' + target + '"]');
    if (tb) { tb.classList.add('is-active'); }
    $('v-' + target).classList.add('is-active');
  }

  applyNarrow(NARROW.matches);

  // Erster aktiver Tab beim Laden ("build" auf dem Desktop, "play" auf
  // dem Handy, siehe applyNarrow oben) - dafuer gibt es kein
  // Klick-Ereignis auf .tabs, also hier einmal von Hand anstossen.
  if (window.Tour) {
    var initialTab = document.querySelector('.tabs__b.is-active');
    window.Tour.onView(initialTab ? initialTab.dataset.view : 'build');
  }

  // Ein Drehen des Geräts kann die Grenze überschreiten. Die Ansicht
  // zieht dann nach; der Scanner wird dabei nicht erneut gestartet.
  if (NARROW.addEventListener) {
    NARROW.addEventListener('change', function (e) { applyNarrow(e.matches); });
  }

  /* ==================================================================
   * Sichern, laden, verwerfen
   * ================================================================ */

  function download(name, text, type) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([text], { type: type }));
    a.download = name;
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
  }

  function slug() { return (deck.name || 'deck').replace(/[^A-Za-z0-9_-]+/g, '-'); }

  $('saveFile').addEventListener('click', function () {
    download(slug() + '.json', JSON.stringify(deck, null, 2), 'application/json');
  });

  $('openFile').addEventListener('click', function () { $('fileIn').click(); });

  $('fileIn').addEventListener('change', function () {
    var f = this.files[0];
    if (!f) { return; }
    f.text().then(function (t) {
      var d = JSON.parse(t);
      if (!d || !Array.isArray(d.cards)) { throw new Error('Keine Deckdatei.'); }
      deck = migrate(d); save(); header(); renderBuildStatus(); renderRows(); renderDecades(); updatePrintInfo();
      msg('buildMsg', 'Deck geladen: ' + d.cards.length + ' Titel.', 'ok');
    }).catch(function (e) {
      msg('buildMsg', 'Datei nicht lesbar: ' + e.message, 'bad');
    });
  });

  $('csvBtn').addEventListener('click', function () {
    var rows = [['Nr', 'Interpret', 'Titel', 'Jahr', 'Spotify', 'ISRC', 'Laufzeit s',
                 'Vorschau s', 'iTunes-ID', 'Status', 'Spotify-Jahr', 'MusicBrainz',
                 'iTunes', 'Spannweite', 'von Hand', 'drucken']];
    deck.cards.forEach(function (c, i) {
      rows.push([i + 1, c.artist, c.title, c.year || '',
        c.sid ? 'https://open.spotify.com/track/' + c.sid : '',
        c.isrc || '', c.durMs ? Math.round(c.durMs / 1000) : '',
        clipSek(c) === null ? '' : clipSek(c), c.itId || '',
        label(c.status),
        c.sources.spotify || '', c.sources.musicbrainz || '', c.sources.itunes || '',
        c.spread == null ? '' : c.spread, c.manual ? 'ja' : '', c.include ? 'ja' : '']);
    });
    var csv = '\uFEFF' + rows.map(function (r) {
      return r.map(function (v) { return '"' + String(v).replace(/"/g, '""') + '"'; }).join(';');
    }).join('\r\n');
    download(slug() + '.csv', csv, 'text/csv');
  });

  $('clearBtn').addEventListener('click', function () {
    if (!confirm('Das Deck wird aus diesem Browser gelöscht. Gesicherte Dateien bleiben.')) { return; }
    localStorage.removeItem(KEY);
    deck = { name: '', tol: 2, v: 4, cards: [], deckId: null, lastModified: null };
    header(); renderBuildStatus(); renderRows(); renderDecades();
    msg('buildMsg', 'Deck verworfen.', 'ok');
  });

  /* ==================================================================
   * Spielen
   * ================================================================ */

  window.Stage.init(30, 3);

  /*
   * Die Vorschaudauer kennt nur der Player, und erst beim Abspielen.
   * Also wird sie beim Hören mitgeschrieben: wer ein Deck vor dem Druck
   * durchhört, füllt die Spalte dabei nebenbei.
   *
   * Nur hier, nicht in p.php: dort liegt kein Deck, in das sich etwas
   * eintragen ließe.
   */
  window.Stage.onClip(function (uri, ms) {
    if (!ms || !uri) { return; }
    var sid = String(uri).replace('spotify:track:', '');
    var card = deck.cards.find(function (c) { return c.sid === sid; });
    if (!card || card.clipMs === ms) { return; }
    card.clipMs = ms;
    card.clipQuelle = 'gehoert';
    save();
    // Nur neu zeichnen, wenn die Liste ueberhaupt sichtbar ist - waehrend
    // des Spielens liegt die Buehne darueber.
    if ($('v-check').classList.contains('is-active')) { renderRows(); }
  });

  function openCard(card) {
    if (!card.sid) {
      // Der QR trägt inzwischen genug, um den Titel anderswo zu finden —
      // abspielen kann diese App aber bislang nur über den Spotify-Embed.
      alert(card.artist || card.title
        ? 'Für „' + [card.artist, card.title].filter(Boolean).join(' – ')
          + '“ liegt keine Spotify-Kennung vor. Abspielen geht damit noch nicht; '
          + 'die Karte bleibt aber über Interpret und Titel auffindbar.'
        : 'Diese Karte hat keinen Spotify-Verweis und lässt sich nicht abspielen.');
      return false;
    }
    $('stage').hidden = false;
    window.Stage.load('spotify:track:' + card.sid);
    window.Stage.autostart();
    return true;
  }

  $('closeStage').addEventListener('click', function () {
    window.Stage.halt();
    $('stage').hidden = true;
  });

  $('manualBtn').addEventListener('click', function () {
    var list = printable();

    // Die Nummer auf der Karte ist die Position im Druckbogen, also im
    // Deck dieses Browsers. Fehlt das Deck, gibt es nichts zuzuordnen.
    if (!list.length) {
      alert('In diesem Browser liegt kein Deck mit gedruckten Karten. '
          + 'Erst unter „Aufbauen" eines anlegen und prüfen — oder die Karte scannen, '
          + 'das geht auch ohne Deck.');
      return;
    }

    var raw = prompt('Kartennummer von der Vorderseite (1 bis ' + list.length + '):');
    if (raw === null) { return; }   // Abbruch bleibt wortlos

    var n = parseInt(raw, 10);
    if (!(n >= 1 && n <= list.length)) {
      // Vorher kehrte die Funktion hier stumm zurueck - es sah aus, als
      // sei der Knopf kaputt.
      alert('„' + raw + '" ist keine gültige Nummer. Es gibt die Karten 1 bis '
          + list.length + '.');
      return;
    }

    openCard(list[n - 1]);
  });

  /* ---- Scanner ---- */

  var stream = null, scanning = false, detector = null, canvas = null, cctx = null;
  var video = $('video');

  function stopScan() {
    scanning = false;
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    $('scanner').hidden = true;
  }

  /**
   * Zieht das Fragment aus dem gescannten Text. Neben den eigenen Karten
   * wird weiterhin ein blanker Spotify-Track-Link akzeptiert — praktisch
   * zum Ausprobieren ohne gedruckte Karte.
   */
  function fragmentFromScan(text) {
    if (!text) { return null; }
    var m = text.match(/#(.+)$/);
    if (m) { return m[1]; }
    m = text.match(/track\/([A-Za-z0-9]{16,})/);
    return m ? m[1] : null;
  }

  function handle(text) {
    // Die Erkennung laeuft asynchron weiter, auch nachdem stopScan()
    // die Kamera abgeschaltet hat: ein bereits gestarteter detect()
    // liefert sein Ergebnis unter Umstaenden erst Sekunden spaeter nach.
    // Ohne diese Sperre lud dieselbe Karte ein zweites Mal, und
    // Stage.load() setzte mitten im Abspielen Platte und Balken zurueck.
    if (!scanning) { return; }

    var frag = fragmentFromScan(text);
    if (!frag) { $('scanMsg').textContent = 'Das ist keine Musikkarte.'; return; }

    var d;
    try {
      d = window.CardId.decode(frag);
    } catch (e) {
      $('scanMsg').textContent = e.code === 'CARD_TOO_NEW'
        ? e.message
        : 'Dieser Code ließ sich nicht lesen. Vermutlich wurde er nur teilweise erfasst.';
      return;
    }

    // Zuerst über die Spotify-Kennung suchen, dann über den ISRC. Der
    // zweite Weg greift, wenn der Titel im Deck inzwischen unter einer
    // anderen Kennung liegt — genau der Fall, für den der ISRC im Code steht.
    var idx = -1;
    if (d.spotifyId) {
      idx = deck.cards.findIndex(function (c) { return c.sid === d.spotifyId; });
    }
    if (idx < 0 && d.isrc) {
      idx = deck.cards.findIndex(function (c) {
        return c.isrc && window.CardId.isrcClean(c.isrc) === d.isrc;
      });
    }

    var card = idx >= 0 ? deck.cards[idx] : {
      sid: d.spotifyId, artist: d.artist, title: d.title, isrc: d.isrc, durMs: null
    };

    stopScan();
    openCard(card);
  }

  function frame() {
    if (!scanning) { return; }
    if (video.readyState === video.HAVE_ENOUGH_DATA) {
      if (detector) {
        detector.detect(video)
          .then(function (c) { if (scanning && c.length) { handle(c[0].rawValue); } })
          .catch(function () {});
      } else if (window.jsQR) {
        if (!canvas) {
          canvas = document.createElement('canvas');
          cctx = canvas.getContext('2d', { willReadFrequently: true });
        }
        canvas.width = video.videoWidth; canvas.height = video.videoHeight;
        cctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        var img = cctx.getImageData(0, 0, canvas.width, canvas.height);
        var res = window.jsQR(img.data, img.width, img.height);
        if (res) { handle(res.data); }
      }
    }
    requestAnimationFrame(frame);
  }

  function startScan() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert('Dieser Browser gibt die Kamera nicht frei. Nimm die Eingabe über die Nummer.');
      return;
    }
    $('stage').hidden = true;
    $('scanner').hidden = false;
    $('scanMsg').textContent = 'QR-Code der Karte ins Feld halten';

    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
      .then(function (s) {
        stream = s; video.srcObject = s;
        var pr = video.play();
        if (pr && pr.catch) { pr.catch(function () {}); }
        scanning = true;

        if ('BarcodeDetector' in window) {
          detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        }
        // Ohne BarcodeDetector (iOS-Safari) haengt alles an jsQR. Fehlt
        // die Datei, liefe die Schleife sonst stumm bis zum Abbruch --
        // genau das sieht aus wie 'der Scanner tut nichts'.
        if (!detector && !window.jsQR) {
          $('scanMsg').textContent = 'Der QR-Leser (jsQR) wurde nicht geladen. '
            + 'Ohne ihn erkennt dieser Browser keine Codes — Karte bitte über '
            + '\u00bbNummer eintippen\u00ab öffnen.';
          return;
        }
        requestAnimationFrame(frame);
      })
      .catch(function () {
        $('scanMsg').textContent = 'Kein Kamerazugriff. Auf HTTPS prüfen und die Erlaubnis erteilen.';
      });
  }

  $('scanBtn').addEventListener('click', startScan);
  $('scanClose').addEventListener('click', stopScan);
  $('againBtn').addEventListener('click', function () { window.Stage.halt(); startScan(); });

  /* ---- Start ---- */

  // Die Auswahl im Tab „Spielen“ und das Zahnrad im Player bedienen
  // dieselbe Einstellung. Beide Richtungen anschließen, sonst zeigt eine
  // von beiden einen Wert an, der gar nicht mehr gilt.
  function paintMode(v) {
    var r = document.querySelector('input[name="mode"][value="' + v + '"]');
    if (r) { r.checked = true; }
  }
  paintMode(window.Stage.getMode());
  window.Stage.onModeChange(paintMode);
  document.querySelectorAll('input[name="mode"]').forEach(function (r) {
    r.addEventListener('change', function () {
      if (this.checked) { window.Stage.setMode(this.value); }
    });
  });

  // Dieselbe Kopplung wie eben bei der Start-Art, fuer die
  // Spotify-Einstellung: Checkbox hier im Tab „Spielen“ und Checkbox
  // im Zahnrad teilen sich denselben localStorage-Wert.
  function paintSpotifyBtn(v) {
    var cb = document.querySelector('input[name="spotify"]');
    if (cb) { cb.checked = v; }
  }
  paintSpotifyBtn(window.Stage.spotifyBtnEnabled());
  window.Stage.onSpotifyBtnChange(paintSpotifyBtn);
  document.querySelectorAll('input[name="spotify"]').forEach(function (cb) {
    cb.addEventListener('change', function () {
      window.Stage.setSpotifyBtnEnabled(this.checked);
    });
  });

  $('name').value = deck.name;
  $('tol').value  = deck.tol;
  header();
  renderBuildStatus();
  renderRows();
  renderDecades();
  updatePrintInfo();

  // Bislang wurde deck.name nur beim Klick auf „Titel einlesen“ aus dem
  // Feld übernommen — wer den Namen nachträglich ändert, ohne erneut
  // Titel einzulesen, verlor die Änderung stillschweigend beim nächsten
  // Neuladen. Jetzt speichert schon das Verlassen des Feldes.
  $('name').addEventListener('change', function () {
    deck.name = $('name').value.trim() || deck.name;
    $('name').value = deck.name;
    save();
    header();
    renderBuildStatus();
  });

  // Auf dem Telefon ist das Scannen der einzige Grund, die Seite zu
  // öffnen — also gleich die Kamera. Verweigert der Browser sie, bleibt
  // die Meldung im Scanner stehen und „Abbrechen“ führt zurück.
  if (NARROW.matches) { startScan(); }
}());
