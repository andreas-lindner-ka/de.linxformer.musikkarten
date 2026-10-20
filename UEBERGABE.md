# Übergabe — Musikkarten, Stand 27.08.2026

Diese Datei im neuen Chat hochladen. Sie enthält alles, was zum Weitermachen nötig ist.
Zusätzlich den aktuellen Projektstand als ZIP mitschicken.

---

## 1. Wo wir stehen

**v0.3 ist gebaut und getestet, aber noch nicht vollständig auf `/test` verprobt.**

Behoben in v0.3 (alle drei waren stille Datenverluste — grüne Erfolgsmeldung,
fehlende Karten):

1. **Track-Links über 30 Stück** wurden ab dem 31. mit HTTP 429 abgewiesen und von
   `deck.js` kommentarlos verworfen. Belegt: 32 Links eingefügt, 30 Karten im Deck,
   Meldung „30 Titel übernommen". Jetzt: Wiederholung nach Wartepause mit sichtbarem
   Countdown, Fehlerbilanz, Abbrechen-Knopf.
2. **Playlists über 100 Titel** wurden stumm gekürzt. Jetzt Hinweis bei genau 100.
3. **Playlist-Link plus Track-Links gemischt** — die Track-Links wurden ignoriert.
   Jetzt wird beides eingelesen.

Dazu: `version.json` neu, `diag.php` liest sie und prüft Prüfsummen, Cache-Kennung
`?v=` an allen eigenen Skripten und Stilen (`ASSET_VER` und `asset()` in `config.php`).

Geänderte Dateien: `api.php`, `config.php`, `diag.php`, `index.php`, `p.php`,
`assets/deck.js`, `version.json`, `README.md`, `CHANGELOG.md`.

Selftest: 102 bestanden, 0 fehlgeschlagen.

---

## 2. Offene Nachtests aus der letzten Sitzung

Diese drei zuerst, sie bestimmen was danach möglich ist. Jeder dauert Minuten.

### a) Bestätigen, dass v0.3 wirklich alle Links holt

50 Track-Links einlesen. Erwartung: Countdown läuft, am Ende **50 Titel** in der
Kopfzeile und eine **grüne** Schlussmeldung. Der Lauf war beim Sitzungsende noch
nicht abgeschlossen.

Wichtig: vorher **Cmd+Shift+R**, sonst greift der Browser-Cache. (Genau darüber sind
wir gestolpert; deshalb gibt es jetzt `?v=`.)

### b) Vorschaudauer messen

`tonprobe.html` loggt bereits `e.data.duration`. Gebraucht wird das Log für **einen
kurzen und einen normalen Titel**.

Die Frage: meldet das Embed bei nicht angemeldeten Hörern die **Cliplänge** (30000)
oder die **Titellänge** (z. B. 213000)?

- Cliplänge → `PLAY_SECS` kann pro Karte aus `duration` kommen
- Titellänge → Clipende erkennen, wenn `isPaused` auf true springt, während der
  eigene Timer noch läuft; die `position` in dem Moment ist die Cliplänge

Beides löst nebenbei den Fortschrittsbalken, der aktuell nach Wanduhr läuft statt
nach `position`.

### c) Gibt es noch eine Vorschau-URL?

```
curl -s 'https://open.spotify.com/embed/track/3n3Ppam7vgaVa1iaRUc9Lp' \
  | grep -o 'audioPreview[^}]*}'
```

Kommt eine `p.scdn.co`-Adresse heraus, wäre Abspielen ohne iFrame möglich —
mit exakter Startposition (relevant für Klassik) und ohne die iOS-Autoplay-Zicken.
Rechtlich heikler als der Embed; ist eine Entscheidung des Betreibers, keine
technische.

---

## 3. Aufgabe für morgen: falsche Jahre

Nach der Rangfolge des Projekts (falsche Jahre auf gedrucktem Papier sind teurer als
Sicherheitslücken) der dringendste Block. Drei zusammenhängende Befunde.

