<?php
/**
 * selftest_text.php - Testfaelle fuer den Textabgleich.
 *
 * Wird von selftest.php eingebunden und benutzt dessen check().
 *
 * Zwei Teile:
 *
 *  1. Rueckfallpruefungen in reinem PHP. Sie halten die Behebungen aus
 *     v0.4 fest - die Wortgrenzen und die einheitliche Schlagwortliste.
 *     Diese laufen immer, auch ohne node.
 *
 *  2. Abgleich gegen assets/text.js, wenn node erreichbar ist. Erst der
 *     macht die eigentliche Zusage pruefbar: dass Server und Browser
 *     denselben Titel bereinigen, denselben Schluessel bilden und
 *     dieselbe Aehnlichkeit errechnen. Verglichen wird nicht nur das
 *     Verhalten ueber Testfaelle, sondern zusaetzlich die Schlagwort-
 *     liste ZEICHENGLEICH - sonst faellt ein Auseinanderlaufen erst
 *     auf, wenn jemand einen passenden Fall nachtraegt.
 *
 * Bis v0.3 gab es das nicht. Der Changelog behauptete, der Selftest
 * pruefe die Gleichheit von normalize(); tatsaechlich verglichen wurde
 * nur assets/cardid.js.
 */

declare(strict_types=1);

/** Titel, die beide Seiten identisch bereinigen muessen. */
function text_titles(): array
{
    return [
        // Die vier Faelle, an denen PHP und JS bis v0.3 auseinanderliefen
        'Stairway to Heaven - Live',
        'Song - Bonus Track',
        'Track - Re-Recorded',
        'Yes - Expanded',
        'Hotel California - Live at the Forum',
        'Remix - Live',

        // Mitten im Wort getroffen, solange \b fehlte
        '(Deliver Us)',
        'Sunday - Meditation',
        'Alive',
        'Oliver',
        'Credits',
        'Edition',
        'Mixtape',
        'Editions of You',
        'Mixed Emotions',
        'Live and Let Die',
        'Delivery Man',
        'Monopoly',
        'Stereotype',

        // Was weiterhin greifen muss
        'Bohemian Rhapsody - 2011 Remaster',
        'Africa (Remastered)',
        'Smooth Operator - Single Version',
        'Foo - Digitally Remastered',
        'Bar - Radio Version',
        'Baz - Remastered Version',
        'Money (Remastered 2011)',
        'Roxanne - 2003 Stereo Remaster',
        'Karma Police - Radio Edit',
        'Sunny - Mono Version',
        'Believe (Deluxe Edition)',
        'One (Live at Wembley)',
        'Hey Jude - Anniversary Mix',
        'Voyage - Deluxe',
        'T.N.T. (Live!)',
        'Stimme (feat. Mark Forster)',
        'Deliver Us (Live)',
        'Track - Rerecorded',
        'Song - Re-Recorded 2019',
        'Track - Expanded Edition',
        'Song - Deluxe/Expanded',
        'Lied (Live-Mitschnitt 1999)',

        // Grenzfaelle rund um \b
        'Lied - Livé',
        'Lied - Édit',
        'Lied - Live-Mitschnitt',
        'Track - Live_Session',
        'Track - Live2020',
        'Track - 2011Remaster',
        'Song — Live',
        'A-Ha - Live',
        'Über - Live',
        'Ärzte - Live',
        'Naïve - Live',

        // Unveraendert
        '99 Luftballons',
        'Sing-Sing',
        'Mr. Blue Sky',
        'Männer sind Schweine',
        '',
    ];
}

/** Interpretenangaben, die beide Seiten identisch zerlegen muessen. */
function text_artists(): array
{
    return [
        'EFF, Mark Forster, Felix Jaehn',
        'Simon & Garfunkel',
        'Jay-Z x Kanye',
        'AC/DC',
        'Ozzy vs. Dio',
        'Sixx:A.M.',
        'Die Ärzte',
        'Beyoncé feat. Jay-Z',
        'Blümchen',
        '',
    ];
}

/** Zeichenketten fuer normalize(). */
function text_norms(): array
{
    return [
        'Für', 'Grönemeyer', 'Weiß', 'Beyoncé', 'Œuvre', 'Håkan', 'Dvořák',
        'Łódź', 'İstanbul', 'Sigur Rós', 'Rammstein', '99 Luftballons',
        'Blue  Öyster   Cult', '  Rand  ',
        // Ligaturen und Digraphen ohne NFD-Zerlegung. Die hat der
        // Abgleich mit node aufgedeckt, nicht der Kopf.
        'ǆungla', 'Ǆungla', 'ǉubav', 'ǌegov', 'ĳsselmeer', 'ﬁnale', 'ﬂug', 'ŀl',
        // Ausserhalb des Bereichs, den lc() ohne mbstring kleinschreibt
        'İstanbul', 'STRAẞE',
    ];
}

