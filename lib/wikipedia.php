<?php
declare(strict_types=1);

/**
 * Wikipedia als Nachschlagehilfe - ausdruecklich KEINE Quelle.
 *
 * Der Unterschied ist wichtig: MusicBrainz, iTunes und Spotify liefern
 * Jahre, die merge_sources() gegeneinander abwaegt. Wikipedia liefert
 * Saetze, die ein Mensch liest. Nichts von hier fliesst automatisch in
 * ein Kartenjahr - der Nutzer klickt, oder es passiert nichts.
 *
 * Warum das ueber den Server laeuft und nicht aus dem Browser:
 * Wikimedia verlangt seit 2026 eine aussagekraeftige Kennung im
 * User-Agent, genau wie MusicBrainz. Ein Browser darf die Kopfzeile
 * nicht setzen. Anonyme Aufrufer teilen sich ein knappes Kontingent.
 *
 * Gemessen am 31.08.2026: der Ausschnitt aus list=search ist ein
 * Fenster um die SUCHWOERTER, nicht um die Aussage. Bei "Blurred
 * Lines" stand der richtige Artikel auf Platz eins, und der Ausschnitt
 * endete mit "... zusammen mit dem Rapper T.I. sowie dem" - zwei
 * Woerter vor "Es wurde am 15. Maerz 2013 veroeffentlicht". Der
 * Treffer bekam nicht einmal einen Jahresknopf, waehrend die
 * Rauschtreffer daneben 2020 und 2022 anboten.
 *
 * Deshalb laeuft die Suche jetzt als Generator und holt die
 * EINLEITUNG der Treffer. Dort steht das Datum bei Liedartikeln
 * praktisch immer, weil es in den ersten zwei Saetzen genannt wird.
 */

/* Sprachausgabe und Takt sind hier verankert, nicht in config.php:
 * die Datei wird nie ausgeliefert und muesste bei jedem Update von
 * Hand nachgetragen werden. Wer will, kann beides trotzdem in
 * config.php vorbelegen - defined() laesst dem den Vortritt. */
if (!defined('WP_LANG'))            { define('WP_LANG', 'de'); }
if (!defined('WP_MIN_INTERVAL_US')) { define('WP_MIN_INTERVAL_US', 400000); }
/* Weniger Treffer als frueher, dafuer mit Text: unter den fuenf
 * Suchtreffern war der vierte und fuenfte fast immer Rauschen. */
if (!defined('WP_MAX_HITS'))        { define('WP_MAX_HITS', 4); }
/* Obergrenze der API ist 1200. 700 reicht bei Liedartikeln fuer die
 * ersten drei bis vier Saetze - das Datum kommt in aller Regel im
 * zweiten. exsentences waere sauberer abgeschnitten, verzaehlt sich
 * aber an Datumsangaben wie "15. Maerz 2013". */
if (!defined('WP_MAX_CHARS'))       { define('WP_MAX_CHARS', 700); }

/**
 * Jahreszahlen aus einem Text, in der Reihenfolge des Vorkommens,
 * ohne Wiederholungen.
 *
 * Bewusst KEINE Sortierung und KEINE Gewichtung. Gemessen an
 * "Love Is All Around": der Ausschnitt nennt 1967, 1994 und nochmal
 * 1967 - richtig fuer die Karte ist 1994, also die zweite Zahl. Jede
 * Regel der Art "die erste gewinnt" oder "die aelteste gewinnt" haette
 * hier zuverlaessig danebengegriffen. Die Auswahl trifft der Mensch,
 * der den Satz daneben liest.
 *
 * Die untere Grenze liegt tiefer als YEAR_MIN, weil Wikipedia auch
 * ueber Kompositionen des 19. Jahrhunderts spricht - "La donna e
 * mobile" gehoert zu Rigoletto, 1851. Ein solches Jahr ist fuer die
 * Karte meist falsch, aber es soll sichtbar sein und nicht
 * stillschweigend fehlen.
 */
function wp_years_in(string $text): array
{
    $max = (int) date('Y') + 1;
    $out = [];

    if (preg_match_all('~(?<!\d)(1[89]\d{2}|20\d{2})(?!\d)~u', $text, $m)) {
        foreach ($m[1] as $y) {
            $y = (int) $y;
            if ($y < 1800 || $y > $max) { continue; }
            if (!in_array($y, $out, true)) { $out[] = $y; }
        }
    }

    return $out;
}

