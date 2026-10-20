## v0.6.29 — Impressum und Datenschutz final, Bibliotheken selbst gehostet, Deployment über GitHub

**Impressum zentral, Datenschutz ohne Platzhalter.** Das Impressum liegt
jetzt auf `https://andreas-lindner.net/impressum.html`. Die Fußzeilen in
`index.php`, `app.php` und `datenschutz.php` verlinken direkt dorthin;
`impressum.php` bleibt nur als 301-Weiterleitung, damit alte Links nicht ins
Leere laufen. Verantwortlich im Datenschutz ist Andreas Lindner, Morgenstraße
2, 76137 Karlsruhe, mit Telefon und `mail@andreas-lindner.net` als Text. Der
Datenschutz beschreibt jetzt vollständig, was tatsächlich passiert:
Speicherschlüssel im Browser, Hosting bei netcup, Jahres-Tabelle mit ihren
Laufzeiten, Quellen-Statistik (ohne IP), Bremse mit gesalzenem IP-Hash,
welche Quellen über den Server und welche direkt aus dem Browser gefragt
werden (MusicBrainz, iTunes), Spotify-Player, Kamera (nur lokal), „Google KI
fragen“ (nur auf Klick) und die Betroffenenrechte.

**QRCode.js und jsQR liegen jetzt unter `assets/vendor/`.** Bisher kamen sie
von cdnjs bzw. jsDelivr — jeder App-Aufruf schickte die IP an zwei weitere
Dritte. `qrcode.min.js` ist die unveränderte 1.0.0 aus npm, `jsQR.min.js`
ist jsQR 1.4.0 aus npm, mit terser verkleinert (npm liefert nur die
unverkleinerte Fassung). Beide laufen über `asset()` und bekommen damit die
Versionskennung. Lizenzen in `assets/vendor/LIZENZEN.txt`.

**Deployment wie bei den anderen linxformer-Projekten.** Neu:
`.github/workflows/main.yml` (FTP-Deploy über FTPS bei jedem Push auf
`main`, Ziel `/musikkarten.linxformer.de/`, Dokumentstamm laut Plesk, ohne `httpdocs`), `.gitignore` und
`.gitattributes`. Ausgeschlossen vom Upload und vom Repo: `config.php`,
`data/cache/`, `data/rl/`, `data/*.jsonl` und `cert/`.

### Bewusst nicht umgesetzt

**Kein `integrity`-Attribut auf den Vendor-Skripten.** Sie kommen vom
eigenen Server, die Versionskennung reicht gegen halbe Updates.

**`data/` nicht komplett vom Deploy ausgeschlossen.** Nur die
Laufzeitordner und die Statistik — `data/.htaccess` soll weiterhin aus dem
Repo kommen, damit der Zugriffsschutz nicht vom Serverstand abhängt.

**IP-Hash nicht umgebaut.** Der Hinweis aus `UEBERGABE.md` (Tagesdatum als
Salz ist durchprobierbar) bleibt offen; der Datenschutz behauptet deshalb
bewusst nicht „nicht umkehrbar“, sondern nur „nicht im Klartext“.

## v0.6.28 — Mobil-Weiterleitung auf der Startseite repariert

**Regression aus v0.6.26 behoben.** Mit der neuen Erklärseite (`index.php`)
ging der bisherige Mobil/Desktop-Unterschied beim Öffnen der Hauptadresse
verloren: vorher landete jeder Aufruf direkt in der App, wo die
Schmalansicht-Logik in `assets/deck.js` (unverändert, Zeile 2337–2372 und
2692) unter 820px automatisch nur den Tab „Spielen" zeigt und sofort die
Kamera startet — auf dem Telefon ist Scannen ja der einzige Grund, die
Seite zu öffnen. Seit `index.php` nur noch die Erklärung zeigt, kam auf
jedem Gerät zusätzlich ein Klick auf „Los geht's" dazwischen, bevor das
passierte.

### Umsetzung

**Weiterleitung mit demselben Schwellwert.** `index.php` bekommt ein
kleines Inline-`<script>` direkt im `<head>`, noch vor dem Stylesheet: Bei
`window.matchMedia('(max-width: 819px)').matches` sofort
`location.replace('app.php')` — derselbe 819px-Schwellwert wie `NARROW` in
`deck.js`, damit beide Stellen synchron bleiben. Auf dem Desktop bleibt die
Erklärseite stehen, dort war der Sprung in die App ohnehin nie automatisch.

### Bewusst nicht umgesetzt

