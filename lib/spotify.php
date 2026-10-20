<?php
declare(strict_types=1);

/**
 * Kein API-Key noetig: Die Embed-Seiten von Spotify liefern ihre Daten
 * als JSON im __NEXT_DATA__-Block mit. Das ist eine oeffentliche Seite,
 * aber kein dokumentiertes Interface - der Aufbau kann sich aendern.
 * Deshalb wird der Baum rekursiv durchsucht statt fest verdrahtet.
 */

function sp_extract_ids(string $input): array
{
    $playlists = [];
    $tracks    = [];

    if (preg_match_all('~open\.spotify\.com/(?:intl-[a-z]{2}/)?playlist/([A-Za-z0-9]{16,})~i', $input, $m)) {
        $playlists = array_merge($playlists, $m[1]);
    }
    if (preg_match_all('~spotify:playlist:([A-Za-z0-9]{16,})~i', $input, $m)) {
        $playlists = array_merge($playlists, $m[1]);
    }
    if (preg_match_all('~open\.spotify\.com/(?:intl-[a-z]{2}/)?track/([A-Za-z0-9]{16,})~i', $input, $m)) {
        $tracks = array_merge($tracks, $m[1]);
    }
    if (preg_match_all('~spotify:track:([A-Za-z0-9]{16,})~i', $input, $m)) {
        $tracks = array_merge($tracks, $m[1]);
    }

    return [
        'playlists' => array_values(array_unique($playlists)),
        'tracks'    => array_values(array_unique($tracks)),
    ];
}

function sp_next_data(string $html): ?array
{
    if (preg_match('~<script[^>]+id="__NEXT_DATA__"[^>]*>(.*?)</script>~s', $html, $m)) {
        $data = json_decode(trim($m[1]), true);
        if (is_array($data)) {
            return $data;
        }
    }
    // Aeltere Embeds
    if (preg_match('~Spotify\.Entity\s*=\s*(\{.*?\});~s', $html, $m)) {
        $data = json_decode($m[1], true);
        if (is_array($data)) {
            return $data;
        }
    }
    return null;
}

/** Sammelt rekursiv alles ein, was wie ein Track aussieht. */
function sp_collect_tracks(mixed $node, array &$out): void
{
    if (!is_array($node)) {
        return;
    }

    $uri = $node['uri'] ?? null;
    if (is_string($uri) && str_starts_with($uri, 'spotify:track:')) {
        $id = substr($uri, 14);
        if ($id !== '' && !isset($out[$id])) {
            $out[$id] = [
                'id'     => $id,
                'title'  => (string) ($node['title'] ?? $node['name'] ?? ''),
                'artist' => sp_artist_of($node),
                'year'   => sp_year_of($node),
            ];
        }
    }

    foreach ($node as $child) {
        if (is_array($child)) {
            sp_collect_tracks($child, $out);
        }
    }
}

function sp_artist_of(array $node): string
{
    if (!empty($node['subtitle']) && is_string($node['subtitle'])) {
        return $node['subtitle'];
    }
    if (!empty($node['artists']) && is_array($node['artists'])) {
        $names = [];
        foreach ($node['artists'] as $a) {
            if (is_array($a)) {
                $n = $a['name'] ?? ($a['profile']['name'] ?? null);
                if (is_string($n)) {
                    $names[] = $n;
                }
            }
        }
        if ($names) {
            return implode(', ', $names);
        }
    }
    if (!empty($node['artistName']) && is_string($node['artistName'])) {
        return $node['artistName'];
    }
    return '';
}

function sp_year_of(array $node): ?int
{
    $candidates = [
        $node['releaseDate']['isoString'] ?? null,
        $node['releaseDate'] ?? null,
        $node['album']['date']['isoString'] ?? null,
        $node['album']['release_date'] ?? null,
        $node['release_date'] ?? null,
    ];
    foreach ($candidates as $c) {
        if (is_string($c)) {
            $y = year_from($c);
            if ($y !== null) {
                return $y;
            }
        }
        if (is_array($c) && isset($c['year']) && is_int($c['year'])) {
            return $c['year'];
        }
    }
    return null;
}

/**
 * Alle Tracks einer oeffentlichen Playlist.
 * Achtung: Die Embed-Seite liefert je nach Playlist nur einen Teil der
 * Titel aus. Bei grossen Listen ist der Weg ueber kopierte Track-Links
 * (Strg+A / Strg+C in der Spotify-App) verlaesslicher.
 */