/**
 * Der Ausschnitt kommt als HTML-Bruchstueck: die Treffer sind in
 * <span class="searchmatch"> gefasst, und Sonderzeichen stehen als
 * Entities drin ("Bill Haley &amp; His Comets").
 *
 * Beides wird HIER entfernt, nicht im Browser. Der Browser bekommt
 * reinen Text und muss ihn nie als HTML behandeln - damit stellt sich
 * die Frage nach einer Filterliste gar nicht erst.
 */
function wp_plain(string $html): string
{
    $t = preg_replace('~<[^>]*>~u', '', $html) ?? '';
    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = str_replace("\xC2\xA0", ' ', $t);          // geschuetztes Leerzeichen
    $t = preg_replace('~\s+~u', ' ', $t) ?? $t;

    return trim($t);
}

function wp_cache_key(string $artist, string $title): string
{
    // Praefix wp2_, weil ab v0.5.8 Einleitungen statt Suchausschnitten
    // abgelegt werden. Ein alter Eintrag unter demselben Schluessel
    // haette 30 Tage lang die schlechtere Fassung geliefert.
    return 'wp2_' . WP_LANG . '_' . normalize($artist) . '|' . normalize($title);
}

function wp_article_url(string $title): string
{
    return 'https://' . WP_LANG . '.wikipedia.org/wiki/'
         . rawurlencode(str_replace(' ', '_', $title));
}

/**
 * Volltextsuche. Liefert eine Liste aus Titel, Ausschnitt, Adresse und
 * den darin gefundenen Jahren - oder wirft SourceError.
 *
 * Anders als bei den Jahresquellen wird hier ABSICHTLICH mit dem
 * ungereinigten Titel gesucht. clean_title() wirft Zusaetze wie
 * "- Live" oder "(Remastered)" weg, was fuer einen Datenbankabgleich
 * richtig ist; die Volltextsuche kommt mit dem Rauschen dagegen gut
 * zurecht und findet mit dem vollen Wortlaut eher den passenden
 * Artikel. Der primaere Interpret reicht: "feat." im Suchtext zieht
 * die Treffer auf den Gastmusiker.
 */
function wp_search(string $artist, string $title): array
{
    $artist = primary_artist($artist);
    $title  = trim($title);
    if ($title === '') {
        return [];
    }

    $key = wp_cache_key($artist, $title);
    $hit = cache_get($key);
    if ($hit !== false) {
        return is_array($hit) ? $hit : [];
    }

    $q = trim($artist . ' ' . $title);

    $url = 'https://' . WP_LANG . '.wikipedia.org/w/api.php?' . http_build_query([
        'action'        => 'query',
        'generator'     => 'search',
        'gsrsearch'     => $q,
        'gsrnamespace'  => '0',
        'gsrlimit'      => (string) WP_MAX_HITS,
        'prop'          => 'extracts',
        'exintro'       => '1',
        'explaintext'   => '1',
        'exchars'       => (string) WP_MAX_CHARS,
        'exlimit'       => (string) WP_MAX_HITS,
        'format'        => 'json',
        'formatversion' => '2',
    ]);

    throttle('wikipedia', WP_MIN_INTERVAL_US);
    $data = source_json('wikipedia', $url, ['ua' => MB_USER_AGENT]);

    /* Der Generator liefert die Seiten NICHT in der Reihenfolge der
     * Suchtreffer, sondern nach Seitennummer. index haelt den Rang
     * fest - ohne das Sortieren steht der beste Treffer irgendwo. */
    $seiten = $data['query']['pages'] ?? [];
    usort($seiten, function ($a, $b) {
        return ($a['index'] ?? 99) <=> ($b['index'] ?? 99);
    });

    $treffer = [];
    foreach ($seiten as $r) {
        if (!is_array($r) || !isset($r['title'])) { continue; }

        $t    = (string) $r['title'];
        $text = wp_plain((string) ($r['extract'] ?? ''));
        if ($text === '') { continue; }

        $treffer[] = [
            'title' => $t,
            'text'  => $text,
            'url'   => wp_article_url($t),
            'years' => wp_years_in($text),
        ];
    }

    cache_set($key, $treffer);
    return $treffer;
}