**Keine serverseitige User-Agent-Weiche.** Eine Viewport-Breite über
`matchMedia` erfasst auch ein Tablet im Hochformat als „Spielgerät" —
genau die Absicht des bestehenden `NARROW`-Schwellwerts in `deck.js` (siehe
dessen Kommentar dort). Eine User-Agent-Erkennung im PHP hätte das
auseinanderlaufen lassen können und bräuchte eine zweite, separat zu
pflegende Geräteliste.

## v0.6.28 — Spielen nur auf dem Handy, Testen-Text, Schrittliste ergänzt

**„Spielen" ist jetzt ein reiner Mobil-Tab.** Bisher blieb der Tab
„Spielen" auch auf dem Desktop sichtbar (bewusste Entscheidung aus
v0.6.x, damit sich die Wiedergabe auch ohne Handy ausprobieren ließ).
Das ist jetzt umgekehrt: auf dem Desktop (≥ 820 px) zeigt die Tableiste
nur noch Aufbauen/Prüfen/Testen/Drucken, „Spielen" ist dort ausgeblendet
— die „▶ Vorhören"-Funktion im Testen-Tab deckt das Ausprobieren der
Wiedergabe am Schreibtisch bereits ab. Auf dem Handy (< 820 px) bleibt
es wie gehabt: nur „Spielen" ist sichtbar und sofort aktiv.

Dreht sich das Gerät oder wird das Browserfenster über die Grenze
verschoben, merkt sich `assets/deck.js` jetzt den zuletzt aktiven
Desktop-Tab (`lastDesktopView`) und springt beim Zurückwechseln dorthin
zurück, statt in einer Ansicht ohne sichtbaren aktiven Tab hängen zu
bleiben — das war vorher ein Randfall, der nicht abgefangen war.

**Mini-Tour folgt jetzt dem tatsächlichen Start-Tab.** Der automatische
Tour-Start beim Laden feuerte bisher hart für „build", auch wenn auf dem
Handy längst „play" aktiv war. Liest jetzt den wirklich aktiven Tab aus
dem DOM aus.

**Testen-Tab-Text ergänzt.** Der einleitende Hinweistext im Testen-Tab
erwähnte nur das Scannen mit dem Handy, obwohl „▶ Vorhören" jede Karte
auch ganz ohne Handy direkt im Browser abspielt — Satz dazu ergänzt.

**Schrittliste auf der Startseite ergänzt.** `index.php` bekommt einen
Schritt 3 „Testen" (fehlte bisher zwischen Prüfen und Drucken) und der
Schritt „Spielen" trägt jetzt die Markierung „nur auf dem Handy"
(`.tag.tag--thin`, wiederverwendet aus der Prüfen-Tab-Legende).

## v0.6.27 — Favicon, Marke vor statt über der Überschrift

**Favicon aus dem vorhandenen Logo erzeugt.** Neu: `assets/favicon.ico`
(16/32/48 px, für ältere Browser), `assets/favicon-32.png` und
`assets/apple-touch-icon.png` (180 px, iOS Homescreen). Alle vier
öffentlichen Seiten (`index.php`, `app.php`, `impressum.php`,
`datenschutz.php`) und `p.php` binden sie jetzt im `<head>` ein.

**Die gelbe Marke (▎) steht jetzt links neben statt über der Überschrift.**
Vorher stand `<span class="mark">` als eigenes Inline-Element vor dem
blockbildenden `<h1>` und rutschte dadurch immer in eine eigene Zeile.
Beide stecken jetzt in einem `<div class="title-row">` mit
`display:flex; align-items:center` (neue Regel in `assets/app.css`); die
Marke skaliert jetzt mit derselben `clamp()`-Formel wie die
Überschriftgröße, damit sie auf jeder Fenstergröße etwa h1-hoch bleibt.
Betrifft dieselben vier Seiten plus `app.php`.

### Bewusst nicht umgesetzt

**Kein SVG-Favicon.** Das Logo ist ein bereits fertiges Rasterbild
(Screenshot-Export); eine Vektor-Nachzeichnung hätte keinen sichtbaren
Vorteil bei den kleinen Anzeigegrößen (16–32 px) gebracht.

## v0.6.26 — Startseite, Fusszeile mit Impressum/Datenschutz, Mini-Tour

Drei Änderungen an der Seitenstruktur, gemeinsam umgesetzt.

### Umsetzung