/** Paare fuer similarity(). */
function text_pairs(): array
{
    return [
        ['Africa', 'Africa'],
        ['Fuer Elise', 'Für Elise'],
        ['the night', 'night the'],
        ['the moon', 'time moon'],
        ['Stairway to Heaven', 'Stairway To Heaven (Remaster)'],
        ['Nena', 'Nena & Band'],
        ['a', 'ab'],
        ['ab', 'ab'],
        ['', 'irgendwas'],
        ['Bohemian Rhapsody', 'Bohemian Rap City'],
        ['Simon', 'Garfunkel'],
        ['Die Ärzte', 'Die Aerzte'],
    ];
}

echo "\nTextabgleich - Wortgrenzen (Behebung v0.4)\n";
// Ohne \b griff "live" in "deLIVEr": der Titel wurde leer und alle so
// zerstoerten Titel eines Interpreten kollidierten auf "mb_<name>|".
check('deLIVEr bleibt stehen',      clean_title('(Deliver Us)'), '(Deliver Us)');
check('mEDITation bleibt stehen',   clean_title('Sunday - Meditation'), 'Sunday - Meditation');
check('Alive unversehrt',           clean_title('Alive'), 'Alive');
check('Editions of You unversehrt', clean_title('Editions of You'), 'Editions of You');
check('Cache-Schluessel nicht leer', mb_cache_key('Prince of Egypt', '(Deliver Us)') !== 'mb_prince of egypt|', true);

echo "\nTextabgleich - Schlagworte hinter dem Bindestrich\n";
check('Live',            clean_title('Stairway to Heaven - Live'), 'Stairway to Heaven');
check('Bonus Track',     clean_title('Song - Bonus Track'), 'Song');
check('Re-Recorded',     clean_title('Track - Re-Recorded'), 'Track');
check('Expanded',        clean_title('Yes - Expanded'), 'Yes');
check('Radio Version',   clean_title('Bar - Radio Version'), 'Bar');
check('Jahr + Remaster', clean_title('Bohemian Rhapsody - 2011 Remaster'), 'Bohemian Rhapsody');

echo "\nTextabgleich - Aehnlichkeit ist jetzt Dice\n";
// similar_text() gab hier 0,556 und verwarf damit unterhalb der
// Interpretenschwelle von 0,60, was der Browser annahm.
check('Wortdreher wie im Browser', round(similarity('the night', 'night the'), 4), 0.75);
check('identisch',                 similarity('Africa', 'Africa'), 1.0);
check('Umlaute',                   similarity('Fuer Elise', 'Für Elise'), 1.0);
check('leer ist 0',                similarity('', 'Africa'), 0.0);
check('ein Zeichen ist 0',         similarity('a', 'ab'), 0.0);

echo "\nTextabgleich - bekannte Abweichung bei nichtlateinischer Schrift\n";
// Bewusst festgeschrieben, nicht behoben: der Transliterator schreibt
// um, JavaScripts NFD nicht. Betrifft nur similarity() im Browser, die
// Cache-Schluessel entstehen ausschliesslich hier. Aendert sich das,
// soll es hier auffallen und nicht auf einer gedruckten Karte.
if (function_exists('transliterator_transliterate')) {
    check('intl schreibt CJK um',        normalize('日本語'), 'ri ben yu');
    check('intl schreibt Kyrillisch um', normalize('Пугачёва'), 'pugaceva');
} else {
    check('ohne intl faellt CJK weg',        normalize('日本語'), '');
    check('ohne intl faellt Kyrillisch weg', normalize('Пугачёва'), '');
}

echo "\nTextabgleich - PHP und JavaScript muessen dasselbe erzeugen\n";
text_cross_check();

/**
 * Fuettert assets/text.js mit denselben Eingaben und vergleicht.
 * Ohne node wird uebersprungen - dann bitte daran denken, dass die
 * JS-Seite ungeprueft ist.
 */
