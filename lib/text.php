<?php
declare(strict_types=1);

/*
 * text.php - Textabgleich, Serverseite.
 *
 * Gegenstueck: assets/text.js. Beide Fassungen MUESSEN fuer dieselbe
 * Eingabe dasselbe liefern - clean_title(), primary_artist(),
 * normalize() und similarity() gleichermassen. Laufen sie
 * auseinander, fragt der Browser MusicBrainz mit einem anderen Titel
 * als der Server und traegt das Ergebnis anschliessend unter dem
 * Schluessel des Servers in die gemeinsame Jahrestabelle ein. Das
 * falsche Jahr steht dann fuer alle Nutzer 30 Tage lang bereit - und
 * danach auf Papier.
 *
 * Geprueft wird die Gleichheit von lib/selftest_text.php, sofern node
 * erreichbar ist. Aenderungen hier immer in assets/text.js nachziehen.
 */

/*
 * Schlagworte, die einen Klammer- oder Bindestrich-Zusatz als Beiwerk
 * ausweisen. Diese Zeichenkette muss ZEICHENGLEICH zu NOISE in
 * assets/text.js sein; lib/selftest_text.php vergleicht sie unmittelbar.
 *
 * Die Reihenfolge ist ohne Belang - das Backtracking der Regex-Maschine
 * findet die laengere Alternative auch dann, wenn eine kuerzere davor
 * steht ("remaster" vor "remastered version"). Sie bleibt deshalb so,
 * wie sie seit v0.1 war; die JS-Fassung wurde daran angeglichen und
 * nicht umgekehrt.
 */
const CLEAN_TITLE_NOISE =
      'remaster(?:ed)?|remastered version|single version|album version|radio edit|radio version|'
    . 'mono|stereo|deluxe|edit|live|version|mix|re-?recorded|anniversary|expanded|bonus track|'
    . 'digitally remastered|\d{4} remaster';

/**
 * Entfernt Zusaetze, die den Abgleich stoeren: Remaster-Vermerke,
 * Versionsangaben, Feature-Nennungen. Genau diese Suffixe sind der
 * Hauptgrund fuer falsche Jahre.
 *
 * Die \b um die Alternation sind nicht kosmetisch. Ohne sie griff
 * "live" in "deLIVEr" und "edit" in "mEDITation": aus "(Deliver Us)"
 * wurde der leere Titel und damit der Cache-Schluessel
 * "mb_<interpret>|", auf dem saemtliche derart zerstoerten Titel
 * desselben Interpreten kollidierten.
 *
 * \b ist hier in beiden Sprachen ASCII-basiert - PHPs /u setzt kein
 * PCRE_UCP, JavaScripts Regex laeuft ohne u-Flag. "Lied - Livé" bleibt
 * deshalb in beiden Fassungen unveraendert. Nicht offensichtlich, aber
 * gleich, und gleich ist hier das Entscheidende.
 */
function clean_title(string $title): string
{
    $t = $title;
    $noise = CLEAN_TITLE_NOISE;

    // Klammer- und Bindestrich-Zusaetze mit typischen Schlagworten
    $t = preg_replace('~\s*[\(\[][^\)\]]*\b(' . $noise . ')\b[^\)\]]*[\)\]]~iu', '', $t) ?? $t;
    $t = preg_replace('~\s*-\s*[^-]*\b(' . $noise . ')\b[^-]*$~iu', '', $t) ?? $t;

    // Feature-Angaben
    $t = preg_replace('~\s*[\(\[]\s*(feat\.?|ft\.?|with)\s[^\)\]]*[\)\]]~iu', '', $t) ?? $t;
    $t = preg_replace('~\s+-\s*(feat\.?|ft\.?)\s.*$~iu', '', $t) ?? $t;

    return trim($t, " \t\n\r\0\x0B-–—");
}

/** Nimmt nur den ersten Interpreten, wenn mehrere genannt sind. */
function primary_artist(string $artist): string
{
    $a = preg_split('~\s*(,|&|feat\.?|ft\.?|\bx\b|\bvs\.?\b|/)\s*~iu', $artist, 2);
    return trim($a[0] ?? $artist);
}

/** Kleinschreibung, auch ohne mbstring-Erweiterung. */
function lc(string $s): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($s, 'UTF-8');
    }
    return preg_replace_callback('~[A-ZÀ-ÞĀ-Ž]~u', fn($m) => mb_fallback_lower($m[0]), $s) ?? strtolower($s);
}

