# Musikkarten

Erzeugt druckfertige Musik-Zeitleistenkarten aus einer beliebigen Spotify-Playlist,
prüft jede Jahreszahl gegen zwei unabhängige Quellen und bringt die Spiel-App gleich mit.

Kein API-Schlüssel, kein Konto, keine Registrierung — und **keine Decks auf dem Server**.

---

## Warum die Karten nicht mit der Hitster-App laufen

Die Nummer in einem Original-QR (`hitstergame.com/de/00269`) ist kein Link auf einen Song,
sondern ein Schlüssel in Jumbos eigenem Katalog, den die App serverseitig auflöst. Eigene
Nummern lassen sich dort nicht hinterlegen — die App scannt ausschließlich Originalkarten.
Deshalb bringt dieses Projekt seine eigene Spiel-App mit.

## Warum der Jahresabgleich nötig ist

Spotify liefert pro Track das **Albumdatum**, nicht das Erscheinungsjahr des Songs.
„Stairway to Heaven" auf einer Remaster-Ausgabe von 2015 wird so zum 2015er-Titel — und
die Karte unspielbar. Dasselbe bei Best-of-Sammlungen und Jubiläumsausgaben.

| Quelle | Was sie liefert | Rang |
|---|---|---|
| MusicBrainz | `first-release-date` der Aufnahme | führend |
| iTunes Search | `releaseDate` des Titels | Gegenprobe |
| Spotify | Albumdatum | dritte Meinung |

Weichen die Quellen weiter ab als die Toleranz (Vorgabe: 2 Jahre), landet die Karte in
der Prüfliste statt im Druckbogen.

**Discogs fehlt bewusst** — deren Suche verlangt einen Token, das widerspricht der Vorgabe.

---

## Wo die Abfragen laufen

Die Limits von MusicBrainz und iTunes gelten **pro IP-Adresse**. Fragt der Server für alle,
teilen sich alle Besucher ein Kontingent — ein Vielnutzer legt den Dienst für alle lahm,
und bei anhaltendem Verstoß wird die IP des Servers gesperrt.

Deshalb fragt hier **der Browser des Nutzers selbst**. Jeder verbraucht sein eigenes
Kontingent für seine eigenen Titel; wer es überzieht, sperrt nur sich aus.

| Quelle | Weg im Browser | Wenn das nicht geht |
|---|---|---|
| MusicBrainz | `fetch`, benötigt CORS-Freigabe | Server als Proxy |
| iTunes | JSONP über `callback` (kein CORS nötig) | Server als Proxy |

Ob der Direktweg funktioniert, wird beim ersten Titel ausprobiert, nicht vorausgesetzt.
Scheitert er, schaltet die App auf den Server um und sagt dem Nutzer, was das bedeutet:
langsamer, gemeinsames Kontingent, mögliche Pausen.

### Drosselung und Rückzug

Beide Seiten drosseln, beide ziehen sich nach Fehlschlägen zurück:

| | Abstand | Grund |
|---|---|---|
| MusicBrainz | 1,1 s | dokumentiert: 1 Anfrage pro Sekunde und IP |
| iTunes | 3,1 s | dokumentiert: rund 20 Aufrufe pro Minute |

Nach drei Fehlschlägen in Folge pausiert die Quelle eine Minute, nach fünf fünf Minuten,
nach acht eine Viertelstunde, nach zwölf eine Stunde. Stures Weiterprobieren ist genau
das, was aus einer harmlosen Drosselung eine echte Sperre macht.

### Fehler sind keine Ergebnisse

Der wichtigste Punkt, und ein Fallstrick, der leicht zu übersehen ist: Apple antwortet bei
Überschreitung mit **403 und einer leeren Ergebnisliste**. Das sieht aus wie „nichts
gefunden". Wer das cacht, schreibt für 30 Tage ein falsches „kein Jahr" fest. MusicBrainz
verhält sich mit 503 ähnlich.

