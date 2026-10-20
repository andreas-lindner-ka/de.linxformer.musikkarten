<?php
declare(strict_types=1);

/**
 * sec/cache_leeren.php – Jahres-Cache von Musikkarten gezielt leeren
 *
 * Liegt hinter der Plesk-HTTP-Basic-Auth (Ordner sec/).
 *
 * Cache-Aufbau (siehe lib/cache.php): data/cache/<2 Hex>/<sha1>.json
 * mit Inhalt {"t": <Zeitstempel>, "v": <Wert>}. Die Datei wird anhand des
 * Wertes einer Kategorie zugeordnet:
 *
 *   jahr    v = {year: <Zahl>}          bestaetigtes Jahr (nie ablaufend)
 *   negativ v = null oder {year: null}  "nichts gefunden"
 *   liste   alles andere gueltige       Playlist-Listen u. Ae.
 *   muell   unlesbar / unvollstaendig   Datenmuell
 *
 * Geloescht werden nur Dateien mit SHA1-Namen (40 Hex + .json) in
 * Shard-Ordnern (2 Hex) bzw. direkt in data/cache/, dazu die
 * Rueckzugsschalter-Zustaende (.breaker_<quelle>, siehe lib/breaker.php)
 * direkt in data/cache/. Nichts anderes.
 *
 * Der Ordner kommt aus CACHE_DIR (config.php), Rueckfall: ../data/cache.
 */

$configFile = __DIR__ . '/../config.php';
if (is_file($configFile)) {
    require_once $configFile;
}

session_start();

$cacheDir = realpath(defined('CACHE_DIR') ? (string) CACHE_DIR : __DIR__ . '/../data/cache');
if ($cacheDir === false || !is_dir($cacheDir)) {
    http_response_code(500);
    exit('Cache-Ordner nicht gefunden (CACHE_DIR bzw. data/cache/).');
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];

const KATEGORIEN = [
    'breaker' => 'Rückzugsschalter (Fehlschlag-Zähler / Zwangspausen)',
    'muell'   => 'Unlesbare / kaputte Dateien',
    'negativ' => '"Nichts gefunden"-Einträge',
    'liste'   => 'Listen und Sonstiges',
    'jahr'    => 'Bestätigte Jahre',
];

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function fmt_bytes(int $b): string
{
    if ($b < 1024) {
        return $b . ' B';
    }
    if ($b < 1048576) {
        return number_format($b / 1024, 1, ',', '.') . ' KB';
    }
    return number_format($b / 1048576, 1, ',', '.') . ' MB';
}

function is_cache_name(string $name): bool
{
    return preg_match('/^[0-9a-f]{40}\.json$/i', $name) === 1;
}

function is_breaker_name(string $name): bool
{
    return preg_match('/^\.breaker_[a-z0-9_]+$/i', $name) === 1;
}

function classify(string $path): string
{
    if (is_breaker_name(basename($path))) {
        return 'breaker';
    }
    $raw = json_decode((string) @file_get_contents($path), true);
    if (!is_array($raw) || !isset($raw['t']) || !array_key_exists('v', $raw)) {
        return 'muell';
    }
    $v = $raw['v'];
    if ($v === null) {
        return 'negativ';
    }
    if (is_array($v) && array_key_exists('year', $v)) {
        return $v['year'] === null ? 'negativ' : 'jahr';
    }
    return 'liste';
}

/**
 * @return array{files: array<string,string>, stats: array<string,array{n:int,bytes:int}>, skipped:int}
 *         files: Pfad => Kategorie
 */
function scan_cache(string $dir): array
{
    $files = [];
    $stats = [];
    foreach (array_keys(KATEGORIEN) as $k) {
        $stats[$k] = ['n' => 0, 'bytes' => 0];
    }
    $skipped = 0;

    $take = static function (string $path) use (&$files, &$stats): void {
        $kat = classify($path);
        $files[$path] = $kat;
        $stats[$kat]['n']++;
        $stats[$kat]['bytes'] += (int) filesize($path);
    };

    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        if (is_link($path)) {
            $skipped++;
            continue;
        }
        if (is_file($path)) {
            (is_cache_name($name) || is_breaker_name($name)) ? $take($path) : $skipped++;
        } elseif (is_dir($path) && preg_match('/^[0-9a-f]{2}$/i', $name) === 1) {
            foreach (scandir($path) ?: [] as $sub) {
                if ($sub === '.' || $sub === '..') {
                    continue;
                }
                $sp = $path . DIRECTORY_SEPARATOR . $sub;
                if (!is_link($sp) && is_file($sp) && is_cache_name($sub)) {
                    $take($sp);
                } else {
                    $skipped++;
                }
            }
        } else {
            $skipped++;
        }
    }
    return ['files' => $files, 'stats' => $stats, 'skipped' => $skipped];
}

