<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

/* Nicht in config.php eingehaengt, sondern hier: config.php traegt
 * eigene Werte und wird nie ausgeliefert - eine require-Zeile dort
 * muesste bei jedem Update von Hand nachgetragen werden. */
require_once __DIR__ . '/lib/wikipedia.php';
require_once __DIR__ . '/lib/discogs.php';

/**
 * Der einzige Serverteil. Er haelt keinen Zustand zu einzelnen
 * Nutzern: Decks, Karten und Korrekturen liegen im Browser.
 *
 * Im Normalfall fragt der Browser MusicBrainz und iTunes selbst und
 * benutzt damit sein eigenes Kontingent. Der Server macht dann nur
 * noch zweierlei: er beantwortet Treffer aus der gemeinsamen
 * Jahrestabelle, und er nimmt neue Ergebnisse dort auf.
 *
 * Nur wenn der Browser nicht direkt heran darf, springt er als Proxy
 * ein - dann gilt sein Kontingent fuer alle gemeinsam, entsprechend
 * knapp ist es.
 */

/* Obergrenze der Quellenstatistik (~80 000 Ereignisse). Steht hier oben und
 * nicht bei den Helfern: eine const wird erst ausgefuehrt, wenn die Zeile
 * drankommt - out() beendet das Skript aber mitten im switch. */
const STAT_MAX_BYTES = 20 * 1024 * 1024;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body_json(): array
{
    $raw = file_get_contents('php://input');
    $d = json_decode((string) $raw, true);
    return is_array($d) ? $d : [];
}

$action = (string) ($_GET['a'] ?? '');

$cost = match ($action) {
    'year'       => 3,   // voller Abgleich ueber den Proxy
    'mb'         => 2,   // nur MusicBrainz, iTunes fragt der Browser selbst
    'dg'         => 1,   // nur Discogs; seit v0.6.1 günstiger als mb, weil
                          // Discogs schon sein eigenes Kontingent (25-60/min)
                          // durchsetzt — die eigene Bremse muss das nicht
                          // zusätzlich verschärfen
    'playlist'   => 5,
    'spyears'    => 2,   // Erscheinungsjahre nachholen, meist aus dem Cache
    'wiki'       => 2,   // Nachschlagehilfe, nur auf Knopfdruck
    'lookup'     => 1,   // nur Cache, kein Netz
    'contribute' => 1,
    'stat'       => 1,   // ein Ereignis anhaengen, kein Netz
    default      => 1,
};

[$allowed, $why, $retryAfter] = rl_check($cost);
if (!$allowed) {
    out(['error' => $why, 'kind' => 'ratelimit', 'retryAfter' => $retryAfter], 429);
}

