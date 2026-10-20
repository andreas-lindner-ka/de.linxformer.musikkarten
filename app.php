<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Cache-Control: no-cache, must-revalidate');
// Diese Datei ist nur deshalb PHP, weil BASE_URL in die Seite muss.
// Alles Weitere passiert im Browser.
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0E1016">
<title>Musikkarten</title>
<link rel="icon" href="<?= asset('assets/favicon.ico') ?>" sizes="any">
<link rel="icon" href="<?= asset('assets/favicon-32.png') ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= asset('assets/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/print.css') ?>" media="print">
</head>
<body data-base="<?= htmlspecialchars(BASE_URL) ?>"
      data-demo="<?= str_contains(BASE_URL, 'example.org') ? '1' : '0' ?>">

<header class="top no-print">
  <div class="title-row">
    <span class="mark">▎</span>
    <h1 id="deckName">Musikkarten</h1>
  </div>
  <p class="lede" id="deckMeta">Aus einer beliebigen Spotify-Playlist. Nichts davon
     wird auf dem Server gespeichert.</p>
  <nav class="tabs" id="tabs">
    <button class="tabs__b is-active" data-view="build" type="button">Aufbauen</button>
    <button class="tabs__b" data-view="check" type="button">Prüfen</button>
    <button class="tabs__b" data-view="test" type="button">Testen</button>
    <button class="tabs__b" data-view="print" type="button">Drucken</button>
    <button class="tabs__b" data-view="play" type="button">Spielen</button>
  </nav>
  <button class="btn btn--ghost btn--tour no-print" id="tourBtn" type="button"
          title="Kurze Einführung zu dieser Ansicht">?</button>
</header>

<main class="wrap no-print">

<p class="msg msg--warn" id="demoWarn" hidden>
  <code>BASE_URL</code> steht in <code>config.php</code> noch auf dem Beispielwert.
  Erst auf die eigene Adresse setzen — die QR-Codes zeigen sonst ins Leere, und
  gedruckte Karten lassen sich nicht mehr korrigieren.
</p>

<!-- ============ Aufbauen ============ -->
<section class="view is-active" id="v-build">
  <div class="panel">
    <p class="msg" id="buildStatus" hidden></p>
    <label class="field">
      <span class="field__label">Titel</span>
      <textarea id="input" rows="8" placeholder="https://open.spotify.com/playlist/…

oder einzelne Track-Links, eine pro Zeile"></textarea>
      <span class="field__hint">Über einen Playlist-Link gibt Spotify nie mehr als
        100 Titel heraus. Ist deine Playlist länger, teil sie in Spotify in Blöcke zu
        100 und lies die Teile nacheinander ein — die Karten sammeln sich an.
        Einzelne Titel gehen auch: in der Spotify-App markieren, mit
        <span data-mod>Strg</span>+C kopieren und hier einfügen. Das ist allerdings
        deutlich langsamer, weil jeder Titel einzeln geholt werden muss.</span>
    </label>

    <div class="row">
      <label class="field field--sm">
        <span class="field__label">Deckname</span>
        <input type="text" id="name" placeholder="z. B. Silvester 2026">
      </label>
      <label class="field field--sm">
        <span class="field__label">Toleranz in Jahren</span>
        <input type="number" id="tol" value="2" min="0" max="20">
      </label>
    </div>

    <button class="btn" id="loadBtn" type="button">Titel einlesen</button>
    <p class="msg" id="buildMsg" hidden></p>
  </div>

  <div class="panel panel--quiet">
    <h2>Wo die Daten liegen</h2>
    <p class="fineprint">Dein Deck bleibt in diesem Browser und auf dem gedruckten Papier.
      Der Server führt nur die Abfragen aus, die der Browser selbst nicht darf, und merkt
      sich davon einzig eine allgemeine Jahrestabelle — keine Decks, keine Zuordnung zu dir.
      Browserdaten gelöscht heißt Deck weg: vorher als Datei sichern.</p>
    <div class="actions">
      <button class="btn btn--ghost" id="saveFile" type="button">Deck sichern</button>
      <button class="btn btn--ghost" id="openFile" type="button">Deck laden</button>
      <button class="btn btn--ghost" id="csvBtn" type="button">CSV</button>
      <button class="btn btn--ghost btn--warn" id="clearBtn" type="button">Deck verwerfen</button>
    </div>
    <input type="file" id="fileIn" accept=".json,application/json" hidden>
  </div>
</section>