function mb_fallback_lower(string $ch): string
{
    static $map = [
        'Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü', 'Á' => 'á', 'À' => 'à', 'Â' => 'â', 'Ã' => 'ã',
        'É' => 'é', 'È' => 'è', 'Ê' => 'ê', 'Í' => 'í', 'Ì' => 'ì', 'Ó' => 'ó', 'Ò' => 'ò',
        'Ô' => 'ô', 'Õ' => 'õ', 'Ú' => 'ú', 'Ù' => 'ù', 'Ñ' => 'ñ', 'Ç' => 'ç', 'Å' => 'å',
        'Ø' => 'ø', 'Æ' => 'æ',
        // Ohne diese Zeile blieben Œ und Ł gross, faenden in der
        // Ersatztabelle von normalize() keinen Eintrag und wuerden vom
        // Filter am Ende ersatzlos verschluckt: aus "Łódź" wurde "odz".
        // JavaScripts toLowerCase() kennt sie, PHP ohne mbstring nicht -
        // genau die Art Abweichung, die zwei Cache-Schluessel erzeugt.
        'Œ' => 'œ', 'Ł' => 'ł', 'Đ' => 'đ', 'Þ' => 'þ', 'Ð' => 'ð',
        'Š' => 'š', 'Ž' => 'ž', 'Ć' => 'ć', 'Č' => 'č', 'Ń' => 'ń', 'Ř' => 'ř',
        'Ś' => 'ś', 'Ź' => 'ź', 'Ż' => 'ż', 'Ğ' => 'ğ', 'Ý' => 'ý',
    ];
    return $map[$ch] ?? strtolower($ch);
}

/**
 * Kleinschreibung, Diakritika weg, nur Buchstaben und Ziffern.
 *
 * ACHTUNG, bekannte und bewusst stehengelassene Abweichung: bei
 * nichtlateinischer Schrift liefern die drei moeglichen Wege drei
 * verschiedene Ergebnisse.
 *
 *   Eingabe    PHP mit intl   PHP ohne intl   Browser
 *   日本語     "ri ben yu"    ""              ""
 *   Пугачёва   "pugaceva"     ""              ""
 *
 * Der Transliterator ("Any-Latin") schreibt um, JavaScripts
 * normalize('NFD') nicht - und der Filter am Ende wirft weg, was
 * uebrig bleibt. Die Cache-Schluessel bleiben davon unberuehrt, weil
 * sie ausschliesslich hier entstehen. Im Browser laeuft similarity()
 * aber ueber die leere Zeichenkette und liefert 0, verwirft also jeden
 * Treffer: K-Pop und J-Pop scheitern dort stumm und funktionieren nur
 * ueber den Proxy.
 *
 * lib/selftest_text.php schreibt diesen Zustand ausdruecklich fest,
 * damit er nicht unbemerkt wandert. Die Behebung ist eine eigene
 * Entscheidung und ein eigener Schritt: sie aendert die Cache-
 * Schluessel aller nichtlateinischen Titel.
 */
