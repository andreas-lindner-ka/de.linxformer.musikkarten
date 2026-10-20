/**
 * Verdeckte Wiedergabe.
 *
 * Der Spotify-Embed traegt Titel und Interpret im Klartext und darf
 * deshalb nie zu sehen sein. Er liegt in .vault (ein Pixel, praktisch
 * durchsichtig, hinter allem) und wird ausschliesslich ueber die
 * iFrame-API gesteuert.
 *
 * Volle Titel gibt es hier nicht: auf Mobilgeraeten liefert das Embed
 * grundsaetzlich nur einen Ausschnitt, mit und ohne Premium.
 */
window.Player = (function () {
  'use strict';

  var api = null, ctrl = null, ready = false;
  var wanted = null, loaded = null;
  var started = false, autoplay = false;
  var onStart = null;

  /*
   * Cliplaenge und Abspielposition.
   *
   * Gemessen an vier Titeln: das Embed meldet in "duration" schlicht
   * die Laenge dessen, was es tatsaechlich abspielt.
   *
   *   angemeldeter Hoerer   223127 ms   (der ganze Titel)
   *   normaler Vorschauclip  29713 ms
   *   kurzer Vorschauclip    16692 / 16145 ms
   *
   * Die App rechnete bisher stur mit 30 Sekunden. Bei einem Clip von
   * 16 Sekunden lief der Balken danach noch vierzehn Sekunden ins
   * Leere - im Spiel sah das aus, als sei der Ton abgebrochen.
   *
   * Die erste Meldung traegt oft noch duration=0; genommen wird der
   * erste Wert groesser null, danach aendert er sich nicht mehr.
   */
  var durMs = 0;
  var lastPos = 0, lastPosAt = 0;
  var onDuration = null, onEnd = null;

  function resetTrack() {
    started = false;
    durMs = 0;
    lastPos = 0;
    lastPosAt = 0;
  }

  // Wird von der Spotify-Ladeschleife genau einmal aufgerufen. Deshalb
  // muss diese Datei VOR dem Spotify-Skript eingebunden sein.
  window.onSpotifyIframeApiReady = function (IFrameAPI) {
    api = IFrameAPI;
    if (wanted) { build(wanted); }
  };

  function build(uri) {
    if (!api || ctrl) { return; }
    var host = document.getElementById('embed');
    if (!host) { return; }

    api.createController(
      host,
      { uri: uri, width: 300, height: 80 },
      function (c) {
        ctrl   = c;
        loaded = uri;

        c.addListener('ready', function () {
          ready = true;
          if (autoplay) { autoplay = false; c.play(); }
        });

        c.addListener('playback_update', function (e) {
          var d = e.data || {};

          if (!durMs && typeof d.duration === 'number' && d.duration > 0) {
            durMs = d.duration;
            if (onDuration) { onDuration(loaded, durMs); }
          }

          if (typeof d.position === 'number' && d.position > 0) {
            lastPos   = d.position;
            lastPosAt = Date.now();
            if (!d.isPaused) {
              if (!started && onStart) { onStart(); }
              started = true;
            }
          }

          // Kurze Clips melden beim Start ein isPaused=true, BEVOR
          // ueberhaupt Ton laeuft - bei beiden gemessenen Sechzehn-
          // sekuendern gleichermassen, bei den langen nie. Wer das
          // ungeprueft als Ende nimmt, beendet die Wiedergabe nach
          // einer halben Sekunde. Ein Ende zaehlt deshalb erst, wenn
          // schon einmal eine Position groesser null da war.
          if (started && d.isPaused && onEnd) { onEnd(); }
        });

        if (autoplay) { autoplay = false; c.play(); }
      }
    );
  }

  return {
    /* Rahmen im Voraus bauen, ohne zu spielen. */
    prepare: function (uri) {
      wanted = uri;
      if (!ctrl) { build(uri); return; }
      if (loaded !== uri) { ctrl.loadUri(uri); loaded = uri; }
    },

    play: function (uri, cb) {
      wanted  = uri;
      onStart = cb || null;
      resetTrack();

      if (!ctrl) { autoplay = true; build(uri); return; }
      if (loaded !== uri) { loaded = uri; ctrl.loadUri(uri); }
      ctrl.play();
    },

    stop: function () {
      autoplay = false;
      if (ctrl) { try { ctrl.pause(); } catch (e) { /* egal */ } }
    },

    /** Cliplaenge in Millisekunden, 0 solange noch keine gemeldet wurde. */
    duration: function () { return durMs; },

    /**
     * Geschaetzte Abspielposition in Millisekunden.
     *
     * Das Embed meldet nur etwa einmal je Sekunde - der Balken bliebe
     * damit sichtbar stehen und ruckte dann weiter. Zwischen zwei
     * Meldungen wird deshalb mit der verstrichenen Zeit fortgeschrieben.
     * Verankert ist das an der letzten echten Meldung, nicht an der
     * Wanduhr ab Knopfdruck: zwischen play() und dem ersten Ton liegen
     * gemessen ein bis zwei Sekunden Vorlauf.
     */
    position: function () {
      if (!lastPosAt) { return 0; }
      return lastPos + (Date.now() - lastPosAt);
    },

    onDuration: function (fn) { onDuration = fn; },
    onEnd:      function (fn) { onEnd = fn; },

    hasStarted: function () { return started; },
    hasFrame:   function () { return !!ctrl; },
    apiLoaded:  function () { return !!api; },
    isReady:    function () { return ready; }
  };
}());