<!-- ============ Prüfen ============ -->
<section class="view" id="v-check">
  <div class="panel">
    <div class="head">
      <h2>Abgleich</h2>
      <span class="count"><span id="pDone">0</span> / <span id="pTotal">0</span></span>
    </div>
    <div class="bar"><div class="bar__fill" id="pBar"></div></div>
    <div class="legend">
      <span class="tag tag--ok">geprüft <b id="cOk">0</b></span>
      <span class="tag tag--conflict">uneinig <b id="cConflict">0</b></span>
      <span class="tag tag--thin">eine Quelle <b id="cThin">0</b></span>
      <span class="tag tag--unconfirmed">unbestätigt <b id="cUnconfirmed">0</b></span>
      <span class="tag tag--missing">kein Jahr <b id="cMissing">0</b></span>
    </div>
    <p class="fineprint" id="etaMsg"></p>
    <p class="msg" id="srcMsg" hidden></p>
    <label class="skip"><input type="checkbox" id="mbDirect">
      <span><b>MusicBrainz direkt aus dem Browser fragen</b> — normalerweise läuft das
      über diesen Server, weil MusicBrainz eine Kennung verlangt, die ein Browser nicht
      mitschicken darf. Direkt ist schneller und schont das Kontingent des Servers,
      wird aber häufig mit „gedrosselt“ abgewiesen.</span></label>
    <label class="skip"><input type="checkbox" id="skipMb">
      <span><b>MusicBrainz überspringen</b> — schneller, wenn die Datenbank gerade
      bockt. Solange Discogs mitläuft, bleibt eine Quelle übrig, die die
      Erstveröffentlichung kennt.</span></label>
    <label class="skip"><input type="checkbox" id="skipDg">
      <span><b>Discogs überspringen</b> — Discogs kennt über den Master Release die
      Erstausgabe und findet Jahre, bei denen iTunes um Jahrzehnte danebenliegt.
      Dafür ist es langsam: rund zweieinhalb Sekunden pro Titel, und alle Besucher
      teilen sich dieses Kontingent. Sind <b>beide</b> übersprungen, kennen Spotify
      und iTunes keine Erstveröffentlichung — bei einem Remaster nennen beide
      einträchtig dasselbe falsche Jahr, und die Titel bleiben
      <b>unbestätigt</b>.</span></label>
    <button class="btn" id="runBtn" type="button">Abgleich starten</button>
    <ul class="ticker" id="ticker"></ul>
  </div>

  <div class="panel" id="decadePanel" hidden>
    <h2>Verteilung über die Jahrzehnte</h2>
    <p class="fineprint">Das Spiel lebt von Lücken zwischen den Jahren. Häufen sich die
      Titel in einem Jahrzehnt, wird das Einsortieren zum Raten.</p>
    <div class="decades" id="decades"></div>
  </div>

  <div class="panel">
    <div class="head">
      <h2>Titel</h2>
      <nav class="filters" id="filters">
        <button class="filters__i is-active" data-f="all" type="button">alle</button>
        <button class="filters__i" data-f="flagged" type="button">zu prüfen</button>
        <button class="filters__i" data-f="ok" type="button">geprüft</button>
      </nav>
    </div>
    <table class="tracks">
      <thead><tr>
        <th class="c-num">#</th><th>Titel</th><th class="c-year">Jahr</th>
        <th class="c-src">Quellen</th><th class="c-clip" title="Länge der Spotify-Vorschau, gemessen beim Anhören">Vorschau</th>
        <th class="c-st">Status</th><th class="c-inc">drucken</th>
      </tr></thead>
      <tbody id="rows"></tbody>
    </table>
  </div>
</section>