**1. Eigene Startseite statt „Aufbauen" als Erstes.** `index.php` ist jetzt
eine schlanke Erklärseite (kein `deck.js`, kein Tab-Gerüst) mit kurzer
Beschreibung, den vier Schritten Aufbauen→Prüfen→Drucken→Spielen und einem
Knopf „Los geht's". Die eigentliche App mit ihren fünf Tabs ist unverändert
vorhanden, liegt aber jetzt unter `app.php` (Kopie des bisherigen
`index.php`, gleiche Funktion). `p.php` verlinkt „Zur App" entsprechend auf
`app.php` statt `index.php`.

**2. Fusszeile mit Impressum/Datenschutz.** Neu: `impressum.php` und
`datenschutz.php`, jeweils als eigene, schlanke Seiten (gleicher
Kopf/Fuß-Stil wie die Startseite). Eine `<footer class="site-footer">`
verlinkt von der Startseite und aus der App (`app.php`) dorthin, jeweils
`no-print` und damit nicht auf dem Druckbogen. `p.php` (die Bühne beim
Spielen) bekommt bewusst keinen eigenen Footer — nach der Zwei-Klick-Regel
reicht die Erreichbarkeit über die Hauptseite.

**Wichtig: beide Seiten enthalten noch Platzhalter.** `impressum.php`
braucht Name/Anschrift/Kontakt nach § 5 DDG, `datenschutz.php` ist ein
technischer Entwurf auf Basis der bestehenden Architektur (Deck nur im
Browser, geteilte Jahrestabelle, gehashte IP-Zähler, welche externen
Dienste angefragt werden) — beide sind im Quelltext mit `TODO (Dorongo)`
markiert und tragen einen sichtbaren Platzhalter-Hinweis auf der Seite
selbst, damit das vor dem Livegang nicht übersehen wird.

**3. Mini-Tour für alle fünf Tabs.** Neu: `assets/tour.js` — eine einzelne
Sprechblase pro Tab (kein Vollbild-Overlay), die beim ersten Öffnen eines
Tabs automatisch erscheint (Merker in `localStorage`,
`hitster.tour.seen.v1`) und sich über den neuen „?"-Knopf im Header
jederzeit erneut abrufen lässt. Zwei bis drei Schritte je Tab, zeigt auf
zentrale Elemente (`#input`/`#loadBtn` bei Aufbauen, `#runBtn` bei Prüfen,
`#testCard`/`#testChips` bei Testen, `#qrText`/`#printBtn` bei Drucken,
`#scanBtn`/`#manualBtn` bei Spielen). Reagiert nur auf Escape zum Schließen
— keine eigenen Pfeiltasten/Zifferntasten, die mit den bestehenden
Tastatur-Shortcuts im Testen-Tab kollidieren könnten.

### Bewusst nicht umgesetzt

**Kein Vollbild-Overlay für die Tour.** Eine Sprechblase am Zielelement
reicht für zwei bis drei Schritte und vermeidet Scroll-Lock- und
Z-Index-Ärger, den ein abgedunkelter Hintergrund mit Ausschnitt mit sich
brächte.

**Kein eigener Footer auf `p.php`.** Siehe oben — rechtlich reicht die
Zwei-Klick-Erreichbarkeit über `index.php`/`app.php`, und die bewusst
minimalistische Bühne beim Spielen soll nicht durch zusätzliches Chrome
gestört werden.

**Keine automatische Weiterleitung von `index.php` auf `app.php`.** Wer
`index.php` direkt ansteuert, soll die Erklärung sehen, nicht sofort in
die App springen — sonst wäre die neue Startseite für wiederkehrende
Besucher witzlos.

## v0.6.25 — Aufbauen: Klartext-Eingabe entfernt

Zeilen im Format „Interpret - Titel" ließen sich im Aufbauen-Tab direkt als
Karten einlesen (`parsePlain()`), landeten dabei aber immer ohne
Spotify-Kennung im Deck (`sid: ''`) — die App hat nie eine Spotify-Suche
gemacht, nur den öffentlichen `oembed`-Endpunkt für bereits bekannte
Track-/Playlist-IDs. Ergebnis: Vorhören und Spielen scheiterten für jede so
angelegte Karte mit der Meldung „liegt keine Spotify-Kennung vor“, ohne dass
beim Einlesen ein Hinweis darauf kam.

### Umsetzung