switch ($action) {

    /* --------------------------------------------------------------
     * Bekannte Jahre aus der gemeinsamen Tabelle - ohne jeden
     * Netzzugriff. Der Browser fragt das fuer das ganze Deck auf
     * einmal und muss danach nur noch die Luecken selbst holen.
     * ------------------------------------------------------------ */
    case 'lookup': {
        $items = body_json()['items'] ?? [];
        if (!is_array($items)) { out(['error' => 'Keine Liste.'], 400); }

        $hits = [];
        foreach (array_slice($items, 0, 500) as $i => $it) {
            $artist = (string) ($it['artist'] ?? '');
            $title  = (string) ($it['title'] ?? '');
            if ($title === '') { continue; }

            $mb  = cache_get(mb_cache_key($artist, $title));
            $it2 = cache_get(it_cache_key($artist, $title, 'DE'));
            $dg  = cache_get(dg_cache_key($artist, $title));
            if ($mb === false && $it2 === false && $dg === false) { continue; }

            $hits[(string) ($it['key'] ?? $i)] = [
                'mb' => $mb === false ? 'unknown' : ($mb === null ? null : (int) $mb['year']),
                'it' => $it2 === false ? 'unknown' : ($it2 === null ? null : (int) $it2['year']),
                'dg' => $dg === false ? 'unknown' : ($dg === null ? null : (int) $dg['year']),
                'mbTitle' => is_array($mb) ? ($mb['title'] ?? null) : null,
            ];
        }
        out(['hits' => (object) $hits]);  // erzwungen als Objekt: sonst macht PHP
                                          // aus fortlaufenden Schluesseln ein Array
    }

    /* --------------------------------------------------------------
     * Ergebnisse, die der Browser selbst geholt hat, in die
     * gemeinsame Tabelle aufnehmen.
     *
     * Bewusst misstrauisch: nur plausible Jahre, nur wenn noch nichts
     * dasteht, und begrenzt pro Aufruf. Ein bereits vorhandener
     * Eintrag wird nie ueberschrieben - sonst waere das eine offene
     * Schreibfunktion ins Netz.
     * ------------------------------------------------------------ */
    case 'contribute': {
        $items = body_json()['items'] ?? [];
        if (!is_array($items)) { out(['error' => 'Keine Liste.'], 400); }

        $now = (int) date('Y') + 1;
        $taken = 0;

        foreach (array_slice($items, 0, 50) as $it) {
            $artist = (string) ($it['artist'] ?? '');
            $title  = (string) ($it['title'] ?? '');
            if ($title === '' || $artist === '') { continue; }

            foreach ([['mb', mb_cache_key($artist, $title)],
                      ['it', it_cache_key($artist, $title, 'DE')]] as [$src, $key]) {

                if (!array_key_exists($src, $it)) { continue; }
                if (cache_get($key) !== false) { continue; }  // nie ueberschreiben

                $val = $it[$src];
                if ($val === null) {
                    cache_set($key, null);                     // belegt nichts gefunden
                    $taken++;
                } elseif (is_int($val) && $val >= YEAR_MIN && $val <= $now) {
                    cache_set($key, [
                        'year'   => $val,
                        'title'  => mb_substr_safe((string) ($it['t_' . $src] ?? $title), 200),
                        'artist' => mb_substr_safe($artist, 200),
                        'match'  => 0.0,
                        'via'    => 'client',   // vom Browser beigesteuert, nicht selbst geprueft
                    ]);
                    $taken++;
                }
            }
        }
        out(['stored' => $taken]);
    }

    /* --------------------------------------------------------------
     * Quellenstatistik: haelt fest, welcher Quelle beim Pruefen
     * geglaubt wurde (Klick auf eine Quellenangabe, Wikipedia-Jahr,
     * Eingabe von Hand). Nur Anhaengen an data/quellen_statistik.jsonl,
     * eine Zeile je Ereignis. Ausgewertet wird hier nichts - die Datei
     * soll wachsen, bis sich daran ablesen laesst, welche Quelle am
     * verlaesslichsten ist.
     *
     * Wie 'contribute' bewusst misstrauisch: feste Ereignisarten,
     * feste Quellenliste, plausible Jahre, begrenzte Laenge, und die
     * Datei hat eine Obergrenze - sonst waere das eine offene
     * Schreibfunktion ins Netz. Keine Kennung des Nutzers, keine IP.
     *
     * GET liefert nur Zustand (Groesse, schreibbar), damit sich nach
     * dem Einspielen pruefen laesst, ob es ankommt.
     * ------------------------------------------------------------ */
    case 'stat': {
        $ort = stat_ziel();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            out([
                'ort'       => $ort['ort'],
                'bytes'     => is_file($ort['pfad']) ? (int) filesize($ort['pfad']) : 0,
                'schreibbar' => $ort['schreibbar'],
                'grenze'    => STAT_MAX_BYTES,
            ]);
        }

        $rec = stat_ereignis(body_json());
        if ($rec === null) { out(['error' => 'Kein gueltiges Ereignis.'], 400); }

        out(['ok' => stat_anhaengen($ort, $rec)]);
    }

    /* --------------------------------------------------------------
     * Erscheinungsjahre fuer eine Liste von Track-Kennungen.
     *
     * Die Einbettung einer Playlist traegt kein Datum - gemessen an
     * einer Playlist mit 307 Titeln steht in 158 KB kein einziges.
     * Nur die Einbettung eines EINZELNEN Titels kennt releaseDate.
     * Also wird es hier je Titel nachgeholt und dreissig Tage
     * behalten.
     *
     * Aus dem Browser geht das nicht: open.spotify.com gibt keine
     * CORS-Freigabe.
     * ------------------------------------------------------------ */
    case 'spyears': {
        $ids = body_json()['ids'] ?? [];
        if (!is_array($ids)) { out(['error' => 'Keine Liste.'], 400); }

        $r = sp_years_for(array_slice($ids, 0, 60));
        out(['years' => $r['years'], 'offen' => $r['offen']]);
    }

    /* --------------------------------------------------------------
     * Nachschlagehilfe fuer die Von-Hand-Korrektur.
     *
     * Kein Bestandteil des Abgleichs: Was hier zurueckkommt, sind
     * Saetze und die darin gefundenen Jahreszahlen. Ein Jahr wird
     * daraus nur, wenn der Nutzer es anklickt und uebernimmt.
     *
     * Laeuft ueber den Server, weil Wikimedia dieselbe Kennung
     * verlangt wie MusicBrainz und ein Browser sie nicht setzen darf.
     * ------------------------------------------------------------ */
    case 'wiki': {
        $artist = (string) ($_GET['artist'] ?? '');
        $title  = (string) ($_GET['title'] ?? '');
        if ($title === '') { out(['error' => 'Kein Titel.'], 400); }

        try {
            out([
                'ok'   => true,
                'hits' => wp_search($artist, $title),
            ]);
        } catch (SourceError $e) {
            out([
                'ok'     => false,
                'kind'   => $e->kind,
                'paused' => breaker_report(['wikipedia']),
            ]);
        }
    }

    /* --------------------------------------------------------------
     * Nur Discogs, ueber den Server.
     *
     * Aus demselben Grund wie MusicBrainz: Discogs verlangt eine
     * aussagekraeftige Kennung im User-Agent, und ein Browser darf
     * diese Kopfzeile nicht setzen. Kommt spaeter Key und Secret in
     * config.php dazu, haben die dort ebenfalls nichts im Browser zu
     * suchen.
     * ------------------------------------------------------------ */
    case 'dg': {
        $artist = (string) ($_GET['artist'] ?? '');
        $title  = (string) ($_GET['title'] ?? '');
        if ($title === '') { out(['error' => 'Kein Titel.'], 400); }

        try {
            $hit = dg_lookup($artist, $title);
            out([
                'ok'    => true,
                'year'  => $hit['year']  ?? null,
                'title' => $hit['title'] ?? null,
            ]);
        } catch (SourceError $e) {
            out([
                'ok'     => false,
                'kind'   => $e->kind,
                'paused' => breaker_report(['discogs']),
            ]);
        }
    }

    /* --------------------------------------------------------------
     * Nur MusicBrainz, ueber den Server.
     *
     * Warum das ein eigener Weg ist und nicht 'year' mitmacht:
     * MusicBrainz verlangt eine aussagekraeftige Kennung im
     * User-Agent, und ein Browser darf diese Kopfzeile nicht setzen -
     * sie steht in der Spezifikation auf der Liste der verbotenen.
     * Direkte Anfragen aus dem Browser landen deshalb im Sammeltopf
     * der namenlosen Aufrufer und bekommen reihenweise 503.
     *
     * Bei iTunes ist das anders: dort zaehlt nur die Adresse, keine
     * Kennung. Jeder Besucher hat dort sein eigenes Kontingent, und
     * das soll er behalten - deshalb bleibt iTunes im Browser und
     * wird hier ausdruecklich NICHT mitgefragt.
     * ------------------------------------------------------------ */
    case 'mb': {
        $artist = (string) ($_GET['artist'] ?? '');
        $title  = (string) ($_GET['title'] ?? '');
        if ($title === '') { out(['error' => 'Kein Titel.'], 400); }

        try {
            $hit = mb_lookup($artist, $title);
            out([
                'ok'    => true,
                'year'  => $hit['year']  ?? null,
                'title' => $hit['title'] ?? null,
                'isrc'  => $hit['isrc']  ?? null,
            ]);
        } catch (SourceError $e) {
            // Kein Fehlschlag der Karte, sondern der Quelle. Der Browser
            // unterscheidet das und traegt kein Jahr ein.
            out([
                'ok'     => false,
                'kind'   => $e->kind,
                'paused' => breaker_report(['musicbrainz']),
            ]);
        }
    }

    /* --------------------------------------------------------------
     * Rueckfallebene: der Server fragt selbst.
     * ------------------------------------------------------------ */
    case 'year': {
        $artist = (string) ($_GET['artist'] ?? '');
        $title  = (string) ($_GET['title'] ?? '');
        $spYear = (int) ($_GET['sy'] ?? 0);
        $tol    = max(0, min(20, (int) ($_GET['tol'] ?? 2)));

        if ($title === '') { out(['error' => 'Kein Titel.'], 400); }

        $res = resolve_track([
            'artist' => $artist,
            'title'  => $title,
            'year'   => $spYear >= YEAR_MIN ? $spYear : null,
        ], $tol);

        $res['paused'] = breaker_report(['musicbrainz', 'itunes']);
        out($res);
    }

    /* --------------------------------------------------------------
     * Spotify
     * ------------------------------------------------------------ */
    case 'playlist': {
        $ids = sp_extract_ids((string) ($_GET['url'] ?? ''));
        if (!$ids['playlists']) { out(['error' => 'Kein Playlist-Verweis erkannt.'], 400); }
        $tracks = sp_playlist_tracks($ids['playlists'][0]);

        // Die Embed-Seite liefert nie mehr als hundert Titel, egal wie lang
        // die Playlist ist, und sagt selbst nicht, dass sie kuerzt. Genau
        // hundert ist deshalb ein Anschlag und kein Zufall - gemessen an
        // einer Liste mit 308 Titeln, von denen 100 ankamen. Eine Playlist
        // mit exakt hundert Eintraegen loest die Warnung faelschlich aus,
        // darum "vermutlich".
        $note = null;
        if (!$tracks) {
            $note = 'Die Playlist gab nichts heraus. Ist sie oeffentlich? '
                  . 'Sonst kommt man ueber die Embed-Seite nicht an ihre Titel.';
        } elseif (count($tracks) >= SP_EMBED_MAX) {
            $note = 'Genau ' . SP_EMBED_MAX . ' Titel gelesen - mehr gibt Spotify '
                  . 'ueber die Embed-Seite grundsaetzlich nicht heraus. Enthaelt '
                  . 'deine Playlist mehr, fehlt der Rest vermutlich. Teil sie in '
                  . 'Bloecke zu ' . SP_EMBED_MAX . ' Titeln und lies die Teile '
                  . 'nacheinander ein - die Karten sammeln sich an.';
        }

        out([
            'name'     => sp_playlist_name($ids['playlists'][0]),
            'tracks'   => $tracks,
            'note'     => $note,
            'atLimit'  => count($tracks) >= SP_EMBED_MAX,
        ]);
    }

    case 'track': {
        $id = preg_replace('~[^A-Za-z0-9]~', '', (string) ($_GET['id'] ?? '')) ?? '';
        if ($id === '') { out(['error' => 'Keine Track-Kennung.'], 400); }
        $meta = sp_track_meta($id);
        if ($meta === null) { out(['error' => 'Track nicht gefunden.'], 404); }
        out($meta);
    }

    case 'check': {
        $id = preg_replace('~[^A-Za-z0-9]~', '', (string) ($_GET['id'] ?? '')) ?? '';
        if ($id === '') { out(['error' => 'Keine Track-Kennung.'], 400); }
        throttle('spotify', SPOTIFY_MIN_INTERVAL_US);
        $json = http_json(
            'https://open.spotify.com/oembed?url=' .
            rawurlencode('https://open.spotify.com/track/' . $id)
        );
        out(['id' => $id, 'alive' => $json !== null && !empty($json['title'])]);
    }

    /* Zustand der Quellen, fuer die Anzeige */
    case 'status': {
        out(['paused' => breaker_report(['musicbrainz', 'itunes'])]);
    }

    default:
        out(['error' => 'Unbekannte Aktion.'], 400);
}