<!-- ============ Testen ============ -->
<section class="view" id="v-test">
  <div class="panel">
    <div class="head">
      <h2>QR-Codes testen</h2>
      <span class="count"><span id="testPos">0</span> / <span id="testTotal">0</span></span>
    </div>
    <p class="fineprint">Jede Karte einzeln mit dem Handy scannen und mit Interpret,
      Titel und Jahr darunter vergleichen. Über „▶ Vorhören" lässt sich der Titel
      außerdem direkt hier im Browser anspielen, ganz ohne Handy und Scannen.
      Reihenfolge und Zählung gelten nur für diesen Testlauf am Bildschirm — mit der
      Nummer auf dem Druckbogen hat das nichts zu tun. Bei Spiegelungen auf dem
      Display hilft es, die Helligkeit hochzusetzen oder den Bildschirm leicht zu
      kippen.</p>
    <p class="fineprint"><code>→</code> oder <code>Enter</code> = OK,
      <code>←</code> = zurück, Zifferntasten 1–5 = Fehlerkategorien.</p>

    <p class="msg" id="testEmpty" hidden>Keine druckbaren Karten vorhanden — erst in
      „Prüfen“ Jahre bestätigen und Karten zum Drucken freigeben.</p>

    <div class="testCard" id="testCard" hidden>
      <div class="testCard__qr" id="testQr"></div>
      <p class="testCard__meta">
        <span id="testArtist"></span> · <b id="testYear"></b><br>
        <span id="testTitle"></span>
      </p>
      <button class="btn btn--ghost btn--s" id="testPlayBtn" type="button">▶ Vorhören</button>
      <p class="fineprint">Läuft hier am Desktop-Browser oft länger oder sogar komplett —
        auf dem Handy spielt Spotify beim Scannen einer Karte grundsätzlich nur eine
        kürzere Vorschau. Ob eine Karte dort zu kurz ist, lässt sich von hier aus
        nicht zuverlässig beurteilen.</p>
    </div>

    <div class="actions" id="testActions" hidden>
      <button class="btn btn--ghost" id="testBack" type="button">Zurück</button>
      <button class="btn" id="testOk" type="button">OK, weiter</button>
    </div>

    <div class="testChips" id="testChips" hidden>
      <span class="testChips__label">Fehler:</span>
      <button class="chip chip--warn" data-cat="song" type="button">1 · Falscher Song</button>
      <button class="chip chip--warn" data-cat="ton" type="button">2 · Kein Ton</button>
      <button class="chip chip--warn" data-cat="qr" type="button">3 · QR nicht lesbar</button>
      <button class="chip chip--warn" data-cat="jahr" type="button">4 · Falsches Jahr</button>
      <button class="chip chip--warn" data-cat="sonstiges" type="button">5 · Sonstiges</button>
    </div>

    <div id="testNoteRow" hidden>
      <label class="field field--sm">
        <span class="field__label">Kurz notieren (optional)</span>
        <input type="text" id="testNote" placeholder="was genau ist auffällig?">
      </label>
      <button class="btn btn--s" id="testNoteSave" type="button">Fehler speichern</button>
    </div>
  </div>

  <div class="panel" id="testSummary" hidden>
    <div class="head">
      <h2>Ergebnis</h2>
      <span class="count"><span id="testSumOk">0</span> OK · <span id="testSumBad">0</span> Fehler</span>
    </div>
    <table class="tracks" id="testSumTable">
      <thead><tr><th class="c-num">#</th><th>Titel</th><th>Kategorie</th><th>Notiz</th></tr></thead>
      <tbody id="testSumRows"></tbody>
    </table>
    <div class="actions">
      <button class="btn btn--ghost" id="testSummaryBack" type="button">Zurück zur letzten Karte</button>
      <button class="btn btn--ghost" id="testRestart" type="button">Neu starten</button>
    </div>
  </div>
</section>

<!-- ============ Drucken ============ -->
<section class="view" id="v-print">
  <div class="panel">
    <h2>Druckbogen</h2>
    <p class="fineprint" id="printInfo"></p>
    <p class="fineprint">Beidseitig drucken, Wendung über die <b>lange Kante</b>,
      Skalierung im Druckdialog auf 100 %. 200–300 g Karton hält am längsten.</p>

    <div class="opts">
      <label class="opt"><input type="checkbox" id="qrText" checked>
        <span><b>Interpret und Titel in den QR-Code aufnehmen</b> — die Karte bleibt
        dann auffindbar, auch wenn der Titel bei Spotify verschwindet oder das Deck
        aus diesem Browser gelöscht wurde. Der Code wird dadurch feiner. Karten mit
        ISRC brauchen das nicht und bekommen es auch nicht.</span></label>
    </div>
    <div class="actions">
      <button class="btn btn--ghost" id="buildSheetNew" type="button" disabled>Nur neue Karten drucken</button>
      <button class="btn" id="printBtn" type="button" disabled>Drucken</button>
    </div>
  </div>
</section>