**Eingabeweg gekappt.** `parsePlain()` in `assets/deck.js` entfernt, ebenso
der Zweig im `loadBtn`-Handler, der sie aufrief. Erkennt die Eingabe weder
einen Playlist-Link noch Track-Links, kommt jetzt direkt „Keine Titel
erkannt. Erlaubt sind ein Playlist-Link oder einzelne Track-Links.“ — vorher
wurde in dem Fall stattdessen `parsePlain()` versucht.

**Platzhalter im Textfeld angepasst.** Das Klartext-Beispiel („Nena - 99
Luftballons“ / „Falco - Der Kommissar“) ist aus dem `placeholder` von
`#input` in `index.php` raus; übrig bleiben Playlist-Link und Track-Links.

### Bewusst nicht umgesetzt

**`cardid.js`/`lib/cardid.php`, `portable()`, `audit()` unangetastet.** Das
Kartenformat erlaubt weiterhin Karten, die allein über Interpret+Titel (ohne
Spotify-ID, ohne ISRC) identifiziert werden — das ist eine bewusste
Resilienz-Eigenschaft (Karte bleibt auffindbar, auch wenn der Spotify-Titel
verschwindet) und wird von `selftest_cardid.php` mitgeprüft. Nur der
*Eingabeweg* dafür im Aufbauen-Tab ist weg, nicht das Konzept. Bereits
gebaute oder aus einer Datei geladene Decks mit solchen Karten laden und
funktionieren unverändert weiter (Prüfen, Drucken, QR-Scan) — nur ein neues
Anlegen per Klartext-Zeile geht nicht mehr.

**Jahres-Prüfquellen unverändert.** MusicBrainz/iTunes/Discogs/Wikipedia
laufen weiterhin über Interpret+Titel, unabhängig von einer Spotify-Kennung.

## v0.6.24 — Prüfen: Quellen anklickbar, Quellenstatistik, KI-Frage mit Pub date, ein KI-Fenster

Vier Änderungen an der Ansicht „Prüfen“, die zusammengehören.

### Umsetzung

**1. Google-KI fragt ausdrücklich nach dem Erscheinungsdatum.** Bisher ging nur
„Interpret Titel“ als Suche raus. Die Frage lautet jetzt sinngemäß: Wann wurde
der Song erstveröffentlicht — gefragt ist das Erscheinungsdatum (Pub date) der
Originalaufnahme, nicht das einer Compilation, eines Remasters, einer Live- oder
Coverversion; bitte kurz mit Datum, Jahr und Quelle antworten. Die Adresse
bleibt `google.com/search?q=…&udm=50`. Nur der Text der Frage ist neu
(`googleKiFrage()` in `assets/deck.js`).

**2. Quellenangaben sind anklickbar.** In der aufgeklappten Zeile
(„Was die Quellen sagen“) sind Spotify, iTunes, MusicBrainz und Discogs jetzt
Knöpfe, sofern sie ein Jahr geliefert haben. Ein Klick übernimmt dieses Jahr
sofort in die Karte und klappt die Zeile zu — dieselbe Wirkung wie „Übernehmen“.
Der Rahmen zeigt, welche Quellen das aktuell eingetragene Jahr stützen. Eine
Quelle ohne Jahr bleibt beschrifteter Text („Discogs —“). Zurücknehmen geht
wie bisher über „wieder automatisch“.

**3. Quellenstatistik im Hintergrund.** Jede Jahreswahl beim Prüfen wird als
eine Zeile an `data/quellen_statistik.jsonl` angehängt (`api.php?a=stat`).
Angezeigt oder ausgewertet wird noch nichts — die Datei soll nur wachsen, bis
sich daran ablesen lässt, welche Quelle am verlässlichsten ist.

Ein Ereignis enthält: Zeitpunkt, Art (`wahl` oder `zurueck`), Herkunft der Wahl
(`spotify`, `itunes`, `musicbrainz`, `discogs`, `wikipedia` oder `manuell`),
gewähltes Jahr, das Jahr, das der Abgleich selbst ergeben hätte (`auto`), den
Status der Karte vor dem Eingriff, was jede Quelle sagte, Interpret, Titel und
Spotify-Kennung. Keine Nutzerkennung, keine IP.

Alle Wege, auf denen ein Jahr gesetzt wird, laufen über `waehleJahr()`:
Quellenknopf, „Übernehmen“ in der Aufklappzeile, das kleine Jahresfeld in der
Zeile. Ein Wikipedia-Jahr zählt als `wikipedia`, solange es unverändert
übernommen wird; tippt jemand danach selbst etwas, zählt es als `manuell`.
„wieder automatisch“ schreibt ein `zurueck`-Ereignis, damit sich später
verworfene Wahlen herausrechnen lassen.

