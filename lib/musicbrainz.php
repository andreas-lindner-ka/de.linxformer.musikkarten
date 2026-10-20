<?php
declare(strict_types=1);

/**
 * MusicBrainz braucht keinen Schluessel, aber einen echten User-Agent
 * und hoechstens eine Anfrage pro Sekunde je IP.
 *
 * Entscheidend ist first-release-date: das Datum der Erstveroeffentlichung
 * einer Aufnahme, nicht das des Albums, auf dem Spotify sie fuehrt.
 *
 * Gecacht wird nur ein echtes Ergebnis - auch ein belegtes "nichts
 * gefunden". Ein Fehlschlag wirft SourceError und wird nie gecacht,
 * sonst frisst sich eine Drosselung fuer 30 Tage in die Jahrestabelle.
 */
function mb_lucene_escape(string $s): string
{
    $s = str_replace(['"', '\\'], ' ', $s);
    $s = preg_replace('~[+\-!(){}\[\]^~*?:/]~u', ' ', $s) ?? $s;
    $s = preg_replace('~\s+~u', ' ', $s) ?? $s;
    return trim($s);
}

function mb_cache_key(string $artist, string $title): string
{
    return 'mb_' . normalize(primary_artist($artist)) . '|' . normalize(clean_title($title));
}

/** Liefert Treffer, null (belegt nichts gefunden) - oder wirft SourceError. */
function mb_lookup(string $artist, string $title): ?array
{
    $artist = primary_artist($artist);
    $title  = clean_title($title);
    if ($artist === '' || $title === '') {
        return null;
    }

    $key = mb_cache_key($artist, $title);
    $hit = cache_get($key);
    if ($hit !== false) {
        return $hit;
    }

    $query = sprintf(
        'recording:"%s" AND artist:"%s"',
        mb_lucene_escape($title),
        mb_lucene_escape($artist)
    );
    $url = 'https://musicbrainz.org/ws/2/recording?query=' . rawurlencode($query)
         . '&fmt=json&limit=10';

    throttle('musicbrainz', MB_MIN_INTERVAL_US);
    $data = source_json('musicbrainz', $url, ['ua' => MB_USER_AGENT]); // wirft bei Fehlschlag

    $best = mb_pick($data, $artist, $title);
    cache_set($key, $best);   // erst hier - die Antwort war belastbar
    return $best;
}

/** Waehlt aus einer MusicBrainz-Antwort den besten Treffer. */
function mb_pick(array $data, string $artist, string $title): ?array
{
    if (empty($data['recordings'])) {
        return null;
    }

    $best = null;

    foreach ($data['recordings'] as $rec) {
        if (!is_array($rec)) { continue; }

        $recTitle  = (string) ($rec['title'] ?? '');
        $recArtist = '';
        foreach ($rec['artist-credit'] ?? [] as $cred) {
            if (is_array($cred) && isset($cred['name'])) { $recArtist .= $cred['name'] . ' '; }
        }

        $simTitle  = similarity(clean_title($recTitle), $title);
        $simArtist = similarity($recArtist, $artist);
        if ($simTitle < 0.75 || $simArtist < 0.6) { continue; }

        $years = [];
        $y = year_from($rec['first-release-date'] ?? null);
        if ($y !== null) { $years[] = $y; }
        foreach ($rec['releases'] ?? [] as $rel) {
            if (!is_array($rel)) { continue; }
            $y = year_from($rel['date'] ?? null);
            if ($y !== null) { $years[] = $y; }
            $y = year_from($rel['release-group']['first-release-date'] ?? null);
            if ($y !== null) { $years[] = $y; }
        }
        if (!$years) { continue; }

        $cand = [
            'year'   => min($years),
            'mbid'   => (string) ($rec['id'] ?? ''),
            'score'  => (int) ($rec['score'] ?? 0),
            'match'  => round(($simTitle + $simArtist) / 2, 3),
            'title'  => $recTitle,
            'artist' => trim($recArtist),
        ];

        if ($best === null || $cand['match'] > $best['match']
            || ($cand['match'] === $best['match'] && $cand['year'] < $best['year'])) {
            $best = $cand;
        }
    }

    return $best;
}
