<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Cache-Control: no-cache, must-revalidate');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0E1016">
<meta name="robots" content="noindex">
<title>Impressum – Musikkarten</title>
<link rel="icon" href="<?= asset('assets/favicon.ico') ?>" sizes="any">
<link rel="icon" href="<?= asset('assets/favicon-32.png') ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= asset('assets/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
</head>
<body>

<header class="top no-print">
  <div class="title-row">
    <span class="mark">▎</span>
    <h1>Impressum</h1>
  </div>
</header>

<main class="wrap no-print">
  <div class="panel">
    <!--
      Anbieterangaben bewusst als Bild (assets/anbieter.png, dasselbe wie
      beim Solarrechner), damit Anschrift und Telefon nicht als Text von
      Adresssammlern abgegriffen werden. Der Alt-Text nennt den Inhalt.
    -->
    <h2>Anbieter</h2>
    <p class="fineprint">Angaben nach § 5 Digitale-Dienste-Gesetz (DDG):</p>
    <img class="anb" src="<?= asset('assets/anbieter.png') ?>" width="460" height="185"
         alt="Grundstücksgemeinschaft Lindner, vertreten durch Andreas Lindner, Morgenstraße 2, 76137 Karlsruhe, Telefon (als Bild)">
    <p class="fineprint">E-Mail: <a href="mailto:info@lindner.re">info@lindner.re</a><br>
      Weitere Angaben: <a href="https://lindner.re" rel="noopener">lindner.re</a></p>

    <h2>Hinweis zum Angebot</h2>
    <p class="fineprint">Musikkarten ist ein kostenloses, privates Hilfsmittel
      ohne Gewähr. Die Erscheinungsjahre werden automatisch aus öffentlichen
      Musikdatenbanken ermittelt und können falsch sein.</p>

    <h2>Marken und Quellen</h2>
    <ul class="fineprint">
      <li>Spotify ist eine Marke der Spotify AB. Musikkarten ist kein Angebot
        von Spotify und steht in keiner Verbindung zu Spotify. Abgespielt wird
        ausschließlich über den offiziellen Spotify-Einbettungsplayer.</li>
      <li>Hitster ist eine Marke ihres Inhabers; Musikkarten steht in keiner
        Verbindung dazu.</li>
      <li>Jahresangaben aus MusicBrainz (CC0), Discogs, iTunes (Apple) und
        Wikipedia.</li>
      <li>QR-Erzeugung mit QRCode.js (MIT-Lizenz), QR-Erkennung mit jsQR
        (Apache-2.0-Lizenz).</li>
    </ul>

    <h2>Links auf fremde Seiten</h2>
    <p class="fineprint">Für Inhalte verlinkter Seiten sind deren Betreiber
      verantwortlich.</p>
  </div>
</main>

<footer class="site-footer no-print">
  <nav class="site-footer__nav">
    <a href="index.php">Musikkarten</a>
    <a href="datenschutz.php">Datenschutz</a>
  </nav>
</footer>

</body>
</html>