Deshalb gilt hier strikt: Ein Fehlschlag wirft `SourceError` und wird **nie** gecacht.
Nur eine belastbare Antwort landet in der Tabelle — auch ein belegtes „nichts gefunden".
Titel, deren Quelle ausfiel, bekommen den Status `Quelle nicht erreichbar` und werden beim
nächsten Lauf erneut versucht.

---

## Wo die Daten liegen

Das ist der Kern der Architektur: **dein Deck verlässt den Browser nicht.**

Die Karten liegen im `localStorage` und auf dem gedruckten Papier. Der QR-Code trägt die
Kennung hinter dem Doppelkreuz — `deine-domain.de/p.php#2~4uLU6hMC…` — und alles nach dem
`#` schickt kein Browser jemals an den Server. Auch beim Scannen erfährt der Server also
nicht, welche Karte gespielt wurde.

Was genau im Fragment steht, beschreibt [Kartenformat](#kartenformat).

Auf dem Server bleiben nur zwei Dinge:

- **Der gemeinsame Jahres-Cache.** Eine Nachschlagetabelle („Nena/99 Luftballons → 1983"),
  die für alle Besucher gilt. Keine Nutzerdaten. Der Browser fragt sie für das ganze Deck
  auf einmal ab und meldet neu Ermitteltes zurück — so wird jeder Titel netzweit nur einmal
  abgefragt. Rückmeldungen werden geprüft (nur plausible Jahre) und überschreiben nie einen
  bestehenden Eintrag; sie sind mit `via: client` markiert.
- **Zähler für die Bremse.** Ein Hash der IP, mit dem Tagesdatum gesalzen, plus Zähler.
  Verfällt nach einer Stunde, wird automatisch weggeräumt.

`api.php` existiert nur, weil der Browser die Abfragen nicht selbst machen darf:
MusicBrainz und die Spotify-Seiten setzen keine CORS-Freigabe, und MusicBrainz verlangt
einen eigenen User-Agent, den ein Browser gar nicht setzen darf.

**Die Kehrseite:** Browserdaten gelöscht heißt Deck weg. Vor dem Drucken über
„Deck sichern" als Datei ablegen.

---

## Einrichten

Voraussetzung: PHP 8.1 oder neuer, `curl` und `json`. `mbstring` wird genutzt, wenn
vorhanden, ist aber nicht Pflicht.

1. Ordner auf den Webserver legen.
2. `data/` beschreibbar machen: `chmod -R 775 data`
3. **`MB_USER_AGENT` in `config.php` anpassen** — MusicBrainz antwortet sonst mit 403.
4. **`BASE_URL` in `config.php` auf deine Adresse setzen.** Sie landet in den QR-Codes und
   steht gedruckt auf den Karten; eine spätere Änderung macht jeden gedruckten Stapel
   wertlos. **HTTPS ist Pflicht**, sonst gibt kein Browser die Kamera frei.
5. `index.php` öffnen.

Vorher einmal `php selftest.php` — 48 Prüfungen, alle ohne Netzzugriff. Läuft der Aufruf
im Browser statt auf der Kommandozeile, hilft `diag.php` weiter: es prüft PHP-Version,
Erweiterungen, Schreibrechte und ausgehende Verbindungen. **Nach der Fehlersuche löschen.**

Mindestversion ist **PHP 8.1**; getestet bis 8.4. Ältere Versionen brechen schon beim
Einlesen ab und liefern einen 500er ohne jede Meldung.

---

## Bedienen

**Aufbauen.** Playlist-Link, Track-Links (in der Spotify-App markieren und mit Cmd+C bzw.
Strg+C kopieren) oder Klartext
`Interpret - Titel`. Klartextzeilen haben keine Spotify-Kennung; sie bekommen trotzdem einen
QR-Code mit Interpret, Titel und Laufzeit, lassen sich also scannen und wiederfinden — nur
abspielen kann diese App sie bislang nicht, weil dafür der Spotify-Embed gebraucht wird.

**Playlists über 100 Titel.** Über einen Playlist-Link gibt Spotify grundsätzlich nur die
ersten 100 Titel heraus — die Embed-Seite trägt nicht mehr in ihrem JSON, und der Rest wird
erst im Browser per XHR mit Zugriffsschlüssel nachgeladen, wohin ein serverseitiger Abruf
nicht kommt. Gemessen an einer Liste mit 308 Titeln, von denen 100 ankamen; kein Feld der
Seite verrät, dass gekürzt wurde. Abhilfe: die Playlist in Spotify in Blöcke zu 100 teilen
und die Teile nacheinander einlesen. Das Deck sammelt an, Doppelte fallen über die
Track-Kennung von selbst weg. Der Weg über einzelne Track-Links geht auch, ist aber
erheblich langsamer: 308 Titel bedeuten 308 Abrufe statt vier, und die Bremse lässt nur 30
pro Minute durch — rund zwölf Minuten gegenüber wenigen Sekunden.

**Prüfen.** Was schon in der gemeinsamen Tabelle steht, kostet keine Abfrage. Für den Rest
rund 3,2 Sekunden pro Titel — iTunes ist mit etwa zwanzig Aufrufen pro Minute der Engpass,
nicht MusicBrainz. Der Stand wird nach jedem Titel gesichert, Abbrechen und Fortsetzen ist
jederzeit möglich.
Fünf Zustände: `geprüft`, `Quellen uneinig`, `nur eine Quelle`, `kein Jahr` und
`Quelle nicht erreichbar` — letzterer ist kein Ergebnis, sondern ein offener Titel, den ein
erneuter Lauf nachholt. Jahreszahlen lassen sich in der Tabelle überschreiben.

Der Jahrzehnt-Streifen zeigt, ob das Deck spielbar ist: häufen sich die Titel in einem
Jahrzehnt, wird das Einsortieren zum Raten.

**Drucken.** Zwölf Karten zu 62 mm auf A4, beidseitig, Wendung über die **lange Kante**,
Skalierung auf 100 %. Die Rückseiten sind spaltenweise gespiegelt.

**Spielen.** Karte scannen, Song läuft verdeckt, Karte einsortieren, umdrehen. Drei
Startarten wie beim Original: auf Tipp, Countdown, Umdrehen.

Wer eine Karte mit der normalen Handykamera scannt, landet auf `p.php` — derselbe
verdeckte Player für eine einzelne Karte.

**Der Unterschied zum Original:** Bei Hitster mit Free-Konto muss einer den DJ machen und
aussetzen, weil Titel und Interpret auf dem Bildschirm stehen. Hier nicht — der Player
liegt unsichtbar im Hintergrund, die Antwort steht auf der Kartenrückseite. Alle spielen mit.

### Braucht es Spotify Premium?

Nein — es hilft aber auch nicht. **Diese App spielt 30 Sekunden pro Titel, mit und ohne
Abo.** Volle Titel lässt Spotify im Embed nur in Desktop-Browsern mit eingeloggtem
Premium-Konto zu; auf Mobilgeräten gibt es grundsätzlich nur einen Ausschnitt. Streaming
in Fremd-Apps hat Spotify vor Jahren eingestellt; Ersatz ist das App-Remote-SDK der
nativen SDKs — darüber holt sich die Hitster-App ihre vollen Tracks, und das steht einer
Website nicht offen. Das Web Playback SDK scheidet doppelt aus: OAuth mit Client-ID nötig,
und Spotify hat die Vergabe neuer Developer-Apps derzeit ausgesetzt.

Praktisch kein großer Verlust: Hitster bietet den 30-Sekunden-Modus auch Premium-Kunden an.

---

## Kartenformat

Auf der Karte steht die **Identität** des Titels, nicht die Abspielquelle. Das ist der
ganze Punkt: Verschwindet ein Titel bei Spotify, soll die gedruckte Karte trotzdem noch
sagen können, welche Aufnahme gemeint ist — damit sie anderswo wiedergefunden werden kann.
Gedrucktes lässt sich nicht nachbessern, deshalb steht das nötige Minimum von Anfang an
im Code.

```
v1 (Altbestand, implizit)   <spotifyId>
v2 (aktuell)                2~<spotifyId>~<isrc>~<sek>[~<interpret>~<titel>]
```

Beispiele:

```
2~3n3Ppam7vgaVa1iaRUc9Lp~USRC17607839~303          mit ISRC, 81 Zeichen mit Domain
2~0qxYx4F3vm1AOnfux6dDxP~~223~Paul+Simon~You+Can+Call+Me+Al      99 Zeichen
```

Trenner ist `~`, in RFC 3986 unreserviert und damit von keinem Browser umkodiert.
Textfelder sind escaped (`rawurlencode`, dann `~`→`%7E` und `%20`→`+`) und auf 28 bzw.
40 Zeichen gekürzt, damit der Code nicht über das hinauswächst, was auf 40 mm sicher
gelesen wird. Leere Felder am Ende entfallen.

**Alte Karten bleiben gültig.** Sie tragen 22 Zeichen Base62 ohne Präfix; da Base62 nie
ein `~` enthält, ist die Unterscheidung eindeutig. Die Prüfung auf v1 läuft dabei *vor*
der Versionsprüfung — sonst würde eine alte Kennung wie `2n3Ppam…` als „Version 2"
missverstanden. Unbekannte Zusatzfelder werden ignoriert, ein höherer Versionsstempel
liefert eine verständliche Meldung statt eines stillen Fehlgriffs.

**Woher der ISRC kommt.** Nicht von Spotify: Dieses Projekt hat keinen API-Schlüssel und
liest die Embed-Seiten, die weder `external_ids` noch ISRC führen. Der ISRC fällt beim
Abgleich ab, wenn MusicBrainz einen mitliefert — das kostet keine zusätzliche Anfrage,
passiert aber längst nicht bei jedem Titel. Fehlt er, übernimmt die Textkennung. Sie ist
deshalb der Regelfall und nicht die Ausnahme.

**Größe des Codes.** Bei Fehlerkorrektur M auf 40 mm:

| Inhalt | Zeichen | QR-Version | mm je Modul |
|---|---|---|---|
| nur Spotify-Kennung (v1) | 61 | 4 | 1,21 |
| mit ISRC | 81 | 5 | 1,08 |
| mit Interpret und Titel | 100–122 | 6–7 | 0,89–0,98 |

Der Schalter in der Druckansicht lässt die Textkennung weg, wenn ein kleinerer Code
wichtiger ist als die Unabhängigkeit von Spotify. Die Vorschau nennt die größte
auftretende Version und warnt unterhalb von 0,8 mm je Modul.

**Beide Seiten müssen übereinstimmen.** `lib/cardid.php` und `assets/cardid.js` sind
Spiegelbilder, ebenso `lib/text.php` und `assets/text.js`. `selftest.php` ruft die
JS-Fassungen über node auf und vergleicht die Ergebnisse; ohne node wird der Vergleich
übersprungen und das gemeldet.

---

## Aufbau

```
config.php          User-Agent, BASE_URL, Drosselung, Bremse
index.php           die App — nur deshalb PHP, weil BASE_URL hinein muss
p.php               Ziel des QR-Codes; liest die Kennung aus dem Fragment
api.php             zustandsloser Proxy, der einzige Serverteil
selftest.php        126 Prüfungen ohne Netz
diag.php            Fehlersuche bei der Einrichtung; danach löschen

assets/cardid.js    Kartenformat: QR-Fragment bauen und lesen (Spiegel von lib/cardid.php)
assets/deck.js      Deck aufbauen, prüfen, drucken, scannen
assets/text.js      Titel bereinigen, Ähnlichkeit (Spiegel von lib/text.php)
assets/sources.js   MusicBrainz und iTunes direkt aus dem Browser, mit Rückfall
assets/player.js    verdeckte Wiedergabe, von index und p gemeinsam genutzt
assets/app.css      Oberfläche
assets/print.css    Druckbogen

lib/http.php        GET mit cURL-Fallback, dienstweite Drosselung
lib/cache.php       Dateicache, 30 Tage
lib/text.php        Remaster-Suffixe entfernen, Ähnlichkeit, Jahr aus Text (Spiegel von assets/text.js)
lib/cardid.php      Kartenformat, serverseitig (Spiegel von assets/cardid.js)
lib/spotify.php     Embed-Seiten auslesen, ohne Schlüssel
lib/musicbrainz.php Erstveröffentlichung
lib/itunes.php      Gegenprobe
lib/resolve.php     Quellen zusammenführen, Status vergeben
lib/ratelimit.php   Bremse pro Aufrufer
lib/breaker.php     Rückzug nach mehreren Fehlschlägen je Quelle

data/               Jahres-Cache und Zähler, per .htaccess gesperrt
```

---

## Grenzen

**30 Sekunden sind die Decke — nach unten ist offen.** Das Embed meldet in
`duration` die Länge dessen, was es tatsächlich abspielt: bei angemeldeten Hörern
den ganzen Titel, sonst einen Vorschauclip. Der ist meist 29,7 Sekunden lang,
manchmal aber deutlich kürzer — gemessen bis herunter auf 16,1 Sekunden. Die
Wiedergabe endet deshalb mit dem Clip und nicht nach starren 30 Sekunden.

Die Länge lässt sich nicht abfragen, nur beim Abspielen ablesen. Sie wandert
darum beim Hören ins Deck und steht danach in der Prüfliste unter „Vorschau“;
unter 25 Sekunden wird sie markiert. Abgewählt wird nichts automatisch.

**Die Spotify-Anbindung ist ein Seitenaufruf, keine Schnittstelle.** `lib/spotify.php`
liest den `__NEXT_DATA__`-Block der öffentlichen Embed-Seiten — der Preis dafür, ohne
Schlüssel auszukommen. Der Parser sucht rekursiv nach `spotify:track:`-URIs statt fester
Pfade, das überlebt kleinere Umbauten.

**Umlaute werden deutsch behandelt**, also `ü` zu `ue` statt zu `u`. Das geschieht bewusst
vor dem ICU-Transliterator: sonst hinge das Ergebnis davon ab, ob die `intl`-Erweiterung
installiert ist, und derselbe Titel bekäme auf zwei Servern verschiedene Cache-Schlüssel.
Die Rückfall-Tabelle in `lib/text.php` bildet für die gängigen europäischen Zeichen nach,
was ICU tut; der Selbsttest prüft beide Wege gegeneinander und zusätzlich gegen
`assets/text.js`. Für Schriften außerhalb des lateinischen Alphabets kann nur ICU
transliterieren — dort weichen die Wege ab. Das ist bekannt und in `lib/selftest_text.php`
ausdrücklich festgeschrieben, damit es nicht unbemerkt wandert: im Browser liefert
`similarity()` für nichtlateinische Titel 0 und verwirft jeden Treffer, sie werden dort
also nur über den Proxy aufgelöst.

**Nur MusicBrainz kennt die Erstveröffentlichung.** Spotify nennt das Datum des
Albums, auf dem der Titel gerade liegt, iTunes das Erscheinungsdatum im Laden —
bei einem Remaster nennen beide einträchtig dasselbe falsche Jahr. Kommt ein Jahr
ohne MusicBrainz zustande, heißt es deshalb **unbestätigt** und nicht „geprüft“,
auch wenn die beiden anderen Quellen sich einig sind.

**Die Trefferzuordnung ist unscharf.** 75 % Titelähnlichkeit, 60 % beim Interpreten,
gemessen als Dice-Koeffizient über Buchstabenpaare — in PHP und im Browser dasselbe
Verfahren, was bis v0.3 nicht der Fall war.
Coverversionen mit gleichem Titel können falsch zugeordnet werden — dafür ist die
Prüfliste da.

**Der Browser kann die Wiedergabe blockieren.** Manche starten Ton im iframe erst nach
einer Berührung innerhalb des Players. Die App merkt das nach zweieinhalb Sekunden und
blendet einen Hinweis ein. Vor einer großen Runde auf dem Zielgerät testen.

**Der Scanner braucht je nach Gerät einen Umweg.** Android-Chrome bringt `BarcodeDetector`
mit, iOS-Safari nicht — dort springt `jsQR` ein. Beides nur über HTTPS.

**Verschwindet ein Track aus Spotify, ist die Karte tot.** Wie beim Original: aussortieren.
`p.php` prüft still über den oEmbed-Endpunkt und meldet es.

**Externe Skripte.** `qrcode.min.js` und `jsQR.min.js` liegen seit v0.6.29 selbst unter
`assets/vendor/` (Lizenzen in `assets/vendor/LIZENZEN.txt`). Von außen geladen wird nur noch
die Spotify-iFrame-API.

---

## Noch zu prüfen

Zwei Annahmen konnte ich nicht testen, weil die Entwicklungsumgebung keinen Zugang zu den
Diensten hatte. Beide entscheiden nur, ob der Direktweg oder der Proxy greift — die App
läuft so oder so, sagt aber im Zweifel Bescheid:

- Schickt `musicbrainz.org/ws/2` CORS-Header? (`curl -I` genügt)
- Unterstützt `itunes.apple.com/search` noch den `callback`-Parameter für JSONP?
- Legt die MusicBrainz-Recording-Suche `isrcs` der Antwort bei? Davon hängt ab, wie oft
  eine Karte einen ISRC bekommt statt der Textkennung. Kommt nichts, ist das kein Fehler —
  die Textkennung trägt genauso. Es hieße nur, dass ein ISRC einen eigenen Lookup
  (`/ws/2/recording/<mbid>?inc=isrcs`) bräuchte und damit eine zweite Anfrage pro Titel.
  Prüfen lässt sich das mit einem Blick in die CSV-Spalte `ISRC` nach dem nächsten Lauf.

---

## Offen

- **Ersatzkarte bei totem Track.** Meldung steht; als Kür eine E-Mail mit direktem Link
  zum Nacherzeugen. Achtung: An die Adresse des Spotify-Kontos kommt man nur über OAuth
  mit `user-read-email`, also mit Client-ID — praktikabel ist nur eine selbst eingetippte
  Adresse.
- **Deezer als dritte Quelle** — ebenfalls schlüsselfrei, wieder anderer Datenbias. Für
  das Kartenformat besonders interessant, weil Deezer per ISRC nachschlagen kann und
  `/track/<id>` einen ISRC mitliefert; das würde die Lücke schließen, falls MusicBrainz
  keine ISRCs herausgibt. JSONP über `output=jsonp` ist vorhanden, das Muster aus
  `sources.js` ließe sich übernehmen.
- **Abspielen ohne Spotify.** Der QR trägt inzwischen genug dafür, die Wiedergabe kann es
  noch nicht: `p.php` hängt am Spotify-Embed. Nächster Schritt wäre, bei totem Track über
  ISRC oder Interpret/Titel eine iTunes- oder Deezer-Vorschau zu suchen und die
  abzuspielen. Die Laufzeit aus dem QR dient dabei als Gegenprobe gegen Coverversionen —
  weicht der Fund um mehr als drei Sekunden ab, verwerfen.
- **`PLAY_SECS = 30` ist fest verdrahtet.** Manche Vorschauclips sind kürzer, der
  Fortschrittsbalken läuft dann ins Leere. Sauber wäre, ihn an `e.data.duration` und
  `e.data.position` aus der iFrame-API zu koppeln statt an eine Stoppuhr.
- **Ausgewogenes Deck** — aus einem großen Vorrat automatisch so auswählen, dass die
  Jahrzehnte gleichmäßig besetzt sind.
