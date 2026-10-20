<?php
/**
 * cardid.php - Kodierung und Dekodierung des QR-Fragments einer Karte.
 *
 * Grundsatz: Auf der Karte steht die IDENTITAET des Titels, nicht die
 * Abspielquelle. Bisher trug der QR nur die Spotify-Kennung; verschwindet
 * ein Titel dort, ist die Karte tot und nicht mehr zu retten. Ab Format v2
 * stehen zusaetzlich Dauer und - je nach Datenlage - ISRC oder Interpret
 * und Titel im Code. Damit laesst sich dieselbe Aufnahme auch bei iTunes,
 * Deezer oder MusicBrainz wiederfinden, ganz ohne Spotify.
 *
 * Fragment-Format
 * ---------------
 * v1 (Altbestand, implizit):  <spotifyId>
 *     22 Zeichen Base62, kein Praefix. Wird weiterhin gelesen.
 *
 * v2 (aktuell):  2~<spotifyId>~<isrc>~<sek>[~<interpret>~<titel>]
 *     - Trenner '~': RFC-3986-unreserved, wird von keinem Browser umkodiert
 *     - leere Felder am Ende entfallen
 *     - Textfelder escaped: rawurlencode, dann '~' -> %7E und '%20' -> '+'
 *     - Interpret/Titel werden auf MAX_ARTIST / MAX_TITLE Zeichen gekuerzt,
 *       damit der QR nicht ueber das hinauswaechst, was auf 40 mm noch
 *       zuverlaessig scannbar ist
 *
 * Beispiele:
 *     2~3n3Ppam7vgaVa1iaRUc9Lp~USRC17607839~213
 *     2~0qxYx4F3vm1AOnfux6dDxP~~223~Paul+Simon~You+Can+Call+Me+Al
 *
 * Woher der ISRC kommt
 * --------------------
 * NICHT von Spotify. Dieses Projekt hat keinen Spotify-API-Schluessel und
 * liest die Daten aus den oeffentlichen Embed-Seiten; die fuehren weder
 * external_ids noch ISRC. Der ISRC faellt stattdessen beim Abgleich ab,
 * wenn MusicBrainz einen mitliefert (siehe assets/sources.js). Fehlt er,
 * uebernimmt die Textkennung - deshalb ist sie kein Notnagel, sondern
 * derzeit der Regelfall.
 *
 * WICHTIG: assets/cardid.js muss byteweise dasselbe erzeugen.
 * Aenderungen hier immer dort spiegeln, danach selftest.php laufen lassen.
 */

declare(strict_types=1);

/** Formatversion, die beim Drucken erzeugt wird. */
const CARDID_VERSION = 2;

/** Feldtrenner im Fragment. */
const CARDID_SEP = '~';

/** Hoechste Version, die dieser Code lesen kann. */
const CARDID_MAX_READABLE = 2;

/** Laengengrenzen fuer die Textkennung, in Zeichen (nicht Bytes). */
const CARDID_MAX_ARTIST = 28;
const CARDID_MAX_TITLE  = 40;

/**
 * Kuerzt zeichenweise (nicht byteweise) und schneidet danach Leerraum ab.
 * mb_substr waere schoener, ist auf manchen Installationen aber nicht da.
 */
function cardid_shorten(string $s, int $max): string
{
    if ($s === '') {
        return '';
    }
    $cut = preg_replace('~^(.{0,' . $max . '}).*$~us', '$1', $s);
    return trim($cut === null ? substr($s, 0, $max) : $cut);
}

/** Escaped ein Textfeld fuer die Aufnahme ins Fragment. */
function cardid_esc(?string $s): string
{
    if ($s === null || $s === '') {
        return '';
    }
    $s = rawurlencode($s);
    // '~' laesst rawurlencode stehen, es ist aber unser Trenner.
    $s = str_replace('~', '%7E', $s);
    // Leerzeichen kompakt als '+'; echte Pluszeichen sind bereits %2B.
    $s = str_replace('%20', '+', $s);
    return $s;
}

/** Kehrt cardid_esc() um. */
function cardid_unesc(?string $s): string
{
    if ($s === null || $s === '') {
        return '';
    }
    $s = str_replace('+', '%20', $s);
    return rawurldecode($s);
}

/** Formale ISRC-Pruefung: CC-XXX-YY-NNNNN, ohne Trennstriche. */
function cardid_isrc_valid(?string $isrc): bool
{
    if ($isrc === null || $isrc === '') {
        return false;
    }
    return (bool) preg_match('~^[A-Z]{2}[A-Z0-9]{3}[0-9]{7}$~', strtoupper($isrc));
}

/** Grossschreibung, Trennstriche weg. Gibt '' zurueck, wenn formal ungueltig. */
function cardid_isrc_clean(?string $isrc): string
{
    if ($isrc === null) {
        return '';
    }
    $c = strtoupper((string) preg_replace('~[\s\-]+~', '', $isrc));
    return cardid_isrc_valid($c) ? $c : '';
}

/**
 * Baut das Fragment (ohne fuehrendes '#') aus einem Deck-Eintrag.
 *
 * Erwartete Schluessel: spotifyId, isrc, durationMs | durationSec,
 * artist, title. Interpret und Titel sollten bereits bereinigt sein
 * (clean_title / primary_artist), sonst landet "- 2011 Remaster" im QR.
 *
 * $withText = false laesst die Textkennung weg. Das ergibt einen deutlich
 * kleineren QR, macht die Karte aber wieder von Spotify abhaengig, sobald
 * kein ISRC vorliegt.
 *
 * @throws InvalidArgumentException wenn die Karte gar keine Kennung traegt
 */