/**
 * Steuert Knopf, Uhr und die drei Startarten. Wird von index.php und
 * p.php gemeinsam benutzt.
 */
window.Stage = (function () {
  'use strict';

  var $ = function (id) { return document.getElementById(id); };
  var PLAY_SECS = 30, COUNTDOWN = 3;
  var timer = null, tick = null, current = null;
  // Countdown und Sensor liefen bisher an eigenen, nicht greifbaren
  // Handles. Wer waehrend eines Countdowns nochmal auf die Platte
  // tippte, hatte zwei davon - und der alte rief spaeter run() auf,
  // mitten in einer schon laufenden Wiedergabe. Beide werden jetzt
  // festgehalten, damit start() und stop() sie abraeumen koennen.
  var cdTimer = null, motionOff = null;

  // Bis wohin gespielt wird - PLAY_SECS, oder die Cliplaenge, wenn die
  // kuerzer ist. "ended" verhindert, dass stop() zweimal laeuft: das
  // Anhalten loest im Embed selbst ein isPaused aus, und das kaeme als
  // Ende zurueck.
  var limitMs = PLAY_SECS * 1000;
  var ended = false;
  var onClip = null;

  /* ------------------------------------------------------------------
   * Startart
   *
   * Lag früher als Radiobutton im Tab „Spielen“. Das hatte zwei Löcher:
   * p.php hat diesen Tab gar nicht — eine gescannte Karte startete also
   * immer auf Tipp, egal was eingestellt war — und auf schmalen Geräten
   * ist der Tab ausgeblendet. Die Einstellung liegt deshalb jetzt im
   * localStorage und wird über das Zahnrad in der Bühne bedient, die
   * auf beiden Seiten dieselbe ist.
   * ---------------------------------------------------------------- */

  var MODE_KEY = 'musikkarten.mode';
  var MODES = ['tap', 'countdown', 'gyro'];
  var onModeChange = null;

  var MODE_TEXT = {
    tap:       ['Auf Tipp', 'startet beim Druck auf die Platte'],
    countdown: ['Countdown', 'drei Sekunden Vorlauf zum Weglegen'],
    gyro:      ['Umdrehen', 'startet, sobald das Display nach unten zeigt']
  };

  function getMode() {
    var v;
    try { v = localStorage.getItem(MODE_KEY); } catch (e) { v = null; }
    return MODES.indexOf(v) >= 0 ? v : 'tap';
  }

  function setMode(v) {
    if (MODES.indexOf(v) < 0) { return; }
    try { localStorage.setItem(MODE_KEY, v); } catch (e) { /* privater Modus */ }
    if (typeof onModeChange === 'function') { onModeChange(v); }
  }

  function mode() { return getMode(); }

  /**
   * "In Spotify öffnen" ist per Voreinstellung unsichtbar. Wer ihn
   * antippt, sieht in Spotify sofort Titel und Interpret - das verrät
   * die Antwort vor dem Umdrehen der Karte. Gedacht nur für DJs, die
   * selbst nicht mitraten, deshalb bewusst kein Automatismus, sondern
   * eine Einstellung, die man sich aktiv holen muss.
   */
  var SPOTIFY_BTN_KEY = 'musikkarten.spotifyBtn';
  var onSpotifyBtnChange = null;

  function spotifyBtnEnabled() {
    var v;
    try { v = localStorage.getItem(SPOTIFY_BTN_KEY); } catch (e) { v = null; }
    return v === 'on';
  }

  function setSpotifyBtnEnabled(v) {
    try { localStorage.setItem(SPOTIFY_BTN_KEY, v ? 'on' : 'off'); } catch (e) { /* privater Modus */ }
    syncSpotifyBtnVisibility();
    if (typeof onSpotifyBtnChange === 'function') { onSpotifyBtnChange(v); }
  }

  function label(text) {
    var el = $('playBtn').querySelector('.disc__label');
    el.textContent = text;
  }

  /** Raeumt jede schwebende Verabredung ab: Uhr, Abschalttimer,
   *  Countdown und Sensor. */
  function clearAll() {
    clearInterval(tick);
    clearTimeout(timer);
    clearInterval(cdTimer);
    cdTimer = null;
    if (motionOff) { motionOff(); motionOff = null; }
  }

  function run() {
    // Auch hier abraeumen: run() wird nicht nur von start() erreicht,
    // sondern auch vom Countdown und vom Sensor.
    clearAll();
    ended   = false;
    limitMs = PLAY_SECS * 1000;

    var btn = $('playBtn');
    btn.classList.add('is-spinning');
    label('läuft');
    $('hint').textContent = '';
    $('clock').hidden = false;

    window.Player.play(current);

    var t0 = Date.now();
    tick = setInterval(function () {
      // Sobald die Cliplaenge bekannt ist, gilt sie - aber nie mehr als
      // die eingestellten Sekunden. Ein angemeldeter Hoerer bekommt vom
      // Embed den ganzen Titel; der soll trotzdem nach 30 Sekunden enden.
      var d = window.Player.duration();
      if (d > 0) { limitMs = Math.min(PLAY_SECS * 1000, d); }

      var pos = window.Player.position();
      $('clockBar').style.width = Math.min(100, pos / limitMs * 100) + '%';

      if (pos >= limitMs) { stop(); return; }

      if (!window.Player.hasStarted() && Date.now() - t0 > 2500) {
        $('hint').textContent = window.Player.apiLoaded()
          ? 'Kein Ton? Einmal auf den Knopf tippen — manche Browser starten '
            + 'erst nach einer zweiten Berührung. Und den Stummschalter am '
            + 'iPhone prüfen.'
          : 'Die Spotify-Wiedergabe wurde nicht geladen. Blockiert ein '
            + 'Inhaltsblocker open.spotify.com?';
      }
    }, 100);

    // Notbremse. Der Balken laeuft jetzt nach der gemeldeten Position -
    // kommt gar keine Meldung, bewegte sich sonst nichts und die
    // Wiedergabe endete nie. Der Zuschlag deckt den Vorlauf zwischen
    // play() und dem ersten Ton ab, gemessen ein bis zwei Sekunden.
    timer = setTimeout(stop, PLAY_SECS * 1000 + 10000);
  }

  function stop() {
    if (ended) { return; }
    ended = true;
    clearAll();
    window.Player.stop();
    $('playBtn').classList.remove('is-spinning');
    label('Nochmal');
    // Bewusst kein Hinweistext: Wer die Karte gerade gehört hat, weiss,
    // was zu tun ist. Das Feld behaelt seine Hoehe (min-height in der
    // CSS), damit die Platte beim Wechsel nicht springt.
    $('hint').textContent = '';
  }

  function countdown() {
    var n = COUNTDOWN;
    label(String(n));
    $('hint').textContent = 'Handy weglegen.';
    cdTimer = setInterval(function () {
      n--;
      if (n <= 0) { clearInterval(cdTimer); cdTimer = null; run(); }
      else { label(String(n)); }
    }, 1000);
  }

  function gyro() {
    $('hint').textContent = 'Handy mit dem Display nach unten legen.';
    var fired = false;
    var seen = false;

    function onMotion(e) {
      seen = true;
      var g = e.accelerationIncludingGravity;
      if (!g || fired) { return; }
      if (g.z < -7) {
        fired = true;
        if (motionOff) { motionOff(); motionOff = null; }
        run();
      }
    }

    /* Der Sensor wird ueber diesen Rueckruf wieder abgemeldet. Ohne ihn
       blieb der Zuhoerer haengen: Wer die Karte schloss und eine neue
       oeffnete, hatte danach zwei davon, und ein Umdrehen des Geraets
       startete die Wiedergabe doppelt. */
    function listen() {
      window.addEventListener('devicemotion', onMotion);
      motionOff = function () { window.removeEventListener('devicemotion', onMotion); };

      /* Chrome auf dem Desktop kennt DeviceMotionEvent, feuert aber nie -
         die Buehne haette sonst still dagestanden, bis jemand aufgibt.
         Kommt in anderthalb Sekunden kein einziges Ereignis, gibt es hier
         keinen Sensor und es laeuft wie bei „Auf Tipp". */
      setTimeout(function () {
        if (seen || fired) { return; }
        fired = true;
        if (motionOff) { motionOff(); motionOff = null; }
        $('hint').textContent = 'Dieses Gerät hat keinen Bewegungssensor — es läuft auf Tipp.';
        run();
      }, 1500);
    }

    if (typeof DeviceMotionEvent !== 'undefined'
        && typeof DeviceMotionEvent.requestPermission === 'function') {
      DeviceMotionEvent.requestPermission().then(function (s) {
        if (s === 'granted') { listen(); }
        else {
          $('hint').textContent = 'Ohne Bewegungssensor geht das nicht — es startet auf Tipp.';
          run();
        }
      }).catch(run);
    } else if (typeof DeviceMotionEvent !== 'undefined') {
      listen();
    } else {
      run();
    }
  }

  function start() {
    clearAll();
    $('clockBar').style.width = '0%';
    var m = mode();
    if (m === 'gyro') { gyro(); }
    else if (m === 'countdown') { countdown(); }
    else { run(); }
  }

  /**
   * Baut Zahnrad und Ablage in die Bühne. Bewusst in JavaScript und
   * nicht als Auszeichnung in index.php und p.php: doppelt gepflegtes
   * Markup läuft irgendwann auseinander, und dann hat eine der beiden
   * Seiten eine Einstellung, die die andere nicht kennt.
   */
  function buildSettings() {
    var stage = document.querySelector('.stage');
    if (!stage || stage.querySelector('.gear')) { return; }

    var gear = document.createElement('button');
    gear.type = 'button';
    gear.className = 'gear';
    gear.setAttribute('aria-label', 'Einstellungen');
    gear.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" '
      + 'stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'
      + '<circle cx="12" cy="12" r="3.2"/>'
      + '<path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 '
      + '1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 '
      + '19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 '
      + '.33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 '
      + '0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 '
      + '1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 '
      + '1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 '
      + '0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>';

    var sheet = document.createElement('div');
    sheet.className = 'settings';
    sheet.hidden = true;

    var html = '<div class="settings__box"><h2>Wie soll es starten?</h2><div class="opts">';
    MODES.forEach(function (m) {
      html += '<label class="opt"><input type="radio" name="stagemode" value="' + m + '">'
            + '<span><b>' + MODE_TEXT[m][0] + '</b> — ' + MODE_TEXT[m][1] + '</span></label>';
    });
    html += '</div><h2>Spotify</h2><div class="opts">'
          + '<label class="opt"><input type="checkbox" name="spotifybtn">'
          + '<span><b>In Spotify öffnen</b> — Zeigt einen Zusatz-Button für den ganzen Song '
          + '(nur mit Premium Account empfohlen). Nur für DJs: wer ihn tippt, sieht Titel und '
          + 'Interpret sofort in Spotify — das verrät die Antwort vor dem Umdrehen der Karte. '
          + 'Nach dem Hören Spotify komplett schließen (im App-Wechsler wegwischen), sonst '
          + 'hängt beim nächsten Mal manchmal noch der alte Titel.</span></label>'
          + '</div><button class="btn" type="button" data-close>Fertig</button></div>';
    sheet.innerHTML = html;

    function sync() {
      var cur = getMode();
      sheet.querySelectorAll('input[name="stagemode"]').forEach(function (r) {
        r.checked = (r.value === cur);
      });
      var sb = sheet.querySelector('input[name="spotifybtn"]');
      if (sb) { sb.checked = spotifyBtnEnabled(); }
    }

    gear.addEventListener('click', function () { sync(); sheet.hidden = false; });
    sheet.addEventListener('click', function (e) {
      // Klick auf den Hintergrund oder auf „Fertig“ schließt.
      if (e.target === sheet || e.target.hasAttribute('data-close')) { sheet.hidden = true; }
    });
    sheet.addEventListener('change', function (e) {
      if (e.target.name === 'stagemode') { setMode(e.target.value); }
      if (e.target.name === 'spotifybtn') { setSpotifyBtnEnabled(e.target.checked); }
    });

    stage.appendChild(gear);
    document.body.appendChild(sheet);
  }

  /**
   * "In Spotify öffnen" - verlinkt auf den kompletten Titel in der App
   * oder im Webplayer. Gedacht fuer den kostenlosen Account, dessen
   * Vorschauclip oft kurz oder gar nicht vorhanden ist.
   *
   * Bewusst der volle Web-Link (open.spotify.com/track/...) statt des
   * spotify:-URI-Schemas: der Link hat einen Fallback auf den Webplayer,
   * falls keine App installiert ist, waehrend das URI-Schema ohne App
   * ins Leere liefe.
   *
   * v0.6.7 hatte versuchsweise auf das URI-Schema umgestellt, in der
   * Hoffnung, ein anderer Codepfad in der Spotify-App wuerde den unten
   * beschriebenen Wackelkontakt umgehen. Getestet, half nicht - zurueck
   * auf den Weblink mit seinem Fallback.
   *
   * Bekannte Einschraenkung, die von hier aus nicht behebbar ist: kehrt
   * man aus einer pausierten (nicht beendeten) Spotify-App zu
   * Musikkarten zurueck und oeffnet danach eine andere Karte, zeigt bzw.
   * spielt Spotify manchmal weiter den alten Titel. Zuverlaessig war es
   * nur nach einem kompletten Neustart der App - den koennen wir nicht
   * auslösen, keine App darf eine andere schliessen oder neu starten,
   * das verhindert die Sandbox von iOS und Android gleichermassen.
   *
   * Bewusst ein echtes <a href>, kein per window.open() aufgerufener
   * Link, UND ohne target="_blank". Beides einzeln auf einem iPhone mit
   * installierter Spotify-App geprueft: window.open() landete
   * zuverlaessig in Safari statt in der App - das war die erste
   * Fassung. Ein echtes <a href> mit target="_blank" ebenso - das war
   * die zweite. Erst ganz ohne target, als stinknormale Navigation im
   * selben Tab, sprang iOS tatsaechlich in die App.
   *
   * Der Haken dabei: schlaegt der Universal Link doch mal fehl (App
   * nicht installiert, o.ae.), navigiert der Tab wirklich zu
   * open.spotify.com weg - die laufende Musikkarten-Seite ist dann
   * weg, bis man zurueckgeht. Bewusst in Kauf genommen: das Spiel wird
   * auf dem Handy gespielt, und dort ist die App so gut wie immer
   * installiert.
   *
   * Der eigene Player wird beim Klick gestoppt (window.Player.stop()),
   * sonst liefen kurz zwei Tonspuren gleichzeitig uebereinander. Ob in
   * der Spotify-App danach wirklich automatisch weitergespielt wird,
   * sichert Spotify nicht zu - je nach App-Version und Plattform muss
   * unter Umstaenden einmal auf Play getippt werden.
   *
   * Auszeichnung bewusst nicht in index.php und p.php, sondern hier wie
   * schon beim Zahnrad: doppelt gepflegtes Markup laeuft sonst
   * auseinander.
   *
   * Der Button selbst ist per Voreinstellung versteckt (siehe
   * spotifyBtnEnabled() weiter oben) und wird erst ueber eine explizite
   * Einstellung eingeblendet - erreichbar sowohl ueber das Zahnrad hier
   * in der Buehne als auch ueber eine gleichlautende Checkbox im Tab
   * „Spielen“ in index.php, dieselbe Kopplung wie bei der Start-Art.
   * Kein Automatismus, damit nicht aus Versehen ein mitratender Spieler
   * die Antwort vorab in Spotify sieht.
   */
  var spotifyLinkEl = null;

  function spotifyTrackUrl() {
    return current ? 'https://open.spotify.com/track/' + current.replace('spotify:track:', '') : '#';
  }

  function syncSpotifyLink() {
    if (spotifyLinkEl) { spotifyLinkEl.href = spotifyTrackUrl(); }
  }

  function syncSpotifyBtnVisibility() {
    if (spotifyLinkEl) { spotifyLinkEl.hidden = !spotifyBtnEnabled(); }
  }

  function buildSpotifyLink() {
    var foot = document.querySelector('.stage__foot');
    if (!foot || foot.querySelector('.spotifyOpen')) { return; }

    var a = document.createElement('a');
    a.className = 'btn btn--ghost spotifyOpen';
    a.textContent = 'In Spotify öffnen';
    a.href = spotifyTrackUrl();
    a.addEventListener('click', function () { window.Player.stop(); });

    foot.insertBefore(a, foot.firstChild);
    spotifyLinkEl = a;
    syncSpotifyBtnVisibility();
  }

  return {
    init: function (secs, cd) {
      PLAY_SECS = secs || 30;
      COUNTDOWN = cd || 3;
      limitMs   = PLAY_SECS * 1000;
      $('playBtn').addEventListener('click', start);

      // Der Clip kann vor der Grenze zu Ende sein - dann meldet das
      // Embed isPaused, und die Buehne haelt an, statt den Balken
      // weiterlaufen zu lassen.
      window.Player.onEnd(function () { stop(); });

      window.Player.onDuration(function (uri, ms) {
        limitMs = Math.min(PLAY_SECS * 1000, ms);
        if (onClip) { onClip(uri, ms); }
      });

      buildSettings();
      buildSpotifyLink();
    },
    load: function (uri) {
      current = uri;
      window.Player.prepare(uri);
      syncSpotifyLink();
      // Feste Beschriftung. Eine Kartennummer oder gar „Fremde Karte“
      // stand vorher über dem Spieler — beides verrät nichts über den
      // Titel, sieht aber aus wie ein Hinweis und irritiert im Spiel.
      $('stageCode').textContent = 'Linxformer Musikkarten';
      label('Abspielen');
      $('playBtn').classList.remove('is-spinning');
      $('clockBar').style.width = '0%';
      $('clock').hidden = true;
      // Auch hier kein Hinweistext. Die Spielregel steht auf der
      // Schachtel, nicht auf jeder einzelnen Karte.
      $('hint').textContent = '';
    },
    autostart: function () { if (mode() !== 'tap') { start(); } },
    halt: stop,
    /**
     * Rueckruf, sobald die Cliplaenge eines Titels feststeht. index.php
     * schreibt sie ins Deck; p.php benutzt ihn nicht - dort liegt kein
     * Deck, in das sich etwas eintragen liesse.
     */
    onClip: function (fn) { onClip = fn; },
    getMode: getMode,
    setMode: setMode,
    /** Rückruf, wenn die Startart geändert wurde — index.php hält damit
     *  seine eigene Auswahl im Tab „Spielen“ im Gleichklang. */
    onModeChange: function (fn) { onModeChange = fn; },
    spotifyBtnEnabled: spotifyBtnEnabled,
    setSpotifyBtnEnabled: setSpotifyBtnEnabled,
    /** Dasselbe Prinzip wie onModeChange, fuer die Spotify-Einstellung:
     *  index.php haelt seine eigene Checkbox im Tab „Spielen“ im
     *  Gleichklang mit der im Zahnrad. */
    onSpotifyBtnChange: function (fn) { onSpotifyBtnChange = fn; }
  };
}());