Der Endpunkt ist bewusst misstrauisch, wie `contribute`: feste Ereignisarten,
feste Quellenliste, nur plausible Jahre (`YEAR_MIN` bis nächstes Jahr), Texte
auf 200 Zeichen gekürzt, Steuerzeichen entfernt, eine Wahl ohne gültiges Jahr
wird abgelehnt, jede Zeile höchstens 2000 Bytes, Sperre gegen gleichzeitige
Schreiber, und die Datei hört bei 20 MB (rund 80 000 Ereignisse) auf zu wachsen.
Ein Fehlschlag bleibt im Browser still; das Prüfen hängt nie daran.

Ablageort: neben dem Cache-Ordner (`data/quellen_statistik.jsonl`), damit die
Werkzeuge in `sec/` sie nie sehen. Ist dort nicht schreibbar, geht sie in den
Cache-Ordner. Wer es festlegen will, trägt `const STAT_FILE = '/voller/pfad.jsonl';`
in `config.php` ein. Zustand prüfen: `api.php?a=stat` im Browser aufrufen
(zeigt Ort, Größe, ob schreibbar).

**4. Ein einziges KI-Fenster — mit Chrome-Erweiterung.** Beobachtet in Chrome:
Der feste Fenstername in `window.open()` reicht nicht, jede Frage öffnete ein
weiteres Fenster (im Test sogar Tabs im App-Fenster, ohne Größenangabe).
Vermutete Ursache: Google liefert seine Seiten mit einem
Cross-Origin-Opener-Policy-Header aus, wodurch das Fenster für die App nicht
mehr auffindbar ist. Aus einer Webseite lässt sich das nicht umgehen.

Neu: der Ordner `chrome-erweiterung/` (Manifest V3, eigene Datei
`LIESMICH.md` mit Installationsanleitung). Sie merkt sich die ID ihres eigenen
KI-Fensters, lädt jede Frage dort hinein, legt ein neues Fenster rechts an den
Bildschirmrand, wenn keines mehr da ist, und stellt ein minimiertes Fenster
wieder her. Die App erkennt sie synchron am Attribut `data-mk-ki-fenster` am
`<html>`-Element, das die Erweiterung vor dem Laden der Seitenskripte setzt.
Ohne Erweiterung — oder wenn sie nicht antwortet (innerhalb von 1,2 s), neu
geladen wurde oder einen Fehler meldet — öffnet die App wie bisher ein Fenster
je Frage. Der Tooltip am Knopf „Google KI fragen“ sagt, welcher Weg gilt.

Die Erweiterung läuft nur auf `https://musikkarten.linxformer.de/`, öffnet nur
Adressen `https://www.google.com/search?…` (geprüft im Hintergrundskript, nicht
nur in der Seite) und prüft Absender und Ursprung jeder Nachricht.

### Bewusst nicht umgesetzt

**Kein Deckschema-Wechsel.** Die Herkunft einer Wahl steht nur im Protokoll,
nicht an der Karte. Eine per Quellenknopf übernommene Karte trägt deshalb wie
bisher das Kennzeichen „von Hand“. Deckschema 4 und Kartenformat 2 bleiben.

**Keine Anzeige und keine Auswertung der Statistik.** Auch kein Werkzeug in
`sec/`; das ergibt sich, sobald Daten da sind.

**Google-Antwort wird nicht gelesen.** Die Antwort steht auf einer fremden
Seite, die die App nicht auslesen kann. Ein daraus abgetipptes Jahr zählt als
`manuell`; die KI taucht in der Statistik nicht als eigene Quelle auf.

**Wikipedia-Jahre werden nicht sofort übernommen.** Sie füllen weiter nur das
Feld, „Übernehmen“ schreibt. Der Textausschnitt nennt oft mehrere Jahre (bei
„Love Is All Around“ 1967 und 1994), da soll ein Mensch erst lesen.

**Kein Schließen anderer Fenster.** Die Erweiterung fasst nur ihr eigenes
KI-Fenster an. Ein Schließen „aller anderen“ würde auch Mail, Banking und
andere Arbeit treffen.

**App-Fenster wird nicht verschoben oder verkleinert.** Das KI-Fenster liegt
rechts am Rand; das App-Fenster ordnet man selbst daneben.

**Nur Chrome (und Chromium-Browser).** Safari und Firefox bleiben beim alten
Weg. Keine Ablage im Chrome Web Store, keine Symbole — die Erweiterung wird
als entpackte Erweiterung geladen.

