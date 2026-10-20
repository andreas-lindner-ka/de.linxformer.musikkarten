<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Cache-Control: no-cache, must-revalidate');
// Reine Erklaerseite, kein deck.js noetig - bewusst leichtgewichtig,
// damit ein erster Besuch nicht gleich die ganze App laedt.
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0E1016">
<!-- Auf dem Telefon ist Scannen einer Karte der einzige Grund, die
     Hauptadresse zu öffnen - vorher landete das direkt in der App, die
     unter 820px automatisch nur "Spielen" zeigt und sofort die Kamera
     startet (siehe NARROW in assets/deck.js). Seit es diese Erklärseite
     gibt, hier derselbe Schwellwert: schmale Geräte werden sofort
     weitergeschickt, bevor überhaupt etwas gerendert wird. Der Desktop
     bekommt bewusst die Erklärung zu sehen. -->
<script>
  if (window.matchMedia && window.matchMedia('(max-width: 819px)').matches) {
    location.replace('app.php');
  }
</script>
<title>Musikkarten</title>
<meta name="description" content="Aus einer Spotify-Playlist werden druckfertige
  QR-Karten für ein Hitster-artiges Musikquiz. Läuft im eigenen Browser,
  nichts von deinem Deck landet auf dem Server.">
<link rel="icon" href="<?= asset('assets/favicon.ico') ?>" sizes="any">
<link rel="icon" href="<?= asset('assets/favicon-32.png') ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= asset('assets/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
</head>
<body>

<header class="top no-print">
  <div class="title-row">
    <span class="mark">▎</span>
    <h1>Musikkarten</h1>
  </div>
  <p class="lede">Aus einer beliebigen Spotify-Playlist werden druckfertige
    QR-Karten für ein Hitster-artiges Musikquiz — erraten wird Interpret,
    Titel und Erscheinungsjahr.</p>
</header>

<main class="wrap no-print">

  <div class="panel">
    <h2>So funktioniert's</h2>
    <ol class="intro-steps">
      <li><b>Aufbauen</b> — einen Spotify-Playlist-Link (oder einzelne
        Track-Links) einfügen, Titel einlesen.</li>
      <li><b>Prüfen</b> — das Erscheinungsjahr jedes Titels wird gegen
        mehrere Quellen abgeglichen (MusicBrainz, iTunes, Discogs,
        Wikipedia) und lässt sich von Hand korrigieren.</li>
      <li><b>Testen</b> — jede Karte einzeln vorhören oder mit dem Handy
        scannen und mit Interpret, Titel und Jahr abgleichen, bevor gedruckt
        wird.</li>
      <li><b>Drucken</b> — ein Druckbogen mit einer Karte pro Titel,
        Vorderseite QR-Code, Rückseite Interpret, Titel und Jahr.</li>
      <li><b>Spielen</b> <span class="tag tag--thin">nur auf dem Handy</span>
        — Karte scannen, raten, umdrehen. Die Spotify-Vorschau spielt
        direkt im Browser.</li>
    </ol>
    <a class="btn btn--big" href="app.php">Los geht's</a>
  </div>

  <div class="panel panel--quiet">
    <h2>Wo die Daten liegen</h2>
    <p class="fineprint">Das Deck lebt in diesem Browser und auf dem
      gedruckten Papier — der Server merkt sich nur eine allgemeine
      Jahrestabelle, keine Decks und keine Zuordnung zu dir. Mehr dazu in
      der <a href="datenschutz.php">Datenschutzerklärung</a>.</p>
  </div>

</main>

<footer class="site-footer no-print">
  <nav class="site-footer__nav">
    <a href="https://andreas-lindner.net/impressum.html" rel="noopener">Impressum</a>
    <a href="datenschutz.php">Datenschutz</a>
  </nav>
</footer>

</body>
</html>
