<?php
/**
 * Diagnose. Bewusst in sehr altem PHP-Dialekt geschrieben (kein match,
 * keine Pfeilfunktionen, keine typisierten Eigenschaften), damit dieses
 * Skript auch dann noch laeuft, wenn genau die PHP-Version die Ursache
 * des Fehlers ist.
 *
 * Nach der Fehlersuche wieder loeschen.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: text/plain; charset=utf-8');

echo "== Diagnose ==\n\n";

/* ---- PHP-Version ------------------------------------------------- */

echo "PHP-Version:        " . PHP_VERSION . "\n";
echo "Betriebsart (SAPI): " . PHP_SAPI . "\n";

$needed = '8.1.0';
$okVersion = version_compare(PHP_VERSION, $needed, '>=');
echo "Benoetigt:          " . $needed . "  ->  " . ($okVersion ? "ERFUELLT" : "ZU ALT") . "\n";

if (!$okVersion) {
    echo "\n!! Das ist mit hoher Wahrscheinlichkeit die Ursache.\n";
    echo "   Der Code nutzt readonly-Eigenschaften und den never-Rueckgabetyp,\n";
    echo "   beides gibt es erst ab PHP 8.1. Aeltere Versionen brechen schon\n";
    echo "   beim Einlesen der Datei ab - daher 500 ohne jede Meldung.\n";
    echo "   Loesung: im Hosting-Panel die PHP-Version fuer diese Domain hochsetzen.\n";
}

/* ---- Erweiterungen ----------------------------------------------- */

echo "\n-- Erweiterungen --\n";
$exts = array(
    'curl'     => 'noetig fuer die Abfragen (Notbehelf ohne curl vorhanden)',
    'json'     => 'zwingend',
    'mbstring' => 'optional, es gibt Rueckfallebenen',
    'intl'     => 'optional, verbessert die Umlautbehandlung',
);
foreach ($exts as $ext => $why) {
    printf("%-10s %-4s  %s\n", $ext, extension_loaded($ext) ? 'ja' : 'NEIN', $why);
}

if (!extension_loaded('json')) {
    echo "\n!! Ohne json laeuft gar nichts.\n";
}

/* ---- Version und Dateien ----------------------------------------- */

echo "\n-- Version --\n";
$verFile = __DIR__ . '/version.json';
$ver     = null;
if (!file_exists($verFile)) {
    echo "version.json fehlt - dann kann hier nur die Dateiliste aus dem\n";
    echo "Notbehelf unten geprueft werden, nicht die Pruefsummen.\n";
} else {
    $raw = file_get_contents($verFile);
    $ver = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($ver)) {
        echo "version.json ist unlesbar - beim Hochladen beschaedigt?\n";
        $ver = null;
    } else {
        echo "installiert:  " . (isset($ver['version']) ? $ver['version'] : '?')
             . "  vom " . (isset($ver['released']) ? $ver['released'] : '?') . "\n";
        if (isset($ver['formate']['kartenId'])) {
            echo "Kartenformat: v" . $ver['formate']['kartenId']
                 . " (lesbar bis v" . $ver['formate']['kartenIdLesbarBis'] . ")\n";
        }
    }
}

echo "\n-- Dateien --\n";

// Die Liste kommt aus version.json, damit sie nicht bei jeder neuen
// Datei nachgepflegt werden muss - genau das war sie vorher: veraltet,
// lib/cardid.php und assets/cardid.js fehlten darin.
$sums = ($ver && isset($ver['pruefsummenMd5']) && is_array($ver['pruefsummenMd5']))
      ? $ver['pruefsummenMd5']
      : array();

