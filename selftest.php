<?php
/**
 * Prüft die Logik ohne Netzzugriff, indem der Cache vorbefüllt wird.
 * Aufruf auf der Kommandozeile:  php selftest.php
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';
// Haengt an api.php, nicht an config.php - siehe dort.
require_once __DIR__ . '/lib/wikipedia.php';
require_once __DIR__ . '/lib/discogs.php';

$pass = 0;
$fail = 0;

function check(string $what, mixed $got, mixed $want): void
{
    global $pass, $fail;
    if ($got === $want) {
        $pass++;
        printf("  ok    %s\n", $what);
    } else {
        $fail++;
        printf("  FEHLT %s\n        erwartet: %s\n        bekommen: %s\n",
            $what, var_export($want, true), var_export($got, true));
    }
}

echo "\nTitelbereinigung\n";
check('Remaster-Suffix',   clean_title('Bohemian Rhapsody - 2011 Remaster'), 'Bohemian Rhapsody');
check('Klammerzusatz',     clean_title('Africa (Remastered)'), 'Africa');
check('Single Version',    clean_title('Smooth Operator - Single Version'), 'Smooth Operator');
check('Feature',           clean_title('Stimme (feat. Mark Forster)'), 'Stimme');
check('unveraendert',      clean_title('99 Luftballons'), '99 Luftballons');
check('Bindestrich bleibt', clean_title('Sing-Sing'), 'Sing-Sing');

echo "\nInterpreten\n";
check('erster Interpret',  primary_artist('EFF, Mark Forster, Felix Jaehn'), 'EFF');
check('Ampersand',         primary_artist('Simon & Garfunkel'), 'Simon');

echo "\nJahreszahlen\n";
check('ISO-Datum',   year_from('1985-03-01'), 1985);
check('Freitext',    year_from('Sade · Song · 1984'), 1984);
check('zu alt',      year_from('1742-01-01'), null);
check('leer',        year_from(''), null);

echo "\nAehnlichkeit\n";
check('identisch',   similarity('Africa', 'Africa'), 1.0);
check('Umlaute',     similarity('Fuer Elise', 'Für Elise'), 1.0);

echo "\nNormalisierung - muss unabhaengig von intl gleich sein\n";
echo "  (intl ist hier " . (function_exists('transliterator_transliterate') ? 'GELADEN' : 'nicht geladen') . ")\n";
check('ue statt u',      normalize('Für'), 'fuer');
check('oe statt o',      normalize('Grönemeyer'), 'groenemeyer');
check('ss statt s',      normalize('Weiß'), 'weiss');
check('Akzent faellt',   normalize('Beyoncé'), 'beyonce');
check('Ligatur',         normalize('Œuvre'), 'oeuvre');
check('nordisch',        normalize('Håkan'), 'hakan');
check('slawisch',        normalize('Dvořák'), 'dvorak');
check('durchstrichenes l', normalize('Łódź'), 'lodz');

echo "\nFlagging (Cache vorbefuellt, kein Netz)\n";

$seeded = [];

function seed(string $artist, string $title, ?int $mbYear, ?int $itYear): array
{
    global $seeded;
    $a = primary_artist($artist);
    $t = clean_title($title);
    $seeded[] = mb_cache_key($a, $t);
    $seeded[] = it_cache_key($a, $t, 'DE');
    cache_set(mb_cache_key($a, $t),
        $mbYear === null ? null : ['year' => $mbYear, 'mbid' => 'x', 'score' => 100,
                                   'match' => 1.0, 'title' => $t, 'artist' => $a]);
    cache_set(it_cache_key($a, $t, 'DE'),
        $itYear === null ? null : ['year' => $itYear, 'match' => 1.0,
                                   'title' => $t, 'artist' => $a]);
    return ['artist' => $artist, 'title' => $title];
}

// Einig: Spotify 1983, MB 1983, iTunes 1984 -> Spannweite 1
$t = seed('Nena', '99 Luftballons', 1983, 1984) + ['year' => 1983];
$r = resolve_track($t, 2);
check('einige Quellen -> ok', $r['status'], 'ok');
check('Jahr von MusicBrainz', $r['year'], 1983);

// Klassischer Remaster-Fall: Spotify sagt 2015, MB sagt 1971
$t = seed('Led Zeppelin', 'Stairway to Heaven - Remaster', 1971, 1971) + ['year' => 2015];
$r = resolve_track($t, 2);
check('Remaster -> conflict', $r['status'], 'conflict');
check('Spannweite 44', $r['spread'], 44);
check('Kartenjahr korrigiert', $r['year'], 1971);

// Genau an der Toleranzgrenze
$t = seed('Testband', 'Grenzfall', 1990, 1992) + ['year' => 1992];
$r = resolve_track($t, 2);
check('Delta 2 bei Toleranz 2 -> ok', $r['status'], 'ok');

$t = seed('Testband', 'Knapp drueber', 1990, 1993) + ['year' => 1993];
$r = resolve_track($t, 2);
check('Delta 3 bei Toleranz 2 -> conflict', $r['status'], 'conflict');

// Nur eine Quelle
$t = seed('Unbekannt', 'Nur Spotify', null, null) + ['year' => 2001];
$r = resolve_track($t, 2);
check('einzelne Quelle -> thin', $r['status'], 'thin');

// Gar nichts
$t = seed('Unbekannt', 'Nichts da', null, null) + ['year' => null];
$r = resolve_track($t, 2);
check('keine Quelle -> missing', $r['status'], 'missing');
check('kein Jahr', $r['year'], null);

require __DIR__ . '/lib/selftest_cardid.php';
require __DIR__ . '/lib/selftest_text.php';

echo "\nSpotify-Linkerkennung\n";
$ids = sp_extract_ids(
    "https://open.spotify.com/playlist/26zIHVncgI9HmHlgYWwnDi\n"
  . "https://open.spotify.com/intl-de/track/4uLU6hMCjMI75M1A2tKUQC?si=abc\n"
  . "spotify:track:1301WleyT98MSxVHPZCA6M"
);
check('Playlist erkannt', $ids['playlists'], ['26zIHVncgI9HmHlgYWwnDi']);
check('zwei Tracks erkannt', count($ids['tracks']), 2);


echo "\nRueckzugsschalter\n";
breaker_ok('testsrc');
check('anfangs frei', breaker_state('testsrc')['fails'], 0);
breaker_fail('testsrc'); breaker_fail('testsrc');
$open = false;
try { breaker_guard('testsrc'); } catch (SourceError $e) { $open = true; }
check('nach 2 Fehlschlaegen noch offen', $open, false);
breaker_fail('testsrc');
$kind = null;
try { breaker_guard('testsrc'); } catch (SourceError $e) { $kind = $e->kind; }
check('nach 3 Fehlschlaegen pausiert', $kind, 'breaker');
check('Pause wird gemeldet', array_key_exists('testsrc', breaker_report(['testsrc'])), true);
breaker_ok('testsrc');
$kind = null;
try { breaker_guard('testsrc'); } catch (SourceError $e) { $kind = $e->kind; }
check('Erfolg setzt zurueck', $kind, null);

echo "\nFehler werden nicht gecacht\n";
$key = mb_cache_key('Testband', 'Netzfehler');
cache_set($key, 'MARKER');
check('Cache-Schluessel stabil', mb_cache_key('Testband', 'Netzfehler'), $key);
$f = cache_path($key); @unlink($f);
check('nichts gecacht nach Fehlschlag', cache_get($key), false);

echo "\nZusammenfuehrung bei Ausfall\n";
$r = merge_sources(1995, null, null, ['musicbrainz' => ['kind' => 'throttled', 'message' => 'x']], 2);
check('Ausfall + eine Quelle -> error', $r['status'], 'error');
check('kein Jahr bei error', $r['year'], null);
$r = merge_sources(1983, 1983, null, ['itunes' => ['kind' => 'blocked', 'message' => 'x']], 2);
check('Ausfall aber zwei Quellen -> ok', $r['status'], 'ok');
$r = merge_sources(null, null, null, [], 2);
check('sauber nichts gefunden -> missing', $r['status'], 'missing');

echo "\nZusammenfuehrung ohne MusicBrainz\n";
// Spotify und iTunes koennen sich bestens einig sein und trotzdem beide
// das Jahr einer Wiederveroeffentlichung nennen. Ohne MusicBrainz gibt
// es dafuer keine Gegenprobe - das darf nicht 'ok' heissen.
$r = merge_sources(2015, null, 2015, [], 2);
check('einig, aber ohne MusicBrainz -> unconfirmed', $r['status'], 'unconfirmed');
check('Jahr wird trotzdem gefuehrt', $r['year'], 2015);
$r = merge_sources(2015, 1971, 2015, [], 2);
check('mit MusicBrainz und Spannweite -> conflict', $r['status'], 'conflict');
$r = merge_sources(1983, 1983, 1984, [], 2);
check('mit MusicBrainz und einig -> ok', $r['status'], 'ok');
$r = merge_sources(2015, null, null, [], 2);
check('nur Spotify bleibt thin', $r['status'], 'thin');
check('Beschriftung', status_label('unconfirmed'), 'unbestätigt');

echo "\nRueckzugsschalter unterscheidet Drosselung und Sperre\n";
// Drosselung geht von selbst vorbei, eine Sperre nicht. Fuer beides
// dieselbe Staffel machte aus einer Lastspitze eine Stunde Zwangspause.
breaker_ok('t_drossel');
for ($i = 0; $i < 3; $i++) { breaker_fail('t_drossel', 'throttled'); }
check('3x gedrosselt laeuft noch', breaker_state('t_drossel')['until'] <= time(), true);
breaker_fail('t_drossel', 'throttled');
$rest = breaker_state('t_drossel')['until'] - time();
check('4x gedrosselt -> halbe Minute', $rest > 0 && $rest <= 30, true);

breaker_ok('t_sperre');
for ($i = 0; $i < 3; $i++) { breaker_fail('t_sperre', 'blocked'); }
$rest = breaker_state('t_sperre')['until'] - time();
check('3x gesperrt -> eine Minute', $rest > 30 && $rest <= 60, true);
breaker_ok('t_drossel');
breaker_ok('t_sperre');

echo "\nErscheinungsjahre von Spotify (Sammelabruf)\n";
// Die Einbettung einer Playlist traegt kein Datum - nur die eines
// einzelnen Titels. Ohne diesen Nachtrag bleibt spYear leer und Spotify
// faellt als Quelle komplett aus.
cache_set('sp_tr_aaaaaaaaaaaaaaaaaaaaaa', ['id' => 'aaaaaaaaaaaaaaaaaaaaaa', 'year' => 1974]);
cache_set('sp_tr_bbbbbbbbbbbbbbbbbbbbbb', ['id' => 'bbbbbbbbbbbbbbbbbbbbbb', 'year' => null]);
$r = sp_years_for(['aaaaaaaaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbbbbbbbbb', 'zukurz', '!!!!!!!!!!!!!!!!!!!!!!']);
check('Jahr aus dem Cache',        $r['years']['aaaaaaaaaaaaaaaaaaaaaa'] ?? 'fehlt', 1974);
// Nicht mit ?? pruefen - das faengt ein echtes null genauso ab wie
// einen fehlenden Schluessel, und genau die beiden gilt es zu trennen.
check('bekannt ohne Jahr ist gemeldet', array_key_exists('bbbbbbbbbbbbbbbbbbbbbb', $r['years']), true);
check('und zwar als null',              $r['years']['bbbbbbbbbbbbbbbbbbbbbb'], null);
check('unsinnige Kennung ignoriert', count($r['years']), 2);
check('Cache kostet kein Zeitbudget', $r['offen'], 0);

echo "\nSpotify-Jahr macht aus einer Quelle zwei\n";
// Genau das fehlte bis v0.5.5: ohne spYear blieb jede Karte bei 'thin',
// und eine Gegenprobe gab es nie.
check('ohne Spotify-Jahr -> thin', merge_sources(null, null, 1981, [], 2)['status'], 'thin');
check('mit Spotify-Jahr, einig',   merge_sources(1981, null, 1981, [], 2)['status'], 'unconfirmed');
check('mit Spotify-Jahr, uneinig', merge_sources(1949, null, 1984, [], 2)['status'], 'conflict');

echo "\nDiscogs\n";

// Interpret und Titel kommen als EIN String, getrennt am ersten " - ".
check('Trennung',       dg_split("Rudi Carrell - Wann Wird's Mal Wieder Richtig Sommer"),
      ['artist' => 'Rudi Carrell', 'title' => "Wann Wird's Mal Wieder Richtig Sommer"]);
// Der Titel darf selbst einen Bindestrich tragen - nur der ERSTE trennt.
check('zweiter Strich', dg_split('Enrico Caruso - Rigoletto - La Donna È Mobile')['title'],
      'Rigoletto - La Donna È Mobile');
// Das Sternchen markiert bei Discogs eine abweichende Schreibung.
check('Sternchen weg',  dg_split('Sig. Enrico Caruso* - La Donna É Mobile')['artist'],
      'Sig. Enrico Caruso');
check('ohne Trenner',   dg_split('Nur Ein Titel')['artist'], '');

// Alle folgenden Antworten stammen aus echten Abrufen vom 31.08.2026.

// Carrell: von 22 Treffern ueberlebt genau einer. Bemerkenswert sind
// die beiden, die NICHT gewinnen - "Super 20" hat mit 758 Sammlern
// mehr als die Single, und "Die Hits Des Jahres 1975" traegt das
// richtige Jahr im Namen, faellt aber am Interpreten.
$carrell = ['results' => [
    ['year' => '1975', 'format' => ['Vinyl', '7"', 'Single'],
     'title' => "Rudi Carrell - Wann Wird's Mal Wieder Richtig Sommer"],
    ['year' => '2003', 'format' => ['CD', 'Album', 'Compilation'],
     'title' => 'Rudi Carrell - Kein Sommer Ohne Rudi'],
    ['year' => '1975', 'format' => ['Vinyl', 'LP', 'Compilation'],
     'title' => 'Various - Super 20 - Super Neu'],
    ['year' => '1991', 'format' => ['Vinyl', 'LP', 'Compilation'],
     'title' => 'Various - Die Hits Des Jahres 1975 Folge 2'],
]];
$p = dg_pick($carrell, 'Rudi Carrell', "Wann wird's mal wieder richtig Sommer");
check('Carrell 1975', $p['year'] ?? null, 1975);

// Heintje: iTunes sagt 2004. Der erste Treffer der Antwort ist
// "Mama '95" von 1995 - die Reihenfolge von Discogs ist also NICHT
// verlaesslich, entscheiden muss der Titelabgleich.
$heintje = ['results' => [
    ['year' => '1995', 'format' => ['CD', 'Maxi-Single'], 'title' => "Heintje - Mama '95"],
    ['year' => '1967', 'format' => ['Vinyl', '7"', 'Single'], 'title' => 'Heintje - Mama'],
    ['year' => '1990', 'format' => ['Vinyl', 'LP', 'Compilation'],
     'title' => 'Heintje - Mama - Seine Grossen Erfolge'],
]];
check('Heintje 1967', dg_pick($heintje, 'Heintje', 'Mama')['year'] ?? null, 1967);

// Wet Wet Wet: das Lied ist von 1967 (The Troggs), die Fassung auf der
// Karte von 1994. Es braucht KEINE Sonderregel fuer Coverversionen -
// unter diesem Interpreten existiert der aeltere Master gar nicht.
$wet = ['results' => [
    ['year' => '1994', 'format' => ['Vinyl', '7"', 'Single'],
     'title' => 'Wet Wet Wet - Love Is All Around'],
    ['year' => '1995', 'format' => ['CD', 'Album'], 'title' => 'Wet Wet Wet - Picture This'],
    ['year' => '1994', 'format' => ['Vinyl', '12"', 'Promo'],
     'title' => 'Swing Out Sister / Wet Wet Wet - La La (Means I Love You) / Love Is All Around'],
]];
check('Wet 1994', dg_pick($wet, 'Wet Wet Wet', 'Love Is All Around')['year'] ?? null, 1994);

// Caruso: die drei besten Treffer tragen ueberhaupt kein year, die
// uebrigen passen im Titel nicht. Ergebnis ist null - und das ist
// richtig so. Ein Schweigen ist verwertbar, ein falsches Jahr nicht.
$caruso = ['results' => [
    ['format' => ['Shellac', '78 RPM'], 'title' => 'Enrico Caruso - La Donna È Mobile'],
    ['year' => '1963', 'format' => ['Vinyl', 'LP', 'Compilation'],
     'title' => 'Enrico Caruso - The Golden Voice Of Enrico Caruso'],
]];
check('Caruso schweigt', dg_pick($caruso, 'Enrico Caruso', 'La donna è mobile'), null);

// Nur eine Compilation im Angebot, dafuer mit passendem Titel: die
// darf gewinnen, sonst ginge das Jahr ganz verloren.
$onlyComp = ['results' => [
    ['year' => '1988', 'format' => ['CD', 'Compilation'], 'title' => 'Testkuenstler - Testtitel'],
]];
check('Compilation als Notnagel',
      dg_pick($onlyComp, 'Testkuenstler', 'Testtitel')['year'] ?? null, 1988);

// Gleiche Guete, Compilation gegen Erstausgabe: die Erstausgabe gewinnt,
// auch wenn sie in der Liste hinten steht.
$beides = ['results' => [
    ['year' => '1999', 'format' => ['CD', 'Compilation'], 'title' => 'Testkuenstler - Testtitel'],
    ['year' => '1971', 'format' => ['Vinyl', 'LP', 'Album'], 'title' => 'Testkuenstler - Testtitel'],
]];
check('Erstausgabe schlägt Compilation',
      dg_pick($beides, 'Testkuenstler', 'Testtitel')['year'] ?? null, 1971);

check('leere Antwort', dg_pick(['results' => []], 'A', 'B'), null);

echo "\nStatus mit vier Quellen\n";

// Der Kern von v0.6: Discogs darf 'ok' vergeben, weil es ueber den
// Master Release die Erstveroeffentlichung kennt.
check('Discogs bestätigt',
      merge_sources(1967, null, 1967, [], 2, null, 1967)['status'], 'ok');
check('ohne Erstquelle bleibt unbestätigt',
      merge_sources(1967, null, 1967, [], 2, null, null)['status'], 'unconfirmed');
check('Discogs vor iTunes im Jahr',
      merge_sources(2015, null, 2015, [], 2, null, 1971)['year'], 1971);
check('Discogs gegen iTunes wird Konflikt',
      merge_sources(2004, null, 2004, [], 2, null, 1967)['status'], 'conflict');
check('MusicBrainz bleibt vorn',
      merge_sources(2015, 1971, 2015, [], 2, null, 1972)['year'], 1971);

echo "\nWikipedia-Aufbereitung\n";

// Der Ausschnitt kommt als HTML-Bruchstueck. Beide Fassungen stammen
// aus echten Antworten vom 31.08.2026 - nicht ausgedacht.
$roh = '<span class="searchmatch">Rock</span> Around the '
     . '<span class="searchmatch">Clock</span> ist ein Rock-\'n\'-Roll-Song aus dem Jahr 1954. '
     . 'Er wurde durch die Band <span class="searchmatch">Bill</span> '
     . '<span class="searchmatch">Haley</span> &amp; His Comets bekannt';

check('Tags raus',    str_contains(wp_plain($roh), '<'), false);
check('Entity gelöst', str_contains(wp_plain($roh), 'Haley & His Comets'), true);
check('Jahr erkannt',  wp_years_in(wp_plain($roh)), [1954]);

// Der Fall, an dem jede automatische Vorauswahl scheitert: der
// Ausschnitt nennt 1967, 1994 und nochmal 1967 - richtig fuer die
// Karte ist 1994, also die ZWEITE Zahl. Deshalb wird nicht sortiert
// und nicht gewichtet, sondern nur aufgezaehlt.
$wet = '1967; es wurde im Jahr 1994 sehr erfolgreich von Wet Wet Wet gecovert. '
     . 'Das Lied Love Is All Around wurde weltweit im Oktober 1967 veröffentlicht';
check('Reihenfolge bleibt', wp_years_in($wet), [1967, 1994]);

check('keine Zahl',    wp_years_in('ohne jede Jahreszahl'), []);

// Der Fall, der den Umbau in v0.5.8 ausgeloest hat. Der SUCHAUSSCHNITT
// endete zwei Woerter vor dem Datum und lieferte gar kein Jahr; die
// EINLEITUNG liefert alle drei, und 2013 steht vorn.
$bl = 'Blurred Lines ist ein Lied des US-amerikanischen R&B-Sängers Robin Thicke. '
    . 'Es wurde am 15. März 2013 veröffentlicht. Am 10. März 2015 entschied ein '
    . 'Gericht, dass Teile ein Plagiat von „Got to Give It Up“ von Marvin Gaye (1977) sind.';
check('Einleitung', wp_years_in($bl), [2013, 2015, 1977]);
check('kein Bruchteil', wp_years_in('Platz 11954 der Liste'), []);
check('Zukunft raus',   wp_years_in('für 2099 angekündigt'), []);
check('Klassik sichtbar', wp_years_in('Rigoletto von 1851'), [1851]);
check('Artikeladresse', wp_article_url('Love Is All Around'),
      'https://de.wikipedia.org/wiki/Love_Is_All_Around');
check('Umlaut in Adresse', wp_article_url('Küss mich'),
      'https://de.wikipedia.org/wiki/K%C3%BCss_mich');

echo "\niTunes-Intervall\n";
check('mindestens 3 Sekunden', ITUNES_MIN_INTERVAL_US >= 3000000, true);

echo "\nBremse\n";
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(1, 254);
[$ok1, ] = rl_check(1);
check('erster Aufruf erlaubt', $ok1, true);
for ($i = 0; $i < RL_MAX_BURST + 2; $i++) { [$okN, ] = rl_check(1); }
check('Burst greift', $okN, false);
foreach (glob(RL_DIR . '/*.json') ?: [] as $f) { @unlink($f); }

// Testdaten wieder entfernen, damit sie spaetere echte Abfragen nicht ueberlagern
foreach ($seeded as $key) {
    $f = cache_path($key);
    if (is_file($f)) {
        @unlink($f);
    }
}

printf("\n%d bestanden, %d fehlgeschlagen (Testdaten aus dem Cache entfernt)\n\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