/**
 * Wo die Statistik liegt. Bevorzugt neben dem Cache-Ordner
 * (data/quellen_statistik.jsonl), damit die Cache-Werkzeuge in sec/ sie
 * nie zu Gesicht bekommen. Ist dort nicht schreibbar, was bei manchen
 * Plesk-Rechten vorkommt, wenn nur der Cache-Ordner selbst frei ist,
 * geht sie in den Cache-Ordner. STAT_FILE in config.php uebersteuert
 * beides.
 *
 * @return array{pfad:string, ort:string, schreibbar:bool}
 */
function stat_ziel(): array
{
    if (defined('STAT_FILE')) {
        $pfad = (string) STAT_FILE;
        $dir  = dirname($pfad);
        return ['pfad' => $pfad, 'ort' => 'config',
                'schreibbar' => is_file($pfad) ? is_writable($pfad) : is_writable($dir)];
    }

    $cache = defined('CACHE_DIR') ? (string) CACHE_DIR : (__DIR__ . '/../data/cache');
    $cache = rtrim($cache, '/\\');
    $daten = dirname($cache);
    $name  = '/quellen_statistik.jsonl';

    $neben = $daten . $name;
    if (is_file($neben) ? is_writable($neben) : is_writable($daten)) {
        return ['pfad' => $neben, 'ort' => 'data', 'schreibbar' => true];
    }
    $im = $cache . $name;
    return ['pfad' => $im, 'ort' => 'cache',
            'schreibbar' => is_file($im) ? is_writable($im) : is_writable($cache)];
}