if (!$sums) {
    // Notbehelf ohne version.json: nur auf Vorhandensein pruefen.
    $fallback = array(
        'config.php', 'api.php', 'index.php', 'app.php', 'p.php',
        'impressum.php', 'datenschutz.php',
        'lib/http.php', 'lib/cache.php', 'lib/text.php', 'lib/spotify.php',
        'lib/musicbrainz.php', 'lib/itunes.php', 'lib/resolve.php',
        'lib/ratelimit.php', 'lib/breaker.php', 'lib/cardid.php',
        'assets/deck.js', 'assets/sources.js', 'assets/player.js',
        'assets/cardid.js', 'assets/tour.js', 'assets/app.css', 'assets/print.css',
        'assets/favicon.ico', 'assets/favicon-32.png', 'assets/apple-touch-icon.png',
    );
    $missing = 0;
    foreach ($fallback as $f) {
        if (!file_exists(__DIR__ . '/' . $f)) { echo "FEHLT   " . $f . "\n"; $missing++; }
    }
    echo $missing ? ("\n!! " . $missing . " Datei(en) fehlen - unvollstaendig hochgeladen?\n")
                  : "alle vorhanden (ohne Pruefsummen)\n";
} else {
    $missing = 0; $changed = 0; $ownConfig = false;
    foreach ($sums as $f => $hash) {
        $path = __DIR__ . '/' . $f;
        if (!file_exists($path)) { echo "FEHLT   " . $f . "\n"; $missing++; continue; }
        if (md5_file($path) !== $hash) {
            // config.php gehoert dem Nutzer und weicht zu Recht ab.
            if ($f === 'config.php') { $ownConfig = true; continue; }
            echo "ANDERS  " . $f . "\n"; $changed++;
        }
    }
    echo "\n" . count($sums) . " Dateien geprueft: "
         . ($missing ? $missing . " fehlen, " : "keine fehlen, ")
         . ($changed ? $changed . " weichen ab" : "keine Abweichung") . "\n";
    if ($ownConfig) {
        echo "config.php weicht ab - das ist normal, sobald eigene Werte drinstehen.\n";
    }
    if ($missing) {
        echo "!! Unvollstaendig hochgeladen. Fehlende Dateien nachreichen.\n";
    }
    if ($changed) {
        echo "!! Abweichungen sind entweder eigene Anpassungen oder eine\n";
        echo "   abgebrochene Uebertragung. Bei FTP: Binaermodus verwenden.\n";
    }
}

/* ---- Schreibrechte ----------------------------------------------- */

echo "\n-- Schreibrechte --\n";
$dirs = array('data', 'data/cache', 'data/rl');
foreach ($dirs as $d) {
    $path = __DIR__ . '/' . $d;
    if (!is_dir($path)) {
        echo $d . ": fehlt, Versuch anzulegen ... ";
        echo @mkdir($path, 0775, true) ? "angelegt\n" : "FEHLGESCHLAGEN\n";
        continue;
    }
    $w = is_writable($path);
    printf("%-12s %s  (Rechte %s)\n", $d . ':', $w ? 'beschreibbar' : 'NICHT BESCHREIBBAR',
        substr(sprintf('%o', fileperms($path)), -4));
}

$probe = __DIR__ . '/data/cache/.probe';
$wrote = @file_put_contents($probe, 'x');
echo "Schreibprobe: " . ($wrote !== false ? "erfolgreich" : "FEHLGESCHLAGEN") . "\n";
if ($wrote !== false) { @unlink($probe); }

/* ---- Konfiguration einlesen -------------------------------------- */

echo "\n-- config.php einlesen --\n";
if (!file_exists(__DIR__ . '/config.php')) {
    echo "config.php fehlt.\n";
} else {
    // Ab hier kann es knallen; die Meldung ist genau das, was wir suchen.
    require_once __DIR__ . '/config.php';
    echo "eingelesen: ok\n";
    echo "BASE_URL:      " . BASE_URL . "\n";
    echo "MB_USER_AGENT: " . MB_USER_AGENT . "\n";

    if (strpos(BASE_URL, 'example.org') !== false) {
        echo "\n!! BASE_URL steht noch auf dem Beispielwert.\n";
        echo "   Kein Grund fuer den 500er, aber die QR-Codes zeigen ins Leere.\n";
    }
    if (strpos(MB_USER_AGENT, 'example.org') !== false) {
        echo "!! MB_USER_AGENT steht noch auf dem Beispielwert -> MusicBrainz antwortet mit 403.\n";
    }
}

/* ---- Ausgehende Verbindungen ------------------------------------- */

echo "\n-- Namensaufloesung --\n";
$hosts = array('musicbrainz.org', 'itunes.apple.com', 'open.spotify.com', 'example.com');
$dnsOk = 0;
foreach ($hosts as $h) {
    $ip = gethostbyname($h);
    $ok = ($ip !== $h);
    if ($ok) { $dnsOk++; }
    printf("%-20s %s\n", $h, $ok ? $ip : 'FEHLGESCHLAGEN');
}
if (!$dnsOk) {
    echo "\n!! Keine Namensaufloesung. Dann ist der Server komplett vom Netz getrennt.\n";
}

