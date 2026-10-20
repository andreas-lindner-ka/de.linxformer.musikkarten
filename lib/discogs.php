<?php
declare(strict_types=1);

/**
 * Discogs als vierte Quelle - und als erste neben MusicBrainz, die die
 * ERSTveroeffentlichung kennt.
 *
 * Discogs unterscheidet den Master Release (die Werkebene) von den
 * einzelnen Veroeffentlichungen. Das year eines Masters ist das Jahr
 * der ersten Ausgabe, nicht das der Compilation, auf der der Titel
 * gerade liegt. Genau die Angabe fehlt Spotify und iTunes - und
 * deshalb stand seit v0.5.6 bei fast jeder Karte 'unconfirmed'.
 *
 * Gemessen am 31.08.2026 an vier Ausreissern des Testdecks:
 *
 *   Heintje - Mama            Discogs 1967   iTunes 2004
 *   Wet Wet Wet - Love Is...  Discogs 1994   iTunes 1986
 *   Rudi Carrell - Sommer     Discogs 1975   (Single, 486 Sammler)
 *   Enrico Caruso - La donna  Discogs nichts iTunes 1965
 *
 * Der Caruso-Fall ist kein Mangel, sondern das gewuenschte Verhalten:
 * die fruehen Schellackplatten tragen kein year, und ein Schweigen ist
 * verwertbar - ein falsches Jahr nicht.
 *
 * WARUM q= UND NICHT track=
 *
 * Die API kennt Feldsuchen (artist=, track=). Das sieht sauberer aus
 * und ist gemessen schlechter. track= durchsucht Track-LISTEN, und die
 * sind bei einer 7"-Single von 1975 oft gar nicht erfasst, bei einer
 * CD-Compilation von 2003 dagegen immer. Bei "Rudi Carrell - Wann
 * wird's mal wieder richtig Sommer" lieferte
 *
 *   artist=Rudi Carrell&track=Wann wird's...  -> 1 Treffer, 2003, Compilation
 *   q=Rudi Carrell Wann wird's...             -> 22 Treffer, darunter 1975
 *
 * Die Feldsuche bevorzugt also systematisch spaete Wiederveroeffent-
 * lichungen - genau die Falle, wegen der dieses Projekt existiert.
 * q= durchsucht Release-Titel und findet die Single, weil sie so
 * heisst wie der Song.
 *
 * SCHLUESSELLOS
 *
 * Die Doku sagt bei /database/search "Authentication (as any user) is
 * required". Gemessen antwortet der Endpunkt ohne jede Kennung. Die
 * beiden Konstanten unten sind deshalb optional: leer gelassen laeuft
 * es im niedrigen Kontingent (25/min), mit Key und Secret im hohen
 * (60/min). Key/Secret und NICHT ein persoenliches Token - das wuerde
 * zusaetzlich als Person authentifizieren und damit Zugriff auf
 * Sammlung und Marktplatz eroeffnen, was auf einem offen
 * erreichbaren Server nichts zu suchen hat.
 */

if (!defined('DISCOGS_KEY'))    { define('DISCOGS_KEY', ''); }
if (!defined('DISCOGS_SECRET')) { define('DISCOGS_SECRET', ''); }

/* 25 Aufrufe pro Minute ohne Kennung sind einer alle 2,4 Sekunden.
 * Bis v0.6.0 liessen 2600 ms nur wenig Luft, weil das Fenster
 * gleitend gemessen wird. Seit v0.6.1 haelt der Abgleich bei einer
 * eigenen 429 sofort an, statt weiter Karte fuer Karte anzuklopfen -
 * vorher blieb das der einzige Puffer, jetzt darf das Intervall selbst
 * grosszuegiger sein. 3000 ms lassen mehr Abstand zur Grenze, gerade
 * weil sich alle Besucher die Server-IP teilen. Mit Key und Secret
 * waeren 60/min erlaubt; das Intervall bleibt trotzdem konservativ. */
if (!defined('DISCOGS_MIN_INTERVAL_US')) { define('DISCOGS_MIN_INTERVAL_US', 3000000); }

/** Kopfzeilen fuer den Abruf. Kennung nur, wenn eingetragen. */
function dg_headers(): array
{
    // Ueber die Kopfzeile, nicht ueber den Query-String: das Secret
    // stuende sonst in jeder Zugriffsprotokollzeile und in jedem
    // Zwischenspeicher auf dem Weg.
    $h = ['ua' => MB_USER_AGENT];

    if (DISCOGS_KEY !== '' && DISCOGS_SECRET !== '') {
        $h['headers'] = ['Authorization: Discogs key=' . DISCOGS_KEY
                                    . ', secret=' . DISCOGS_SECRET];
    }

    return $h;
}

