<?php
declare(strict_types=1);

/**
 * Token-Bucket je Aufrufer. Gespeichert wird nur ein Hash der IP mit
 * Zaehler und Zeitstempel - keine Adresse im Klartext, kein Verlauf.
 * Die Dateien verfallen nach einer Stunde von selbst.
 */
function rl_key(): string
{
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'cli';
    if (is_string($ip) && str_contains($ip, ',')) {
        $ip = trim(explode(',', $ip)[0]);
    }
    // Mit dem Tagesdatum gesalzen, damit sich der Hash nicht
    // ueber laengere Zeit einer Adresse zuordnen laesst.
    return substr(hash('sha256', $ip . '|' . date('Y-m-d')), 0, 24);
}

function rl_check(int $cost = 1): array
{
    $file = RL_DIR . '/' . rl_key() . '.json';
    $now  = time();

    $state = ['n' => 0, 'start' => $now, 'burst' => 0, 'last' => $now];
    if (is_file($file)) {
        $raw = json_decode((string) file_get_contents($file), true);
        if (is_array($raw) && isset($raw['start'])) {
            $state = $raw;
        }
    }

    // Stundenfenster zuruecksetzen
    if ($now - (int) $state['start'] > 3600) {
        $state = ['n' => 0, 'start' => $now, 'burst' => 0, 'last' => $now];
    }

    // Burst laeuft in 60 Sekunden ab
    if ($now - (int) $state['last'] > 60) {
        $state['burst'] = 0;
    }

    $state['n']     += $cost;
    $state['burst'] += $cost;
    $state['last']   = $now;

    @file_put_contents($file, json_encode($state));
    rl_sweep();

    if ($state['n'] > RL_MAX_PER_HOUR) {
        $wait = max(1, 3600 - ($now - (int) $state['start']));
        return [false, 'Stundenlimit erreicht. In ' . max(1, (int) ceil($wait / 60))
            . ' Minuten geht es weiter.', $wait];
    }
    if ($state['burst'] > RL_MAX_BURST) {
        // 'last' steht mit diesem Aufruf gerade auf $now - das Burst-
        // Fenster oeffnet sich laut der Pruefung oben erst wieder, wenn
        // seither MEHR als 60 Sekunden vergangen sind. 61 statt 60, damit
        // der Client nicht exakt auf die Kante trifft und sofort wieder
        // abgewiesen wird.
        return [false, 'Zu viele Anfragen in kurzer Zeit. Kurz warten.', 61];
    }

    return [true, null, null];
}

/** Raeumt alte Zaehlerdateien weg, etwa bei jedem hundertsten Aufruf. */
function rl_sweep(): void
{
    if (random_int(1, 100) !== 1) {
        return;
    }
    foreach (glob(RL_DIR . '/*.json') ?: [] as $f) {
        if (time() - (int) filemtime($f) > 7200) {
            @unlink($f);
        }
    }
}
