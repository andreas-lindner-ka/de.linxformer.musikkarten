<?php
declare(strict_types=1);

/**
 * Gestaffelte Haltbarkeit statt einer einzigen CACHE_TTL fuer alles:
 * ein bestaetigtes Jahr aendert sich nie, ein "nichts gefunden" ist
 * dagegen von stiller Drosselung nicht zu unterscheiden und darf nie
 * lange gelten (siehe iTunes-Vorfall: HTTP 403 mit leerer Trefferliste
 * waere sonst 30 Tage lang als "kennt Apple nicht" eingefroren).
 *
 * Die Form des gespeicherten Werts entscheidet, welche Regel greift -
 * der urspruengliche Schluessel steht ja nirgends in der Datei (siehe
 * cache_path()), also kann nur der Wert selbst herangezogen werden.
 *
 * Ueberschreibbar in config.local.php (z. B. define('CACHE_TTL_NEGATIVE', ...)
 * VOR dem Einbinden dieser Datei), sonst gelten die Vorgaben unten.
 */
if (!defined('CACHE_TTL_NEGATIVE')) {
    define('CACHE_TTL_NEGATIVE', 86400); // "nichts gefunden": 1 Tag
}
if (!defined('CACHE_TTL_YEAR')) {
    define('CACHE_TTL_YEAR', PHP_INT_MAX); // bestaetigtes Jahr: unbegrenzt
}

function cache_path(string $key): string
{
    $hash = sha1($key);
    $dir  = CACHE_DIR . '/' . substr($hash, 0, 2);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . '/' . $hash . '.json';
}

/**
 * Haltbarkeit fuer einen Wert in Sekunden - siehe Erklaerung oben.
 *
 *   {..., year: <Zahl>}    bestaetigtes Jahr   -> CACHE_TTL_YEAR (unbegrenzt)
 *   null oder {year: null} nichts gefunden     -> CACHE_TTL_NEGATIVE (kurz)
 *   alles andere (Playlist-Listen, Unbekanntes) -> CACHE_TTL (bisheriger Standard)
 */
function cache_ttl_for(mixed $value): int
{
    if ($value === null) {
        return CACHE_TTL_NEGATIVE;
    }
    if (is_array($value) && array_key_exists('year', $value)) {
        return $value['year'] === null ? CACHE_TTL_NEGATIVE : CACHE_TTL_YEAR;
    }
    return CACHE_TTL;
}

/**
 * Liefert den gecachten Wert oder $miss, wenn nichts (mehr) da ist.
 * Ein gecachtes null ist ein gueltiger Treffer ("nichts gefunden").
 */
function cache_get(string $key, mixed $miss = false): mixed
{
    $file = cache_path($key);
    if (!is_file($file)) {
        return $miss;
    }
    $raw = json_decode((string) file_get_contents($file), true);
    if (!is_array($raw) || !isset($raw['t']) || !array_key_exists('v', $raw)) {
        // Unlesbar bzw. unvollstaendig: dafuer gibt es keine Haltbarkeit,
        // das ist reiner Datenmuell und verschwindet sofort statt liegen
        // zu bleiben, bis zufaellig mal wieder jemand denselben Schluessel fragt.
        @unlink($file);
        return $miss;
    }
    if (time() - (int) $raw['t'] > cache_ttl_for($raw['v'])) {
        @unlink($file);
        return $miss;
    }
    return $raw['v'];
}

function cache_set(string $key, mixed $value): void
{
    @file_put_contents(
        cache_path($key),
        json_encode(['t' => time(), 'v' => $value], JSON_UNESCAPED_UNICODE)
    );
}

function cache_remember(string $key, callable $producer): mixed
{
    $hit = cache_get($key);
    if ($hit !== false) {
        return $hit;
    }
    $value = $producer();
    cache_set($key, $value);
    return $value;
}
