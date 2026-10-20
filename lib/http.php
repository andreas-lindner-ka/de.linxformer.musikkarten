<?php
declare(strict_types=1);

/**
 * Fehler einer Fremdquelle. Wird bewusst als Ausnahme gefuehrt, damit
 * ein Fehlschlag nie versehentlich als Ergebnis "nichts gefunden"
 * durchrutscht und im Cache landet.
 *
 * kind:
 *   throttled - die Gegenseite drosselt (503 / 429)
 *   blocked   - abgewiesen (403), meist Sperre oder fehlender User-Agent
 *   network   - keine Antwort, Zeitueberschreitung, kaputtes JSON
 *   breaker   - wir selbst pausieren gerade
 */
class SourceError extends RuntimeException
{
    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }
}

/**
 * GET mit vollstaendiger Statusinformation.
 * Gibt ['status' => int, 'body' => ?string] zurueck; status 0 heisst,
 * dass gar keine Antwort kam.
 */
function http_request(string $url, array $opt = []): array
{
    $ua      = $opt['ua'] ?? BROWSER_UA;
    $headers = $opt['headers'] ?? [];
    $timeout = $opt['timeout'] ?? 20;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_ENCODING       => '',
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $code, 'body' => $body === false ? null : (string) $body];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'header'        => implode("\r\n", array_merge(['User-Agent: ' . $ua], $headers)),
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) { $code = (int) $m[1]; }
    }
    return ['status' => $code, 'body' => $body === false ? null : (string) $body];
}

/** Einfacher GET ohne Statusauswertung - nur fuer unkritische Abrufe. */
function http_get(string $url, array $opt = []): ?string
{
    $r = http_request($url, $opt);
    return ($r['status'] >= 400 || $r['status'] === 0) ? null : $r['body'];
}

function http_json(string $url, array $opt = []): ?array
{
    $opt['headers'] = array_merge($opt['headers'] ?? [], ['Accept: application/json']);
    $raw = http_get($url, $opt);
    if ($raw === null) { return null; }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

/**
 * GET gegen eine Quelle, die gedrosselt sein kann. Wirft SourceError
 * statt still null zu liefern - der Aufrufer darf einen Fehlschlag
 * dann nicht cachen.
 */
function source_json(string $service, string $url, array $opt = []): array
{
    breaker_guard($service);

    $opt['headers'] = array_merge($opt['headers'] ?? [], ['Accept: application/json']);
    $r = http_request($url, $opt);

    if ($r['status'] === 503 || $r['status'] === 429) {
        // Ein 503 heisst bei MusicBrainz woertlich "gerade beschaeftigt,
        // versuch es spaeter". Einmal kurz warten und wiederholen faengt
        // den Grossteil ab; erst der zweite Fehlschlag zaehlt.
        if (!($opt['_zweiterVersuch'] ?? false)) {
            usleep(SOURCE_RETRY_US);
            $opt['_zweiterVersuch'] = true;
            return source_json($service, $url, $opt);
        }
        breaker_fail($service, 'throttled');
        throw new SourceError('throttled', $service . ' drosselt gerade (HTTP ' . $r['status'] . ').');
    }
    if ($r['status'] === 403) {
        breaker_fail($service, 'blocked');
        throw new SourceError('blocked', $service . ' weist die Anfragen ab (HTTP 403).');
    }
    if ($r['status'] === 0 || $r['status'] >= 500) {
        breaker_fail($service, 'network');
        throw new SourceError('network', $service . ' antwortet nicht (HTTP ' . $r['status'] . ').');
    }
    if ($r['status'] >= 400) {
        breaker_fail($service, 'network');
        throw new SourceError('network', $service . ' meldet HTTP ' . $r['status'] . '.');
    }

    $data = json_decode((string) $r['body'], true);
    if (!is_array($data)) {
        breaker_fail($service, 'network');
        throw new SourceError('network', $service . ' liefert keine verwertbare Antwort.');
    }

    breaker_ok($service);
    return $data;
}

/** Dienstweite Drosselung ueber eine Zeitstempeldatei. */
function throttle(string $service, int $minIntervalUs): void
{
    $file = CACHE_DIR . '/.throttle_' . preg_replace('~[^a-z0-9_]~i', '', $service);
    $last = is_file($file) ? (float) file_get_contents($file) : 0.0;
    $wait = ($last + $minIntervalUs / 1000000) - microtime(true);
    if ($wait > 0) { usleep((int) ($wait * 1000000)); }
    @file_put_contents($file, (string) microtime(true));
}