function cardid_encode(array $card, bool $withText = true): string
{
    $sid  = trim((string) ($card['spotifyId'] ?? ''));
    $isrc = cardid_isrc_clean($card['isrc'] ?? null);

    $sec = '';
    if (isset($card['durationSec']) && (int) $card['durationSec'] > 0) {
        $sec = (string) (int) $card['durationSec'];
    } elseif (isset($card['durationMs']) && (int) $card['durationMs'] > 0) {
        $sec = (string) intdiv((int) $card['durationMs'], 1000);
    }

    $artist = cardid_shorten(trim((string) ($card['artist'] ?? '')), CARDID_MAX_ARTIST);
    $title  = cardid_shorten(trim((string) ($card['title']  ?? '')), CARDID_MAX_TITLE);

    if ($sid === '' && $isrc === '' && ($artist === '' || $title === '')) {
        throw new InvalidArgumentException(
            'cardid_encode: Karte hat weder Spotify-Kennung noch ISRC noch Interpret und Titel'
        );
    }

    $fields = [$sid, $isrc, $sec];

    // Textkennung nur, wenn kein ISRC da ist - der ISRC ist praeziser und
    // kuerzer. Beides zusammen blaeht den Code ohne Gegenwert auf.
    if ($withText && $isrc === '') {
        $fields[] = cardid_esc($artist);
        $fields[] = cardid_esc($title);
    }

    while (count($fields) > 1 && end($fields) === '') {
        array_pop($fields);
    }

    return (string) CARDID_VERSION . CARDID_SEP . implode(CARDID_SEP, $fields);
}

/**
 * Liest ein gescanntes Fragment.
 *
 * @return array{version:int,spotifyId:string,isrc:string,durationSec:?int,
 *               artist:string,title:string,portable:bool,raw:string}
 * @throws InvalidArgumentException bei unlesbarem Fragment
 * @throws RuntimeException bei zu neuer Kartenversion
 */
function cardid_decode(string $fragment): array
{
    $f = ltrim(trim($fragment), '#');

    $out = [
        'version'     => 0,
        'spotifyId'   => '',
        'isrc'        => '',
        'durationSec' => null,
        'artist'      => '',
        'title'       => '',
        'portable'    => false,
        'raw'         => $f,
    ];

    if ($f === '') {
        throw new InvalidArgumentException('cardid_decode: leeres Fragment');
    }

    // v1 zuerst pruefen: eine alte Kennung wie "2n3Ppam..." beginnt mit
    // einer Ziffer und saehe sonst wie ein Versionspraefix aus. Base62
    // enthaelt nie ein '~', die Unterscheidung ist also eindeutig.
    if (preg_match('~^[0-9A-Za-z]{22}$~', $f)) {
        $out['version']   = 1;
        $out['spotifyId'] = $f;
        return $out;
    }

    if (!preg_match('~^([0-9]{1,2})' . preg_quote(CARDID_SEP, '~') . '(.*)$~s', $f, $m)) {
        throw new InvalidArgumentException('cardid_decode: unbekanntes Fragment-Format');
    }

    $version = (int) $m[1];
    $out['version'] = $version;

    if ($version > CARDID_MAX_READABLE) {
        throw new RuntimeException(
            'cardid_decode: Karte im Format v' . $version . ' - bitte die App aktualisieren'
        );
    }

    $p = explode(CARDID_SEP, $m[2]);

    $out['spotifyId'] = trim($p[0] ?? '');
    $out['isrc']      = cardid_isrc_clean($p[1] ?? '');

    $sec = $p[2] ?? '';
    if ($sec !== '' && ctype_digit($sec)) {
        $out['durationSec'] = (int) $sec;
    }

    $out['artist'] = cardid_unesc($p[3] ?? '');
    $out['title']  = cardid_unesc($p[4] ?? '');

    $out['portable'] = cardid_portable($out);

    return $out;
}

/** True, wenn die Karte auch ohne Spotify wiederauffindbar ist. */
function cardid_portable(array $d): bool
{
    if (($d['isrc'] ?? '') !== '') {
        return true;
    }
    return ($d['artist'] ?? '') !== '' && ($d['title'] ?? '') !== '';
}

/**
 * Fuer die Druckvorschau: welche Karten haengen allein an Spotify?
 *
 * @param array<int,array> $cards
 * @return array<int,array{index:int,artist:string,title:string,reason:string}>
 */
function cardid_audit(array $cards, bool $withText = true): array
{
    $weak = [];
    foreach ($cards as $i => $c) {
        $entry = [
            'index'  => $i,
            'artist' => trim((string) ($c['artist'] ?? '')),
            'title'  => trim((string) ($c['title'] ?? '')),
            'reason' => '',
        ];

        if (cardid_isrc_clean($c['isrc'] ?? null) !== '') {
            continue;
        }
        if ($withText && $entry['artist'] !== '' && $entry['title'] !== '') {
            continue;
        }
        if (!$withText) {
            $entry['reason'] = 'ohne ISRC und ohne Textkennung - nur ueber Spotify auffindbar';
        } else {
            $entry['reason'] = 'weder ISRC noch Interpret und Titel - nur ueber Spotify auffindbar';
        }
        $weak[] = $entry;
    }
    return $weak;
}
