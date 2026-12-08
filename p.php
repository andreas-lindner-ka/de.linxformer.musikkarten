<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php'; // liefert asset()
header('Cache-Control: no-cache, must-revalidate');
// Diese Seite bekommt nichts zu sehen. Die Track-Kennung steht hinter
// dem Doppelkreuz und wird von keinem Browser an den Server geschickt.
// Der Server weiss also nicht, welche Karte gescannt wurde.
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0E1016">
<meta name="robots" content="noindex">
<title>Karte</title>
<link rel="icon" href="<?= asset('assets/favicon.ico') ?>" sizes="any">
<link rel="icon" href="<?= asset('assets/favicon-32.png') ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= asset('assets/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
</head>
<body class="solo">

<section class="stage" id="stage">
  <p class="stage__code" id="stageCode"></p>
  <div class="vault" aria-hidden="true"><div id="embed"></div></div>

  <div class="stage__mid">
    <button class="disc" id="playBtn" type="button"><span class="disc__label">Abspielen</span></button>
    <p class="stage__hint" id="hint"></p>
    <div class="clock" id="clock" hidden><span id="clockBar"></span></div>
  </div>

  <div class="stage__foot">
    <p class="fineprint" id="dead" hidden>
      Dieser Titel ist bei Spotify nicht mehr verfügbar. Die Karte ist damit unbrauchbar —
      aussortieren und eine neue erzeugen.
    </p>
    <a class="btn btn--ghost" href="app.php">Zur App</a>
  </div>
</section>

<script src="<?= asset('assets/cardid.js') ?>"></script>
<script src="<?= asset('assets/player.js') ?>"></script>
<!-- Muss NACH player.js stehen, sonst laeuft der Rueckruf ins Leere. -->
<script src="https://open.spotify.com/embed/iframe-api/v1" async></script>
<script>
(function () {
  'use strict';

  var hint = document.getElementById('hint');
  var btn  = document.getElementById('playBtn');
  var dead = document.getElementById('dead');

  function bail(text) {
    hint.textContent = text;
    btn.disabled = true;
  }

  // Frueher wurde hier alles ausser Buchstaben und Ziffern weggeworfen.
  // Das ging, solange im Fragment nur die Spotify-Kennung stand; ein
  // Karte im Format v2 wuerde dabei zu Zeichensalat verschmelzen.
  var card;
  try {
    card = window.CardId.decode(location.hash);
  } catch (e) {
    bail(e.code === 'CARD_TOO_NEW'
      ? e.message
      : 'Diese Karte trägt keine lesbare Kennung. Vermutlich wurde der QR-Code '
        + 'nicht vollständig erfasst — noch einmal scannen.');
    return;
  }

  if (!card.spotifyId) {
    // Der Code traegt Interpret und Titel, aber keine Spotify-Kennung.
    // Abspielen kann diese Seite bislang nur ueber den Spotify-Embed.
    bail(card.artist || card.title
      ? 'Diese Karte verweist auf „' + [card.artist, card.title].filter(Boolean).join(' – ')
        + '“, trägt aber keine Spotify-Kennung. Abspielen geht hier noch nicht.'
      : 'Diese Karte trägt keine Kennung.');
    return;
  }

  var uri = 'spotify:track:' + card.spotifyId;

  window.Stage.init(30, 3);
  window.Stage.load(uri);
  // Den Rahmen sofort bauen, nicht erst beim Tippen: iOS gibt Ton nur
  // frei, wenn zwischen Beruehrung und play() nichts Asynchrones liegt.
  window.Player.prepare(uri);

  // Stiller Verfügbarkeitstest. Erst melden, wenn es wirklich hakt.
  fetch('api.php?a=check&id=' + encodeURIComponent(card.spotifyId))
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (!d || d.alive !== false) { return; }
      // Ob die Karte wirklich verloren ist, haengt daran, ob sie noch
      // eine zweite Kennung traegt. Bei v1-Karten steht nur die
      // Spotify-Kennung im Code - dann bleibt nur aussortieren.
      dead.textContent = card.portable
        ? 'Dieser Titel ist bei Spotify nicht mehr verfügbar. Die Karte trägt aber '
          + 'genug, um dieselbe Aufnahme anderswo zu finden — sie ist nicht verloren, '
          + 'nur hier gerade nicht abspielbar.'
        : 'Dieser Titel ist bei Spotify nicht mehr verfügbar. Diese Karte trägt keine '
          + 'zweite Kennung — aussortieren und eine neue erzeugen.';
      dead.hidden = false;
    })
    .catch(function () {});
}());
</script>
</body>
</html>
