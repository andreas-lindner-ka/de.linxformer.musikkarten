<?php
/**
 * selftest_cardid.php - Testfaelle fuer das Kartenformat.
 *
 * Wird von selftest.php eingebunden und benutzt dessen check().
 * Deckt ab: Round-Trip, Escaping, Kuerzung, ISRC-Normalisierung,
 * Abwaertskompatibilitaet zu v1-Karten, Fehler- und Grenzfaelle.
 *
 * Zusaetzlich wird - wenn node erreichbar ist - assets/cardid.js mit
 * denselben Eingaben gefuettert und die Ausgabe byteweise verglichen.
 * Laufen die beiden auseinander, erzeugt der Browser QR-Codes, die der
 * Server nicht mehr versteht. Das faellt sonst erst auf gedrucktem
 * Papier auf, und dann ist es zu spaet.
 */

declare(strict_types=1);

require_once __DIR__ . '/cardid.php';

/** Die Faelle, die beide Seiten identisch kodieren muessen. */
function cardid_test_cases(): array
{
    return [
        ['spotifyId' => '3n3Ppam7vgaVa1iaRUc9Lp', 'isrc' => 'USRC17607839', 'durationMs' => 213000,
         'artist' => 'ELO', 'title' => 'Mr. Blue Sky'],
        ['spotifyId' => '0qxYx4F3vm1AOnfux6dDxP', 'durationMs' => 223000,
         'artist' => 'Paul Simon', 'title' => 'You Can Call Me Al'],
        ['spotifyId' => '1301WleyT98MSxVHPZCA6M', 'durationMs' => 198000,
         'artist' => 'Die Ärzte', 'title' => 'Männer sind Schweine'],
        ['spotifyId' => '5CQ30WqJwcep0pYcV4AMNc', 'durationMs' => 260000,
         'artist' => 'a~b+c d', 'title' => '100% #1 & Co.'],
        ['spotifyId' => '6habFhsOp2NvshLv26DqMb',
         'artist' => 'AC/DC', 'title' => 'T.N.T. (Live!)'],
        ['spotifyId' => '2yDXsPUm95218qlAQfnilm', 'durationMs' => 214000,
         'artist' => 'Van McCoy & The Soul City Symphony',
         'title' => 'The Hustle, ein sehr langer Titel zum Abschneiden'],
        ['spotifyId' => '', 'isrc' => 'DEA621500001', 'durationMs' => 180000],
    ];
}

echo "\nKartenformat - Round-Trip\n";

foreach (cardid_test_cases() as $i => $card) {
    $frag = cardid_encode($card);
    $dec  = cardid_decode($frag);

    check("Karte $i: Spotify-Kennung", $dec['spotifyId'], (string) ($card['spotifyId'] ?? ''));

    if (($card['isrc'] ?? '') === '') {
        $wantA = cardid_shorten(trim((string) ($card['artist'] ?? '')), CARDID_MAX_ARTIST);
        $wantT = cardid_shorten(trim((string) ($card['title'] ?? '')), CARDID_MAX_TITLE);
        check("Karte $i: Interpret unversehrt", $dec['artist'], $wantA);
        check("Karte $i: Titel unversehrt", $dec['title'], $wantT);
    } else {
        check("Karte $i: ISRC", $dec['isrc'], strtoupper((string) $card['isrc']));
        check("Karte $i: kein Textballast neben ISRC", $dec['artist'], '');
    }

    if (($card['durationMs'] ?? 0) > 0) {
        check("Karte $i: Laufzeit", $dec['durationSec'], intdiv((int) $card['durationMs'], 1000));
    }
}

echo "\nKartenformat - Kuerzung und Escaping\n";
$long = cardid_decode(cardid_encode([
    'spotifyId' => '2yDXsPUm95218qlAQfnilm',
    'artist'    => 'Van McCoy & The Soul City Symphony',
    'title'     => 'The Hustle, ein sehr langer Titel zum Abschneiden',
]));
check('Interpret gekuerzt', strlen($long['artist']) <= CARDID_MAX_ARTIST, true);
check('Titel gekuerzt', mb_strlen_safe($long['title']) <= CARDID_MAX_TITLE, true);
check('kein Leerraum am Ende', $long['title'], rtrim($long['title']));

$umlaut = cardid_decode(cardid_encode([
    'spotifyId' => '1301WleyT98MSxVHPZCA6M', 'artist' => 'Die Ärzte', 'title' => 'Männer sind Schweine',
]));
check('Umlaute ueberstehen den Code', $umlaut['artist'], 'Die Ärzte');

$tricky = cardid_decode(cardid_encode([
    'spotifyId' => '5CQ30WqJwcep0pYcV4AMNc', 'artist' => 'a~b+c d', 'title' => '100% #1 & Co.',
]));
check('Trennzeichen im Text bleibt Text', $tricky['artist'], 'a~b+c d');
check('Doppelkreuz und Prozent bleiben heil', $tricky['title'], '100% #1 & Co.');

