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
<title>Datenschutz – Musikkarten</title>
<link rel="icon" href="<?= asset('assets/favicon.ico') ?>" sizes="any">
<link rel="icon" href="<?= asset('assets/favicon-32.png') ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= asset('assets/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
</head>
<body>

<header class="top no-print">
  <div class="title-row">
    <span class="mark">▎</span>
    <h1>Datenschutz</h1>
  </div>
</header>

<main class="wrap no-print">
  <div class="panel">
    <!--
      Stand v0.6.29. Beschreibt die Abläufe in assets/deck.js,
      assets/sources.js, assets/player.js, assets/tour.js, api.php,
      lib/ratelimit.php und lib/cache.php. Ändert sich dort etwas an
      Speicherung oder externen Abrufen, diese Seite mitziehen.
    -->
    <h2>Kurz gesagt</h2>
    <ul class="fineprint">
      <li>Kein Konto, keine Cookies, keine Statistik- oder Werbedienste.</li>
      <li>Dein Deck (Titel, Jahre, Karten) bleibt in deinem Browser.</li>
      <li>Alle Skripte und Schriften der Seite liegen auf diesem Server.
        Von außen geladen wird nur der Spotify-Player zum Abspielen.</li>
      <li>Zum Prüfen der Erscheinungsjahre werden Titel und Interpret an
        Musikdatenbanken geschickt — nie dein Deck als Ganzes.</li>
    </ul>

    <h2>Verantwortlich</h2>
    <img class="anb" src="<?= asset('assets/anbieter.png') ?>" width="460" height="185"
         alt="Grundstücksgemeinschaft Lindner, vertreten durch Andreas Lindner, Morgenstraße 2, 76137 Karlsruhe, Telefon (als Bild)">
    <p class="fineprint">E-Mail: <a href="mailto:info@lindner.re">info@lindner.re</a></p>

    <h2>Speicherung in deinem Browser</h2>
    <p class="fineprint">Das Deck speichert die App im lokalen Speicher
      deines Browsers (<code>localStorage</code>, Schlüssel
      <code>hitster.deck.v1</code>), dazu kleine Merker für Einstellungen und
      die Einführungstour (<code>musikkarten.mode</code>,
      <code>musikkarten.spotifyBtn</code>, <code>hitster.tour.seen.v1</code>).
      Diese Daten werden nicht an uns übertragen. Eine exportierte Deck-Datei
      und die gedruckten Bögen entstehen ebenfalls nur auf deinem Gerät. Du
      löschst alles über die Browsereinstellungen („Websitedaten löschen“).</p>

    <h2>Aufruf der Seite (Hosting)</h2>
    <p class="fineprint">Die Seite liegt bei der netcup GmbH, Daimlerstraße
      25, 76185 Karlsruhe. Beim Aufruf verarbeitet der Webserver technisch
      notwendige Daten: IP-Adresse, Zeitpunkt, aufgerufene Datei,
      Browserkennung und verweisende Seite. Sie dienen dem sicheren Betrieb
      und werden in Server-Protokollen nur kurz aufbewahrt. Rechtsgrundlage
      ist Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse am störungsfreien
      Betrieb). Mit netcup besteht ein Vertrag zur Auftragsverarbeitung.</p>

    <h2>Was dieser Server speichert</h2>
    <ul class="fineprint">
      <li><strong>Jahres-Tabelle:</strong> Interpret, Titel und ermitteltes
        Erscheinungsjahr, damit dieselbe Frage nicht jedes Mal neu an die
        Datenbanken geht. Gemeinsam für alle Nutzer, ohne Bezug zu einer
        Person oder einem Deck. Bestätigte Jahre bleiben dauerhaft, „nichts
        gefunden“ einen Tag, alles andere bis zu 30 Tage.</li>
      <li><strong>Quellen-Statistik:</strong> Wählst du beim Prüfen ein Jahr
        aus einer bestimmten Quelle oder trägst es von Hand ein, wird
        festgehalten, welcher Quelle geglaubt wurde (Titel, Interpret,
        Spotify-Kennung des Titels, Jahre der Quellen). Ohne IP-Adresse und ohne Kennung von dir oder deinem
        Deck; dient nur dazu, die Jahresprüfung zu verbessern.</li>
      <li><strong>Schutz vor Überlastung:</strong> Der Server zählt, wie
        viele Abrufe von einem Anschluss kommen. Dafür speichert er die
        IP-Adresse nicht im Klartext, sondern als mit dem Tagesdatum
        gesalzenen Hashwert zusammen mit Zähler und Zeitstempel; die Einträge
        werden nach spätestens zwei Stunden gelöscht. Rechtsgrundlage ist
        Art. 6 Abs. 1 lit. f DSGVO.</li>
    </ul>

    <h2>Abfragen über diesen Server</h2>
    <p class="fineprint">Für folgende Schritte fragt dieser Server den
      jeweiligen Dienst in eigenem Namen ab; deine IP-Adresse wird dabei
      nicht weitergegeben:</p>
    <ul class="fineprint">
      <li>Playlist einlesen: die Playlist-Adresse geht an Spotify
        (open.spotify.com).</li>
      <li>Erscheinungsjahr: Interpret und Titel gehen an Discogs (USA) und
        — auf Knopfdruck — Wikipedia (Wikimedia Foundation, USA), ersatzweise auch an
        MusicBrainz und iTunes, wenn der direkte Weg (siehe unten) nicht
        klappt.</li>
    </ul>

    <h2>Abfragen direkt aus deinem Browser</h2>
    <p class="fineprint">Damit die Last nicht nur auf diesem Server liegt,
      fragt dein Browser beim Prüfen der Jahre zwei Dienste direkt. Dabei
      erhalten diese deine IP-Adresse, übliche Browserdaten sowie Interpret
      und Titel:</p>
    <ul class="fineprint">
      <li>MusicBrainz (MetaBrainz Foundation, USA) —
        <a href="https://metabrainz.org/privacy" rel="noopener">Datenschutz</a></li>
      <li>iTunes-Suche (Apple Distribution International Ltd., Irland; ggf.
        Übermittlung in die USA) —
        <a href="https://www.apple.com/de/legal/privacy/" rel="noopener">Datenschutz</a></li>
    </ul>
    <p class="fineprint">Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO
      (Ermittlung der Erscheinungsjahre, die du mit „Prüfen“ anstößt).</p>

    <h2>Abspielen mit Spotify</h2>
    <p class="fineprint">Zum Abspielen bindet die App den offiziellen
      Spotify-Player ein (Spotify AB, Regeringsgatan 19, 111 53 Stockholm,
      Schweden). Dabei erhält Spotify deine IP-Adresse, übliche Browserdaten
      und den gespielten Titel; bist du in diesem Browser bei Spotify
      angemeldet, kann Spotify die Wiedergabe deinem Konto zuordnen und
      eigene Cookies setzen. Spotify kann Daten auch in die USA übertragen.
      Die Kartenkennung im QR-Code steht hinter dem „#“ der Adresse und
      wird deshalb nicht an diesen Server geschickt. Rechtsgrundlage ist
      Art. 6 Abs. 1 lit. f DSGVO, weil die Wiedergabe der Kern des Spiels
      ist. <a href="https://www.spotify.com/de/legal/privacy-policy/"
      rel="noopener">Datenschutzerklärung von Spotify</a>.</p>

    <h2>Kamera</h2>
    <p class="fineprint">Zum Scannen der Karten fragt die App nach der
      Kamera. Das Bild wird ausschließlich in deinem Browser ausgewertet,
      weder gespeichert noch übertragen. Die Freigabe kannst du jederzeit in
      den Browsereinstellungen zurücknehmen.</p>

    <h2>„Google KI fragen“</h2>
    <p class="fineprint">Nur wenn du beim Prüfen auf „Google KI fragen“
      klickst, öffnet sich die Google-Suche (Google Ireland Limited, Gordon
      House, Barrow Street, Dublin 4, Irland) in einem eigenen Fenster, mit
      Interpret und Titel in der Suchanfrage. Für die Verarbeitung dort gilt
      die <a href="https://policies.google.com/privacy?hl=de"
      rel="noopener">Datenschutzerklärung von Google</a>.</p>

    <h2>E-Mail</h2>
    <p class="fineprint">Schreibst du uns, verwenden wir deine Angaben nur
      zur Beantwortung und löschen sie, wenn sie dafür nicht mehr gebraucht
      werden.</p>

    <h2>Deine Rechte</h2>
    <p class="fineprint">Du hast das Recht auf Auskunft, Berichtigung,
      Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und
      Widerspruch (Art. 15–21 DSGVO). Du kannst dich außerdem bei einer
      Datenschutz-Aufsichtsbehörde beschweren, zum Beispiel beim
      Landesbeauftragten für den Datenschutz und die Informationsfreiheit
      Baden-Württemberg, Lautenschlagerstraße 20, 70173 Stuttgart.</p>

    <p class="fineprint">Stand: Oktober 2026</p>
  </div>
</main>

<footer class="site-footer no-print">
  <nav class="site-footer__nav">
    <a href="index.php">Musikkarten</a>
    <a href="impressum.php">Impressum</a>
  </nav>
</footer>

</body>
</html>