### 3.1 `cleanTitle` läuft in PHP und JS unterschiedlich

`lib/text.php` Zeile 14–19 und `assets/sources.js` Zeile 28–36.

Der JS-Bindestrichregel fehlen **neun** Schlagworte, die die PHP-Fassung hat:

```
live, edit, expanded, bonus track, radio version,
re-?recorded, remastered version, digitally remastered, \d{4} remaster
```

Gemessene Auswirkung:

| Eingabe | PHP | Browser |
|---|---|---|
| `Stairway to Heaven - Live` | `Stairway to Heaven` | *unverändert* |
| `Song - Bonus Track` | `Song` | *unverändert* |
| `Track - Re-Recorded` | `Track` | *unverändert* |
| `Yes - Expanded` | `Yes` | *unverändert* |

**Warum das schlimmer ist als bloße Uneinheitlichkeit:** Der Browser fragt
MusicBrainz mit `"Stairway to Heaven - Live"` — findet also eher eine Live-Aufnahme —
und meldet das Ergebnis an `contribute`. Dort baut PHP den Cache-Schlüssel aus dem
**rohen** Titel und wendet dabei seine eigene, längere Liste an. Das Live-Jahr landet
unter dem Schlüssel der Studioaufnahme. Für alle Nutzer, 30 Tage lang, auf Papier.

`fragmentFor()` in `deck.js` benutzt dieselbe JS-Fassung, also steht „- Live" auch im
QR-Code.

### 3.2 Die Wortlisten greifen mitten in Wörtern

Kein `\b` um die Alternation, in beiden Sprachen. Gemessen:

```
(Deliver Us)          ->  ""          (leer! "deLIVEr")
Sunday - Meditation   ->  "Sunday"    ("mEDITation")
```

Ein leerer Titel bedeutet Cache-Schlüssel `mb_<interpret>|` — alle solchen Titel
desselben Interpreten kollidieren darauf. Betrifft auch `Alive`, `Oliver`, `Credits`,
`Edition`, `Mixtape`.

Behebung: `\b(...)\b` in beiden Fassungen. Vorsicht bei `re-?recorded` und
`\d{4} remaster`, dort verhält sich `\b` anders als erwartet.

### 3.3 `similarity()` ist in beiden Sprachen ein anderes Verfahren

PHP nutzt `similar_text()`, JS den Dice-Koeffizienten — bei identischen Schwellen
(0,75 für Titel, 0,60 für Interpret). Über 4000 Zufallspaare gemessen: **1,6 %**
unterschiedliche Annehmen/Verwerfen-Entscheidungen an der Interpretenschwelle.

```
"the night" / "night the"   PHP 0,556 (verworfen)   JS 0,750 (angenommen)
"the moon"  / "time moon"   PHP 0,824 (angenommen)  JS 0,667 (verworfen)
```

Empfehlung: Dice in PHP nachbauen (etwa zwölf Zeilen). `similar_text` ist zusätzlich
bei längeren Zeichenketten quadratisch.

### 3.4 Und der eigentliche Auftrag: gemeinsamer Prüfsatz

`lib/selftest_cardid.php` vergleicht heute nur `assets/cardid.js` gegen
`lib/cardid.php` über node. Der Changelog behauptet, der Selftest prüfe auch die
Gleichheit von `normalize()` — **das tut er nicht.** Verglichen wird nur `cardid.js`.

Zu bauen: dieselbe Mechanik für `cleanTitle`, `primaryArtist`, `normalize` und
`similarity`. Danach stimmt auch die Changelog-Zeile wieder.

### 3.5 Bekannter Nebenbefund: `normalize()` bei nichtlateinischer Schrift

Drei Wege, drei Ergebnisse:

| Eingabe | PHP ohne intl | PHP mit intl | Browser |
|---|---|---|---|
| `日本語` | `""` | `"ri ben yu"` | `""` |
| `Пугачёва` | `""` | `"pugaceva"` | `""` |
| `İstanbul` | `"stanbul"` | `"istanbul"` | `"istanbul"` |
| `ǆungla` | `"ungla"` | `"dzungla"` | `"ungla"` |

`Any-Latin` transliteriert, `normalize('NFD')` nicht. Die **Cache-Schlüssel** bleiben
konsistent, weil sie immer PHP-seitig entstehen. Aber `similarity()` läuft im Browser
über den leeren String und liefert dort 0 — verwirft also jeden Treffer für
nichtlateinische Titel. K-Pop und J-Pop scheitern im Browser stumm und funktionieren
über den Proxy.

Gehört in denselben Prüfsatz, ist aber eine eigene Entscheidung (Transliteration im
Browser nachbauen oder auf PHP verlagern).

---

## 4. Restliche Liste, nach Gewicht

- **`contribute` ist eine offene Schreibfunktion in die Jahrestabelle.** Jeder kann
  beliebige Jahre für beliebige Interpret/Titel-Paare eintragen, erster gewinnt,
  30 Tage. Vorschläge: `via` in der `lookup`-Antwort mitgeben, damit `merge()`
  Client-Beiträge als `thin` wertet; oder nur annehmen wenn beide Quellen im selben
  Aufruf übereinstimmen, mit kurzer TTL.
- **Die Bremse ist per Header aushebelbar.** `rl_key()` nimmt
  `HTTP_X_FORWARDED_FOR` und davon den **ersten** Eintrag — client-kontrolliert.
  Hinter einem Reverse Proxy ist der **letzte** richtig, und XFF sollte nur zählen
  wenn `REMOTE_ADDR` die Proxy-Adresse ist. Voraussetzung für den Punkt darüber.
- **`cache_remember` speichert auch Fehlschläge.** `sp_playlist_tracks()` gibt bei
  einem Netzhänger `[]` zurück, und das wird 30 Tage lang abgelegt. Zwei Zeilen.
- **`check` in `p.php` Zeile 88** läuft bei jedem Scan, ist ungecacht und schickt die
  Track-Kennung an den Server — obwohl der Kommentar zehn Zeilen darüber das
  Gegenteil zusagt. Besser: erst fragen wenn die Wiedergabe scheitert.
- **Deck-Import prüft kein Feld.** `c.status`, `c.spread`, `c.year` und die
  `sources`-Schlüssel gehen ungefiltert in `innerHTML` (`renderRows`). Eine geteilte
  `deck.json` kann Code ausführen. Interpret und Titel sind korrekt über
  `textContent` abgesichert, der Rest nicht. Auch: `c.sources.spotify` im CSV-Export
  wirft, wenn `sources` fehlt; `migrate()` legt es nicht an.
- **`CardId.decode` prüft die Spotify-Kennung nicht.** Im v1-Zweig gilt
  `^[0-9A-Za-z]{22}$`, im v2-Zweig wird `p[0]` roh übernommen und landet als
  `'spotify:track:' + sid` in `loadUri()`.
- **Mehrere Playlist-Links in einem Rutsch** — das `[0]` in `api.php` Zeile 156.
  Reiner Komfort. Offene Frage dabei: woher der Deckname kommt.
- **Kappung zählt Zeichen, QR-Code zählt Bytes.** `CARDID_MAX_ARTIST = 28` /
  `MAX_TITLE = 40` sind Zeichen; ein kyrillischer oder japanischer Titel erzeugt ein
  Fragment von über 400 Zeichen. Die Kapazitätsprüfung beim Drucken fängt das ab, es
  rutscht also nicht stumm durch — solche Karten wären aber nicht druckbar.
- ~~**CDN-Skripte ohne `integrity`.**~~ Erledigt in v0.6.29: `qrcodejs` und
  `jsQR` liegen unter `assets/vendor/`.