<!-- ============ Spielen ============ -->
<section class="view" id="v-play">
  <div class="panel">
    <h2>Wiedergabe</h2>
    <div class="opts">
      <label class="opt"><input type="radio" name="mode" value="tap" checked>
        <span><b>Auf Tipp</b> — startet beim Druck auf die Platte</span></label>
      <label class="opt"><input type="radio" name="mode" value="countdown">
        <span><b>Countdown</b> — drei Sekunden Vorlauf zum Weglegen</span></label>
      <label class="opt"><input type="radio" name="mode" value="gyro">
        <span><b>Umdrehen</b> — startet, sobald das Display nach unten zeigt</span></label>
    </div>
    <button class="btn btn--big" id="scanBtn" type="button">Karte scannen</button>
    <button class="btn btn--ghost" id="manualBtn" type="button">Nummer eintippen</button>
    <p class="fineprint">Die Kamera braucht HTTPS und deine Erlaubnis. Titel und Jahr
      stehen auf der Kartenrückseite, nicht auf dem Bildschirm — es muss also niemand
      den DJ machen und aussetzen. Dieselbe Einstellung liegt auch hinter dem Zahnrad
      im Player, damit sie auf dem Telefon und beim Scannen einer Karte erreichbar
      bleibt.</p>
  </div>
  <div class="panel">
    <h2>Spotify</h2>
    <div class="opts">
      <label class="opt"><input type="checkbox" name="spotify">
        <span><b>In Spotify öffnen</b> — Zeigt einen Zusatz-Button für den ganzen Song
        (nur mit Premium Account empfohlen). Nur für DJs: wer ihn tippt, sieht Titel und
        Interpret sofort in Spotify — das verrät die Antwort vor dem Umdrehen der Karte.
        Nach dem Hören Spotify komplett schließen (im App-Wechsler wegwischen), sonst
        hängt beim nächsten Mal manchmal noch der alte Titel.</span></label>
    </div>
  </div>
</section>

</main>

<footer class="site-footer no-print">
  <nav class="site-footer__nav">
    <a href="index.php">Über Musikkarten</a>
    <a href="https://andreas-lindner.net/impressum.html" rel="noopener">Impressum</a>
    <a href="datenschutz.php">Datenschutz</a>
  </nav>
</footer>

<!-- Scanner -->
<section class="scanner no-print" id="scanner" hidden>
  <video id="video" playsinline muted></video>
  <div class="scanner__frame"></div>
  <p class="scanner__msg" id="scanMsg">QR-Code der Karte ins Feld halten</p>
  <button class="btn btn--ghost scanner__close" id="scanClose" type="button">Abbrechen</button>
</section>

<!-- Verdeckte Wiedergabe (siehe player.js) — bewusst AUSSERHALB von
     #stage. .vault ist über eigenes CSS (opacity, z-index, position)
     schon unsichtbar; steckte es dagegen als Kind von #stage, griff dort
     zusätzlich [hidden]{display:none!important} — dann ist auch der
     Embed selbst display:none, sobald #stage versteckt ist, und ein
     display:none-Embed spielt nicht ab. Genau das brach das stille
     Vorhören im Testen-Tab in v0.6.19: es öffnet #stage absichtlich nie
     mehr, also blieb der Embed dauerhaft unsichtbar-und-inaktiv. -->
<div class="vault" aria-hidden="true"><div id="embed"></div></div>

<!-- Abspielen -->
<section class="stage no-print" id="stage" hidden>
  <p class="stage__code" id="stageCode"></p>
  <div class="stage__mid">
    <button class="disc" id="playBtn" type="button"><span class="disc__label">Abspielen</span></button>
    <p class="stage__hint" id="hint"></p>
    <div class="clock" id="clock" hidden><span id="clockBar"></span></div>
  </div>
  <div class="stage__foot">
    <button class="btn" id="againBtn" type="button">Nächste Karte</button>
    <button class="btn btn--ghost" id="closeStage" type="button">Zurück</button>
  </div>
</section>

<!-- Druckbogen, nur beim Drucken sichtbar -->
<div id="sheets"></div>

<!-- QRCode.js und jsQR liegen seit v0.6.29 selbst auf dem Server
     (assets/vendor/), kein CDN mehr - siehe datenschutz.php. -->
<script src="<?= asset('assets/vendor/qrcode.min.js') ?>"></script>
<script src="<?= asset('assets/vendor/jsQR.min.js') ?>"></script>
<script src="<?= asset('assets/cardid.js') ?>"></script>
<!-- text.js muss vor sources.js stehen: sources.js greift beim Laden darauf zu. -->
<script src="<?= asset('assets/text.js') ?>"></script>
<script src="<?= asset('assets/sources.js') ?>"></script>
<script src="<?= asset('assets/player.js') ?>"></script>
<!-- Muss NACH player.js stehen: die Spotify-Ladeschleife ruft
     window.onSpotifyIframeApiReady genau einmal auf und prueft nicht
     nach, ob die Funktion spaeter noch entsteht. -->
<script src="https://open.spotify.com/embed/iframe-api/v1" async></script>
<script src="<?= asset('assets/tour.js') ?>"></script>
<script src="<?= asset('assets/deck.js') ?>"></script>
</body>
</html>
