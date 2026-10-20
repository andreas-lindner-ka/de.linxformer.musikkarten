<?php
declare(strict_types=1);

/**
 * Fuehrt die Quellen zusammen und entscheidet, ob eine Karte zur
 * Handpruefung muss.
 *
 * Rangfolge fuer das Kartenjahr:
 *   1. MusicBrainz (Erstveroeffentlichung der Aufnahme)
 *   2. Discogs     (Erstausgabe ueber den Master Release)
 *   3. iTunes
 *   4. Spotify (Albumdatum - die unzuverlaessigste Angabe)
 *
 * Nur die ersten beiden kennen die Erstveroeffentlichung. Deshalb
 * haengt der Status 'ok' daran, dass mindestens eine von ihnen
 * geantwortet hat - siehe merge_sources().
 *
 * Status:
 *   ok       - alle vorhandenen Quellen liegen innerhalb der Toleranz
 *   conflict - Spannweite groesser als die Toleranz
 *   thin     - nur eine einzige Quelle, keine Gegenprobe moeglich
 *   missing  - belegt nichts gefunden
 *   error    - eine Quelle war nicht erreichbar; NICHT gecacht,
 *              der Titel bleibt offen und wird spaeter erneut versucht
 */
function resolve_track(array $track, int $tolerance = DEFAULT_TOLERANCE): array
{
    $artist = (string) ($track['artist'] ?? '');
    $title  = (string) ($track['title'] ?? '');

    $mb = null; $it = null; $dg = null;
    $failed = [];

    try {
        $mb = mb_lookup($artist, $title);
    } catch (SourceError $e) {
        $failed['musicbrainz'] = ['kind' => $e->kind, 'message' => $e->getMessage()];
    }

    try {
        $it = it_lookup($artist, $title);
    } catch (SourceError $e) {
        $failed['itunes'] = ['kind' => $e->kind, 'message' => $e->getMessage()];
    }

    try {
        $dg = dg_lookup($artist, $title);
    } catch (SourceError $e) {
        $failed['discogs'] = ['kind' => $e->kind, 'message' => $e->getMessage()];
    }

    return merge_sources(
        isset($track['year']) && is_int($track['year']) ? $track['year'] : null,
        is_array($mb) ? (int) $mb['year'] : null,
        is_array($it) ? (int) $it['year'] : null,
        $failed,
        $tolerance,
        $mb['title'] ?? null,
        is_array($dg) ? (int) $dg['year'] : null
    );
}

/**
 * Reine Zusammenfuehrung ohne Netzzugriff. Wird auch fuer Ergebnisse
 * benutzt, die der Browser selbst geholt hat.
 */
function merge_sources(?int $spotify, ?int $mbYear, ?int $itYear,
                       array $failed, int $tolerance, ?string $mbTitle = null,
                       ?int $dgYear = null): array
{
    $sources = [];
    if ($spotify !== null) { $sources['spotify']     = $spotify; }
    if ($mbYear  !== null) { $sources['musicbrainz'] = $mbYear; }
    if ($dgYear  !== null) { $sources['discogs']     = $dgYear; }
    if ($itYear  !== null) { $sources['itunes']      = $itYear; }

    // Rangfolge fuers Kartenjahr: die Quellen, die die Erstveroeffent-
    // lichung kennen, zuerst.
    $year   = $sources['musicbrainz'] ?? $sources['discogs']
           ?? $sources['itunes'] ?? $sources['spotify'] ?? null;
    $spread = $sources ? max($sources) - min($sources) : null;

    // Kennt irgendeine der vorhandenen Quellen die ERSTveroeffent-
    // lichung? Bis v0.5.8 war das gleichbedeutend mit "MusicBrainz
    // dabei". Discogs kann es ueber den Master Release ebenso.
    $erst = isset($sources['musicbrainz']) || isset($sources['discogs']);

    if ($failed && count($sources) < 2) {
        // Zu wenig belastbare Quellen UND ein Ausfall: nicht bewerten,
        // sonst wird ein Netzproblem zu einem falschen Jahr.
        $status = 'error';
    } elseif (!$sources) {
        $status = 'missing';
    } elseif (count($sources) < 2) {
        $status = 'thin';
    } elseif ($spread > $tolerance) {
        $status = 'conflict';
    } elseif (!$erst) {
        // Zwei einige Quellen - aber keine davon kennt die
        // ERSTveroeffentlichung.
        //
        // Spotify nennt das Datum des Albums, auf dem der Titel gerade
        // liegt; iTunes das Erscheinungsdatum im Laden. Bei einem
        // Remaster oder einer Compilation nennen beide dasselbe
        // Wiederveroeffentlichungsjahr und sind sich damit bestens
        // einig - Jahrzehnte neben dem richtigen Wert. "Stairway to
        // Heaven" bekaeme so 2015 statt 1971, und zwar mit dem Vermerk
        // "geprueft".
        //
        // Bis v0.5.2 hiess dieser Fall 'ok'. Das ist die gefaehrlichste
        // Art Fehler, die dieses Projekt kennt: falsch UND unauffaellig.
        $status = 'unconfirmed';
    } else {
        $status = 'ok';
    }

    return [
        'year'    => $status === 'error' ? null : $year,
        'sources' => $sources,
        'spread'  => $spread,
        'status'  => $status,
        'failed'  => $failed,
        'mbTitle' => $mbTitle,
    ];
}

function status_label(string $status): string
{
    return match ($status) {
        'ok'       => 'geprüft',
        'conflict' => 'Quellen uneinig',
        'thin'     => 'nur eine Quelle',
        'unconfirmed' => 'unbestätigt',
        'missing'  => 'kein Jahr',
        'error'    => 'Quelle nicht erreichbar',
        default    => $status,
    };
}