function dg_cache_key(string $artist, string $title): string
{
    return 'dg_' . normalize(primary_artist($artist)) . '|' . normalize(clean_title($title));
}

/**
 * Discogs liefert Interpret und Titel als EINEN String:
 * "Rudi Carrell - Wann Wird's Mal Wieder Richtig Sommer".
 * Getrennt wird am ERSTEN " - ", weil der Titel selbst welche
 * enthalten darf ("Rigoletto - La Donna E Mobile").
 *
 * Das angehaengte Sternchen markiert bei Discogs eine abweichende
 * Namensschreibung ("Sig. Enrico Caruso*") und gehoert nicht zum Namen.
 */
function dg_split(string $t): array
{
    $i = mb_strpos($t, ' - ');
    if ($i === false) {
        return ['artist' => '', 'title' => $t];
    }

    return [
        'artist' => rtrim(mb_substr($t, 0, $i), '*'),
        'title'  => mb_substr($t, $i + 3),
    ];
}

/** Liefert Treffer, null (belegt nichts gefunden) - oder wirft SourceError. */
function dg_lookup(string $artist, string $title): ?array
{
    $artist = primary_artist($artist);
    $title  = clean_title($title);
    if ($artist === '' || $title === '') {
        return null;
    }

    $key = dg_cache_key($artist, $title);
    $hit = cache_get($key);
    if ($hit !== false) {
        return $hit;
    }

    $url = 'https://api.discogs.com/database/search?type=master&per_page=50&q='
         . rawurlencode($artist . ' ' . $title);

    throttle('discogs', DISCOGS_MIN_INTERVAL_US);
    $data = source_json('discogs', $url, dg_headers()); // wirft bei Fehlschlag

    $best = dg_pick($data, $artist, $title);
    cache_set($key, $best);
    return $best;
}

/**
 * Waehlt aus der Trefferliste den passenden Master.
 *
 * Gemessen an "Rudi Carrell - Wann wird's mal wieder richtig Sommer":
 * von 22 Treffern ueberlebt genau einer die Filter, und es ist der
 * richtige. Bemerkenswert sind zwei Treffer, die NICHT gewinnen:
 *
 *   "Various - Super 20 - Super Neu" hat 758 Sammler, deutlich mehr
 *   als die Single mit 486. Eine Regel nach Verbreitung haette hier
 *   danebengegriffen.
 *
 *   "Various - Die Hits Des Jahres 1975" traegt das richtige Jahr
 *   sogar im Namen - faellt aber am Interpreten. Richtig so: gefiltert
 *   wird nach Uebereinstimmung, nicht nach Verbreitung.
 */
function dg_pick(array $data, string $artist, string $title): ?array
{
    if (empty($data['results'])) {
        return null;
    }

    $best = null;

    foreach ($data['results'] as $r) {
        if (!is_array($r)) { continue; }

        // year fehlt bei alten Schellackplatten und manchen Neuein-
        // traegen ganz. Drei von 22 Treffern bei Carrell, drei von
        // sieben bei Caruso. Kein Jahr heisst kein Kandidat - nicht
        // Jahr 0.
        $y = isset($r['year']) ? (int) $r['year'] : 0;
        if ($y < 1900) { continue; }

        $s = dg_split((string) ($r['title'] ?? ''));

        // Sampler tragen "Various" als Interpret. Sie enthalten den
        // Titel, sind aber nie das Werk - und ihr Jahr ist genau das
        // Wiederveroeffentlichungsjahr, das hier nichts zu suchen hat.
        if (preg_match('~^various~i', $s['artist'])) { continue; }

        $simTitle  = similarity(clean_title($s['title']), $title);
        $simArtist = similarity($s['artist'], $artist);
        if ($simTitle < 0.75 || $simArtist < 0.6) { continue; }

        $fmt  = array_map('strtolower', (array) ($r['format'] ?? []));
        $comp = in_array('compilation', $fmt, true);

        $cand = [
            'year'   => $y,
            'match'  => round(($simTitle + $simArtist) / 2, 3),
            'comp'   => $comp,
            'title'  => $s['title'],
            'artist' => $s['artist'],
        ];

        if ($best === null
            || $cand['match'] > $best['match']
            // Bei gleicher Guete verliert die Compilation gegen die
            // Erstausgabe ...
            || ($cand['match'] === $best['match'] && $best['comp'] && !$cand['comp'])
            // ... und danach gewinnt das aeltere Jahr, sonst rutschen
            // Neuauflagen nach vorn.
            || ($cand['match'] === $best['match'] && $cand['comp'] === $best['comp']
                && $cand['year'] < $best['year'])) {
            $best = $cand;
        }
    }

    return $best;
}