echo "\n-- Proxy-Einstellungen --\n";
$anyProxy = false;
foreach (array('http_proxy', 'https_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'no_proxy') as $v) {
    $val = getenv($v);
    if ($val) { echo $v . " = " . $val . "\n"; $anyProxy = true; }
}
echo $anyProxy ? "" : "keine gesetzt\n";

echo "\n-- Verbindungstest --\n";

function try_host($url, $forceV4, $timeout)
{
    if (!function_exists('curl_init')) { return array(0, 'curl fehlt', 0); }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_USERAGENT, 'MusikkartenDiagnose/1.0 ( diagnose )');
    if ($forceV4 && defined('CURL_IPRESOLVE_V4')) {
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }
    $t0 = microtime(true);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return array($code, $err, round((microtime(true) - $t0) * 1000));
}

$targets = array(
    'https://musicbrainz.org/'   => 'Jahresquelle 1',
    'https://itunes.apple.com/'  => 'Jahresquelle 2',
    'https://open.spotify.com/'  => 'Titel und Wiedergabe',
    'https://example.com/'       => 'Gegenprobe, neutral',
);

$anyOk = false; $v4HelpedSomewhere = false;

foreach ($targets as $url => $why) {
    list($c1, $e1, $ms1) = try_host($url, false, 8);
    printf("%-30s normal:  %s\n", parse_url($url, PHP_URL_HOST), $c1 ? ('HTTP ' . $c1 . '  ' . $ms1 . ' ms') : ('FEHLER - ' . $e1));
    if ($c1) { $anyOk = true; continue; }

    list($c2, $e2, $ms2) = try_host($url, true, 8);
    printf("%-30s nur IPv4: %s\n", '', $c2 ? ('HTTP ' . $c2 . '  ' . $ms2 . ' ms') : ('FEHLER - ' . $e2));
    if ($c2) { $anyOk = true; $v4HelpedSomewhere = true; }
}

echo "\n";
if ($v4HelpedSomewhere) {
    echo "!! Mit erzwungenem IPv4 klappt es, ohne nicht.\n";
    echo "   Der Server hat eine IPv6-Adresse, aber keinen funktionierenden IPv6-Weg\n";
    echo "   nach draussen. curl probiert IPv6 zuerst und laeuft in den Timeout.\n";
    echo "   Loesung: in lib/http.php CURLOPT_IPRESOLVE auf CURL_IPRESOLVE_V4 setzen.\n";
} elseif (!$anyOk) {
    echo "!! Keine einzige ausgehende Verbindung moeglich.\n";
    echo "   Entweder sperrt das Hosting ausgehende Verbindungen, oder es verlangt\n";
    echo "   einen Proxy. Beim Anbieter nachfragen: sind ausgehende HTTPS-Verbindungen\n";
    echo "   aus PHP heraus erlaubt?\n";
    echo "   Fuer diese Anwendung ist das kein Ausschlusskriterium - der Abgleich laeuft\n";
    echo "   ohnehin bevorzugt im Browser des Nutzers. Es faellt nur die Rueckfallebene weg.\n";
}

/* ---- CORS: hier NICHT beantwortbar ------------------------------- */

echo "\n-- Darf der Browser direkt abfragen? --\n";
echo "Diese Frage laesst sich von hier aus nicht klaeren, und der frueher an dieser\n";
echo "Stelle gezogene Schluss war falsch: ein cURL-Aufruf sagt nichts darueber aus,\n";
echo "ob ein Browser die Antwort annehmen darf. CORS-Header schicken viele Dienste\n";
echo "nur, wenn die Anfrage einen Origin traegt - den setzt nur ein Browser.\n";
echo "\nRuf dafuer cors.html in diesem Ordner auf. Der Test laeuft dort im Browser\n";
echo "und beantwortet die Frage verbindlich.\n";

/* ---- MusicBrainz mit dem echten User-Agent ----------------------- */