echo "\nKartenformat - ISRC\n";
check('Trennstriche entfallen', cardid_isrc_clean('gb-ayE-99-00478'), 'GBAYE9900478');
check('ungueltiger ISRC verworfen', cardid_isrc_clean('NICHT-ECHT'), '');
check('leerer ISRC', cardid_isrc_clean(null), '');

echo "\nKartenformat - alte Karten bleiben lesbar\n";
$v1 = cardid_decode('#3n3Ppam7vgaVa1iaRUc9Lp');
check('v1 erkannt', $v1['version'], 1);
check('v1 Kennung gelesen', $v1['spotifyId'], '3n3Ppam7vgaVa1iaRUc9Lp');
check('v1 ist nicht quellenunabhaengig', $v1['portable'], false);
// Eine alte Kennung kann mit einer Ziffer beginnen. Wuerde die
// Versionspruefung zuerst laufen, gaebe das eine Karte "Version 2".
check('v1 mit fuehrender Ziffer', cardid_decode('2n3Ppam7vgaVa1iaRUc9Lp')['version'], 1);

echo "\nKartenformat - Fehler- und Grenzfaelle\n";
check('leeres Fragment wirft', cardid_throws(fn() => cardid_decode('#')), true);
check('Unsinn wirft', cardid_throws(fn() => cardid_decode('hallowelt')), true);
check('zu neue Version wirft', cardid_throws(fn() => cardid_decode('7~abc~USRC17607839~200')), true);
check('Karte ohne jede Kennung wirft', cardid_throws(fn() => cardid_encode(['durationMs' => 1000])), true);
// Ein spaeteres Format darf Felder anhaengen, ohne diese Fassung zu stoeren.
$extra = cardid_decode('2~3n3Ppam7vgaVa1iaRUc9Lp~USRC17607839~213~~~kuenftiges_feld');
check('unbekannte Zusatzfelder stoeren nicht', $extra['isrc'], 'USRC17607839');

echo "\nKartenformat - Groesse des QR-Codes\n";
$mitIsrc = strlen(BASE_URL) + 7 + strlen(cardid_encode(
    ['spotifyId' => '3n3Ppam7vgaVa1iaRUc9Lp', 'isrc' => 'USRC17607839', 'durationMs' => 213000]));
$mitText = strlen(BASE_URL) + 7 + strlen(cardid_encode(
    ['spotifyId' => '0qxYx4F3vm1AOnfux6dDxP', 'durationMs' => 223000,
     'artist' => 'Paul Simon', 'title' => 'You Can Call Me Al']));
printf("  (mit ISRC: %d Zeichen, mit Textkennung: %d Zeichen)\n", $mitIsrc, $mitText);
// 152 Bytes ist die Grenze der QR-Version 8 bei Fehlerkorrektur M. Darueber
// wird das Raster auf 40 mm feiner als 0,8 mm je Modul.
check('bleibt unter QR-Version 8', $mitText <= 152, true);

echo "\nKartenformat - PHP und JavaScript muessen dasselbe erzeugen\n";
cardid_cross_check();

function cardid_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (Throwable $e) { return true; }
}

function mb_strlen_safe(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : (int) preg_match_all('~.~us', $s);
}

/**
 * Fuettert assets/cardid.js mit denselben Faellen und vergleicht Byte
 * fuer Byte. Ohne node wird der Vergleich uebersprungen - dann bitte
 * daran denken, dass die JS-Seite ungeprueft ist.
 */
function cardid_cross_check(): void
{
    global $pass;

    $node = null;
    foreach (['node', 'nodejs'] as $bin) {
        $probe = @shell_exec(escapeshellarg($bin) . ' --version 2>/dev/null');
        if (is_string($probe) && str_starts_with(trim($probe), 'v')) { $node = $bin; break; }
    }
    if ($node === null) {
        echo "  (uebersprungen: node nicht gefunden - assets/cardid.js bleibt ungeprueft)\n";
        return;
    }

    $cases = cardid_test_cases();
    $php   = array_map(fn(array $c) => cardid_encode($c), $cases);

    $script = 'const C=require(' . json_encode(__DIR__ . '/../assets/cardid.js') . ');'
            . 'const cs=JSON.parse(process.argv[1]);'
            . 'console.log(JSON.stringify(cs.map(c=>C.encode(c))));';

    $cmd = escapeshellarg($node) . ' -e ' . escapeshellarg($script)
         . ' ' . escapeshellarg(json_encode($cases, JSON_UNESCAPED_UNICODE)) . ' 2>&1';

    $raw = @shell_exec($cmd);
    $js  = json_decode(trim((string) $raw), true);

    if (!is_array($js)) {
        check('JavaScript liefert Ergebnisse', trim((string) $raw), '(eine JSON-Liste)');
        return;
    }

    check('gleiche Anzahl Fragmente', count($js), count($php));
    foreach ($php as $i => $frag) {
        check("Fragment $i identisch in PHP und JS", $js[$i] ?? null, $frag);
    }
}