function sp_playlist_tracks(string $playlistId): array
{
    return cache_remember('sp_pl_' . $playlistId, function () use ($playlistId) {
        throttle('spotify', SPOTIFY_MIN_INTERVAL_US);
        $html = http_get('https://open.spotify.com/embed/playlist/' . rawurlencode($playlistId));
        if ($html === null) {
            return [];
        }
        $data = sp_next_data($html);
        if ($data === null) {
            return [];
        }
        $out = [];
        sp_collect_tracks($data, $out);
        return array_values($out);
    });
}

function sp_playlist_name(string $playlistId): ?string
{
    return cache_remember('sp_plname_' . $playlistId, function () use ($playlistId) {
        throttle('spotify', SPOTIFY_MIN_INTERVAL_US);
        $json = http_json(
            'https://open.spotify.com/oembed?url=' .
            rawurlencode('https://open.spotify.com/playlist/' . $playlistId)
        );
        $t = $json['title'] ?? null;
        return is_string($t) ? $t : null;
    });
}

/**
 * Einzelner Track ueber die Embed-Seite.
 *
 * Nur DIESE Seite kennt das Erscheinungsdatum. Die Einbettung einer
 * Playlist liefert je Titel eine abgespeckte Fassung - uid, title,
 * subtitle, duration, audioPreview - und kein Datum, nirgends in der
 * ganzen Seite. Gemessen an einer Playlist mit 307 Titeln: 158 KB, kein
 * einziges Datum. Wer beim Playlist-Import ein Spotify-Jahr will, muss
 * es also je Titel hier nachholen; sp_years_for() tut genau das.
 */
function sp_track_meta(string $trackId): ?array
{
    return cache_remember('sp_tr_' . $trackId, function () use ($trackId) {
        throttle('spotify', SPOTIFY_MIN_INTERVAL_US);
        $html = http_get('https://open.spotify.com/embed/track/' . rawurlencode($trackId));

        if ($html !== null) {
            $data = sp_next_data($html);
            if ($data !== null) {
                $out = [];
                sp_collect_tracks($data, $out);
                if (isset($out[$trackId]) && $out[$trackId]['title'] !== '') {
                    return $out[$trackId];
                }
                if ($out) {
                    return reset($out);
                }
            }
        }

        // Hier stand bis v0.5.5 eine Rueckfallebene ueber die OpenGraph-
        // Angaben der normalen Track-Seite. Sie war tot: gemessen liefert
        // die Seite weder og:title noch og:description noch og:audio -
        // alle drei sind null. Sie konnte also nie ein Jahr finden, und
        // erreicht wurde sie ohnehin nur, wenn die Einbettung komplett
        // ausfiel. Ersatzlos entfernt; wer nichts finden kann, soll das
        // sagen statt eine Quelle vorzutaeuschen.
        return null;
    });
}

function og_content(string $html, string $property): ?string
{
    $p = preg_quote($property, '~');
    if (preg_match('~<meta[^>]+(?:property|name)="' . $p . '"[^>]+content="([^"]*)"~i', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (preg_match('~<meta[^>]+content="([^"]*)"[^>]+(?:property|name)="' . $p . '"~i', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return null;
}

/**
 * Erscheinungsjahre fuer eine Liste von Track-Kennungen.
 *
 * Bereits bekannte Titel kosten nichts - sie stehen im Cache. Fuer die
 * uebrigen wird je eine Einbettung geholt, im Takt von
 * SPOTIFY_MIN_INTERVAL_US.
 *
 * Das Zeitbudget ist wichtig: bei dreihundert Titeln liefe der Aufruf
 * sonst in die Laufzeitbegrenzung von PHP. Stattdessen wird geliefert,
 * was in der Zeit fertig wurde; der Browser fragt den Rest im naechsten
 * Bundel nach.
 *
 * @return array{years: array<string,?int>, offen: int}
 */
function sp_years_for(array $ids, float $budgetSecs = 15.0): array
{
    $start = microtime(true);
    $years = [];
    $offen = 0;

    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('~^[0-9A-Za-z]{22}$~', $id)) {
            continue;
        }

        // Schon im Cache? Dann kostet es keine Anfrage und kein Budget.
        $cached = cache_get('sp_tr_' . $id);
        if ($cached !== false) {
            $years[$id] = is_array($cached) ? ($cached['year'] ?? null) : null;
            continue;
        }

        if (microtime(true) - $start > $budgetSecs) {
            $offen++;
            continue;
        }

        $meta = sp_track_meta($id);
        $years[$id] = is_array($meta) ? ($meta['year'] ?? null) : null;
    }

    return ['years' => $years, 'offen' => $offen];
}