function text_cross_check(): void
{
    $node = null;
    foreach (['node', 'nodejs'] as $bin) {
        $probe = @shell_exec(escapeshellarg($bin) . ' --version 2>/dev/null');
        if (is_string($probe) && str_starts_with(trim($probe), 'v')) { $node = $bin; break; }
    }
    if ($node === null) {
        echo "  (uebersprungen: node nicht gefunden - assets/text.js bleibt ungeprueft)\n";
        return;
    }

    $input = [
        'titles'  => text_titles(),
        'artists' => text_artists(),
        'norms'   => text_norms(),
        'pairs'   => text_pairs(),
    ];

    $script = 'const T=require(' . json_encode(__DIR__ . '/../assets/text.js') . ');'
            . 'const i=JSON.parse(process.argv[1]);'
            . 'console.log(JSON.stringify({'
            . 'noise:T.NOISE,'
            . 'titles:i.titles.map(t=>T.cleanTitle(t)),'
            . 'artists:i.artists.map(a=>T.primaryArtist(a)),'
            . 'norms:i.norms.map(s=>T.normalize(s)),'
            . 'pairs:i.pairs.map(p=>T.similarity(p[0],p[1]))'
            . '}));';

    $cmd = escapeshellarg($node) . ' -e ' . escapeshellarg($script)
         . ' ' . escapeshellarg(json_encode($input, JSON_UNESCAPED_UNICODE)) . ' 2>&1';

    $js = json_decode(trim((string) @shell_exec($cmd)), true);

    if (!is_array($js)) {
        check('JavaScript liefert Ergebnisse', 'kein verwertbares JSON', '(ein JSON-Objekt)');
        return;
    }

    // Zuerst die Schlagwortliste selbst. Faellt sie auseinander, sind
    // alle Titelvergleiche darunter nur noch zufaellig gleich.
    check('Schlagwortliste zeichengleich', $js['noise'] ?? null, CLEAN_TITLE_NOISE);

    $titles = text_titles();
    $bad = [];
    foreach ($titles as $i => $t) {
        $want = clean_title($t);
        $got  = $js['titles'][$i] ?? null;
        if ($got !== $want) { $bad[] = sprintf('%s: PHP=%s JS=%s', var_export($t, true), var_export($want, true), var_export($got, true)); }
    }
    check('cleanTitle: ' . count($titles) . ' Titel gleich', $bad, []);

    $artists = text_artists();
    $bad = [];
    foreach ($artists as $i => $a) {
        $want = primary_artist($a);
        $got  = $js['artists'][$i] ?? null;
        if ($got !== $want) { $bad[] = sprintf('%s: PHP=%s JS=%s', var_export($a, true), var_export($want, true), var_export($got, true)); }
    }
    check('primaryArtist: ' . count($artists) . ' Angaben gleich', $bad, []);

    $norms = text_norms();
    $bad = [];
    foreach ($norms as $i => $s) {
        $want = normalize($s);
        $got  = $js['norms'][$i] ?? null;
        if ($got !== $want) { $bad[] = sprintf('%s: PHP=%s JS=%s', var_export($s, true), var_export($want, true), var_export($got, true)); }
    }
    check('normalize: ' . count($norms) . ' Zeichenketten gleich', $bad, []);

    // Fliesskomma: beide Seiten rechnen 2*Treffer/(Summe), also
    // dieselbe einzelne Division ueber Ganzzahlen. Eine Toleranz
    // braucht es dafuer nicht, sie steht hier nur, damit ein
    // abweichender Wert als Zahl und nicht als Bitmuster auffaellt.
    $pairs = text_pairs();
    $bad = [];
    foreach ($pairs as $i => $p) {
        $want = similarity($p[0], $p[1]);
        $got  = $js['pairs'][$i] ?? null;
        if (!is_numeric($got) || abs((float) $got - $want) > 1e-12) {
            $bad[] = sprintf('%s/%s: PHP=%.6f JS=%s', $p[0], $p[1], $want, var_export($got, true));
        }
    }
    check('similarity: ' . count($pairs) . ' Paare gleich', $bad, []);

    // Und die Entscheidung, auf die es ankommt: an den Schwellen aus
    // mbPick/itPick darf keine Seite annehmen, was die andere verwirft.
    $flips = [];
    foreach ($pairs as $i => $p) {
        $want = similarity($p[0], $p[1]);
        $got  = (float) ($js['pairs'][$i] ?? -1);
        foreach ([0.60, 0.75] as $schwelle) {
            if (($want >= $schwelle) !== ($got >= $schwelle)) {
                $flips[] = sprintf('%s/%s an %.2f', $p[0], $p[1], $schwelle);
            }
        }
    }
    check('keine abweichende Entscheidung an 0,60 und 0,75', $flips, []);
}