- **`diag.php` liegt offen im Netz**, ohne Bremse, und macht pro Aufruf zwei
  MusicBrainz- und eine iTunes-Anfrage — ein bequemer Weg, die Server-IP zu
  verbrennen, komplett an `api.php` vorbei.
- **Reversibler IP-Hash.** `sha256(ip|datum)` auf 24 Hex; der IPv4-Raum ist in
  Sekunden durchprobiert. Ein einmalig erzeugtes Zufallssalz in `data/` behebt es.
- **Prüfen: liefert `data/` unter Plesk wirklich 403?** nginx ignoriert `.htaccess`
  oft. Ungeprüft.

---

## 5. Ideen, noch nicht begonnen

- **Wikidata als vierte Jahresquelle.** Über die MusicBrainz-Kennung eindeutig
  auflösbar (`haswbstatement:P4404=<MBID>`), kein Titelraten, CORS-frei. Macht aus
  „Quellen uneinig" eine Abstimmung mit drei Stimmen. P577 für
  Veröffentlichung, P571/P1191 für Entstehung und Uraufführung.
- **Wikipedia-Overlay** bei uneinigen Quellen, über
  `de.wikipedia.org/api/rest_v1/page/summary/<Titel>`. CC BY-SA, Namensnennung nötig.
- **Deezer über die ISRC** (`api.deezer.com/2.0/track/isrc:XXX`) — schlüssellos,
  CORS-frei, liefert eine 30-Sekunden-Vorschau. Würde Klartextdecks spielbar machen.
- **Klassik-Decks.** Bricht die Grundannahme: das Jahr ist nicht die
  Erstveröffentlichung, sondern Komposition oder Uraufführung. Datenweg geht über das
  **Werk** statt die Aufnahme (MusicBrainz Recording → Work → Komponist).
  `clean_title` ist eine reine Pop-Regel und muss abschaltbar sein. Toleranz pro
  Deckart. **Jetzt zu entscheiden:** ein sechstes Feld `startSek` im Kartenformat
  reservieren — der Ohrwurm sitzt selten bei 0:00, und das Format steht auf Papier.
  Positionelle Felder werden von heutigen Lesern ignoriert, ein Nachrüsten später
  bedeutet Neudruck.
- **Keine Werbung mit fremden Marken.** Entschieden: Anleitungen zum Teilen von
  Playlists bleiben generisch, ohne Anspielung auf ein bestimmtes Produkt.

---

## 6. Arbeitsweise

- Vor Codeänderungen: **voller Plan mit Rückfragen**, erst danach schreiben.
- Auslieferung als **flache ZIPs** (kein Wurzelordner), zusätzlich ein kleines
  `aenderungen.zip` nur mit den berührten Dateien, und die Dateien einzeln.
- `CHANGELOG.md` listet, welche Dateien sich je Update ändern.
- `version.json` nach jeder Änderung neu erzeugen (Prüfsummen!), sonst meldet
  `diag.php` Abweichungen.
- Nach jeder Änderung: `php -l` über alle PHP-Dateien, `node --check` über die JS,
  `php selftest.php` (muss 102/0 sagen), `php diag.php` (muss 22 Dateien ohne
  Abweichung melden).
- Behauptungen werden **gemessen, nicht geschätzt** — heute hat eine Simulation
  aufgedeckt, dass eine geplante Taktung der Anfragen kontraproduktiv gewesen wäre
  (21 statt 12 Minuten bei gleichem Ergebnis), weil das Bremsfenster nicht gleitend
  aufgeht, sondern erst nach 60 Sekunden Ruhe.

### Umgebung

PHP 8.4 auf Netcup (Plesk), Testverzeichnis `/t3st` unter
`musikkarten.linxformer.de`. Vanilla JS, kein Framework, dateibasierter Cache unter
`data/`, Deck im localStorage. Entwickler arbeitet am Mac, Kommunikation auf Deutsch,
informell.

Bremsenwerte: 400 pro Stunde, 30 pro Minute. Kosten: `year` 3, `playlist` 5, alles
andere 1.