echo "\n-- MusicBrainz mit dem konfigurierten User-Agent --\n";
if (function_exists('curl_init') && defined('MB_USER_AGENT')) {
    // Zweimal mit Pause: ein einzelnes 503 kann auch Ueberlast auf
    // deren Seite sein und hat dann nichts mit uns zu tun.
    for ($i = 1; $i <= 2; $i++) {
        $ch = curl_init('https://musicbrainz.org/ws/2/recording?query=recording%3A%22Africa%22%20AND%20artist%3A%22Toto%22&fmt=json&limit=1');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_USERAGENT, MB_USER_AGENT);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json'));
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        echo "  Versuch " . $i . ": HTTP " . $code;
        if ($code == 200) {
            $d = json_decode($body, true);
            $n = isset($d['recordings']) ? count($d['recordings']) : 0;
            echo "  -> " . $n . " Treffer";
            if ($n > 0 && isset($d['recordings'][0]['first-release-date'])) {
                echo ", Erstveroeffentlichung " . $d['recordings'][0]['first-release-date'];
            }
            echo "\n  Die Quelle funktioniert.\n";
            break;
        }
        echo "\n";
        if ($code == 503) { echo "     503 = gedrosselt oder ueberlastet.\n"; }
        if ($code == 403) { echo "     403 = User-Agent wird abgelehnt.\n"; }
        if ($i == 1) { sleep(3); }
    }
} else {
    echo "  uebersprungen\n";
}

/* ---- iTunes: geht JSONP noch? ------------------------------------ */

echo "\n-- iTunes Search, und zwar per JSONP --\n";
echo "  (der Browser braucht JSONP, weil Apple keine CORS-Header schickt)\n";
if (function_exists('curl_init')) {
    $cb = 'pruefe123';
    $ch = curl_init('https://itunes.apple.com/search?term=' . rawurlencode('Toto Africa')
                  . '&entity=song&limit=1&country=DE&callback=' . $cb);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    echo "  HTTP " . $code . "   Inhaltstyp: " . $type . "\n";
    if ($code == 200 && $body !== false && strpos(ltrim($body), $cb . '(') === 0) {
        echo "  JSONP funktioniert - der Browser kann iTunes direkt fragen.\n";
    } elseif ($code == 200) {
        echo "  Antwort kam, aber NICHT als JSONP (Anfang: "
             . substr(str_replace(array("\n", "\r"), '', (string) $body), 0, 40) . " ...)\n";
        echo "  -> callback wird ignoriert; iTunes laeuft dann ueber den Server.\n";
    } elseif ($code == 403) {
        echo "  403 - gedrosselt. Spaeter nochmal versuchen.\n";
    } else {
        echo "  Kein verwertbares Ergebnis.\n";
    }
} else {
    echo "  uebersprungen\n";
}

/* ---- BASE_URL gegen die Wirklichkeit halten ---------------------- */

echo "\n-- BASE_URL --\n";
if (defined('BASE_URL')) {
    $host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '(unbekannt)';
    $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    $real   = 'https://' . $host . rtrim(str_replace('\\', '/', dirname($script)), '/');

    echo "  eingetragen:  " . BASE_URL . "\n";
    echo "  tatsaechlich: " . $real . "\n";
    if (rtrim(BASE_URL, '/') !== rtrim($real, '/')) {
        echo "\n  !! Weicht ab. Die QR-Codes wuerden ins Leere zeigen.\n";
    } else {
        echo "  stimmt ueberein.\n";
    }

    // Gemessen mit cardid_encode(). Textfelder kommen nur dazu, wenn
    // keine ISRC vorliegt - die ISRC ist kuerzer und praeziser.
    $base = strlen(rtrim(BASE_URL, '/') . '/p.php#');
    echo "\n  Laenge einer Karten-URL (Format v2):\n";
    echo "    mit ISRC:             " . ($base + 41) . " Zeichen\n";
    echo "    ohne ISRC, mit Text:  rund " . ($base + 63) . " Zeichen\n";
    echo "  Textfelder ersetzen die ISRC, wenn MusicBrainz keine kennt.\n";
    echo "  Beides zusammen gibt es nicht - das blaehte den Code ohne Gewinn.\n";
    if ($base > 30) {
        echo "\n  Zum Vergleich: mit blossem Hostnamen und /p statt /p.php waeren es "
             . (strlen('https://' . $host . '/p#') + 41) . " bzw. "
             . (strlen('https://' . $host . '/p#') + 63) . ".\n";
        echo "  Jedes Zeichen weniger macht den QR-Code grobkoerniger und damit\n";
        echo "  auf Heimdruckern zuverlaessiger lesbar.\n";
    }
}

echo "\n== Ende ==\n";