/** Bereinigt ein Ereignis aus dem Browser; null, wenn es nicht taugt. */
function stat_ereignis(array $d): ?array
{
    $e = (string) ($d['e'] ?? '');
    if (!in_array($e, ['wahl', 'zurueck'], true)) { return null; }

    $quellen = ['spotify', 'itunes', 'musicbrainz', 'discogs'];
    $max = (int) date('Y') + 1;
    $jahr = static function ($v) use ($max): ?int {
        return is_int($v) && $v >= YEAR_MIN && $v <= $max ? $v : null;
    };

    $wahl = null;
    if ($e === 'wahl') {
        $wahl = (string) ($d['wahl'] ?? '');
        if (!in_array($wahl, array_merge($quellen, ['wikipedia', 'manuell']), true)) { return null; }
    }

    $q = [];
    if (is_array($d['quellen'] ?? null)) {
        foreach ($quellen as $k) {
            $y = $jahr($d['quellen'][$k] ?? null);
            if ($y !== null) { $q[$k] = $y; }
        }
    }

    $status = (string) ($d['status'] ?? '');
    if (!in_array($status, ['ok', 'conflict', 'thin', 'unconfirmed', 'missing', 'error', 'pending'], true)) {
        $status = null;
    }

    // Eine Wahl ohne gueltiges Jahr sagt nichts aus.
    if ($e === 'wahl' && $jahr($d['jahr'] ?? null) === null) { return null; }

    $rein   = static fn (string $t): string => trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $t));
    $artist = $rein(mb_substr_safe((string) ($d['artist'] ?? ''), 200));
    $title  = $rein(mb_substr_safe((string) ($d['title'] ?? ''), 200));
    if ($title === '') { return null; }

    $sid = preg_replace('~[^A-Za-z0-9]~', '', (string) ($d['sid'] ?? '')) ?? '';

    return [
        't'       => gmdate('c'),
        'e'       => $e,
        'wahl'    => $wahl,
        'jahr'    => $jahr($d['jahr'] ?? null),
        'auto'    => $jahr($d['auto'] ?? null),
        'status'  => $status,
        'quellen' => (object) $q,
        'artist'  => $artist,
        'title'   => $title,
        'sid'     => $sid === '' ? null : substr($sid, 0, 32),
    ];
}

/** Haengt eine Zeile an. Sperre gegen gleichzeitige Schreiber, Obergrenze fuer die Groesse. */
function stat_anhaengen(array $ziel, array $rec): bool
{
    if (!$ziel['schreibbar']) { return false; }

    $zeile = json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($zeile === false || strlen($zeile) > 2000) { return false; }

    $fh = @fopen($ziel['pfad'], 'ab');
    if ($fh === false) { return false; }

    $ok = false;
    if (flock($fh, LOCK_EX)) {
        clearstatcache(true, $ziel['pfad']);
        if ((int) filesize($ziel['pfad']) < STAT_MAX_BYTES) {
            $ok = fwrite($fh, $zeile . "\n") !== false;
        }
        flock($fh, LOCK_UN);
    }
    fclose($fh);
    return $ok;
}

function mb_substr_safe(string $s, int $len): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $len) : substr($s, 0, $len);
}