$scan = scan_cache($cacheDir);
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Ungültiges Formular-Token. Seite neu laden.');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'backup') {
        if (!class_exists('ZipArchive')) {
            $message = 'ZipArchive ist auf diesem Server nicht verfügbar. Backup bitte per SFTP ziehen.';
        } elseif (count($scan['files']) === 0) {
            $message = 'Nichts zu sichern: Cache ist leer.';
        } else {
            $tmp = tempnam(sys_get_temp_dir(), 'mkcache');
            $zip = new ZipArchive();
            if ($tmp !== false && $zip->open($tmp, ZipArchive::OVERWRITE) === true) {
                $base = strlen($cacheDir) + 1;
                foreach (array_keys($scan['files']) as $f) {
                    $zip->addFile($f, str_replace('\\', '/', substr($f, $base)));
                }
                $zip->close();
                $name = 'cache-backup-' . date('Ymd-His') . '.zip';
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $name . '"');
                header('Content-Length: ' . filesize($tmp));
                readfile($tmp);
                unlink($tmp);
                exit;
            }
            $message = 'ZIP konnte nicht erstellt werden.';
        }
    } elseif ($action === 'leeren') {
        $auswahl = array_values(array_intersect(
            array_keys(KATEGORIEN),
            array_map('strval', (array) ($_POST['kat'] ?? []))
        ));
        if ($auswahl === []) {
            $message = 'Nichts gelöscht: keine Kategorie gewählt.';
        } elseif (in_array('jahr', $auswahl, true) && ($_POST['bestaetigt'] ?? '') !== 'LOESCHEN') {
            $message = 'Nichts gelöscht: Für bestätigte Jahre bitte LOESCHEN eintippen.';
        } else {
            $deleted = 0;
            $failed = 0;
            foreach ($scan['files'] as $path => $kat) {
                if (!in_array($kat, $auswahl, true)) {
                    continue;
                }
                @unlink($path) ? $deleted++ : $failed++;
            }
            // leere Shard-Ordner aufräumen (rmdir schlägt bei Inhalt still fehl)
            foreach (glob($cacheDir . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                if (preg_match('/^[0-9a-f]{2}$/i', basename($d)) === 1) {
                    @rmdir($d);
                }
            }
            $message = $deleted . ' Datei(en) gelöscht'
                . ($failed > 0 ? ', ' . $failed . ' konnten nicht gelöscht werden (Rechte prüfen)' : '')
                . '.';
            $scan = scan_cache($cacheDir);
        }
    }
}

$gesamtN = count($scan['files']);
$gesamtB = array_sum(array_column($scan['stats'], 'bytes'));

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Cache leeren – Musikkarten</title>
<style>
  body { font: 16px/1.5 system-ui, sans-serif; max-width: 640px; margin: 2rem auto; padding: 0 1rem; color: #222; }
  h1 { font-size: 1.4rem; }
  .box { border: 1px solid #ccc; border-radius: 8px; padding: 1rem; margin: 1rem 0; }
  .msg { background: #eef6ee; border-color: #9c9; }
  .warn { background: #fff4e5; border-color: #e0a040; }
  table { border-collapse: collapse; width: 100%; }
  td { padding: .25rem .4rem; }
  td.r { text-align: right; white-space: nowrap; }
  button { font: inherit; padding: .5rem 1rem; border-radius: 6px; border: 1px solid #888; background: #f5f5f5; cursor: pointer; }
  button.danger { background: #b3261e; color: #fff; border-color: #b3261e; }
  input[type=text] { font: inherit; padding: .4rem; width: 9rem; }
  code { background: #f0f0f0; padding: 0 .3rem; border-radius: 3px; }
</style>
</head>
<body>
<h1>Cache leeren</h1>

<?php if ($message !== ''): ?>
  <div class="box msg"><?= h($message) ?></div>
<?php endif; ?>

<div class="box">
  <strong>Aktueller Stand: <?= $gesamtN ?> Dateien (<?= h(fmt_bytes($gesamtB)) ?>)</strong>
  <table>
  <?php foreach (KATEGORIEN as $k => $label): ?>
    <tr>
      <td><?= h($label) ?></td>
      <td class="r"><?= $scan['stats'][$k]['n'] ?> · <?= h(fmt_bytes($scan['stats'][$k]['bytes'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  <small>Übersprungene Nicht-Cache-Dateien: <?= (int) $scan['skipped'] ?></small>
</div>

<?php if ($gesamtN > 0): ?>
<div class="box">
  <strong>1. Optional: Backup</strong><br>
  Lädt alle Cache-Dateien als ZIP herunter.
  <form method="post" style="margin-top:.5rem">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="action" value="backup">
    <button type="submit">Backup als ZIP</button>
  </form>
</div>

<div class="box warn">
  <strong>2. Löschen – Kategorien wählen</strong>
  <form method="post" style="margin-top:.5rem">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="action" value="leeren">
    <?php foreach (KATEGORIEN as $k => $label): ?>
      <label style="display:block">
        <input type="checkbox" name="kat[]" value="<?= h($k) ?>"<?= $k !== 'jahr' ? ' checked' : '' ?>>
        <?= h($label) ?> (<?= $scan['stats'][$k]['n'] ?>)
      </label>
    <?php endforeach; ?>
    <p><small>
      Bestätigte Jahre laufen sonst nie ab. Nach dem Löschen werden sie neu bei
      MusicBrainz, iTunes, Discogs und Wikipedia abgefragt und können schlechter
      ausfallen (z. B. Reissue-Jahre). Dafür ist die Bestätigung nötig:
    </small></p>
    <label>Bei „Bestätigte Jahre“ <code>LOESCHEN</code> eintippen:<br>
      <input type="text" name="bestaetigt" autocomplete="off">
    </label>
    <button type="submit" class="danger">Auswahl löschen</button>
  </form>
</div>
<?php else: ?>
<div class="box">Der Cache ist leer. Es gibt nichts zu löschen.</div>
<?php endif; ?>

<p><small>Browserdaten (<code>hitster.deck.v1</code> im localStorage) werden hier nicht berührt.</small></p>
</body>
</html>