**Keine Entdopplung.** Wer ein Jahr mehrfach anklickt, erzeugt mehrere
Ereignisse. Für die spätere Auswertung zählt die letzte Wahl je Titel, und ein
`zurueck` hebt eine Wahl auf.

### Getestet

`php -l` unter PHP 8.3. `api.php?a=stat` über den eingebauten PHP-Server:
gültige Wahl, Wikipedia-Wahl, `zurueck`, unbekannte Ereignisart (400),
unbekannte Herkunft (400), fehlender Titel (400), Wahl mit Jahr 3000 (400),
unbekannte Quelle im Quellenfeld wird verworfen, Zeilenumbruch und Tabulator in
Interpret/Titel werden zu Leerzeichen, 300 Schreibzugriffe mit 20 gleichzeitig
über 8 Worker ergeben 300 unversehrte JSON-Zeilen, bei 20 MB wird nichts mehr
angehängt, Rückfall in den Cache-Ordner, wenn `data/` für den PHP-Nutzer nicht
schreibbar ist (als anderer Benutzer nachgestellt), GET liefert den Zustand.

Der echte `assets/deck.js` und der echte Kopf von `index.php` liefen in jsdom
(Ersatz für `text.js`, `cardid.js`, `Player`, `Stage`, `Sources`, da nicht
mitgeliefert): Quellenknöpfe und Markierung, Klick übernimmt Jahr und schreibt
das Deck, Ereignis mit den richtigen Feldern, Wikipedia-Weg (`wikipedia` bzw.
`manuell` nach Nachtippen), Jahresfeld in der Zeile, `zurueck`, Frage-Text und
`window.open()` ohne Erweiterung, Weg über die Erweiterung mit richtigen
Bildschirmmaßen, Rückfall bei Fehlermeldung, ungültigem Kontext und Schweigen,
Nachrichten mit fremdem Ursprung werden ignoriert. Gegenprobe mit dem alten
`deck.js`: scheitert erwartungsgemäß an den Quellenknöpfen.

`background.js` gegen eine nachgebaute Chrome-API: Fenster öffnen und rechts
platzieren, zweite Frage lädt dasselbe Fenster, minimiertes Fenster wird
hergestellt, geschlossenes oder still verschwundenes Fenster führt zu einem neuen,
zwei schnelle Klicks öffnen genau eines, fremde oder kaputte Adressen und
falscher Absender werden abgelehnt.

**Nicht geprüft:** Verhalten in einem echten Chrome (Installation der
Erweiterung, `chrome.windows`, ob das Fenster wirklich am Rand landet), Googles
tatsächliches Verhalten mit der Erweiterung, Verhalten hinter der echten
Plesk-Basic-Auth und mit dem echten `config.php`. Die Ursache des Fensterproblems
(COOP) ist eine Vermutung; entscheidend ist, dass die Erweiterung ohne
Namenssuche auskommt.

### Geänderte Dateien

```
api.php                       neuer Endpunkt a=stat
assets/deck.js                Frage-Text, Quellenknöpfe, waehleJahr(), Statistik, KI-Fenster über Erweiterung
assets/app.css                Darstellung der Quellenknöpfe
version.json                  Version, Datum, Prüfsummen
CHANGELOG.md                  dieser Eintrag

chrome-erweiterung/           NEU, NICHT auf den Server — nur in den eigenen Chrome
  manifest.json
  background.js
  inhalt.js
  LIESMICH.md
```

### Nach dem Einspielen

Kein Deckschema betroffen. `api.php`, `assets/deck.js`, `assets/app.css`,
`version.json` hochladen, dann die Seite hart neu laden (Cmd+Shift+R). Den
Eintrag in `CHANGELOG.md` direkt unter „# Änderungen“ über den von v0.6.23
setzen (der von v0.6.23 muss vorher von Hand eingefügt sein, falls noch nicht
geschehen).

Statistik prüfen: `api.php?a=stat` im Browser aufrufen — `schreibbar` sollte
`true` sein. Danach in „Prüfen“ eine Quellenangabe anklicken und die Adresse
neu laden: `bytes` ist gewachsen.

Erweiterung: den Ordner `chrome-erweiterung/` an einen festen Platz auf dem
Rechner legen und laut `LIESMICH.md` in `chrome://extensions` laden (Entwicklermodus,
„Entpackte Erweiterung laden“), danach die Musikkarten-Seite neu laden.
