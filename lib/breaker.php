<?php
declare(strict_types=1);

/**
 * Rueckzugsschalter je Quelle.
 *
 * Stures Weiterprobieren ist genau das, was aus einer harmlosen
 * Drosselung eine echte Sperre macht. Nach mehreren Fehlschlaegen in
 * Folge pausiert die Quelle deshalb ganz, mit wachsender Dauer.
 */

/*
 * Zwei Staffeln, weil zwei sehr verschiedene Dinge dasselbe ausloesen
 * koennen.
 *
 * Eine Sperre (HTTP 403) oder ein toter Server geht nicht von selbst
 * weg - da ist langes Warten richtig.
 *
 * Eine Drosselung (503/429) dagegen heisst bei MusicBrainz woertlich
 * "gerade beschaeftigt, versuch es spaeter" und ist nach Sekunden
 * vorbei. Bis v0.5.4 galt fuer beides dieselbe Staffel: eine einzelne
 * Lastspitze bei MusicBrainz legte den Abgleich damit fuer eine Stunde
 * still. Der Browser hat diese Unterscheidung seit v0.5.2, der Server
 * bekommt sie hier - mit denselben Zahlen.
 */
const BREAKER_STEPS = [
    3  => 60,    // 3 Fehlschlaege  ->  1 Minute Ruhe
    5  => 300,   // 5               ->  5 Minuten
    8  => 900,   // 8               -> 15 Minuten
    12 => 3600,  // 12              ->  1 Stunde
];

const BREAKER_STEPS_THROTTLED = [
    4  => 30,
    7  => 120,
    10 => 300,
];

function breaker_file(string $service): string
{
    return CACHE_DIR . '/.breaker_' . preg_replace('~[^a-z0-9_]~i', '', $service);
}

function breaker_state(string $service): array
{
    $f = breaker_file($service);
    if (!is_file($f)) {
        return ['fails' => 0, 'until' => 0];
    }
    $s = json_decode((string) file_get_contents($f), true);
    return is_array($s) ? $s + ['fails' => 0, 'until' => 0] : ['fails' => 0, 'until' => 0];
}

/** Wirft, solange die Quelle pausiert. */
function breaker_guard(string $service): void
{
    $s = breaker_state($service);
    if ($s['until'] > time()) {
        $rest = $s['until'] - time();
        throw new SourceError(
            'breaker',
            $service . ' pausiert nach mehreren Fehlschlägen noch ' . human_rest($rest) . '.'
        );
    }
}

/** "1 Minute" statt "1 Minuten". */
function human_rest(int $seconds): string
{
    if ($seconds < 60) {
        return $seconds . ($seconds === 1 ? ' Sekunde' : ' Sekunden');
    }
    $m = (int) ceil($seconds / 60);
    return $m . ($m === 1 ? ' Minute' : ' Minuten');
}

function breaker_fail(string $service, string $kind = 'network'): void
{
    $s = breaker_state($service);
    $s['fails']++;

    $steps = $kind === 'throttled' ? BREAKER_STEPS_THROTTLED : BREAKER_STEPS;

    $pause = 0;
    foreach ($steps as $threshold => $secs) {
        if ($s['fails'] >= $threshold) { $pause = $secs; }
    }
    if ($pause > 0) { $s['until'] = time() + $pause; }

    @file_put_contents(breaker_file($service), json_encode($s));
}

function breaker_ok(string $service): void
{
    $f = breaker_file($service);
    if (is_file($f)) { @unlink($f); }
}

/** Fuer die Anzeige: welche Quelle pausiert gerade, und wie lange noch? */
function breaker_report(array $services): array
{
    $out = [];
    foreach ($services as $s) {
        $st = breaker_state($s);
        if ($st['until'] > time()) {
            $out[$s] = ['pausedFor' => $st['until'] - time(), 'fails' => $st['fails']];
        }
    }
    return $out;
}
