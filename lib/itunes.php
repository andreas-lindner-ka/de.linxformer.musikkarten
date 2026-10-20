<?php
declare(strict_types=1);

/**
 * iTunes Search als zweite schluessellose Quelle.
 *
 * Apple nennt rund 20 Aufrufe pro Minute - also einer alle drei
 * Sekunden. Bei Ueberschreitung kommt 403 mit einem LEEREN
 * Ergebnisfeld zurueck. Das sieht aus wie "nichts gefunden" und ist
 * der Grund, warum hier strikt zwischen Fehlschlag und Ergebnis
 * getrennt wird: ein gecachtes Fehl-null waere 30 Tage lang falsch.
 */
function it_cache_key(string $artist, string $title, string $country): string
{
    return 'it_' . $country . '_' . normalize(primary_artist($artist)) . '|' . normalize(clean_title($title));
}

/** Liefert Treffer, null (belegt nichts gefunden) - oder wirft SourceError. */
function it_lookup(string $artist, string $title, string $country = 'DE'): ?array
{
    $artist = primary_artist($artist);
    $title  = clean_title($title);
    if ($artist === '' || $title === '') {
        return null;
    }

    $key = it_cache_key($artist, $title, $country);
    $hit = cache_get($key);
    if ($hit !== false) {
        return $hit;
    }

    $url = 'https://itunes.apple.com/search?term=' . rawurlencode($artist . ' ' . $title)
         . '&entity=song&limit=15&country=' . rawurlencode($country);

    throttle('itunes', ITUNES_MIN_INTERVAL_US);
    $data = source_json('itunes', $url); // wirft bei Fehlschlag

    $best = it_pick($data, $artist, $title);
    cache_set($key, $best);
    return $best;
}

function it_pick(array $data, string $artist, string $title): ?array
{
    if (empty($data['results'])) {
        return null;
    }

    $best = null;

    foreach ($data['results'] as $r) {
        if (!is_array($r)) { continue; }

        $simTitle  = similarity(clean_title((string) ($r['trackName'] ?? '')), $title);
        $simArtist = similarity((string) ($r['artistName'] ?? ''), $artist);
        if ($simTitle < 0.75 || $simArtist < 0.6) { continue; }

        $y = year_from((string) ($r['releaseDate'] ?? ''));
        if ($y === null) { continue; }

        $cand = [
            'year'   => $y,
            'match'  => round(($simTitle + $simArtist) / 2, 3),
            'title'  => (string) ($r['trackName'] ?? ''),
            'artist' => (string) ($r['artistName'] ?? ''),
        ];

        // Bei gleicher Guete gewinnt das aeltere Jahr, sonst rutschen
        // Neuauflagen systematisch nach vorn.
        if ($best === null || $cand['match'] > $best['match']
            || ($cand['match'] === $best['match'] && $cand['year'] < $best['year'])) {
            $best = $cand;
        }
    }

    return $best;
}