function normalize(string $s): string
{
    $s = lc($s);

    // Diese Ersetzungen laufen IMMER und immer zuerst - vor dem
    // Transliterator und unabhaengig davon, ob intl ueberhaupt da ist.
    //
    // Zwei Gruende. Erstens wuerde der Transliterator aus "ü" ein "u"
    // machen statt "ue"; das Ergebnis haenge dann davon ab, welche
    // Erweiterungen der Server geladen hat, und derselbe Titel bekaeme
    // auf zwei Installationen verschiedene Cache-Schluessel. Zweitens
    // zerlegt JavaScripts normalize('NFD') genau diese Zeichen NICHT
    // (ł und œ haben keine Zerlegung), weshalb assets/text.js sie
    // ebenfalls vorab ersetzt.
    //
    // Die Liste muss Zeichen fuer Zeichen zu normalize() in
    // assets/text.js passen. Wird hier etwas ergaenzt, gehoert es
    // auch dorthin - sonst laufen Server und Browser auseinander.
    //
    // Die zweite Zeilengruppe sind lateinische Ligaturen und Digraphen.
    // Sie haben, wie œ und ł, keine NFD-Zerlegung: JavaScript liess sie
    // stehen, der Filter am Ende verschluckte sie ersatzlos, waehrend
    // der Transliterator sie ausschrieb. Aus "ǆungla" wurde damit im
    // Browser "ungla" und auf dem Server "dzungla". Aufgefallen ist das
    // erst durch den Abgleich in lib/selftest_text.php.
    //
    // Die Grossbuchstaben stehen mit in der Tabelle, weil lc() ohne
    // mbstring nur den Bereich A-Ž erfasst und diese Zeichen darueber
    // liegen.
    $s = strtr($s, [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o',  'þ' => 'th',
        'ð' => 'd',  'đ' => 'd',  'ł' => 'l',  'ı' => 'i',

        'ǆ' => 'dz', 'ǅ' => 'dz', 'Ǆ' => 'dz', 'ǳ' => 'dz', 'ǲ' => 'dz', 'Ǳ' => 'dz',
        'ǉ' => 'lj', 'ǈ' => 'lj', 'Ǉ' => 'lj', 'ǌ' => 'nj', 'ǋ' => 'nj', 'Ǌ' => 'nj',
        'ĳ' => 'ij', 'Ĳ' => 'ij', 'ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff',
        'ﬃ' => 'ffi', 'ﬄ' => 'ffl',
        'ǽ' => 'ae', 'Ǽ' => 'ae', 'ǿ' => 'o',  'Ǿ' => 'o',
        'ŀ' => 'l',  'Ŀ' => 'l',  'ŉ' => 'n',

        // İ und ẞ liegen ausserhalb des Bereichs A-Ž, den lc() ohne
        // mbstring abdeckt, und blieben dort gross - der Filter warf
        // sie weg. Aus "İstanbul" wurde "stanbul", waehrend intl und
        // der Browser "istanbul" lieferten.
        'İ' => 'i',  'ẞ' => 'ss',
    ]);

    if (function_exists('transliterator_transliterate')) {
        $s = (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
    } else {
        // ae/oe/ue/ss sind oben schon erledigt. Diese Tabelle bildet
        // nach, was der Transliterator mit den gaengigen europaeischen
        // Zeichen macht, damit beide Wege dasselbe liefern.
        $s = strtr($s, [
            'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','å'=>'a','ā'=>'a','ă'=>'a','ą'=>'a',
            'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','ē'=>'e','ė'=>'e','ę'=>'e','ě'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ī'=>'i','į'=>'i',
            'ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ø'=>'o','ō'=>'o','ő'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ū'=>'u','ů'=>'u','ű'=>'u','ų'=>'u',
            'ý'=>'y','ÿ'=>'y','ñ'=>'n','ń'=>'n','ň'=>'n','ç'=>'c','ć'=>'c','č'=>'c',
            'š'=>'s','ś'=>'s','ş'=>'s','ž'=>'z','ź'=>'z','ż'=>'z','ł'=>'l','ľ'=>'l',
            'ř'=>'r','ť'=>'t','ď'=>'d','đ'=>'d','ğ'=>'g','ĝ'=>'g','ħ'=>'h',
            'æ'=>'ae','œ'=>'oe','þ'=>'th','ð'=>'d','ı'=>'i',
        ]);
    }
    $s = preg_replace('~[^a-z0-9]+~', ' ', $s) ?? $s;
    return trim($s);
}

/**
 * Dice-Koeffizient ueber Buchstabenpaare - 0.0 bis 1.0.
 *
 * Hier stand bis v0.3 similar_text(). Das ist ein anderes Verfahren
 * als das im Browser, bei identischen Schwellen (0,75 fuer den Titel,
 * 0,60 fuer den Interpreten). Ueber 4000 Zufallspaare gemessen wichen
 * 2,4 Prozent der Entscheidungen an der Interpretenschwelle
 * voneinander ab - dieselbe Suchantwort wurde je nach Seite
 * angenommen oder verworfen. Mit Dice auf beiden Seiten sind es null.
 *
 * Die Paare werden ZEICHENweise gebildet, nicht byteweise. Solange
 * normalize() auf [a-z0-9] filtert, ist das dasselbe; faellt diese
 * Beschraenkung eines Tages (siehe den Hinweis dort), waere byteweise
 * still falsch: fuer 日本語の歌 gegen 日本語の詩 liefert byteweise
 * 0,7857 und zeichenweise 0,7500 - Letzteres ist der Wert, den der
 * Browser errechnet.
 */
function similarity(string $a, string $b): float
{
    $a = normalize($a);
    $b = normalize($b);
    if ($a === '' || $b === '') {
        return 0.0;
    }
    if ($a === $b) {
        return 1.0;
    }

    $ca = preg_split('~~u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $cb = preg_split('~~u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($ca) < 2 || count($cb) < 2) {
        return 0.0;
    }

    $pa = bigrams($ca);
    $pb = bigrams($cb);
    $na = array_sum($pa);
    $nb = array_sum($pb);

    $hits = 0;
    foreach ($pb as $pair => $count) {
        if (isset($pa[$pair])) {
            $hits += min($pa[$pair], $count);
        }
    }
    return (2 * $hits) / ($na + $nb);
}

/**
 * Zaehlt die Buchstabenpaare einer bereits zerlegten Zeichenkette.
 * Rein numerische Paare ("19") werden von PHP zu Ganzzahlschluesseln -
 * das ist unschaedlich, solange beide Seiten dieselbe Funktion nutzen.
 */
function bigrams(array $chars): array
{
    $out = [];
    for ($i = 0, $n = count($chars) - 1; $i < $n; $i++) {
        $p = $chars[$i] . $chars[$i + 1];
        $out[$p] = ($out[$p] ?? 0) + 1;
    }
    return $out;
}

/** Zieht die Jahreszahl aus einem ISO-Datum oder Freitext. */
function year_from(?string $date): ?int
{
    if ($date === null || $date === '') {
        return null;
    }
    if (preg_match('~\b(1[89]\d{2}|20\d{2})\b~', $date, $m)) {
        $y = (int) $m[1];
        if ($y >= YEAR_MIN && $y <= (int) date('Y') + 1) {
            return $y;
        }
    }
    return null;
}
